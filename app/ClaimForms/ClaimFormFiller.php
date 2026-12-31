<?php

namespace App\ClaimForms;

use App\Models\Platform\ClaimFormRevision;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;

/**
 * Writes values onto an insurer's blank claim form. The form itself is untouched: each page is
 * copied as-is and the text is printed on top, where the layout says.
 */
class ClaimFormFiller
{
    /**
     * The value each box will print, from the visit's data: text for text/manual/static boxes,
     * a list of rows for list boxes, true/false for tick boxes.
     */
    public static function prepare(array $fields, array $data): array
    {
        $out = [];
        foreach ($fields as $f) {
            $out[$f['id']] = match ($f['type']) {
                'text' => ClaimFields::format($data[$f['key']] ?? null, $f),
                'list' => array_slice(array_map(fn ($v) => ClaimFields::format($v, $f), array_values((array) ($data[$f['key']] ?? []))), 0, $f['rows'] ?? 5),
                'check' => isset($f['key'], $f['equals']) && $f['equals'] !== ''
                    && mb_strtolower(trim((string) ($data[$f['key']] ?? ''))) === mb_strtolower(trim($f['equals'])),
                'static' => (string) ($f['text'] ?? ''),
                default => '',
            };
        }
        return $out;
    }

    /** Staff's edits, cleaned to what each box can hold. */
    public static function clean(array $fields, array $values): array
    {
        $out = [];
        foreach ($fields as $f) {
            $v = $values[$f['id']] ?? null;
            $out[$f['id']] = match ($f['type']) {
                'check' => (bool) $v,
                'list' => array_slice(array_map(fn ($r) => mb_substr(trim((string) $r), 0, 300), is_array($v) ? array_values($v) : preg_split('/\r?\n/', (string) $v)), 0, $f['rows'] ?? 5),
                default => mb_substr((string) $v, 0, 1000),
            };
        }
        return $out;
    }

    /** The filled form as PDF bytes. */
    public function render(ClaimFormRevision $rev, array $values): string
    {
        $pdf = new Fpdi('P', 'pt');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetTitle($rev->form?->title ?? 'Claim form');
        $pdf->SetCreator('TTMed');
        $pages = $pdf->setSourceFile(Storage::disk('local')->path($rev->fill_path));
        $byPage = collect($rev->fields ?? [])->groupBy('page');
        for ($n = 1; $n <= $pages; $n++) {
            $tpl = $pdf->importPage($n);
            $size = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($tpl, 0, 0, $size['width'], $size['height']);
            $pdf->SetTextColor(10, 20, 80);
            foreach ($byPage->get($n - 1, []) as $f) {
                $this->draw($pdf, $f, $values[$f['id']] ?? null, $size['width'], $size['height']);
            }
        }
        return $pdf->Output('S');
    }

    private function draw(Fpdi $pdf, array $f, mixed $value, float $W, float $H): void
    {
        $x = $f['x'] * $W;
        $y = $f['y'] * $H;
        $w = $f['w'] * $W;
        $h = $f['h'] * $H;
        if ($f['type'] === 'check') {
            if (!$value) return;
            $pdf->SetFont('Helvetica', 'B', max(6, min(14, $h * 0.95)));
            $pdf->SetXY($x, $y);
            $pdf->Cell($w, $h, 'X', 0, 0, 'C');
            return;
        }
        if ($f['type'] === 'list') {
            $gap = ($f['gap'] ?? 0.02) * $H;
            foreach (array_values((array) $value) as $i => $row) {
                $this->text($pdf, (string) $row, $f, $x, $y + $i * $gap, $w, $h, false);
            }
            return;
        }
        $this->text($pdf, (string) $value, $f, $x, $y, $w, $h, !empty($f['multiline']));
    }

    private function text(Fpdi $pdf, string $text, array $f, float $x, float $y, float $w, float $h, bool $multi): void
    {
        $text = trim($text);
        if ($text === '') return;
        $text = (string) iconv('UTF-8', 'windows-1252//TRANSLIT', $text);
        $size = (float) ($f['size'] ?? 9);
        $pdf->SetFont('Helvetica', '', $size);
        if ($multi) {
            $pdf->SetXY($x, $y);
            $pdf->MultiCell($w, $size * 1.15, $text, 0, $f['align'] ?? 'L');
            return;
        }
        while ($size > 5 && $pdf->GetStringWidth($text) > $w - 2) {
            $size -= 0.5;
            $pdf->SetFontSize($size);
        }
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, $h, $text, 0, 0, $f['align'] ?? 'L');
    }
}
