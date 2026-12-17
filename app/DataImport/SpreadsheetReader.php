<?php

namespace App\DataImport;

use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Reads the first sheet of an .xlsx file, or a .csv / .txt file (comma, semicolon or tab
 * separated, UTF-8 or Windows-1252). The first non-empty row is the header.
 *
 * @return array{headers: string[], rows: array<int, array<string, string>>}  rows keyed by sheet line number
 */
class SpreadsheetReader
{
    public const MAX_ROWS = 10000;

    public function read(string $path, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $lines = match ($ext) {
            'xlsx' => $this->xlsx($path),
            'csv', 'txt' => $this->csv($path),
            'xls' => throw new ImportException('Old .xls files are not supported. Open it in Excel and save as .xlsx or CSV.'),
            default => throw new ImportException('Upload a .csv or .xlsx file.'),
        };

        $headers = null;
        $rows = [];
        foreach ($lines as $n => $cells) {
            $cells = array_map(fn ($c) => $this->cell($c), $cells);
            if (!array_filter($cells, fn ($c) => $c !== '')) continue;
            if ($headers === null) {
                $headers = $this->headers($cells);
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) throw new ImportException('The file has more than ' . number_format(self::MAX_ROWS) . ' rows. Split it into smaller files.');
            $cells = array_pad(array_slice($cells, 0, count($headers)), count($headers), '');
            $rows[$n] = array_combine($headers, $cells);
        }
        if ($headers === null) throw new ImportException('The file is empty.');
        if (!$rows) throw new ImportException('The file has a header row but no data rows.');
        return ['headers' => $headers, 'rows' => $rows];
    }

    /** Header labels, made unique ("Phone", "Phone (2)") and never blank. */
    private function headers(array $cells): array
    {
        $out = [];
        foreach ($cells as $i => $h) {
            $h = trim(preg_replace('/\s+/u', ' ', $h));
            if ($h === '') $h = 'Column ' . ($i + 1);
            $base = $h;
            $k = 2;
            while (in_array($h, $out, true)) {
                $h = "{$base} ({$k})";
                $k++;
            }
            $out[] = $h;
        }
        return $out;
    }

    private function cell(mixed $c): string
    {
        if ($c instanceof \DateTimeInterface) {
            return $c->format('H:i:s') === '00:00:00' ? $c->format('Y-m-d') : $c->format('Y-m-d H:i');
        }
        if ($c instanceof \DateInterval) return $c->format('%H:%I');
        if (is_bool($c)) return $c ? 'yes' : 'no';
        if (is_float($c)) {
            // Excel stores ID numbers and phone numbers as floats: 19850101001.0 → "19850101001".
            return floor($c) == $c && abs($c) < 1e15 ? sprintf('%.0f', $c) : rtrim(rtrim(sprintf('%.6F', $c), '0'), '.');
        }
        return trim((string) $c);
    }

    /** @return \Generator<int, array> */
    private function xlsx(string $path): \Generator
    {
        $opts = new XlsxOptions();
        $opts->SHOULD_FORMAT_DATES = false;
        $opts->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new XlsxReader($opts);
        try {
            $reader->open($path);
        } catch (\Throwable) {
            throw new ImportException('That file could not be opened as an Excel workbook. Save it again as .xlsx or CSV.');
        }
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $n = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    $n++;
                    yield $n => $row->toArray();
                }
                break; // first sheet only
            }
        } finally {
            $reader->close();
        }
    }

    /** @return \Generator<int, array> */
    private function csv(string $path): \Generator
    {
        $content = file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', (string) $content);
        if (!mb_check_encoding($content, 'UTF-8')) $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        $firstLine = strtok($content, "\r\n") ?: '';
        $delim = collect([',', ';', "\t"])->sortByDesc(fn ($d) => substr_count($firstLine, $d))->first();

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $content);
        rewind($fh);
        $n = 0;
        while (($cells = fgetcsv($fh, null, $delim, '"', '')) !== false) {
            $n++;
            if ($cells === [null]) continue;
            yield $n => $cells;
        }
        fclose($fh);
    }
}
