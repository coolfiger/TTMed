<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Oral & Maxillofacial Surgery. Oral & TMJ examination (Angle occlusion, inter-incisal opening), dental charting
 * by FDI notation, oral mucosal lesion record (red flag: non-healing > 3 weeks), maxillofacial trauma (Le Fort,
 * mandible sites), extraction / procedure record.
 */
class OralMaxillofacial extends SpecialtyModule
{
    public function key(): string { return 'oral_maxillofacial'; }
    public function name(): string { return 'Oral & Maxillofacial Surgery'; }
    public function specialties(): array { return ['Oral & Maxillofacial Surgery']; }
    public function description(): string { return 'Oral and TMJ examination, FDI dental charting, oral lesions, maxillofacial trauma and extraction/procedure records.'; }

    public static function fdiTeeth(): array
    {
        $t = [];
        foreach ([1, 2, 3, 4] as $q) foreach (range(1, 8) as $n) $t[(string) ($q * 10 + $n)] = (string) ($q * 10 + $n);
        foreach ([5, 6, 7, 8] as $q) foreach (range(1, 5) as $n) $t[(string) ($q * 10 + $n)] = ($q * 10 + $n) . ' (primary)';
        return $t;
    }

    public function forms(): array
    {
        return [
            ['key' => 'oral_exam', 'title' => 'Oral & TMJ examination', 'date_field' => 'exam_date', 'fields' => array_merge([
                F::date('exam_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('complaint', 'Presenting complaint', ['cols' => 3]),
                F::section('Extra-oral'),
                F::text('face', 'Facial symmetry / swelling', ['cols' => 2]),
                F::text('nodes', 'Cervical lymph nodes', ['cols' => 2]),
                F::integer('mouth_opening_mm', 'Inter-incisal opening', 'mm', 0, 80),
                F::select('tmj_deviation', 'Deviation on opening', ['none' => 'None', 'right' => 'To right', 'left' => 'To left']),
                F::checks('tmj', 'TMJ', ['click_r' => 'Click right', 'click_l' => 'Click left', 'crepitus' => 'Crepitus', 'tender_r' => 'Tender right', 'tender_l' => 'Tender left', 'locking' => 'Locking']),
                F::section('Intra-oral'),
                F::text('mucosa', 'Mucosa', ['cols' => 2]), F::text('tongue_floor', 'Tongue / floor of mouth', ['cols' => 2]),
                F::select('occlusion', 'Occlusion (Angle)', ['I' => 'Class I', 'II_1' => 'Class II div 1', 'II_2' => 'Class II div 2', 'III' => 'Class III', 'deranged' => 'Deranged (trauma)']),
                F::select('oral_hygiene', 'Oral hygiene', ['good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor']),
                F::select('periodontal', 'Periodontal status', ['healthy' => 'Healthy', 'gingivitis' => 'Gingivitis', 'periodontitis' => 'Periodontitis']),
            ], self::planFields())],
            ['key' => 'dental_chart', 'title' => 'Dental chart (FDI)', 'date_field' => 'chart_date', 'fields' => [
                F::date('chart_date', 'Date', ['required' => true, 'default' => 'today']),
                F::repeater('teeth', 'Teeth with findings', [
                    F::select('tooth', 'Tooth (FDI)', self::fdiTeeth()),
                    F::select('condition', 'Condition', ['caries' => 'Caries', 'filled' => 'Restored', 'missing' => 'Missing', 'crown' => 'Crown', 'rct' => 'Root-treated', 'fractured' => 'Fractured', 'impacted' => 'Impacted', 'mobile' => 'Mobile', 'abscess' => 'Periapical abscess', 'implant' => 'Implant']),
                    F::text('surfaces', 'Surfaces / notes'),
                ], ['max_items' => 52]),
            ]],
            ['key' => 'lesion', 'title' => 'Oral mucosal lesion', 'date_field' => 'exam_date', 'fields' => [
                F::date('exam_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('site', 'Site', ['tongue_lateral' => 'Lateral tongue', 'tongue_dorsum' => 'Dorsum of tongue', 'floor' => 'Floor of mouth', 'buccal' => 'Buccal mucosa', 'gingiva' => 'Gingiva / alveolus', 'palate' => 'Palate', 'lip' => 'Lip', 'retromolar' => 'Retromolar']),
                F::side('side'),
                F::select('appearance', 'Appearance', ['white' => 'White (leukoplakia)', 'red' => 'Red (erythroplakia)', 'speckled' => 'Speckled red/white', 'ulcer' => 'Ulcer', 'mass' => 'Exophytic mass', 'pigmented' => 'Pigmented']),
                F::number('size_mm', 'Size', 'mm', 1, 200),
                F::integer('duration_weeks', 'Duration', 'weeks', 0, 520),
                F::checks('features', 'Features', ['induration' => 'Induration', 'fixed' => 'Fixed to underlying tissue', 'bleeding' => 'Bleeds on touch', 'numbness' => 'Numbness', 'node' => 'Palpable neck node']),
                F::checks('risk_factors', 'Risk factors', ['tobacco' => 'Tobacco', 'alcohol' => 'Alcohol', 'betel' => 'Betel / areca nut', 'hpv' => 'HPV']),
                F::radio('biopsy', 'Biopsy', ['no' => 'No', 'incisional' => 'Incisional', 'excisional' => 'Excisional']),
                F::text('histology', 'Histology', ['cols' => 2]),
            ]],
            ['key' => 'trauma', 'title' => 'Maxillofacial trauma', 'date_field' => 'injury_date', 'fields' => [
                F::date('injury_date', 'Date of injury', ['required' => true, 'default' => 'today']),
                F::select('mechanism', 'Mechanism', ['assault' => 'Assault', 'rta' => 'Road traffic collision', 'fall' => 'Fall', 'sport' => 'Sport', 'other' => 'Other']),
                F::checks('fractures', 'Fractures', ['mandible_symphysis' => 'Mandible — symphysis / parasymphysis', 'mandible_body' => 'Mandible — body', 'mandible_angle' => 'Mandible — angle', 'mandible_condyle' => 'Mandible — condyle', 'le_fort_1' => 'Le Fort I', 'le_fort_2' => 'Le Fort II', 'le_fort_3' => 'Le Fort III', 'zygoma' => 'Zygomatic complex', 'orbital_floor' => 'Orbital floor', 'nasal' => 'Nasal', 'noe' => 'Naso-orbito-ethmoid', 'dentoalveolar' => 'Dentoalveolar']),
                F::radio('occlusion_deranged', 'Occlusion deranged', ['no' => 'No', 'yes' => 'Yes']),
                F::checks('nerve', 'Paraesthesia', ['v2' => 'Infraorbital (V2)', 'v3' => 'Inferior alveolar / mental (V3)', 'vii' => 'Facial nerve']),
                F::radio('diplopia', 'Diplopia / restricted eye movement', ['no' => 'No', 'yes' => 'Yes']),
                F::radio('airway_risk', 'Airway compromise risk', ['no' => 'No', 'yes' => 'Yes']),
                F::select('management', 'Management', ['conservative' => 'Conservative / soft diet', 'imf' => 'IMF', 'orif' => 'ORIF', 'referral' => 'Referred']),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'procedure', 'title' => 'Extraction / oral surgery procedure', 'date_field' => 'procedure_date', 'fields' => [
                F::date('procedure_date', 'Date', ['required' => true, 'default' => 'today']),
                F::checks('teeth', 'Teeth (FDI)', self::fdiTeeth()),
                F::select('procedure', 'Procedure', ['simple' => 'Simple extraction', 'surgical' => 'Surgical extraction', 'third_molar' => 'Third molar removal', 'biopsy' => 'Biopsy', 'i_and_d' => 'Incision & drainage', 'implant' => 'Implant placement', 'other' => 'Other']),
                F::radio('consent', 'Consent', ['written' => 'Written', 'verbal' => 'Verbal']),
                F::text('anaesthesia', 'Local anaesthetic (agent, volume)', ['cols' => 2]),
                F::textarea('details', 'Details'),
                F::checks('complications', 'Complications', ['root_fracture' => 'Retained root', 'oac' => 'Oro-antral communication', 'nerve' => 'Nerve injury', 'bleeding' => 'Haemorrhage', 'none' => 'None']),
                F::textarea('post_op', 'Post-operative instructions'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [['key' => 'opening', 'title' => 'Inter-incisal mouth opening', 'form' => 'oral_exam', 'unit' => 'mm', 'series' => [['field' => 'mouth_opening_mm', 'label' => 'Opening']], 'bands' => [['from' => 0, 'to' => 35, 'label' => 'Restricted (< 35 mm)', 'color' => 'rgba(220,38,38,0.06)']]]];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'oral_exam' && ($m = self::n($d, 'mouth_opening_mm')) !== null && $m < 35) $out[] = self::result('trismus', 'Restricted opening', (int) $m, 'Trismus (< 35 mm)', 'warn', 'mm');
        if ($formKey === 'dental_chart') {
            $c = collect($d['teeth'] ?? []);
            if ($c->count()) $out[] = self::result('dmft', 'Decayed / missing / filled', $c->where('condition', 'caries')->count() . ' / ' . $c->where('condition', 'missing')->count() . ' / ' . $c->where('condition', 'filled')->count());
            if ($c->where('condition', 'abscess')->count()) $out[] = self::result('abscess', 'Periapical abscess', $c->where('condition', 'abscess')->pluck('tooth')->implode(', '), null, 'warn');
        }
        if ($formKey === 'lesion') {
            $flag = (self::n($d, 'duration_weeks') ?? 0) >= 3 || in_array($d['appearance'] ?? null, ['red', 'speckled'], true) || array_intersect($d['features'] ?? [], ['induration', 'fixed', 'node']);
            if ($flag) $out[] = self::result('suspicious', 'Suspicious oral lesion', 'Yes', 'Urgent biopsy / head & neck cancer pathway', 'alert');
        }
        if ($formKey === 'trauma') {
            if (($d['airway_risk'] ?? null) === 'yes') $out[] = self::result('airway', 'Airway risk', 'Yes', 'Secure airway', 'alert');
            if (($d['diplopia'] ?? null) === 'yes') $out[] = self::result('orbit', 'Diplopia', 'Yes', 'Ophthalmology review; exclude entrapment', 'alert');
        }
        return $out;
    }
}
