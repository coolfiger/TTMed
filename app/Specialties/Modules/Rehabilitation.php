<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Physical Medicine & Rehabilitation. Barthel Index (Mahoney & Barthel 1965, 0–100), goal attainment tracking,
 * mobility outcomes (Timed Up and Go, 10-metre walk speed, Berg Balance), Modified Ashworth spasticity.
 */
class Rehabilitation extends SpecialtyModule
{
    public function key(): string { return 'rehabilitation'; }
    public function name(): string { return 'Physical Medicine & Rehabilitation'; }
    public function specialties(): array { return ['Physical Medicine & Rehabilitation']; }
    public function description(): string { return 'Barthel Index, rehabilitation goals, TUG / 10-m walk / Berg balance outcomes and spasticity grading.'; }

    public function forms(): array
    {
        $mas = ['0' => '0 — No increase in tone', '1' => '1 — Slight, catch & release', '1+' => '1+ — Catch, minimal resistance', '2' => '2 — Marked, easily moved', '3' => '3 — Considerable, passive difficult', '4' => '4 — Rigid'];
        return [
            ['key' => 'barthel', 'title' => 'Barthel Index', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::score('feeding', 'Feeding', [0 => 'Unable', 5 => 'Needs help', 10 => 'Independent']),
                F::score('bathing', 'Bathing', [0 => 'Dependent', 5 => 'Independent']),
                F::score('grooming', 'Grooming', [0 => 'Needs help', 5 => 'Independent']),
                F::score('dressing', 'Dressing', [0 => 'Dependent', 5 => 'Needs help', 10 => 'Independent']),
                F::score('bowels', 'Bowels', [0 => 'Incontinent', 5 => 'Occasional accident', 10 => 'Continent']),
                F::score('bladder', 'Bladder', [0 => 'Incontinent / catheter', 5 => 'Occasional accident', 10 => 'Continent']),
                F::score('toilet', 'Toilet use', [0 => 'Dependent', 5 => 'Needs some help', 10 => 'Independent']),
                F::score('transfers', 'Transfers (bed ↔ chair)', [0 => 'Unable', 5 => 'Major help', 10 => 'Minor help', 15 => 'Independent']),
                F::score('mobility', 'Mobility on level surfaces', [0 => 'Immobile', 5 => 'Wheelchair independent', 10 => 'Walks with help', 15 => 'Independent']),
                F::score('stairs', 'Stairs', [0 => 'Unable', 5 => 'Needs help', 10 => 'Independent']),
            ]],
            ['key' => 'goals', 'title' => 'Rehabilitation goals & progress', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::text('diagnosis', 'Rehabilitation diagnosis', ['cols' => 2]),
                F::checks('disciplines', 'Team', ['physio' => 'Physiotherapy', 'ot' => 'Occupational therapy', 'slt' => 'Speech & language', 'psych' => 'Psychology', 'orthotics' => 'Orthotics', 'social' => 'Social work']),
                F::repeater('goal_list', 'Goals (SMART)', [
                    F::text('goal', 'Goal'), F::text('baseline', 'Baseline'), F::text('target', 'Target'),
                    F::date('target_date', 'Target date'),
                    F::select('status', 'Status', ['not_started' => 'Not started', 'in_progress' => 'In progress', 'achieved' => 'Achieved', 'partially' => 'Partially achieved', 'not_achieved' => 'Not achieved']),
                ]),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'mobility', 'title' => 'Mobility & balance outcomes', 'date_field' => 'test_date', 'fields' => [
                F::date('test_date', 'Date', ['required' => true, 'default' => 'today']),
                F::number('tug_s', 'Timed Up and Go', 's', 1, 300),
                F::number('ten_m_s', '10-metre walk time', 's', 2, 600),
                F::integer('berg', 'Berg Balance Scale (0–56)', null, 0, 56),
                F::select('aid', 'Walking aid', ['none' => 'None', 'stick' => 'Stick', 'crutches' => 'Crutches', 'frame' => 'Frame', 'wheelchair' => 'Wheelchair']),
                F::integer('pain', 'Pain (0–10)', null, 0, 10),
            ]],
            ['key' => 'spasticity', 'title' => 'Spasticity (Modified Ashworth)', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::repeater('muscles', 'Muscle groups', [
                    F::text('muscle', 'Muscle group'), F::side('side'),
                    F::select('mas', 'MAS grade', $mas),
                ]),
                F::text('treatment', 'Treatment (botulinum toxin, splinting, baclofen)', ['cols' => 4]),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'barthel', 'title' => 'Barthel Index', 'form' => 'barthel', 'y_min' => 0, 'y_max' => 100, 'series' => [['computed' => 'barthel', 'label' => 'Barthel']]],
            ['key' => 'tug', 'title' => 'Timed Up and Go', 'form' => 'mobility', 'unit' => 's', 'series' => [['field' => 'tug_s', 'label' => 'TUG']], 'bands' => [['from' => 13.5, 'to' => 300, 'label' => 'Fall risk ≥ 13.5 s', 'color' => 'rgba(220,38,38,0.06)']]],
            ['key' => 'gait', 'title' => 'Gait speed', 'form' => 'mobility', 'unit' => 'm/s', 'series' => [['computed' => 'gait_speed', 'label' => 'Gait speed']]],
            ['key' => 'berg', 'title' => 'Berg Balance', 'form' => 'mobility', 'y_min' => 0, 'y_max' => 56, 'series' => [['field' => 'berg', 'label' => 'Berg']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'barthel' && ($t = self::sum($d, ['feeding', 'bathing', 'grooming', 'dressing', 'bowels', 'bladder', 'toilet', 'transfers', 'mobility', 'stairs'])) !== null) {
            [$i, $l] = self::band($t, [[21, 'Total dependency', 'alert'], [61, 'Severe dependency', 'alert'], [91, 'Moderate dependency', 'warn'], [100, 'Slight dependency', 'normal'], [null, 'Independent', 'normal']]);
            $out[] = self::result('barthel', 'Barthel Index', (int) $t . '/100', $i, $l);
            $out[] = ['key' => 'barthel', 'label' => 'Barthel', 'value' => (int) $t, 'hidden' => true, 'level' => 'normal'];
        }
        if ($formKey === 'goals') {
            $g = collect($d['goal_list'] ?? []);
            if ($g->count()) $out[] = self::result('goals', 'Goals achieved', $g->where('status', 'achieved')->count() . '/' . $g->count());
        }
        if ($formKey === 'mobility') {
            if (($t = self::n($d, 'tug_s')) !== null) $out[] = self::result('tug', 'TUG', $t, $t >= 13.5 ? 'Increased fall risk (≥ 13.5 s)' : 'Normal', $t >= 13.5 ? 'warn' : 'normal', 's');
            if (($w = self::n($d, 'ten_m_s')) !== null) {
                $speed = 10 / $w;
                [$i, $l] = self::band($speed, [[0.4, 'Household ambulator', 'alert'], [0.8, 'Limited community ambulator', 'warn'], [null, 'Community ambulator', 'normal']]);
                $out[] = self::result('gait_speed', 'Gait speed', round($speed, 2), $i, $l, 'm/s');
            }
            if (($b = self::n($d, 'berg')) !== null && $b < 45) $out[] = self::result('berg', 'Berg', (int) $b, '< 45 — increased fall risk', 'warn');
        }
        if ($formKey === 'spasticity') {
            $severe = collect($d['muscles'] ?? [])->whereIn('mas', ['3', '4'])->count();
            if ($severe) $out[] = self::result('mas', 'Severe spasticity (MAS ≥ 3)', $severe, null, 'warn');
        }
        return $out;
    }
}
