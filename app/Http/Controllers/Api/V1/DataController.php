<?php

namespace App\Http\Controllers\Api\V1;

use App\Api\ApiContext;
use App\Api\ApiResponse;
use App\Api\ApiScopes;
use App\Http\Controllers\Controller;
use App\Models\Tenant\Appointment;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Doctor;
use App\Models\Tenant\Encounter;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\LabOrder;
use App\Models\Tenant\Patient;
use App\Models\Tenant\Payment;
use App\Models\Tenant\Prescription;
use App\Models\Tenant\Service;
use App\Services\CentreSettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The read-only endpoints. Each list is paged and can be synced with updated_since.
 *
 * Every query is limited to what the credential may see: its branches, and never patients who
 * asked not to be shared. Patients appear at the credential's identity level (ApiContext).
 */
class DataController extends Controller
{
    private const MAX_LIMIT = 100;

    /** Looked up on every call, never kept: the controller can outlive a request in long-running workers. */
    private function ctx(): ApiContext
    {
        return app(ApiContext::class);
    }

    public function me()
    {
        $c = $this->ctx()->client;
        return ApiResponse::ok(['data' => [
            'client_id' => $c->client_id, 'name' => $c->name,
            'centre' => app(\App\Branding\Branding::class)->centreName(),
            'scopes' => $c->scopes, 'patient_identity' => $c->identity,
            'branches' => $c->branch_ids ? Branch::on('tenant')->whereIn('id', $c->branch_ids)->get(['id', 'name'])->toArray() : 'all',
            'expires_on' => $c->expires_on->toDateString(), 'rate_limit_per_minute' => $c->rate_limit,
        ]]);
    }

    // ---- Patients ----

    public function patients(Request $r)
    {
        $q = Patient::on('tenant')->with('insuranceProvider')->where('api_opt_out', false);
        $this->branches($q, 'branch_id');
        return $this->page($r, $q, fn (Patient $p) => $this->ctx()->patient($p) + ['is_active' => (bool) $p->is_active, 'created_at' => $this->ts($p->created_at), 'updated_at' => $this->ts($p->updated_at)]);
    }

    public function patient(string $id)
    {
        $q = Patient::on('tenant')->with('insuranceProvider')->where('api_opt_out', false)->where('public_id', $id);
        $this->branches($q, 'branch_id');
        $p = $q->first();
        if (!$p) return ApiResponse::error('not_found', 'No patient with that id.', 404);
        $this->ctx()->records = 1;
        return ApiResponse::ok(['data' => $this->ctx()->patient($p) + ['is_active' => (bool) $p->is_active, 'created_at' => $this->ts($p->created_at), 'updated_at' => $this->ts($p->updated_at)]]);
    }

    // ---- Appointments ----

    public function appointments(Request $r)
    {
        $q = Appointment::on('tenant')->with(['patient.insuranceProvider', 'doctor.staffProfile', 'branch']);
        $this->scoped($q, $r);
        $this->dates($q, $r, 'appointment_date');
        $withReason = $this->ctx()->client->can('visits');
        return $this->page($r, $q, fn (Appointment $a) => [
            'id' => $a->id, 'appointment_number' => $a->appointment_number,
            'date' => $a->appointment_date?->toDateString(), 'time' => $a->appointment_time ? substr((string) $a->appointment_time, 0, 5) : null,
            'duration_minutes' => $a->duration_minutes, 'type' => $a->appointment_type, 'status' => $a->status,
            'reason' => $withReason ? $a->reason : null,
            'patient' => $this->ctx()->patient($a->patient), 'doctor' => $this->doctor($a->doctor), 'branch' => $this->branch($a->branch),
            'cancelled_at' => $this->ts($a->cancelled_at), 'created_at' => $this->ts($a->created_at), 'updated_at' => $this->ts($a->updated_at),
        ]);
    }

    // ---- Visits and diagnoses ----

    public function visits(Request $r)
    {
        $q = Encounter::on('tenant')->with(['patient.insuranceProvider', 'doctor.staffProfile', 'branch', 'diagnoses']);
        $this->scoped($q, $r);
        $this->dates($q, $r, 'encounter_date');
        return $this->page($r, $q, fn (Encounter $e) => [
            'id' => $e->id, 'date' => $e->encounter_date?->toDateString(), 'status' => $e->status,
            'patient' => $this->ctx()->patient($e->patient), 'doctor' => $this->doctor($e->doctor), 'branch' => $this->branch($e->branch),
            'presenting_complaint' => $e->chief_complaint,
            'diagnoses' => $e->diagnoses->map(fn ($d) => ['icd10_code' => $d->icd10_code, 'description' => $d->diagnosis_text,
                'type' => $d->diagnosis_type, 'certainty' => $d->certainty])->values()->all(),
            'created_at' => $this->ts($e->created_at), 'updated_at' => $this->ts($e->updated_at),
        ]);
    }

    // ---- Prescriptions ----

