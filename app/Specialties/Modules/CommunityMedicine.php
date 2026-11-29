<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Community Medicine / Public Health. Notifiable disease report, contact tracing, household & social
 * determinants assessment, home visit, health education session.
 */
class CommunityMedicine extends SpecialtyModule
{
    public function key(): string { return 'community_medicine'; }
    public function name(): string { return 'Community Medicine'; }
    public function specialties(): array { return ['Community Medicine']; }
    public function description(): string { return 'Notifiable disease reports, contact tracing, household & social determinants assessments, home visits and health education.'; }

    public function forms(): array
    {
        return [
            ['key' => 'notification', 'title' => 'Notifiable disease report', 'date_field' => 'report_date', 'fields' => [
                F::date('report_date', 'Report date', ['required' => true, 'default' => 'today']),
                F::select('disease', 'Disease', ['dengue' => 'Dengue', 'chikungunya' => 'Chikungunya', 'zika' => 'Zika', 'leptospirosis' => 'Leptospirosis', 'malaria' => 'Malaria', 'tb' => 'Tuberculosis', 'measles' => 'Measles / rubella', 'covid' => 'COVID-19', 'influenza' => 'Influenza (severe)', 'typhoid' => 'Typhoid', 'food_poisoning' => 'Food-borne illness', 'hepatitis_a' => 'Hepatitis A', 'meningococcal' => 'Meningococcal disease', 'afp' => 'Acute flaccid paralysis', 'hiv' => 'HIV', 'syphilis' => 'Syphilis', 'other' => 'Other'], ['required' => true]),
                F::date('onset_date', 'Symptom onset'),
                F::select('case_status', 'Case status', ['suspected' => 'Suspected', 'probable' => 'Probable', 'confirmed' => 'Laboratory confirmed']),
                F::text('lab_test', 'Laboratory test & result', ['cols' => 2]),
                F::radio('hospitalised', 'Hospitalised', ['no' => 'No', 'yes' => 'Yes']),
                F::radio('travel', 'Recent travel', ['no' => 'No', 'yes' => 'Yes']),
                F::text('travel_where', 'Where', ['show_if' => ['travel' => ['yes']]]),
                F::text('locality', 'Locality / community', ['cols' => 2]),
                F::text('notified_to', 'Notified to (County Medical Officer / surveillance unit)', ['required' => true, 'cols' => 2]),
                F::select('notified_by', 'Notified by', ['phone' => 'Telephone', 'form' => 'Notification form', 'electronic' => 'Electronic system']),
                F::radio('cluster', 'Part of a cluster / outbreak', ['no' => 'No', 'yes' => 'Yes', 'unknown' => 'Unknown']),
                F::textarea('actions', 'Public health actions'),
            ]],
            ['key' => 'contact_tracing', 'title' => 'Contact tracing', 'date_field' => 'trace_date', 'fields' => [
                F::date('trace_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('index_condition', 'Index condition', ['required' => true]),
                F::repeater('contacts', 'Contacts', [
                    F::text('initials', 'Initials / reference'),
                    F::select('relationship', 'Relationship', ['household' => 'Household', 'sexual' => 'Sexual partner', 'work' => 'Workplace', 'school' => 'School', 'other' => 'Other']),
                    F::select('risk', 'Exposure risk', ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low']),
                    F::select('action', 'Action', ['tested' => 'Tested', 'prophylaxis' => 'Prophylaxis given', 'advised' => 'Advised', 'unreachable' => 'Unreachable', 'referred' => 'Referred']),
                ], ['max_items' => 40]),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'household', 'title' => 'Household & social determinants assessment', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('household_size', 'People in household', null, 1, 40),
                F::select('housing', 'Housing', ['stable' => 'Stable', 'overcrowded' => 'Overcrowded', 'unstable' => 'Unstable / at risk', 'homeless' => 'Homeless']),
                F::select('water', 'Water supply', ['piped' => 'Piped (in home)', 'standpipe' => 'Standpipe', 'tank' => 'Tank / rain water', 'truck' => 'Truck-borne', 'none' => 'No reliable supply']),
                F::select('sanitation', 'Sanitation', ['sewer' => 'Sewer / WC', 'septic' => 'Septic tank', 'pit' => 'Pit latrine', 'none' => 'None']),
                F::checks('risks', 'Risks identified', ['food' => 'Food insecurity', 'income' => 'No stable income', 'vector' => 'Mosquito breeding sites', 'violence' => 'Domestic violence', 'substance' => 'Substance misuse in household', 'elderly_alone' => 'Older person living alone', 'disability' => 'Person with disability without support', 'school' => 'Children not in school']),
                F::checks('referrals', 'Referrals made', ['social_services' => 'Social services', 'food_support' => 'Food support', 'housing' => 'Housing', 'mental_health' => 'Mental health', 'vector_control' => 'Insect vector control']),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'home_visit', 'title' => 'Community home visit', 'date_field' => 'visit_date', 'fields' => array_merge([
                F::date('visit_date', 'Visit date', ['required' => true, 'default' => 'today']),
                F::select('purpose', 'Purpose', ['chronic' => 'Chronic disease follow-up', 'postnatal' => 'Postnatal / newborn', 'elderly' => 'Elderly check', 'defaulter' => 'Defaulter tracing', 'palliative' => 'Palliative', 'other' => 'Other']),
            ], self::vitalFields(), [
                F::number('glucose', 'Capillary glucose', 'mmol/L', 0.5, 50),
                F::textarea('findings', 'Findings'),
            ], self::planFields())],
            ['key' => 'education', 'title' => 'Health education session', 'date_field' => 'session_date', 'fields' => [
                F::date('session_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('topic', 'Topic', ['ncds' => 'NCDs (diabetes / hypertension)', 'nutrition' => 'Nutrition', 'vector' => 'Dengue / vector control', 'sexual_health' => 'Sexual health', 'immunisation' => 'Immunisation', 'mental_health' => 'Mental health', 'smoking' => 'Tobacco', 'hygiene' => 'Hygiene / handwashing', 'other' => 'Other']),
                F::select('format', 'Format', ['individual' => 'Individual', 'family' => 'Family', 'group' => 'Group']),
                F::text('materials', 'Materials given', ['cols' => 2]),
                F::textarea('notes', 'Notes'),
            ]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'notification') {
            $urgent = in_array($d['disease'] ?? null, ['measles', 'meningococcal', 'afp', 'typhoid'], true) || ($d['cluster'] ?? null) === 'yes';
            $out[] = self::result('notified', 'Notified to', $d['notified_to'] ?? '—', $urgent ? 'Immediate notification disease / cluster' : null, $urgent ? 'alert' : 'normal');
        }
        if ($formKey === 'contact_tracing') {
            $c = collect($d['contacts'] ?? []);
            $out[] = self::result('contacts', 'Contacts traced', $c->count(), $c->where('action', 'unreachable')->count() ? $c->where('action', 'unreachable')->count() . ' unreachable' : null, $c->where('action', 'unreachable')->count() ? 'warn' : 'normal');
        }
        if ($formKey === 'household' && count($d['risks'] ?? []) >= 2) $out[] = self::result('sdoh', 'Social risks', count($d['risks']), 'Multiple social risk factors', 'warn');
        if ($formKey === 'home_visit' && ($bp = self::bpResult($d))) $out[] = $bp;
        return $out;
    }
}
