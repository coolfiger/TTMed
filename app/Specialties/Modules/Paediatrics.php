<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Paediatrics (clinical assessments). Complements the existing Pediatric Module (CDC growth charts & milestones):
 * well-child visit, febrile child traffic-light assessment (NICE NG143), developmental screen,
 * paediatric asthma review.
 */
class Paediatrics extends SpecialtyModule
{
    public function key(): string { return 'paediatrics'; }
    public function name(): string { return 'Paediatric Assessments'; }
    public function specialties(): array { return ['Paediatrics']; }
    public function description(): string { return 'Well-child visits, febrile child traffic-light assessment, developmental screening and paediatric asthma — alongside the CDC growth chart module.'; }

    public function forms(): array
    {
        $dev = fn ($k, $l) => F::select($k, $l, ['on_track' => 'On track', 'monitor' => 'Monitor', 'concern' => 'Concern — refer']);
        return [
            ['key' => 'well_child', 'title' => 'Well-child visit', 'date_field' => 'visit_date', 'fields' => [
                F::date('visit_date', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('age_months', 'Age', 'months', 0, 216),
                F::number('weight_kg', 'Weight', 'kg', 0.3, 200), F::number('height_cm', 'Length / height', 'cm', 25, 210), F::number('hc_cm', 'Head circumference', 'cm', 20, 65),
                F::select('feeding', 'Feeding / nutrition', ['breast' => 'Breastfeeding', 'formula' => 'Formula', 'mixed' => 'Mixed', 'family_diet' => 'Family diet', 'concerns' => 'Concerns']),
                F::radio('immunisations', 'Immunisations up to date', ['yes' => 'Yes', 'no' => 'No — catch-up planned']),
                F::select('vision', 'Vision', ['normal' => 'Normal', 'concern' => 'Concern']), F::select('hearing', 'Hearing', ['normal' => 'Normal', 'concern' => 'Concern']),
                F::select('dental', 'Dental', ['seen' => 'Has dentist', 'caries' => 'Caries noted', 'none' => 'No dental care']),
                F::checks('guidance', 'Anticipatory guidance', ['safe_sleep' => 'Safe sleep', 'car_seat' => 'Car seat', 'water' => 'Water safety', 'screen_time' => 'Screen time', 'nutrition' => 'Nutrition', 'reading' => 'Reading', 'discipline' => 'Positive parenting']),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'febrile_child', 'title' => 'Febrile child (traffic light)', 'description' => 'Children under 5 with fever — NICE NG143 traffic-light features.', 'fields' => [
                F::integer('age_months', 'Age', 'months', 0, 216, ['required' => true]),
                F::number('temp', 'Temperature', '°C', 33, 43, ['required' => true]),
                F::integer('hr', 'Heart rate', 'bpm', 40, 260), F::integer('rr', 'Respiratory rate', '/min', 5, 100), F::integer('spo2', 'SpO₂', '%', 50, 100),
                F::number('crt_s', 'Capillary refill', 's', 0, 10),
                F::checks('red', 'Red features (high risk)', ['pale' => 'Pale / mottled / ashen / blue', 'no_response' => 'No response to social cues / appears ill', 'not_rousable' => 'Does not wake / stay awake', 'cry' => 'Weak, high-pitched or continuous cry', 'grunting' => 'Grunting', 'rr60' => 'RR > 60', 'indrawing' => 'Moderate / severe chest indrawing', 'turgor' => 'Reduced skin turgor', 'rash' => 'Non-blanching rash', 'fontanelle' => 'Bulging fontanelle', 'neck' => 'Neck stiffness', 'status' => 'Status epilepticus', 'focal' => 'Focal neurology / seizures']),
                F::checks('amber', 'Amber features (intermediate risk)', ['pallor' => 'Pallor reported', 'reduced_activity' => 'Reduced activity / not responding normally', 'flaring' => 'Nasal flaring', 'tachypnoea' => 'Tachypnoea', 'sats95' => 'SpO₂ ≤ 95% in air', 'crackles' => 'Crackles', 'dry_mucosa' => 'Dry mucous membranes', 'poor_feeding' => 'Poor feeding (infant)', 'reduced_urine' => 'Reduced urine output', 'fever5d' => 'Fever ≥ 5 days', 'rigors' => 'Rigors', 'limb' => 'Swelling of limb / joint / non-weight bearing']),
                F::textarea('plan', 'Plan / safety-netting'),
            ]],
            ['key' => 'development', 'title' => 'Developmental screen', 'date_field' => 'screen_date', 'fields' => [
                F::date('screen_date', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('age_months', 'Age', 'months', 0, 72, ['required' => true]),
                F::radio('corrected', 'Corrected for prematurity', ['no' => 'No', 'yes' => 'Yes']),
                $dev('gross_motor', 'Gross motor'), $dev('fine_motor', 'Fine motor'), $dev('language', 'Speech & language'), $dev('social', 'Social / emotional'), $dev('problem_solving', 'Problem solving'),
                F::radio('regression', 'Loss of previously acquired skills', ['no' => 'No', 'yes' => 'Yes']),
                F::radio('autism_concern', 'Autism concern (e.g. M-CHAT-R positive)', ['no' => 'No', 'yes' => 'Yes']),
                F::textarea('notes', 'Notes / referrals'),
            ]],
            ['key' => 'asthma', 'title' => 'Paediatric asthma review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::yesno('day_symptoms', 'Daytime symptoms > twice a week'), F::yesno('night_waking', 'Night waking'),
                F::yesno('reliever', 'Reliever > twice a week'), F::yesno('activity_limit', 'Activity limitation'),
                F::integer('exacerbations', 'Exacerbations (12 months)', null, 0, 50),
                F::select('spacer', 'Spacer technique', ['good' => 'Good', 'needs_work' => 'Needs improvement', 'none' => 'No spacer']),
                F::radio('action_plan', 'Written action plan', ['yes' => 'Yes', 'no' => 'No']),
                F::radio('smoke_exposure', 'Second-hand smoke exposure', ['no' => 'No', 'yes' => 'Yes']),
                F::textarea('plan', 'Plan'),
            ]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'febrile_child') {
            $red = count($d['red'] ?? []); $amber = count($d['amber'] ?? []);
            $age = self::n($d, 'age_months'); $t = self::n($d, 'temp');
            if ($age !== null && $t !== null && (($age < 3 && $t >= 38) )) $red++;
            if ($age !== null && $t !== null && $age >= 3 && $age < 6 && $t >= 39) $amber++;
            if (($c = self::n($d, 'crt_s')) !== null && $c >= 3) $amber++;
            $level = $red ? ['Red — high risk of serious illness', 'Urgent face-to-face assessment / admission', 'alert'] : ($amber ? ['Amber — intermediate risk', 'Safety-net or senior review', 'warn'] : ['Green — low risk', 'Home care with safety-netting', 'normal']);
            $out[] = self::result('traffic', 'Traffic light', $level[0], $level[1], $level[2]);
        }
        if ($formKey === 'development') {
            $concerns = count(array_filter(['gross_motor', 'fine_motor', 'language', 'social', 'problem_solving'], fn ($k) => ($d[$k] ?? null) === 'concern'));
            if ($concerns) $out[] = self::result('domains', 'Domains of concern', $concerns, 'Refer for developmental assessment', $concerns >= 2 ? 'alert' : 'warn');
            if (($d['regression'] ?? null) === 'yes') $out[] = self::result('regression', 'Developmental regression', 'Yes', 'Urgent paediatric neurology referral', 'alert');
            if (($d['autism_concern'] ?? null) === 'yes') $out[] = self::result('asd', 'Autism concern', 'Yes', 'Refer for ASD assessment', 'warn');
        }
        if ($formKey === 'asthma') {
            $keys = ['day_symptoms', 'night_waking', 'reliever', 'activity_limit'];
            if (count(array_filter($keys, fn ($k) => isset($d[$k]))) === 4) {
                $n = count(array_filter($keys, fn ($k) => $d[$k] === 'yes'));
                $out[] = self::result('control', 'Asthma control', $n === 0 ? 'Well controlled' : ($n <= 2 ? 'Partly controlled' : 'Uncontrolled'), null, $n === 0 ? 'normal' : ($n <= 2 ? 'warn' : 'alert'));
            }
        }
        if ($formKey === 'well_child' && ($d['immunisations'] ?? null) === 'no') $out[] = self::result('imms', 'Immunisations behind', 'Yes', 'Catch-up schedule', 'warn');
        return $out;
    }
}
