<?php

namespace Tests\Feature\Specialties;

use App\Specialties\SpecialtyRegistry;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/**
 * Every specialty form renders, and every record renders read-only with sample data.
 */
class SpecialtyFormsRenderTest extends TestCase
{
    public function test_every_form_and_record_view_renders(): void
    {
        view()->share('errors', new ViewErrorBag());
        $count = 0;
        foreach (SpecialtyRegistry::all() as $m) {
            foreach ($m->forms() as $form) {
                $html = view('livewire.tenant.specialty.partials.fields', ['fields' => $form['fields'], 'path' => 'data', 'values' => [], 'liveKeys' => []])->render();
                $this->assertStringContainsString('wire:model', $html, "{$m->key()}.{$form['key']} rendered no inputs");

                $data = [];
                foreach ($m->fields($form['key']) as $f) {
                    $data[$f['key']] = match ($f['type']) {
                        'number' => $f['min'] ?? 1,
                        'date' => '2026-01-01',
                        'time' => '10:00',
                        'select', 'radio' => array_key_first($f['options']),
                        'checks' => [array_key_first($f['options'])],
                        'repeater' => [array_map(fn ($s) => $s['type'] === 'number' ? ($s['min'] ?? 1) : (($s['options'] ?? null) ? array_key_first($s['options']) : 'x'), array_column($f['fields'], null, 'key'))],
                        default => 'text',
                    };
                }
                $clean = $m->sanitize($form['key'], $data);
                $record = new \App\Models\Tenant\SpecialtyRecord([
                    'module_key' => $m->key(), 'form_key' => $form['key'], 'data' => $clean,
                    'computed' => $m->compute($form['key'], $clean), 'status' => 'draft', 'recorded_at' => now(),
                    'attending_doctor_id' => 1, 'recorded_by' => 1,
                ]);
                $record->setRelation('attendingDoctor', null)->setRelation('recordedBy', null)->setRelation('signedBy', null);
                $html = view('livewire.tenant.specialty.partials.record-view', ['record' => $record, 'module' => $m])->render();
                $this->assertStringContainsString(e($form['title']), $html);
                $count++;
            }
        }
        $this->assertGreaterThan(150, $count);
    }
}
