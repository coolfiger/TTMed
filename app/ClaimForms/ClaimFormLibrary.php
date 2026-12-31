<?php

namespace App\ClaimForms;

use App\Models\Platform\ClaimForm;
use App\Models\Platform\ClaimFormRevision;
use App\Services\AuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;

/**
 * TTMed's claim form library: insurers' blank forms, each with a history of revisions.
 *
 * Uploading a new version never touches the live one. It goes in as a draft (optionally with the
 * previous layout copied over, since most revisions move a few boxes at most), is checked with a
 * test print, then published, which retires the old one. Published and replaced revisions are
 * kept for good, because every printed claim records which revision it used.
 */
class ClaimFormLibrary
{
    public const MAX_BYTES = 15 * 1024 * 1024;

    public function __construct(private AuditService $audit) {}

    public function createForm(array $data, ?int $userId): ClaimForm
    {
        $form = ClaimForm::create($this->formData($data) + ['created_by' => $userId, 'is_active' => true]);
        $this->audit->logPlatform('claim_form.created', 'ClaimForm', $form->id, null, null, $form->only('insurer', 'title', 'kind'), 'Claim form added: ' . $form->name());
        return $form;
    }

    public function updateForm(ClaimForm $form, array $data): ClaimForm
    {
        $old = $form->only('insurer', 'title', 'kind', 'source_url', 'notes');
        $form->update($this->formData($data));
        $this->audit->logPlatform('claim_form.updated', 'ClaimForm', $form->id, null, $old, $form->only('insurer', 'title', 'kind', 'source_url', 'notes'));
        return $form;
    }

    private function formData(array $d): array
    {
        $insurer = trim((string) ($d['insurer'] ?? ''));
        $title = trim((string) ($d['title'] ?? ''));
        if (mb_strlen($insurer) < 2 || mb_strlen($title) < 2) throw new ClaimFormException('Enter the insurer and the form name.');
        $url = trim((string) ($d['source_url'] ?? ''));
        if ($url !== '' && !preg_match('#^https?://#i', $url)) throw new ClaimFormException('The web address should start with https://');
        return ['insurer' => mb_substr($insurer, 0, 150), 'title' => mb_substr($title, 0, 150),
            'kind' => array_key_exists($d['kind'] ?? '', ClaimForm::KINDS) ? $d['kind'] : 'health',
            'source_url' => $url !== '' ? mb_substr($url, 0, 500) : null, 'notes' => trim((string) ($d['notes'] ?? '')) ?: null];
    }