    public function prescriptions(Request $r)
    {
        $q = Prescription::on('tenant')->with(['patient.insuranceProvider', 'items', 'doctor.staffProfile'])->where('status', '!=', 'draft');
        $this->scoped($q, $r);
        return $this->page($r, $q, fn (Prescription $p) => [
            'id' => $p->id, 'prescription_number' => $p->prescription_number, 'status' => $p->status, 'issued_at' => $this->ts($p->issued_at),
            'patient' => $this->ctx()->patient($p->patient), 'doctor' => $this->doctor($p->doctor), 'visit_id' => $p->encounter_id,
            'items' => $p->items->sortBy('sort_order')->map(fn ($i) => ['medication' => $i->medication_name, 'strength' => $i->strength, 'form' => $i->form,
                'route' => $i->route, 'dose' => $i->dose, 'frequency' => $i->frequency, 'duration' => $i->duration, 'duration_unit' => $i->duration_unit,
                'quantity' => $i->quantity, 'instructions' => $i->instructions, 'refills' => $i->refills_allowed])->values()->all(),
            'cancelled_at' => $this->ts($p->cancelled_at), 'created_at' => $this->ts($p->created_at), 'updated_at' => $this->ts($p->updated_at),
        ]);
    }

    // ---- Lab results ----

    public function labs(Request $r)
    {
        $q = LabOrder::on('tenant')->with(['patient.insuranceProvider', 'results', 'orderedBy:id,name', 'branch'])->where('status', '!=', 'pending');
        $this->scoped($q, $r);
        return $this->page($r, $q, fn (LabOrder $o) => [
            'id' => $o->id, 'order_number' => $o->order_number, 'status' => $o->status, 'priority' => $o->order_type === 'stat' ? 'urgent' : 'routine',
            'ordered_at' => $this->ts($o->ordered_at), 'specimen_collected_at' => $this->ts($o->collected_at), 'results_received_at' => $this->ts($o->results_received_at),
            'reviewed_at' => $this->ts($o->reviewed_at), 'patient' => $this->ctx()->patient($o->patient), 'ordered_by' => $o->orderedBy?->name,
            'branch' => $this->branch($o->branch), 'visit_id' => $o->encounter_id,
            'results' => $o->results->map(fn ($x) => ['test_code' => $x->test_code, 'test_name' => $x->test_name, 'loinc_code' => $x->loinc_code,
                'value' => $x->value, 'unit' => $x->value_unit, 'reference_range' => $x->reference_range, 'flag' => $x->flag, 'critical' => (bool) $x->is_critical,
                'performing_lab' => $x->performing_lab, 'resulted_at' => $this->ts($x->result_datetime), 'amended_at' => $this->ts($x->amended_at)])->values()->all(),
            'created_at' => $this->ts($o->created_at), 'updated_at' => $this->ts($o->updated_at),
        ]);
    }

    // ---- Billing ----

    public function invoices(Request $r)
    {
        $q = Invoice::on('tenant')->with(['patient.insuranceProvider', 'items', 'branch', 'insuranceProvider'])->where('status', '!=', 'draft');
        $this->scoped($q, $r);
        return $this->page($r, $q, fn (Invoice $i) => [
            'id' => $i->id, 'invoice_number' => $i->invoice_number, 'status' => $i->status, 'currency' => 'TTD',
            'issued_at' => $this->ts($i->finalized_at ?? $i->created_at), 'patient' => $this->ctx()->patient($i->patient), 'branch' => $this->branch($i->branch),
            'insurer' => $i->insuranceProvider?->name, 'visit_id' => $i->encounter_id,
            'subtotal' => (int) $i->subtotal, 'tax' => (int) $i->tax_total, 'discount' => (int) $i->discount, 'total' => (int) $i->total,
            'amount_paid' => (int) $i->amount_paid, 'amount_due' => (int) $i->amount_due,
            'insurance_portion' => (int) $i->insurance_portion, 'patient_portion' => (int) $i->patient_portion,
            'lines' => $i->items->map(fn ($l) => ['description' => $l->description, 'quantity' => (int) $l->quantity, 'unit_price' => (int) $l->unit_price,
                'tax_rate' => (float) $l->tax_rate, 'tax' => (int) $l->tax_amount, 'discount' => (int) $l->discount, 'total' => (int) $l->line_total])->values()->all(),
            'cancelled_at' => $this->ts($i->cancelled_at), 'created_at' => $this->ts($i->created_at), 'updated_at' => $this->ts($i->updated_at),
        ]);
    }

    public function payments(Request $r)
    {
        $q = Payment::on('tenant')->with(['patient.insuranceProvider', 'invoice:id,invoice_number', 'branch']);
        $this->scoped($q, $r);
        return $this->page($r, $q, fn (Payment $p) => [
            'id' => $p->id, 'reference' => $p->payment_reference, 'invoice_id' => $p->invoice_id, 'invoice_number' => $p->invoice?->invoice_number,
            'method' => $p->payment_method, 'amount' => (int) $p->amount, 'currency' => 'TTD', 'received_at' => $this->ts($p->created_at),
            'voided' => (bool) $p->voided, 'voided_at' => $this->ts($p->voided_at),
            'patient' => $this->ctx()->patient($p->patient), 'branch' => $this->branch($p->branch), 'updated_at' => $this->ts($p->updated_at),
        ]);
    }

