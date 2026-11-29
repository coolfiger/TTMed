<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Plastic & Reconstructive Surgery. Wound assessment with measured area trend, burns assessment (%TBSA,
 * Parkland formula), flap / graft monitoring, Vancouver Scar Scale, operative note.
 */
class PlasticSurgery extends SpecialtyModule
{
    public function key(): string { return 'plastics'; }
    public function name(): string { return 'Plastic & Reconstructive Surgery'; }
    public function specialties(): array { return ['Plastic & Reconstructive Surgery']; }
    public function description(): string { return 'Wound measurement and healing trend, burns (%TBSA, Parkland), flap/graft monitoring, scar scoring and operative notes.'; }

    public static function woundFields(): array
    {
        return [
            F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
            F::text('site', 'Wound site', ['required' => true, 'cols' => 2]),
            F::select('aetiology', 'Aetiology', ['surgical' => 'Surgical', 'traumatic' => 'Traumatic', 'pressure' => 'Pressure injury', 'venous' => 'Venous ulcer', 'arterial' => 'Arterial ulcer', 'diabetic' => 'Diabetic foot ulcer', 'burn' => 'Burn', 'other' => 'Other']),
            F::select('pressure_stage', 'Pressure injury stage (NPIAP)', ['1' => 'Stage 1', '2' => 'Stage 2', '3' => 'Stage 3', '4' => 'Stage 4', 'unstageable' => 'Unstageable', 'dti' => 'Deep tissue injury'], ['show_if' => ['aetiology' => ['pressure']]]),
            F::number('length_cm', 'Length', 'cm', 0, 100), F::number('width_cm', 'Width', 'cm', 0, 100), F::number('depth_cm', 'Depth', 'cm', 0, 30),
            F::integer('granulation_pct', 'Granulation', '%', 0, 100), F::integer('slough_pct', 'Slough', '%', 0, 100), F::integer('necrotic_pct', 'Necrotic', '%', 0, 100),
            F::select('exudate', 'Exudate', ['none' => 'None', 'low' => 'Low', 'moderate' => 'Moderate', 'high' => 'High']),
            F::select('edges', 'Wound edges', ['advancing' => 'Advancing', 'rolled' => 'Rolled / epibole', 'undermined' => 'Undermined', 'macerated' => 'Macerated']),
            F::checks('infection', 'Signs of infection', ['erythema' => 'Spreading erythema', 'warmth' => 'Warmth', 'pus' => 'Purulence', 'odour' => 'Malodour', 'pain' => 'Increasing pain', 'fever' => 'Fever']),
            F::text('dressing', 'Dressing applied', ['cols' => 2]),
            F::text('photo_ref', 'Photo reference'),
            F::textarea('plan', 'Plan'),
        ];
    }

    public static function woundCompute(array $d): array
    {
        $out = [];
        if (($l = self::n($d, 'length_cm')) !== null && ($w = self::n($d, 'width_cm')) !== null) {
            $out[] = self::result('area', 'Wound area (L × W)', round($l * $w, 1), null, 'normal', 'cm²');
            if (($dp = self::n($d, 'depth_cm')) !== null) $out[] = self::result('volume', 'Wound volume', round($l * $w * $dp, 1), null, 'normal', 'cm³');
        }
        $inf = count($d['infection'] ?? []);
        if ($inf >= 2) $out[] = self::result('infection', 'Signs of infection', $inf, 'Consider swab / antibiotics', 'alert');
        if ((self::n($d, 'necrotic_pct') ?? 0) > 0) $out[] = self::result('necrosis', 'Necrotic tissue', (int) $d['necrotic_pct'] . '%', 'Consider debridement', 'warn');
        return $out;
    }