    /**
     * Add a new version of a form, as a draft.
     *
     * $readable is the same file re-saved by the browser in a simpler PDF layout, which the filler
     * can read when the insurer's own file uses compression it can't. The original is kept as is.
     *
     * @return array{revision: ClaimFormRevision, warning: ?string}
     */
    public function addRevision(ClaimForm $form, UploadedFile $original, ?UploadedFile $readable, string $label, ?string $revisionDate,
                                ?string $note, bool $copyLayout, ?int $userId): array
    {
        $label = trim($label);
        if (mb_strlen($label) < 1) throw new ClaimFormException('Give this version a name, such as the revision printed on the form ("Rev. 03/2024").');
        foreach (array_filter([$original, $readable]) as $f) {
            if (!$f->isValid() || $f->getSize() > self::MAX_BYTES) throw new ClaimFormException('The file must be a PDF of 15 MB or less.');
            if (!str_starts_with((string) file_get_contents($f->getRealPath(), false, null, 0, 5), '%PDF')) throw new ClaimFormException('That file is not a PDF.');
        }
        $date = null;
        if ($revisionDate) {
            try {
                $date = \Illuminate\Support\Carbon::parse($revisionDate);
            } catch (\Throwable) {
                throw new ClaimFormException("The revision date isn't a date.");
            }
            if ($date->isFuture()) throw new ClaimFormException("The revision date can't be in the future.");
        }

        // Which file can the filler read?
        $pages = $this->pages($readable?->getRealPath()) ?? null;
        $fillSource = $readable;
        if ($pages === null) {
            $pages = $this->pages($original->getRealPath());
            $fillSource = $original;
        }
        if ($pages === null) {
            throw new ClaimFormException("This PDF can't be read for filling. Upload it from the form library page in Chrome, Edge or Firefox (it re-saves the file automatically), or print it to PDF and upload that.");
        }

        $hash = hash_file('sha256', $original->getRealPath());
        $same = $form->revisions()->where('file_hash', $hash)->first();
        $previous = $form->current ?? $form->revisions()->first();

        $rev = DB::connection('platform')->transaction(function () use ($form, $original, $fillSource, $label, $date, $note, $userId, $hash, $pages, $copyLayout, $previous) {
            $rev = ClaimFormRevision::create([
                'claim_form_id' => $form->id, 'revision_label' => mb_substr($label, 0, 60), 'revision_date' => $date?->toDateString(),
                'status' => ClaimFormRevision::DRAFT, 'original_path' => 'pending', 'fill_path' => 'pending',
                'original_name' => mb_substr($original->getClientOriginalName(), 0, 200), 'file_hash' => $hash, 'file_size' => $original->getSize(),
                'pages' => $pages, 'fields' => $copyLayout && $previous ? $this->fit($previous->fields ?? [], count($pages)) : [],
                'change_note' => $note ? mb_substr(trim($note), 0, 2000) : null, 'uploaded_by' => $userId,
            ]);
            $dir = "platform/claim-forms/{$form->id}/{$rev->id}";
            $disk = Storage::disk('local');
            $disk->putFileAs($dir, $original, 'original.pdf');
            $disk->putFileAs($dir, $fillSource, 'fill.pdf');
            $rev->update(['original_path' => "{$dir}/original.pdf", 'fill_path' => "{$dir}/fill.pdf"]);
            return $rev;
        });
        $this->audit->logPlatform('claim_form.revision_uploaded', 'ClaimForm', $form->id, null, null,
            ['revision' => $rev->id, 'label' => $rev->revision_label, 'revision_date' => $rev->revision_date?->toDateString(), 'pages' => count($pages)],
            "New version of {$form->name()} uploaded: {$rev->revision_label}");

        $warning = $same ? "This file is identical to version \"{$same->revision_label}\" uploaded " . $same->created_at->format('j M Y') . '. Check you have the newest form.' : null;
        if (!$warning && $copyLayout && $previous && count($previous->pages ?? []) !== count($pages)) {
            $warning = 'The new file has ' . count($pages) . ' pages and the previous one had ' . count($previous->pages ?? []) . '. Check every box is still in the right place.';
        }
        return ['revision' => $rev, 'warning' => $warning];
    }