    // ---- Reference lists ----

    public function branchesList(Request $r)
    {
        $q = Branch::on('tenant')->query();
        $this->branches($q, 'id');
        return $this->page($r, $q, fn (Branch $b) => ['id' => $b->id, 'name' => $b->name, 'address' => $b->address, 'phone' => $b->phone, 'email' => $b->email,
            'is_active' => (bool) ($b->is_active ?? true), 'updated_at' => $this->ts($b->updated_at)], false);
    }

    public function doctors(Request $r)
    {
        $q = Doctor::on('tenant')->with('staffProfile');
        return $this->page($r, $q, fn (Doctor $d) => ['id' => $d->id, 'name' => $d->name, 'specialty' => $d->specialty,
            'registration_number' => $d->registration_number, 'updated_at' => $this->ts($d->updated_at)], false);
    }

    public function services(Request $r)
    {
        $q = Service::on('tenant')->with('category:id,name');
        return $this->page($r, $q, fn (Service $s) => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'category' => $s->category?->name,
            'price' => (int) $s->price, 'currency' => 'TTD', 'tax_rate' => (float) $s->tax_rate, 'is_active' => (bool) $s->is_active, 'updated_at' => $this->ts($s->updated_at)], false);
    }

    // ---- Helpers ----

    /** Branch limits, opted-out patients, and an optional ?patient= filter. */
    private function scoped(Builder $q, Request $r): void
    {
        $this->branches($q, 'branch_id');
        $q->whereNotIn('patient_id', fn ($s) => $s->select('id')->from('patients')->where('api_opt_out', true));
        if ($r->filled('patient')) {
            // Only real patient ids; an anonymous code can't be turned back into a patient.
            $id = $this->ctx()->client->identity !== 'none' ? Patient::on('tenant')->where('public_id', (string) $r->query('patient'))->value('id') : null;
            $q->where('patient_id', $id ?? 0);
        }
    }

    private function branches(Builder $q, string $column): void
    {
        if ($ids = $this->ctx()->client->branch_ids) $q->whereIn($q->getModel()->getTable() . '.' . $column, $ids);
    }

    private function dates(Builder $q, Request $r, string $column): void
    {
        foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
            if ($r->filled($k)) $q->whereDate($column, $op, $this->date((string) $r->query($k), $k));
        }
    }

    /** Paged, oldest change first, so a sync can resume from next_cursor or the last updated_at. */
    private function page(Request $r, Builder $q, callable $map, bool $patientData = true)
    {
        $limit = (int) $r->query('limit', 50);
        if ($limit < 1 || $limit > self::MAX_LIMIT) abort(ApiResponse::error('invalid_request', 'limit must be between 1 and ' . self::MAX_LIMIT . '.', 400));
        $table = $q->getModel()->getTable();
        if ($r->filled('updated_since')) $q->where("{$table}.updated_at", '>=', $this->date((string) $r->query('updated_since'), 'updated_since'));
        if ($r->filled('cursor')) {
            $c = json_decode((string) base64_decode(strtr((string) $r->query('cursor'), '-_', '+/'), true), true);
            if (!is_array($c) || count($c) !== 2 || !is_int($c[1])) abort(ApiResponse::error('invalid_request', 'The cursor is not valid. Start again without it.', 400));
            $q->where(fn ($w) => $w->where("{$table}.updated_at", '>', $c[0])->orWhere(fn ($x) => $x->where("{$table}.updated_at", $c[0])->where("{$table}.id", '>', $c[1])));
        }
        $rows = $q->orderBy("{$table}.updated_at")->orderBy("{$table}.id")->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);
        $last = $rows->last();
        $this->ctx()->records = $rows->count();
        return ApiResponse::ok([
            'data' => $rows->map($map)->values()->all(),
            'has_more' => $more,
            'next_cursor' => $more && $last ? rtrim(strtr(base64_encode(json_encode([(string) $last->getRawOriginal('updated_at'), (int) $last->id])), '+/', '-_'), '=') : null,
        ]);
    }

    private function date(string $v, string $name): Carbon
    {
        try {
            return Carbon::parse($v);
        } catch (\Throwable) {
            abort(ApiResponse::error('invalid_request', "{$name} must be a date or date-time, for example 2026-12-31 or 2026-12-31T08:00:00-04:00.", 400));
        }
    }

    private function ts($v): ?string
    {
        return $v ? Carbon::parse($v)->toIso8601String() : null;
    }

    private function doctor($d): ?array
    {
        return $d ? ['id' => $d->id, 'name' => $d->name ?? null] : null;
    }

    private function branch($b): ?array
    {
        return $b ? ['id' => $b->id, 'name' => $b->name] : null;
    }
}
