<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Orthopaedic Surgery. Musculoskeletal joint examination with goniometry, fracture record (AO/OTA text,
 * Gustilo–Anderson for open fractures), fracture clinic follow-up, joint injection, arthroplasty review, operative note.
 */
class OrthopaedicSurgery extends SpecialtyModule
{
    public function key(): string { return 'orthopaedics'; }
    public function name(): string { return 'Orthopaedic Surgery'; }
    public function specialties(): array { return ['Orthopaedic Surgery']; }
    public function description(): string { return 'Joint examination with range of motion, fracture records and clinic follow-up, injections, arthroplasty reviews and operative notes.'; }

    private const JOINTS = ['shoulder' => 'Shoulder', 'elbow' => 'Elbow', 'wrist' => 'Wrist', 'hand' => 'Hand', 'cervical' => 'Cervical spine', 'thoracic' => 'Thoracic spine', 'lumbar' => 'Lumbar spine', 'hip' => 'Hip', 'knee' => 'Knee', 'ankle' => 'Ankle', 'foot' => 'Foot'];

    public function forms(): array
    {
        return [
            ['key' => 'msk_exam', 'title' => 'Musculoskeletal examination', 'date_field' => 'exam_date', 'fields' => array_merge([
                F::date('exam_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('joint', 'Joint / region', self::JOINTS, ['required' => true]),
                F::side('side'),
                F::integer('pain', 'Pain (0–10)', null, 0, 10),
                F::select('mechanism', 'Onset', ['traumatic' => 'Traumatic', 'atraumatic' => 'Atraumatic', 'post_op' => 'Post-operative']),
                F::section('Look / feel'),
                F::checks('look', 'Findings', ['swelling' => 'Swelling', 'effusion' => 'Effusion', 'deformity' => 'Deformity', 'wasting' => 'Muscle wasting', 'erythema' => 'Erythema / warmth', 'scar' => 'Scar', 'bony_tender' => 'Bony tenderness', 'joint_line' => 'Joint-line tenderness']),
                F::section('Range of motion (degrees)'),
                F::integer('rom_flexion', 'Flexion', '°', 0, 180), F::integer('rom_extension', 'Extension', '°', -30, 180),
                F::integer('rom_abduction', 'Abduction', '°', 0, 180), F::integer('rom_adduction', 'Adduction', '°', 0, 90),
                F::integer('rom_ir', 'Internal rotation', '°', 0, 100), F::integer('rom_er', 'External rotation', '°', 0, 100),
                F::score('power', 'Power (MRC)', [5 => 'Normal', 4 => 'Against resistance', 3 => 'Against gravity', 2 => 'Gravity eliminated', 1 => 'Flicker', 0 => 'None']),
                F::text('special_tests', 'Special tests (e.g. Lachman, McMurray, Hawkins, SLR)', ['cols' => 4]),
                F::select('neurovascular', 'Distal neurovascular status', ['intact' => 'Intact', 'compromised' => 'Compromised']),
            ], self::planFields())],
            ['key' => 'fracture', 'title' => 'Fracture record', 'date_field' => 'injury_date', 'fields' => [
                F::date('injury_date', 'Date of injury', ['required' => true, 'default' => 'today']),
                F::text('bone', 'Bone', ['required' => true]), F::side('side'),
                F::select('location', 'Location', ['proximal' => 'Proximal', 'shaft' => 'Diaphysis / shaft', 'distal' => 'Distal', 'intra_articular' => 'Intra-articular']),
                F::select('pattern', 'Pattern', ['transverse' => 'Transverse', 'oblique' => 'Oblique', 'spiral' => 'Spiral', 'comminuted' => 'Comminuted', 'segmental' => 'Segmental', 'avulsion' => 'Avulsion', 'greenstick' => 'Greenstick', 'buckle' => 'Buckle / torus', 'physeal' => 'Physeal (Salter–Harris)']),
                F::text('classification', 'Classification (AO/OTA, Garden, Weber, Salter–Harris…)', ['cols' => 2]),
                F::select('displacement', 'Displacement', ['undisplaced' => 'Undisplaced', 'displaced' => 'Displaced', 'angulated' => 'Angulated', 'shortened' => 'Shortened', 'rotated' => 'Rotated']),
                F::radio('open', 'Open fracture', ['no' => 'Closed', 'yes' => 'Open']),
                F::select('gustilo', 'Gustilo–Anderson', ['I' => 'I — < 1 cm, clean', 'II' => 'II — 1–10 cm, moderate soft tissue', 'IIIA' => 'IIIA — adequate soft-tissue cover', 'IIIB' => 'IIIB — periosteal stripping, needs flap', 'IIIC' => 'IIIC — arterial injury'], ['show_if' => ['open' => ['yes']]]),
                F::select('neurovascular', 'Neurovascular status', ['intact' => 'Intact', 'nerve' => 'Nerve injury', 'vascular' => 'Vascular compromise']),
                F::radio('compartment', 'Compartment syndrome concern', ['no' => 'No', 'yes' => 'Yes']),
                F::select('management', 'Management', ['cast' => 'Cast / splint', 'mua' => 'Manipulation & cast', 'orif' => 'ORIF', 'im_nail' => 'Intramedullary nail', 'ex_fix' => 'External fixation', 'k_wires' => 'K-wires', 'arthroplasty' => 'Arthroplasty', 'functional' => 'Functional / sling']),
                F::text('cast_type', 'Cast / splint type'),
                F::select('weight_bearing', 'Weight bearing', ['nwb' => 'Non-weight bearing', 'twb' => 'Touch / toe-touch', 'pwb' => 'Partial', 'wbat' => 'As tolerated', 'fwb' => 'Full']),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'fracture_clinic', 'title' => 'Fracture clinic follow-up', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('weeks_post', 'Weeks since injury / surgery', null, 0, 520),
                F::integer('pain', 'Pain (0–10)', null, 0, 10),
                F::select('xray', 'X-ray', ['satisfactory' => 'Satisfactory position', 'healing' => 'Callus / healing', 'united' => 'United', 'loss_position' => 'Loss of position', 'delayed' => 'Delayed union', 'nonunion' => 'Non-union', 'malunion' => 'Malunion']),
                F::select('cast', 'Cast / splint', ['continue' => 'Continue', 'change' => 'Changed', 'removed' => 'Removed', 'na' => 'N/A']),
                F::select('wound', 'Wound', ['healed' => 'Healed', 'healing' => 'Healing', 'infected' => 'Infected', 'na' => 'N/A']),
                F::select('weight_bearing', 'Weight bearing', ['nwb' => 'Non-weight bearing', 'pwb' => 'Partial', 'wbat' => 'As tolerated', 'fwb' => 'Full']),
                F::integer('rom_flexion', 'Flexion', '°', 0, 180),
                F::radio('physio', 'Physiotherapy referral', ['yes' => 'Yes', 'no' => 'No']),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'injection', 'title' => 'Joint / soft-tissue injection', 'date_field' => 'injection_date', 'fields' => [
                F::date('injection_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('site', 'Site', self::JOINTS + ['bursa' => 'Bursa', 'tendon_sheath' => 'Tendon sheath', 'trigger_point' => 'Trigger point'], ['required' => true]),
                F::side('side'),
                F::radio('consent', 'Consent', ['verbal' => 'Verbal', 'written' => 'Written']),
                F::radio('guidance', 'Guidance', ['landmark' => 'Landmark', 'ultrasound' => 'Ultrasound', 'fluoroscopy' => 'Fluoroscopy']),
                F::text('drug', 'Drug & dose (e.g. triamcinolone 40 mg + lidocaine 1%)', ['required' => true, 'cols' => 2]),
                F::text('lot', 'Batch / lot'),
                F::radio('aspirated', 'Aspirated', ['yes' => 'Yes', 'no' => 'No']),
                F::text('aspirate', 'Aspirate appearance / volume', ['show_if' => ['aspirated' => ['yes']]]),
                F::textarea('notes', 'Notes / complications'),
            ]],
            ['key' => 'arthroplasty_review', 'title' => 'Arthroplasty review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::select('joint', 'Joint', ['tkr' => 'Total knee', 'thr' => 'Total hip', 'ukr' => 'Unicompartmental knee', 'hemi' => 'Hemiarthroplasty', 'tsr' => 'Shoulder']),
                F::side('side'),
                F::integer('weeks_post', 'Weeks post-op', null, 0, 1040),
                F::integer('pain', 'Pain (0–10)', null, 0, 10),
                F::integer('rom_flexion', 'Flexion', '°', 0, 160), F::integer('rom_extension', 'Extension (−lag)', '°', -40, 20),
                F::select('wound', 'Wound', ['healed' => 'Healed', 'healing' => 'Healing', 'concern' => 'Concern']),
                F::select('mobility', 'Mobility', ['independent' => 'Independent', 'stick' => 'Stick', 'crutches' => 'Crutches', 'frame' => 'Frame']),
                F::select('xray', 'X-ray', ['satisfactory' => 'Satisfactory', 'loosening' => 'Loosening', 'dislocation' => 'Dislocation', 'periprosthetic' => 'Periprosthetic fracture', 'nd' => 'Not done']),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'op_note', 'title' => 'Operative note', 'date_field' => 'op_date', 'fields' => array_merge(GeneralSurgery::opNoteFields(), [
                F::text('implants', 'Implants (make, size, lot)', ['cols' => 4]),
                F::radio('tourniquet', 'Tourniquet', ['yes' => 'Yes', 'no' => 'No']),
                F::integer('tourniquet_min', 'Tourniquet time', 'min', 0, 300, ['show_if' => ['tourniquet' => ['yes']]]),
            ])],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'pain', 'title' => 'Pain score', 'form' => 'msk_exam', 'y_min' => 0, 'y_max' => 10, 'series' => [['field' => 'pain', 'label' => 'Pain']]],
            ['key' => 'rom', 'title' => 'Flexion range (exam)', 'form' => 'msk_exam', 'unit' => '°', 'series' => [['field' => 'rom_flexion', 'label' => 'Flexion'], ['field' => 'rom_extension', 'label' => 'Extension']]],
            ['key' => 'arthro_rom', 'title' => 'Arthroplasty knee/hip flexion', 'form' => 'arthroplasty_review', 'unit' => '°', 'series' => [['field' => 'rom_flexion', 'label' => 'Flexion']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'fracture') {
            if (($d['open'] ?? null) === 'yes') $out[] = self::result('open', 'Open fracture', $d['gustilo'] ?? 'Ungraded', 'IV antibiotics, tetanus, theatre (BOAST)', 'alert');
            if (($d['compartment'] ?? null) === 'yes') $out[] = self::result('compartment', 'Compartment syndrome concern', 'Yes', 'Emergency fasciotomy assessment', 'alert');
            if (in_array($d['neurovascular'] ?? null, ['nerve', 'vascular'], true)) $out[] = self::result('nv', 'Neurovascular injury', $d['neurovascular'], null, 'alert');
        }
        if ($formKey === 'msk_exam' && ($d['neurovascular'] ?? null) === 'compromised') $out[] = self::result('nv', 'Neurovascular compromise', 'Yes', null, 'alert');
        if ($formKey === 'fracture_clinic' && in_array($d['xray'] ?? null, ['loss_position', 'nonunion', 'malunion'], true)) $out[] = self::result('xray', 'Radiographic concern', $d['xray'], 'Consider surgical review', 'warn');
        if ($formKey === 'arthroplasty_review' && in_array($d['xray'] ?? null, ['loosening', 'dislocation', 'periprosthetic'], true)) $out[] = self::result('xray', 'Implant complication', $d['xray'], null, 'alert');
        return $out;
    }
}
