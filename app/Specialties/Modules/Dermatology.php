<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Dermatology. Skin lesion record with ABCDE and dermoscopy, PASI (Fredriksson & Pettersson 1978),
 * EASI (Hanifin 2001; bands per Leshem 2015), acne IGA, dermatological procedures.
 */
class Dermatology extends SpecialtyModule
{
    public function key(): string { return 'dermatology'; }
    public function name(): string { return 'Dermatology'; }
    public function specialties(): array { return ['Dermatology']; }
    public function description(): string { return 'Skin lesion mapping with ABCDE / dermoscopy, PASI and EASI severity scoring, acne grading and procedures.'; }

    private const REGIONS = ['head' => 'Head & neck', 'ul' => 'Upper limbs', 'trunk' => 'Trunk', 'll' => 'Lower limbs'];
    private const AREA = [0 => '0%', 1 => '1–9%', 2 => '10–29%', 3 => '30–49%', 4 => '50–69%', 5 => '70–89%', 6 => '90–100%'];

    public function forms(): array
    {
        $pasi = [F::date('score_date', 'Date', ['required' => true, 'default' => 'today'])];
        foreach (self::REGIONS as $r => $n) {
            $sev = [0 => 'None', 1 => 'Slight', 2 => 'Moderate', 3 => 'Severe', 4 => 'Very severe'];
            $pasi[] = F::section($n);
            $pasi[] = F::score("{$r}_e", 'Erythema', $sev);
            $pasi[] = F::score("{$r}_i", 'Induration', $sev);
            $pasi[] = F::score("{$r}_s", 'Scaling', $sev);
            $pasi[] = F::score("{$r}_a", 'Area involved', self::AREA);
        }
        $pasi[] = F::integer('bsa', 'Body surface area affected', '%', 0, 100);
        $pasi[] = F::integer('dlqi', 'DLQI (if completed)', null, 0, 30);

        $easi = [F::date('score_date', 'Date', ['required' => true, 'default' => 'today']),
            F::radio('age_group', 'Age group', ['adult' => '8 years and older', 'child' => '0–7 years'], ['required' => true])];
        foreach (self::REGIONS as $r => $n) {
            $sev = [0 => 'None', 1 => 'Mild', 2 => 'Moderate', 3 => 'Severe'];
            $easi[] = F::section($n);
            $easi[] = F::score("{$r}_e", 'Erythema', $sev);
            $easi[] = F::score("{$r}_p", 'Oedema / papulation', $sev);
            $easi[] = F::score("{$r}_x", 'Excoriation', $sev);
            $easi[] = F::score("{$r}_l", 'Lichenification', $sev);
            $easi[] = F::score("{$r}_a", 'Area involved', self::AREA);
        }
        $easi[] = F::integer('itch_nrs', 'Peak itch (0–10)', null, 0, 10);

        return [
            ['key' => 'lesion', 'title' => 'Skin lesion record', 'date_field' => 'exam_date', 'fields' => [
                F::date('exam_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('site', 'Body site', ['scalp' => 'Scalp', 'face' => 'Face', 'ear' => 'Ear', 'neck' => 'Neck', 'chest' => 'Chest', 'abdomen' => 'Abdomen', 'back' => 'Back', 'arm' => 'Arm', 'hand' => 'Hand', 'leg' => 'Leg', 'foot' => 'Foot', 'genital' => 'Genital', 'nail' => 'Nail', 'mucosa' => 'Mucosa'], ['required' => true]),
                F::side('side'),
                F::text('site_detail', 'Precise location / map reference', ['cols' => 2]),
                F::select('morphology', 'Morphology', ['macule' => 'Macule', 'patch' => 'Patch', 'papule' => 'Papule', 'plaque' => 'Plaque', 'nodule' => 'Nodule', 'vesicle' => 'Vesicle', 'bulla' => 'Bulla', 'pustule' => 'Pustule', 'ulcer' => 'Ulcer', 'erosion' => 'Erosion', 'scar' => 'Scar']),
                F::number('size_mm', 'Size (largest)', 'mm', 0.5, 500),
                F::text('colour', 'Colour'),
                F::checks('abcde', 'ABCDE features', ['asymmetry' => 'Asymmetry', 'border' => 'Irregular border', 'colour' => 'Colour variegation', 'diameter' => 'Diameter > 6 mm', 'evolving' => 'Evolving / changing']),
                F::select('dermoscopy', 'Dermoscopy', ['benign_reticular' => 'Benign reticular / globular', 'atypical_network' => 'Atypical network', 'blue_white' => 'Blue-white veil', 'regression' => 'Regression structures', 'arborising' => 'Arborising vessels (BCC)', 'seb_k' => 'Seborrhoeic keratosis features', 'nd' => 'Not done']),
                F::text('photo_ref', 'Clinical photo reference'),
                F::select('impression', 'Clinical impression', ['benign_naevus' => 'Benign naevus', 'atypical_naevus' => 'Atypical naevus', 'melanoma' => 'Suspected melanoma', 'bcc' => 'Suspected BCC', 'scc' => 'Suspected SCC', 'ak' => 'Actinic keratosis', 'sk' => 'Seborrhoeic keratosis', 'inflammatory' => 'Inflammatory dermatosis', 'infection' => 'Infection', 'other' => 'Other']),
                F::select('action', 'Action', ['reassure' => 'Reassure', 'monitor' => 'Monitor / re-photograph', 'biopsy' => 'Biopsy', 'excision' => 'Excision', 'cryo' => 'Cryotherapy', 'topical' => 'Topical treatment', 'urgent_referral' => 'Urgent cancer referral']),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'pasi', 'title' => 'PASI (psoriasis)', 'date_field' => 'score_date', 'fields' => $pasi],
            ['key' => 'easi', 'title' => 'EASI (eczema)', 'date_field' => 'score_date', 'fields' => $easi],
            ['key' => 'acne', 'title' => 'Acne assessment', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::score('iga', 'Investigator Global Assessment', [0 => 'Clear', 1 => 'Almost clear', 2 => 'Mild', 3 => 'Moderate', 4 => 'Severe'], ['cols' => 2]),
                F::integer('inflammatory', 'Inflammatory lesion count', null, 0, 500),
                F::integer('comedones', 'Non-inflammatory (comedone) count', null, 0, 1000),
                F::radio('scarring', 'Scarring', ['yes' => 'Yes', 'no' => 'No']),
                F::text('treatment', 'Treatment', ['cols' => 2]),
                F::radio('isotretinoin', 'On isotretinoin', ['yes' => 'Yes', 'no' => 'No']),
                F::radio('pregnancy_prevention', 'Pregnancy prevention programme in place', ['yes' => 'Yes', 'no' => 'No', 'na' => 'N/A'], ['show_if' => ['isotretinoin' => ['yes']]]),
            ]],
            ['key' => 'derm_procedure', 'title' => 'Dermatological procedure', 'date_field' => 'procedure_date', 'fields' => [
                F::date('procedure_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('procedure', 'Procedure', ['punch' => 'Punch biopsy', 'shave' => 'Shave biopsy', 'incisional' => 'Incisional biopsy', 'excision' => 'Excision', 'curettage' => 'Curettage & cautery', 'cryo' => 'Cryotherapy', 'iil' => 'Intralesional injection', 'pdt' => 'Photodynamic therapy'], ['required' => true]),
                F::text('site', 'Site', ['required' => true]),
                F::number('margin_mm', 'Clinical margin', 'mm', 0, 50),
                F::text('closure', 'Closure'),
                F::radio('histology', 'Sent for histology', ['yes' => 'Yes', 'no' => 'No']),
                F::text('histology_result', 'Histology result', ['cols' => 2]),
                F::textarea('notes', 'Notes / complications'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'pasi', 'title' => 'PASI', 'form' => 'pasi', 'y_min' => 0, 'series' => [['computed' => 'pasi', 'label' => 'PASI']], 'bands' => [['from' => 10, 'to' => 72, 'label' => 'Moderate–severe (> 10)', 'color' => 'rgba(220,38,38,0.06)']]],
            ['key' => 'easi', 'title' => 'EASI', 'form' => 'easi', 'y_min' => 0, 'series' => [['computed' => 'easi', 'label' => 'EASI']]],
            ['key' => 'acne', 'title' => 'Acne lesion counts', 'form' => 'acne', 'series' => [['field' => 'inflammatory', 'label' => 'Inflammatory'], ['field' => 'comedones', 'label' => 'Comedones']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'pasi') {
            $w = ['head' => 0.1, 'ul' => 0.2, 'trunk' => 0.3, 'll' => 0.4];
            $total = 0; $complete = true;
            foreach ($w as $r => $wt) {
                $s = self::sum($d, ["{$r}_e", "{$r}_i", "{$r}_s"]); $a = self::n($d, "{$r}_a");
                if ($s === null || $a === null) { $complete = false; continue; }
                $total += $wt * $s * $a;
            }
            if ($complete) {
                [$i, $l] = self::band($total, [[10.01, 'Mild (≤ 10)', 'normal'], [null, 'Moderate–severe (> 10, rule of tens)', 'alert']]);
                $out[] = self::result('pasi', 'PASI', round($total, 1), $i, $l);
            }
            if (($dl = self::n($d, 'dlqi')) !== null && $dl > 10) $out[] = self::result('dlqi', 'DLQI', (int) $dl, 'Very large effect on quality of life', 'warn');
        }
        if ($formKey === 'easi') {
            $child = ($d['age_group'] ?? 'adult') === 'child';
            $w = $child ? ['head' => 0.2, 'ul' => 0.2, 'trunk' => 0.3, 'll' => 0.3] : ['head' => 0.1, 'ul' => 0.2, 'trunk' => 0.3, 'll' => 0.4];
            $total = 0; $complete = true;
            foreach ($w as $r => $wt) {
                $s = self::sum($d, ["{$r}_e", "{$r}_p", "{$r}_x", "{$r}_l"]); $a = self::n($d, "{$r}_a");
                if ($s === null || $a === null) { $complete = false; continue; }
                $total += $wt * $s * $a;
            }
            if ($complete) {
                [$i, $l] = self::band($total, [[0.01, 'Clear', 'normal'], [1.01, 'Almost clear', 'normal'], [7.01, 'Mild', 'normal'], [21.01, 'Moderate', 'warn'], [50.01, 'Severe', 'alert'], [null, 'Very severe', 'alert']]);
                $out[] = self::result('easi', 'EASI', round($total, 1), $i, $l);
            }
        }
        if ($formKey === 'lesion') {
            $abcde = count($d['abcde'] ?? []);
            if ($abcde) $out[] = self::result('abcde', 'ABCDE features', $abcde . '/5', $abcde >= 2 ? 'Suspicious — consider dermoscopy / excision' : null, $abcde >= 2 ? 'warn' : 'normal');
            if (in_array($d['impression'] ?? null, ['melanoma', 'scc'], true) || ($d['action'] ?? null) === 'urgent_referral' || in_array($d['dermoscopy'] ?? null, ['blue_white', 'atypical_network'], true)) {
                $out[] = self::result('suspicious', 'Suspicious lesion', 'Yes', 'Urgent pathway / histology', 'alert');
            }
        }
        if ($formKey === 'acne') {
            if (($d['isotretinoin'] ?? null) === 'yes' && ($d['pregnancy_prevention'] ?? null) === 'no') $out[] = self::result('ppp', 'Isotretinoin without pregnancy prevention', 'Yes', 'Teratogen — address before prescribing', 'alert');
        }
        return $out;
    }
}