    public function forms(): array
    {
        $regions = ['head' => 'Head & neck (9%)', 'trunk_front' => 'Anterior trunk (18%)', 'trunk_back' => 'Posterior trunk (18%)', 'arm_r' => 'Right arm (9%)', 'arm_l' => 'Left arm (9%)', 'leg_r' => 'Right leg (18%)', 'leg_l' => 'Left leg (18%)', 'perineum' => 'Perineum (1%)'];
        $burn = [F::date('burn_date', 'Date of burn', ['required' => true, 'default' => 'today']),
            F::time('burn_time', 'Time of burn'),
            F::select('mechanism', 'Mechanism', ['flame' => 'Flame', 'scald' => 'Scald', 'contact' => 'Contact', 'chemical' => 'Chemical', 'electrical' => 'Electrical', 'radiation' => 'Radiation']),
            F::number('weight_kg', 'Weight', 'kg', 1, 300, ['required' => true]),
            F::radio('inhalation', 'Inhalation injury suspected', ['no' => 'No', 'yes' => 'Yes']),
            F::section('% TBSA (partial & full thickness only — exclude erythema)', 'Rule of nines (adult). Use Lund–Browder for children.')];
        foreach ($regions as $k => $n) $burn[] = F::number("tbsa_$k", $n, '%', 0, 18);
        $burn[] = F::checks('depth', 'Depth present', ['superficial_partial' => 'Superficial partial thickness', 'deep_partial' => 'Deep partial thickness', 'full' => 'Full thickness']);
        $burn[] = F::checks('special_areas', 'Special areas', ['face' => 'Face', 'hands' => 'Hands', 'feet' => 'Feet', 'genitalia' => 'Genitalia', 'joints' => 'Major joints', 'circumferential' => 'Circumferential']);
        $burn[] = F::textarea('management', 'Management / referral');

        return [
            ['key' => 'wound', 'title' => 'Wound assessment', 'date_field' => 'assess_date', 'fields' => self::woundFields()],
            ['key' => 'burns', 'title' => 'Burns assessment', 'date_field' => 'burn_date', 'fields' => $burn],
            ['key' => 'flap', 'title' => 'Flap / graft monitoring', 'date_field' => 'check_date', 'fields' => [
                F::date('check_date', 'Date', ['required' => true, 'default' => 'today']),
                F::time('check_time', 'Time'),
                F::select('type', 'Type', ['free_flap' => 'Free flap', 'pedicled' => 'Pedicled flap', 'local' => 'Local flap', 'stsg' => 'Split-thickness skin graft', 'ftsg' => 'Full-thickness skin graft']),
                F::text('site', 'Site'),
                F::select('colour', 'Colour', ['pink' => 'Pink (normal)', 'pale' => 'Pale', 'mottled' => 'Mottled', 'blue' => 'Blue / congested', 'black' => 'Black']),
                F::select('cap_refill', 'Capillary refill', ['normal' => '1–3 s', 'brisk' => '< 1 s (congested)', 'sluggish' => '> 3 s (arterial)', 'absent' => 'Absent']),
                F::select('temperature', 'Temperature', ['warm' => 'Warm', 'cool' => 'Cool']),
                F::select('turgor', 'Turgor', ['normal' => 'Normal', 'tense' => 'Tense / swollen', 'flaccid' => 'Flaccid']),
                F::select('doppler', 'Doppler signal', ['present' => 'Present', 'weak' => 'Weak', 'absent' => 'Absent', 'na' => 'N/A']),
                F::integer('graft_take_pct', 'Graft take', '%', 0, 100),
                F::textarea('action', 'Action'),
            ]],
            ['key' => 'scar', 'title' => 'Scar assessment (Vancouver)', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('site', 'Scar site', ['cols' => 2]),
                F::score('vascularity', 'Vascularity', [0 => 'Normal', 1 => 'Pink', 2 => 'Red', 3 => 'Purple']),
                F::score('pigmentation', 'Pigmentation', [0 => 'Normal', 1 => 'Hypopigmentation', 2 => 'Hyperpigmentation']),
                F::score('pliability', 'Pliability', [0 => 'Normal', 1 => 'Supple', 2 => 'Yielding', 3 => 'Firm', 4 => 'Banding', 5 => 'Contracture']),
                F::score('height', 'Height', [0 => 'Flat', 1 => '< 2 mm', 2 => '2–5 mm', 3 => '> 5 mm']),
                F::text('treatment', 'Treatment (silicone, pressure, steroid…)', ['cols' => 2]),
            ]],
            ['key' => 'op_note', 'title' => 'Operative note', 'date_field' => 'op_date', 'fields' => GeneralSurgery::opNoteFields()],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'wound_area', 'title' => 'Wound area', 'form' => 'wound', 'unit' => 'cm²', 'y_min' => 0, 'series' => [['computed' => 'area', 'label' => 'Area']]],
            ['key' => 'vss', 'title' => 'Vancouver Scar Scale', 'form' => 'scar', 'y_min' => 0, 'y_max' => 13, 'series' => [['computed' => 'vss', 'label' => 'VSS']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'wound') $out = self::woundCompute($d);
        if ($formKey === 'burns') {
            $tbsa = 0;
            foreach ($d as $k => $v) if (str_starts_with($k, 'tbsa_') && is_numeric($v)) $tbsa += (float) $v;
            $out[] = self::result('tbsa', 'Total TBSA', round($tbsa, 1), $tbsa >= 15 ? 'Major burn (adult ≥ 15%) — fluid resuscitation' : null, $tbsa >= 15 ? 'alert' : ($tbsa >= 3 ? 'warn' : 'normal'), '%');
            if (($w = self::n($d, 'weight_kg')) !== null && $tbsa > 0) {
                $total = 4 * $w * $tbsa; // Parkland: 4 mL × kg × %TBSA over 24 h, half in the first 8 h from time of burn
                $out[] = self::result('parkland', 'Parkland 24 h fluid', (int) round($total), 'Half (' . (int) round($total / 2) . ' mL) in first 8 h from burn; titrate to urine output', 'warn', 'mL');
            }
            if (($d['inhalation'] ?? null) === 'yes') $out[] = self::result('inhalation', 'Inhalation injury', 'Suspected', 'Early airway assessment', 'alert');
            if (!empty($d['special_areas']) || in_array('full', $d['depth'] ?? [], true)) $out[] = self::result('refer', 'Burns referral criteria met', 'Yes', 'Discuss with burns service', 'warn');
        }
        if ($formKey === 'flap') {
            $bad = in_array($d['colour'] ?? null, ['blue', 'black', 'pale', 'mottled'], true) || in_array($d['cap_refill'] ?? null, ['brisk', 'sluggish', 'absent'], true) || in_array($d['doppler'] ?? null, ['weak', 'absent'], true) || ($d['temperature'] ?? null) === 'cool';
            $out[] = $bad ? self::result('flap', 'Flap status', 'Compromise suspected', 'Inform surgeon immediately', 'alert') : self::result('flap', 'Flap status', 'Satisfactory');
        }
        if ($formKey === 'scar' && ($t = self::sum($d, ['vascularity', 'pigmentation', 'pliability', 'height'])) !== null) {
            $out[] = self::result('vss', 'Vancouver Scar Scale', (int) $t . '/13', null, $t >= 7 ? 'warn' : 'normal');
        }
        return $out;
    }
}
