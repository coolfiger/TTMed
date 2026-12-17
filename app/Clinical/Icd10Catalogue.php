<?php

namespace App\Clinical;

use Illuminate\Support\Facades\DB;

/**
 * The ICD-10 code list each centre searches when recording conditions and diagnoses.
 *
 * Data: ICD-10-CM FY2026 billable codes from CMS (public domain), shipped in
 * database/data/icd10cm_2026.tsv.gz, loaded into the centre's own icd10_codes table.
 *
 * Search ranks: exact code, then codes starting with what was typed (dot optional,
 * "e119" finds E11.9), common primary-care codes first, then descriptions whose words start with every word typed,
 * with common abbreviations (HTN, DM, UTI...) expanded.
 */
class Icd10Catalogue
{
    public const DATA_FILE = 'database/data/icd10cm_2026.tsv.gz';
    public const LIMIT = 15;

    /** Abbreviations doctors type, expanded to the words used in ICD-10 descriptions. */
    public const SYNONYMS = [
        'htn' => 'hypertension', 'bp' => 'hypertension', 'dm' => 'diabetes mellitus', 't2dm' => 'type 2 diabetes mellitus',
        't1dm' => 'type 1 diabetes mellitus', 'uti' => 'urinary tract infection', 'urti' => 'upper respiratory infection',
        'uri' => 'upper respiratory infection', 'copd' => 'chronic obstructive pulmonary', 'gerd' => 'gastro-esophageal reflux',
        'gord' => 'gastro-esophageal reflux', 'mi' => 'myocardial infarction', 'cva' => 'cerebral infarction',
        'stroke' => 'cerebral infarction', 'chf' => 'heart failure', 'ckd' => 'chronic kidney disease', 'afib' => 'atrial fibrillation',
        'af' => 'atrial fibrillation', 'dvt' => 'deep vein thrombosis', 'pe' => 'pulmonary embolism', 'flu' => 'influenza',
        'uncomplicated' => 'uncomplicated', 'cad' => 'atherosclerotic heart disease', 'ihd' => 'ischemic heart disease',
        'tb' => 'tuberculosis', 'hiv' => 'human immunodeficiency virus', 'ra' => 'rheumatoid arthritis', 'oa' => 'osteoarthritis',
        'sob' => 'shortness of breath', 'lbp' => 'low back pain', 'ibs' => 'irritable bowel', 'pud' => 'peptic ulcer',
        'bph' => 'benign prostatic hyperplasia', 'pcos' => 'polycystic ovarian', 'adhd' => 'attention-deficit hyperactivity',
        'sickle' => 'sickle-cell', 'high' => 'high', 'cholesterol' => 'hypercholesterolemia', 'gastro' => 'gastroenteritis',
    ];

    /** Load (or refresh) the full list into this centre's table. Safe to run again. */
    public static function import(?string $path = null): int
    {
        $path ??= base_path(self::DATA_FILE);
        $fh = gzopen($path, 'r');
        if (!$fh) throw new \RuntimeException("Cannot open ICD-10 data file $path");
        $db = DB::connection('tenant');
        $now = now();
        $batch = [];
        $count = 0;
        $flush = function () use (&$batch, $db) {
            if (!$batch) return;
            $db->table('icd10_codes')->upsert($batch, ['code'], ['description', 'code_compact', 'category_code', 'category_description', 'is_active', 'updated_at']);
            $batch = [];
        };
        while (($line = gzgets($fh)) !== false) {
            if ($line === '' || $line[0] === '#') continue;
            [$code, $desc, $cat] = array_pad(explode("\t", rtrim($line, "\r\n")), 3, '');
            if ($code === '' || $desc === '') continue;
            $batch[] = [
                'code' => $code, 'code_compact' => str_replace('.', '', $code), 'description' => mb_substr($desc, 0, 500),
                'category_code' => substr($code, 0, 3), 'category_description' => $cat !== '' ? mb_substr($cat, 0, 300) : null,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ];
            $count++;
            if (count($batch) >= 500) $flush();
        }
        $flush();
        gzclose($fh);
        $common = array_column(\Database\Seeders\Tenant\Icd10CodeSeeder::codes(), 'code');
        foreach (array_chunk($common, 200) as $chunk) {
            $db->table('icd10_codes')->whereIn('code', $chunk)->update(['is_common' => true]);
        }
        // Codes added by hand earlier (or from older lists) get their compact form too.
        $db->table('icd10_codes')->whereNull('code_compact')->orderBy('id')->each(function ($r) use ($db) {
            $db->table('icd10_codes')->where('id', $r->id)->update(['code_compact' => str_replace('.', '', strtoupper($r->code))]);
        });
        return $count;
    }