    /** Page sizes in points, or null if the filler can't read the file. */
    public function pages(?string $path): ?array
    {
        if (!$path || !is_file($path)) return null;
        try {
            $pdf = new Fpdi('P', 'pt');
            $n = $pdf->setSourceFile($path);
            $out = [];
            for ($i = 1; $i <= $n; $i++) {
                $s = $pdf->getTemplateSize($pdf->importPage($i));
                $out[] = ['w' => round($s['width'], 2), 'h' => round($s['height'], 2)];
            }
            return $n > 0 ? $out : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function fit(array $fields, int $pageCount): array
    {
        return array_values(array_filter($fields, fn ($f) => ($f['page'] ?? 0) < $pageCount));
    }

    public function saveLayout(ClaimFormRevision $rev, array $fields): ClaimFormRevision
    {
        if (!$rev->isDraft()) throw new ClaimFormException('A live or replaced version can\'t be changed. Make a copy as a new draft.');
        $rev->update(['fields' => ClaimFields::sanitise($fields, count($rev->pages ?? []))]);
        return $rev;
    }

    public function updateDetails(ClaimFormRevision $rev, string $label, ?string $revisionDate, ?string $note): void
    {
        $label = trim($label);
        if ($label === '') throw new ClaimFormException('Give this version a name.');
        $date = $revisionDate ? \Illuminate\Support\Carbon::parse($revisionDate) : null;
        if ($date?->isFuture()) throw new ClaimFormException("The revision date can't be in the future.");
        $old = ['label' => $rev->revision_label, 'revision_date' => $rev->revision_date?->toDateString(), 'note' => $rev->change_note];
        $rev->update(['revision_label' => mb_substr($label, 0, 60), 'revision_date' => $date?->toDateString(), 'change_note' => $note ? mb_substr(trim($note), 0, 2000) : null]);
        $this->audit->logPlatform('claim_form.revision_details', 'ClaimForm', $rev->claim_form_id, null, $old,
            ['label' => $rev->revision_label, 'revision_date' => $rev->revision_date?->toDateString(), 'note' => $rev->change_note]);
    }

    /** Make this version the one centres print. The version it replaces is kept. */
    public function publish(ClaimFormRevision $rev, ?int $userId): void
    {
        if ($rev->status === ClaimFormRevision::PUBLISHED) return;
        if (empty($rev->fields)) throw new ClaimFormException('Place at least one box on the form before making it live.');
        DB::connection('platform')->transaction(function () use ($rev, $userId) {
            ClaimFormRevision::where('claim_form_id', $rev->claim_form_id)->where('status', ClaimFormRevision::PUBLISHED)->where('id', '!=', $rev->id)
                ->update(['status' => ClaimFormRevision::SUPERSEDED, 'superseded_at' => now()]);
            $rev->update(['status' => ClaimFormRevision::PUBLISHED, 'published_at' => now(), 'published_by' => $userId, 'superseded_at' => null]);
        });
        $this->audit->logPlatform('claim_form.published', 'ClaimForm', $rev->claim_form_id, null, null, ['revision' => $rev->id, 'label' => $rev->revision_label],
            "{$rev->form->name()}: version {$rev->revision_label} is now live");
    }

    /** Take the live version away without a replacement (for example the insurer stopped using it). */
    public function withdraw(ClaimFormRevision $rev): void
    {
        if ($rev->status !== ClaimFormRevision::PUBLISHED) throw new ClaimFormException('Only the live version can be withdrawn.');
        $rev->update(['status' => ClaimFormRevision::WITHDRAWN, 'superseded_at' => now()]);
        $this->audit->logPlatform('claim_form.withdrawn', 'ClaimForm', $rev->claim_form_id, null, null, ['revision' => $rev->id], "{$rev->form->name()}: version {$rev->revision_label} withdrawn");
    }

    /** A new draft with the same file and layout, to fix a layout or start from an older version. */
    public function copyAsDraft(ClaimFormRevision $rev, ?int $userId): ClaimFormRevision
    {
        $copy = DB::connection('platform')->transaction(function () use ($rev, $userId) {
            $copy = $rev->replicate(['status', 'published_at', 'published_by', 'superseded_at']);
            $copy->fill(['status' => ClaimFormRevision::DRAFT, 'uploaded_by' => $userId, 'change_note' => 'Copy of ' . $rev->revision_label,
                'original_path' => 'pending', 'fill_path' => 'pending'])->save();
            $disk = Storage::disk('local');
            $dir = "platform/claim-forms/{$rev->claim_form_id}/{$copy->id}";
            $disk->copy($rev->original_path, "{$dir}/original.pdf");
            $disk->copy($rev->fill_path, "{$dir}/fill.pdf");
            $copy->update(['original_path' => "{$dir}/original.pdf", 'fill_path' => "{$dir}/fill.pdf"]);
            return $copy;
        });
        $this->audit->logPlatform('claim_form.revision_copied', 'ClaimForm', $rev->claim_form_id, null, null, ['from' => $rev->id, 'to' => $copy->id]);
        return $copy;
    }

    public function deleteDraft(ClaimFormRevision $rev): void
    {
        if (!$rev->isDraft()) throw new ClaimFormException('Only drafts can be deleted. Live and replaced versions are kept because printed claims refer to them.');
        Storage::disk('local')->deleteDirectory(dirname($rev->original_path));
        $this->audit->logPlatform('claim_form.draft_deleted', 'ClaimForm', $rev->claim_form_id, null, ['revision' => $rev->id, 'label' => $rev->revision_label]);
        $rev->delete();
    }

    public function markChecked(ClaimForm $form, ?int $userId): void
    {
        $form->update(['last_checked_at' => now(), 'last_checked_by' => $userId]);
        $this->audit->logPlatform('claim_form.checked', 'ClaimForm', $form->id, null, null, null, "Checked {$form->name()} for a newer version: none");
    }

    /** A test print with made-up values, to check every box lines up. */
    public function testPrint(ClaimFormRevision $rev): string
    {
        $values = ClaimFormFiller::prepare($rev->fields ?? [], ClaimFields::sample());
        foreach ($rev->fields ?? [] as $f) {
            if ($f['type'] === 'manual') $values[$f['id']] = $f['label'] ?: 'Sample';
            if ($f['type'] === 'check') $values[$f['id']] = true;
        }
        return app(ClaimFormFiller::class)->render($rev, $values);
    }
}