    public static function compact(string $s): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper($s));
    }

    /** Does this look like the start of a code (a letter then digits), e.g. "E", "E11", "e11.9"? */
    public static function looksLikeCode(string $q): bool
    {
        return (bool) preg_match('/^[A-Za-z]\d[0-9A-Za-z.]*$/', trim($q)) || (bool) preg_match('/^[A-Za-z]$/', trim($q));
    }

    /**
     * @return array<int, array{id:int, code:string, description:string, category:?string}>
     */
    public static function search(string $q, int $limit = self::LIMIT): array
    {
        $q = trim(preg_replace('/\s+/', ' ', $q));
        if ($q === '') return [];
        $base = fn () => DB::connection('tenant')->table('icd10_codes')->where('is_active', true)
            ->select('id', 'code', 'description', 'category_description');
        $hits = collect();

        $c = self::compact($q);
        if ($c !== '' && self::looksLikeCode($q)) {
            $hits = $hits->merge($base()->where('code_compact', $c)->get());
            $hits = $hits->merge($base()->where('code_compact', 'like', $c . '%')
                ->orderByDesc('is_common')->orderByRaw('LENGTH(code_compact)')->orderBy('code_compact')->limit($limit)->get());
        }

        if (mb_strlen($q) >= 2 && $hits->count() < $limit) {
            $words = [];
            foreach (explode(' ', mb_strtolower($q)) as $w) {
                $w = trim($w, ",.;:()");
                if ($w === '') continue;
                foreach (explode(' ', self::SYNONYMS[$w] ?? $w) as $part) $words[] = $part;
            }
            $words = array_values(array_unique($words));
            if ($words) {
                $byText = $base();
                foreach ($words as $w) {
                    $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $w);
                    // Word starts with what was typed: at the start, or after a space, bracket or hyphen.
                    $byText->where(fn ($x) => $x->whereRaw('LOWER(description) LIKE ?', [$like . '%'])
                        ->orWhereRaw('LOWER(description) LIKE ?', ['% ' . $like . '%'])
                        ->orWhereRaw('LOWER(description) LIKE ?', ['%(' . $like . '%'])
                        ->orWhereRaw('LOWER(description) LIKE ?', ['%-' . $like . '%']));
                }
                $first = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $words[0]);
                $hits = $hits->merge($byText
                    ->orderByDesc('is_common')
                    ->orderByRaw('CASE WHEN LOWER(description) LIKE ? THEN 0 ELSE 1 END', [$first . '%'])
                    ->orderByRaw('LENGTH(description)')->orderBy('code')
                    ->limit($limit * 2)->get());
            }
        }

        return $hits->unique('id')->take($limit)->map(fn ($r) => [
            'id' => (int) $r->id, 'code' => $r->code, 'description' => $r->description,
            'category' => $r->category_description && $r->category_description !== $r->description ? $r->category_description : null,
        ])->values()->all();
    }

    /** The catalogue entry for a code typed by hand ("e119" or "E11.9"), or null when it is not a real code. */
    public static function find(?string $code): ?object
    {
        $c = self::compact((string) $code);
        if ($c === '') return null;
        return DB::connection('tenant')->table('icd10_codes')->where('code_compact', $c)->first(['id', 'code', 'description']);
    }
}
