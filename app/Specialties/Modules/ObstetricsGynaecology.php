<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;
use Carbon\Carbon;

/**
 * Obstetrics & Gynaecology.
 * References: ACR–ACOG–AIUM–SPR–SRU practice parameter for ultrasound of the female pelvis (approach:
 * transabdominal / transvaginal / transrectal / transperineal; IUD location); ACR O-RADS US v2022 (categories 0–5);
 * WHO 2016 ANC model (8 contacts, SFH from 24 weeks); ACOG CO 700 (dating); FSRH/UKMEC (contraception categories 1–4);
 * Bethesda system (cervical cytology); Hadlock 1985 (EFW from HC/AC/FL); Manning BPP; EPDS (postnatal depression).
 */
class ObstetricsGynaecology extends SpecialtyModule
{
    public function key(): string { return 'obgyn'; }
    public function name(): string { return 'Obstetrics & Gynaecology'; }
    public function specialties(): array { return ['Obstetrics & Gynaecology']; }
    public function description(): string
    {
        return 'Antenatal booking and visits, obstetric and pelvic ultrasound (TA/TV), contraception and LARC, cervical screening, procedures and postnatal checks.';
    }

    private const URINE = ['neg' => 'Negative', 'trace' => 'Trace', '1' => '+', '2' => '++', '3' => '+++', '4' => '++++'];
    private const US_APPROACH = [
        'transabdominal' => 'Transabdominal (external)',
        'transvaginal'   => 'Transvaginal (internal)',
        'ta_tv'          => 'Transabdominal + transvaginal',
        'transperineal'  => 'Transperineal / translabial',
        'transrectal'    => 'Transrectal',
    ];

    public function forms(): array
    {
        return [
            [
                'key' => 'history', 'title' => 'Obstetric & gynaecological history',
                'description' => 'Baseline history. Update when circumstances change.',
                'fields' => [
                    F::section('Obstetric history'),
                    F::integer('gravida', 'Gravida', null, 0, 30),
                    F::integer('para', 'Para (births ≥ 24 weeks)', null, 0, 30),
                    F::integer('miscarriages', 'Miscarriages', null, 0, 30),
                    F::integer('terminations', 'Terminations', null, 0, 30),
                    F::integer('ectopics', 'Ectopic pregnancies', null, 0, 10),
                    F::integer('living', 'Living children', null, 0, 30),
                    F::integer('previous_cs', 'Previous caesarean sections', null, 0, 10),
                    F::checks('past_complications', 'Previous pregnancy complications', [
                        'pet' => 'Pre-eclampsia', 'gdm' => 'Gestational diabetes', 'pph' => 'Postpartum haemorrhage',
                        'preterm' => 'Preterm birth', 'stillbirth' => 'Stillbirth', 'fgr' => 'Fetal growth restriction',
                        'shoulder' => 'Shoulder dystocia', 'perineal' => '3rd/4th degree tear',
                    ]),
                    F::section('Menstrual & gynaecological history'),
                    F::integer('menarche_age', 'Age at menarche', 'years', 6, 25),
                    F::date('lmp', 'Last menstrual period'),
                    F::integer('cycle_length', 'Cycle length', 'days', 15, 120),
                    F::integer('bleed_days', 'Days of bleeding', 'days', 1, 30),
                    F::select('cycle_pattern', 'Cycle pattern', ['regular' => 'Regular', 'irregular' => 'Irregular', 'amenorrhoea' => 'Amenorrhoea', 'postmenopausal' => 'Postmenopausal']),
                    F::checks('symptoms', 'Symptoms', [
                        'hmb' => 'Heavy menstrual bleeding', 'imb' => 'Intermenstrual bleeding', 'pcb' => 'Postcoital bleeding',
                        'pmb' => 'Postmenopausal bleeding', 'dysmenorrhoea' => 'Dysmenorrhoea', 'dyspareunia' => 'Dyspareunia',
                        'pelvic_pain' => 'Chronic pelvic pain', 'discharge' => 'Abnormal discharge', 'vasomotor' => 'Hot flushes',
                        'incontinence' => 'Urinary incontinence', 'prolapse' => 'Prolapse symptoms', 'subfertility' => 'Subfertility',
                    ]),
                    F::date('last_screen_date', 'Last cervical screen'),
                    F::text('last_screen_result', 'Last cervical screen result'),
                    F::textarea('gyn_surgery', 'Previous gynaecological surgery'),
                    F::textarea('notes', 'Notes'),
                ],
            ],
            [
                'key' => 'anc_booking', 'title' => 'Antenatal booking',
                'description' => 'First antenatal contact: dating, booking bloods and risk assessment (WHO ANC).',
                'date_field' => 'booking_date',
                'fields' => [
                    F::date('booking_date', 'Booking date', ['required' => true, 'default' => 'today']),
                    F::section('Dating'),
                    F::date('lmp', 'LMP'),
                    F::radio('lmp_certain', 'LMP certain?', ['yes' => 'Yes', 'no' => 'No']),
                    F::integer('cycle_length', 'Usual cycle length', 'days', 20, 60, ['help' => 'Used to correct the LMP-based EDD.']),
                    F::date('edd_scan', 'EDD by dating scan', ['help' => 'If a dating scan was done (CRL 8+6 to 13+6 weeks is most accurate).']),
                    F::select('edd_basis', 'Final EDD based on', ['lmp' => 'LMP', 'scan' => 'Dating scan', 'ivf' => 'IVF transfer date']),
                    F::date('edd_final', 'Agreed EDD', ['required' => true]),
                    F::section('Booking observations'),
                    F::number('height_cm', 'Height', 'cm', 120, 210),
                    F::number('weight_kg', 'Weight', 'kg', 30, 250),
                    F::integer('sbp', 'Systolic BP', 'mmHg', 60, 260),
                    F::integer('dbp', 'Diastolic BP', 'mmHg', 30, 160),
                    F::select('urine_protein', 'Urine protein', self::URINE),
                    F::section('Booking investigations'),
                    F::select('blood_group', 'Blood group', ['A', 'B', 'AB', 'O']),
                    F::select('rhesus', 'Rhesus', ['pos' => 'Positive', 'neg' => 'Negative']),
                    F::select('antibodies', 'Antibody screen', ['neg' => 'Negative', 'pos' => 'Positive']),
                    F::number('hb', 'Haemoglobin', 'g/dL', 3, 20),
                    F::select('hb_electrophoresis', 'Hb electrophoresis', ['AA', 'AS', 'AC', 'SS', 'SC', 'Other', 'Pending']),
                    F::select('hiv', 'HIV', ['neg' => 'Negative', 'pos' => 'Positive', 'declined' => 'Declined', 'pending' => 'Pending']),
                    F::select('syphilis', 'Syphilis (VDRL/RPR)', ['neg' => 'Non-reactive', 'pos' => 'Reactive', 'pending' => 'Pending']),
                    F::select('hbsag', 'Hepatitis B (HBsAg)', ['neg' => 'Negative', 'pos' => 'Positive', 'pending' => 'Pending']),
                    F::select('rubella', 'Rubella IgG', ['immune' => 'Immune', 'non_immune' => 'Non-immune', 'pending' => 'Pending']),
                    F::select('urine_culture', 'Urine culture', ['neg' => 'No growth', 'pos' => 'Asymptomatic bacteriuria', 'pending' => 'Pending']),
                    F::number('fasting_glucose', 'Fasting glucose', 'mmol/L', 1, 30),
                    F::section('Risk assessment'),
                    F::checks('risk_factors', 'Risk factors', [
                        'age_40' => 'Age ≥ 40', 'bmi_35' => 'BMI ≥ 35', 'prev_pet' => 'Previous pre-eclampsia', 'chronic_htn' => 'Chronic hypertension',
                        'diabetes' => 'Pre-existing diabetes', 'renal' => 'Renal disease', 'autoimmune' => 'SLE / antiphospholipid',
                        'multiple' => 'Multiple pregnancy', 'prev_cs' => 'Previous caesarean', 'prev_preterm' => 'Previous preterm birth',
                        'sickle' => 'Sickle cell disease', 'vte' => 'Previous VTE', 'smoker' => 'Smoker', 'nullip' => 'Nulliparity',
                        'ivf' => 'IVF pregnancy', 'fhx_pet' => 'Family history of pre-eclampsia',
                    ]),
                    F::radio('aspirin', 'Low-dose aspirin started', ['yes' => 'Yes', 'no' => 'No', 'na' => 'Not indicated']),
                    F::select('care_pathway', 'Care pathway', ['low' => 'Low risk', 'high' => 'High risk / consultant-led']),
                    F::textarea('plan', 'Plan'),
                ],
            ],
            [
                'key' => 'anc_visit', 'title' => 'Antenatal visit',
                'description' => 'Routine antenatal contact. Symphysis-fundal height from 24 weeks.',
                'date_field' => 'visit_date',
                'fields' => [
                    F::date('visit_date', 'Visit date', ['required' => true, 'default' => 'today']),
                    F::date('edd', 'Agreed EDD', ['required' => true, 'default' => 'last:anc_booking.edd_final']),
                    F::number('weight_kg', 'Weight', 'kg', 30, 250),
                    F::integer('sbp', 'Systolic BP', 'mmHg', 60, 260),
                    F::integer('dbp', 'Diastolic BP', 'mmHg', 30, 160),
                    F::select('urine_protein', 'Urine protein', self::URINE),
                    F::select('urine_glucose', 'Urine glucose', self::URINE),
                    F::number('sfh_cm', 'Symphysis-fundal height', 'cm', 10, 50),
                    F::select('lie', 'Fetal lie', ['longitudinal' => 'Longitudinal', 'oblique' => 'Oblique', 'transverse' => 'Transverse', 'unsure' => 'Unsure']),
                    F::select('presentation', 'Presentation', ['cephalic' => 'Cephalic', 'breech' => 'Breech', 'shoulder' => 'Shoulder', 'unsure' => 'Unsure']),
                    F::select('engagement', 'Head palpable (fifths)', ['5/5', '4/5', '3/5', '2/5', '1/5', '0/5']),
                    F::integer('fhr', 'Fetal heart rate', 'bpm', 50, 220),
                    F::select('fetal_movements', 'Fetal movements', ['normal' => 'Normal', 'reduced' => 'Reduced', 'not_yet' => 'Not yet felt']),
                    F::select('oedema', 'Oedema', ['none' => 'None', 'ankle' => 'Ankle', 'generalised' => 'Generalised / facial']),
                    F::checks('warning_symptoms', 'Warning symptoms', [
                        'headache' => 'Severe headache', 'visual' => 'Visual disturbance', 'epigastric' => 'Epigastric pain',
                        'bleeding' => 'Vaginal bleeding', 'fluid' => 'Leaking fluid', 'contractions' => 'Contractions', 'itching' => 'Itching',
                    ]),
                    F::textarea('plan', 'Assessment & plan'),
                ],
            ],
            [
                'key' => 'ob_us', 'title' => 'Obstetric ultrasound',
                'description' => 'Dating, nuchal, anatomy, growth, biophysical profile, cervical length and Doppler.',
                'date_field' => 'scan_date',
                'fields' => [
                    F::date('scan_date', 'Scan date', ['required' => true, 'default' => 'today']),
                    F::select('scan_type', 'Scan type', [
                        'dating' => 'Dating / viability', 'nt' => 'First trimester (NT)', 'anatomy' => 'Anatomy (18–22 weeks)',
                        'growth' => 'Growth', 'bpp' => 'Biophysical profile', 'cervix' => 'Cervical length', 'doppler' => 'Doppler', 'other' => 'Other',
                    ], ['required' => true]),
                    F::select('approach', 'Approach', self::US_APPROACH, ['required' => true]),
                    F::integer('fetuses', 'Number of fetuses', null, 0, 6),
                    F::select('chorionicity', 'Chorionicity', ['na' => 'N/A (singleton)', 'dcda' => 'DCDA', 'mcda' => 'MCDA', 'mcma' => 'MCMA'], ['show_if' => ['fetuses' => ['2', '3', '4', '5', '6']]]),
                    F::radio('cardiac_activity', 'Fetal cardiac activity', ['present' => 'Present', 'absent' => 'Absent']),
                    F::integer('fhr', 'Fetal heart rate', 'bpm', 50, 220),
                    F::section('Gestational age by ultrasound'),
                    F::integer('ga_weeks', 'GA weeks', 'w', 4, 43),
                    F::integer('ga_days', 'GA days', 'd', 0, 6),
                    F::section('Biometry (mm)'),
                    F::number('crl', 'Crown-rump length (CRL)', 'mm', 1, 90),
                    F::number('nt', 'Nuchal translucency (NT)', 'mm', 0.1, 10, ['show_if' => ['scan_type' => ['nt', 'dating']]]),
                    F::number('bpd', 'Biparietal diameter (BPD)', 'mm', 10, 110),
                    F::number('hc', 'Head circumference (HC)', 'mm', 50, 400),
                    F::number('ac', 'Abdominal circumference (AC)', 'mm', 40, 450),
                    F::number('fl', 'Femur length (FL)', 'mm', 5, 90),
                    F::number('efw_entered', 'EFW (from machine)', 'g', 50, 6500, ['help' => 'Leave blank to calculate Hadlock (HC/AC/FL).']),
                    F::select('efw_centile', 'EFW centile band', ['<3' => '< 3rd', '3-10' => '3rd–10th', '10-90' => '10th–90th', '90-97' => '90th–97th', '>97' => '> 97th']),
                    F::section('Liquor, placenta & cervix'),
                    F::number('afi', 'Amniotic fluid index (AFI)', 'cm', 0, 50),
                    F::number('dvp', 'Deepest vertical pocket (DVP)', 'cm', 0, 20),
                    F::select('placenta', 'Placenta site', ['anterior' => 'Anterior', 'posterior' => 'Posterior', 'fundal' => 'Fundal', 'lateral' => 'Lateral', 'low' => 'Low-lying', 'praevia' => 'Praevia']),
                    F::number('placenta_os_mm', 'Lower placental edge to internal os', 'mm', 0, 150),
                    F::number('cervical_length', 'Cervical length', 'mm', 0, 70),
                    F::select('presentation', 'Presentation', ['cephalic' => 'Cephalic', 'breech' => 'Breech', 'transverse' => 'Transverse', 'variable' => 'Variable']),
                    F::section('Biophysical profile (Manning)', 'Each component scores 2 (normal) or 0 (abnormal) over 30 minutes.'),
                    F::score('bpp_breathing', 'Breathing movements', [2 => '≥1 episode ≥30 s', 0 => 'Absent'], ['show_if' => ['scan_type' => ['bpp']]]),
                    F::score('bpp_movement', 'Gross body movements', [2 => '≥3 movements', 0 => '<3'], ['show_if' => ['scan_type' => ['bpp']]]),
                    F::score('bpp_tone', 'Fetal tone', [2 => 'Extension–flexion seen', 0 => 'Absent'], ['show_if' => ['scan_type' => ['bpp']]]),
                    F::score('bpp_liquor', 'Amniotic fluid', [2 => 'DVP ≥ 2 cm', 0 => 'DVP < 2 cm'], ['show_if' => ['scan_type' => ['bpp']]]),
                    F::score('bpp_nst', 'Non-stress test', [2 => 'Reactive', 0 => 'Non-reactive / not done'], ['show_if' => ['scan_type' => ['bpp']]]),
                    F::section('Doppler'),
                    F::number('ua_pi', 'Umbilical artery PI', null, 0, 5),
                    F::select('ua_edf', 'Umbilical artery EDF', ['present' => 'Present', 'absent' => 'Absent (AEDF)', 'reversed' => 'Reversed (REDF)']),
                    F::number('mca_pi', 'Middle cerebral artery PI', null, 0, 5),
                    F::section('Findings'),
                    F::textarea('anatomy', 'Anatomy / anomalies'),
                    F::textarea('impression', 'Impression', ['required' => true]),
                    F::textarea('recommendation', 'Recommendation'),
                ],
            ],
            [
                'key' => 'gyn_us', 'title' => 'Pelvic (gynaecological) ultrasound',
                'description' => 'Transabdominal or transvaginal pelvic scan: uterus, endometrium, fibroids (FIGO), ovaries, adnexa (O-RADS), IUD.',
                'date_field' => 'scan_date',
                'fields' => [
                    F::date('scan_date', 'Scan date', ['required' => true, 'default' => 'today']),
                    F::select('approach', 'Approach', self::US_APPROACH, ['required' => true]),
                    F::text('indication', 'Indication'),
                    F::select('menopausal', 'Menopausal status', ['pre' => 'Premenopausal', 'post' => 'Postmenopausal', 'peri' => 'Perimenopausal']),
                    F::integer('cycle_day', 'Cycle day', null, 1, 120),
                    F::radio('chaperone_present', 'Chaperone present (TV/TR)', ['yes' => 'Yes', 'no' => 'No', 'declined' => 'Declined by patient'], ['show_if' => ['approach' => ['transvaginal', 'ta_tv', 'transrectal']]]),
                    F::text('chaperone_name', 'Chaperone name', ['show_if' => ['approach' => ['transvaginal', 'ta_tv', 'transrectal']]]),
                    F::section('Uterus'),
                    F::select('uterus_position', 'Position', ['av' => 'Anteverted', 'rv' => 'Retroverted', 'axial' => 'Axial']),
                    F::select('uterus_flexion', 'Flexion', ['anteflexed' => 'Anteflexed', 'retroflexed' => 'Retroflexed']),
                    F::number('uterus_l', 'Length', 'mm', 10, 250),
                    F::number('uterus_ap', 'AP', 'mm', 5, 200),
                    F::number('uterus_w', 'Width', 'mm', 5, 200),
                    F::select('myometrium', 'Myometrium', ['homogeneous' => 'Homogeneous', 'heterogeneous' => 'Heterogeneous', 'adenomyosis' => 'Features of adenomyosis']),
                    F::repeater('fibroids', 'Fibroids', [
                        F::select('location', 'Location', ['anterior' => 'Anterior', 'posterior' => 'Posterior', 'fundal' => 'Fundal', 'left' => 'Left lateral', 'right' => 'Right lateral', 'cervical' => 'Cervical']),
                        F::score('figo', 'FIGO type', [
                            0 => 'Pedunculated intracavitary', 1 => 'Submucosal <50% intramural', 2 => 'Submucosal ≥50% intramural',
                            3 => 'Contacts endometrium', 4 => 'Intramural', 5 => 'Subserosal ≥50% intramural',
                            6 => 'Subserosal <50% intramural', 7 => 'Pedunculated subserosal', 8 => 'Other (cervical, parasitic)',
                        ]),
                        F::number('d1', 'Size 1', 'mm', 1, 300),
                        F::number('d2', 'Size 2', 'mm', 1, 300),
                        F::number('d3', 'Size 3', 'mm', 1, 300),
                    ]),
                    F::section('Endometrium'),
                    F::number('endometrium_mm', 'Endometrial thickness (double layer)', 'mm', 0, 40),
                    F::select('endometrium_pattern', 'Appearance', ['trilaminar' => 'Trilaminar', 'echogenic' => 'Homogeneous echogenic', 'thin' => 'Thin / linear', 'irregular' => 'Irregular / heterogeneous', 'fluid' => 'Fluid in cavity', 'not_seen' => 'Not clearly seen']),
                    F::select('endometrial_lesion', 'Focal lesion', ['none' => 'None', 'polyp' => 'Suspected polyp', 'other' => 'Other focal lesion']),
                    F::select('iud', 'Intrauterine device', ['none' => 'None', 'correct' => 'Present — correctly sited (fundal)', 'low' => 'Present — low-lying', 'cervical' => 'Present — in cervix', 'embedded' => 'Present — embedded / malpositioned', 'not_seen' => 'Expected but not seen']),
                    F::section('Right ovary'),
                    F::radio('ro_seen', 'Visualised', ['yes' => 'Yes', 'no' => 'No', 'absent' => 'Surgically absent']),
                    F::number('ro_l', 'Length', 'mm', 1, 200), F::number('ro_w', 'Width', 'mm', 1, 200), F::number('ro_h', 'Height', 'mm', 1, 200),
                    F::integer('ro_afc', 'Antral follicles (2–9 mm)', null, 0, 100),
                    F::number('ro_dominant', 'Dominant follicle', 'mm', 0, 60),
                    F::section('Left ovary'),
                    F::radio('lo_seen', 'Visualised', ['yes' => 'Yes', 'no' => 'No', 'absent' => 'Surgically absent']),
                    F::number('lo_l', 'Length', 'mm', 1, 200), F::number('lo_w', 'Width', 'mm', 1, 200), F::number('lo_h', 'Height', 'mm', 1, 200),
                    F::integer('lo_afc', 'Antral follicles (2–9 mm)', null, 0, 100),
                    F::number('lo_dominant', 'Dominant follicle', 'mm', 0, 60),
                    F::section('Adnexal lesions (O-RADS US v2022)'),
                    F::repeater('adnexal', 'Adnexal lesions', [
                        F::side('side', 'Side'),
                        F::select('type', 'Lesion type', [
                            'simple' => 'Simple cyst', 'haemorrhagic' => 'Typical haemorrhagic cyst', 'dermoid' => 'Typical dermoid',
                            'endometrioma' => 'Typical endometrioma', 'paraovarian' => 'Paraovarian cyst', 'hydrosalpinx' => 'Hydrosalpinx',
                            'unilocular' => 'Unilocular, irregular wall', 'multilocular' => 'Multilocular cyst', 'solid_comp' => 'Cyst with solid component', 'solid' => 'Solid lesion',
                        ]),
                        F::number('max_mm', 'Max diameter', 'mm', 1, 400),
                        F::select('colour_score', 'Colour score', ['1' => '1 No flow', '2' => '2 Minimal', '3' => '3 Moderate', '4' => '4 Very strong']),
                        F::score('orads', 'O-RADS category', [0 => 'Incomplete', 1 => 'Normal ovary', 2 => 'Almost certainly benign (<1%)', 3 => 'Low risk (1–<10%)', 4 => 'Intermediate (10–<50%)', 5 => 'High risk (≥50%)']),
                    ]),
                    F::select('free_fluid', 'Free fluid', ['none' => 'None', 'small' => 'Small (physiological)', 'moderate' => 'Moderate', 'large' => 'Large / ascites']),
                    F::section('Conclusion'),
                    F::textarea('impression', 'Impression', ['required' => true]),
                    F::textarea('recommendation', 'Recommendation'),
                ],
            ],
            [
                'key' => 'contraception', 'title' => 'Contraception & LARC',
                'description' => 'Method choice with UKMEC category, counselling, and LARC insertion/removal details.',
                'date_field' => 'start_date',
                'fields' => [
                    F::select('action', 'Action', ['start' => 'Start / switch method', 'continue' => 'Continue / review', 'insert' => 'LARC insertion', 'remove' => 'LARC removal', 'replace' => 'LARC replacement', 'stop' => 'Stop'], ['required' => true]),
                    F::select('method', 'Method', [
                        'coc' => 'Combined pill (COC)', 'patch' => 'Combined patch', 'ring' => 'Vaginal ring', 'pop' => 'Progestogen-only pill',
                        'dmpa' => 'Injectable (DMPA)', 'implant' => 'Implant', 'cu_iud' => 'Copper IUD', 'lng_ius' => 'Hormonal IUD (LNG-IUS)',
                        'condom' => 'Condoms', 'diaphragm' => 'Diaphragm', 'fam' => 'Fertility awareness', 'sterilisation' => 'Sterilisation',
                        'ec_lng' => 'Emergency — levonorgestrel', 'ec_upa' => 'Emergency — ulipristal', 'ec_iud' => 'Emergency — Cu-IUD',
                    ], ['required' => true]),
                    F::date('start_date', 'Start / procedure date', ['required' => true, 'default' => 'today']),
                    F::select('ukmec', 'UKMEC category for this method', ['1' => '1 — No restriction', '2' => '2 — Benefits generally outweigh risks', '3' => '3 — Risks generally outweigh benefits', '4' => '4 — Unacceptable health risk']),
                    F::text('ukmec_conditions', 'Conditions considered (UKMEC)'),
                    F::radio('pregnancy_excluded', 'Pregnancy reasonably excluded', ['yes' => 'Yes', 'no' => 'No', 'test' => 'Pregnancy test negative']),
                    F::integer('sbp', 'Systolic BP', 'mmHg', 60, 260),
                    F::integer('dbp', 'Diastolic BP', 'mmHg', 30, 160),
                    F::number('bmi', 'BMI', 'kg/m²', 10, 80),
                    F::checks('counselling', 'Counselling given', [
                        'efficacy' => 'Efficacy', 'side_effects' => 'Side effects / bleeding pattern', 'sti' => 'STI protection (condoms)',
                        'missed' => 'Missed pill / late injection rules', 'risks' => 'Risks (VTE, perforation, expulsion)', 'return' => 'Return to fertility', 'leaflet' => 'Written information',
                    ]),
                    F::section('LARC procedure', 'Implant / IUD insertion or removal.'),
                    F::text('device', 'Device / brand', ['show_if' => ['method' => ['implant', 'cu_iud', 'lng_ius', 'ec_iud']]]),
                    F::text('lot', 'Lot / batch number', ['show_if' => ['method' => ['implant', 'cu_iud', 'lng_ius', 'ec_iud']]]),
                    F::date('expiry', 'Device expiry date', ['show_if' => ['method' => ['implant', 'cu_iud', 'lng_ius', 'ec_iud']]]),
                    F::radio('consent', 'Consent obtained', ['verbal' => 'Verbal', 'written' => 'Written'], ['show_if' => ['action' => ['insert', 'remove', 'replace']]]),
                    F::text('chaperone', 'Chaperone', ['show_if' => ['method' => ['cu_iud', 'lng_ius', 'ec_iud']]]),
                    F::select('implant_arm', 'Implant arm', ['left' => 'Left (non-dominant)', 'right' => 'Right'], ['show_if' => ['method' => ['implant']]]),
                    F::text('analgesia', 'Local anaesthetic / analgesia', ['show_if' => ['action' => ['insert', 'remove', 'replace']]]),
                    F::number('sound_cm', 'Uterine sound length', 'cm', 3, 12, ['show_if' => ['method' => ['cu_iud', 'lng_ius', 'ec_iud']]]),
                    F::number('threads_cm', 'Threads trimmed to', 'cm', 0, 6, ['show_if' => ['method' => ['cu_iud', 'lng_ius', 'ec_iud']]]),
                    F::select('ease', 'Procedure', ['easy' => 'Uncomplicated', 'difficult' => 'Difficult', 'failed' => 'Failed'], ['show_if' => ['action' => ['insert', 'remove', 'replace']]]),
                    F::textarea('complications', 'Complications', ['show_if' => ['action' => ['insert', 'remove', 'replace']]]),
                    F::section('Follow-up'),
                    F::date('next_due', 'Next injection / review / removal due'),
                    F::textarea('notes', 'Notes'),
                ],
            ],
            [
                'key' => 'cervical', 'title' => 'Cervical screening & colposcopy',
                'description' => 'HPV / cytology (Bethesda), colposcopy, histology and treatment.',
                'date_field' => 'test_date',
                'fields' => [
                    F::date('test_date', 'Date', ['required' => true, 'default' => 'today']),
                    F::select('test_type', 'Test', ['hpv' => 'Primary HPV', 'lbc' => 'Liquid-based cytology', 'pap' => 'Conventional Pap', 'cotest' => 'HPV + cytology co-test', 'colposcopy' => 'Colposcopy only']),
                    F::select('hpv', 'HPV result', ['neg' => 'Negative', 'pos_16_18' => 'Positive — HPV 16/18', 'pos_other' => 'Positive — other high-risk', 'pending' => 'Pending', 'nd' => 'Not done']),
                    F::select('cytology', 'Cytology (Bethesda)', [
                        'nilm' => 'NILM', 'ascus' => 'ASC-US', 'asch' => 'ASC-H', 'lsil' => 'LSIL', 'hsil' => 'HSIL',
                        'agc' => 'AGC', 'ais' => 'AIS', 'scc' => 'Squamous cell carcinoma', 'unsat' => 'Unsatisfactory', 'pending' => 'Pending', 'nd' => 'Not done',
                    ]),
                    F::section('Colposcopy'),
                    F::select('tz_type', 'Transformation zone', ['1' => 'Type 1', '2' => 'Type 2', '3' => 'Type 3']),
                    F::select('colpo_impression', 'Colposcopic impression', ['normal' => 'Normal', 'low' => 'Low grade', 'high' => 'High grade', 'invasion' => 'Suspicious for invasion']),
                    F::radio('biopsy', 'Biopsy taken', ['yes' => 'Yes', 'no' => 'No']),
                    F::select('histology', 'Histology', ['normal' => 'No CIN', 'cin1' => 'CIN 1 / LSIL', 'cin2' => 'CIN 2', 'cin3' => 'CIN 3', 'cgin' => 'CGIN / AIS', 'invasive' => 'Invasive carcinoma', 'pending' => 'Pending']),
                    F::select('treatment', 'Treatment', ['none' => 'None', 'lletz' => 'LLETZ / LEEP', 'cold_coag' => 'Thermal ablation', 'cryo' => 'Cryotherapy', 'cone' => 'Cone biopsy', 'referral' => 'Oncology referral']),
                    F::date('next_due', 'Next screening / test of cure due'),
                    F::textarea('notes', 'Notes'),
                ],
            ],
            [
                'key' => 'gyn_procedure', 'title' => 'Gynaecological procedure',
                'date_field' => 'procedure_date',
                'fields' => [
                    F::date('procedure_date', 'Date', ['required' => true, 'default' => 'today']),
                    F::select('procedure', 'Procedure', [
                        'endometrial_biopsy' => 'Endometrial (pipelle) biopsy', 'hysteroscopy' => 'Hysteroscopy', 'd_and_c' => 'D&C / evacuation',
                        'mva' => 'Manual vacuum aspiration', 'polypectomy' => 'Polypectomy', 'bartholin' => 'Bartholin marsupialisation',
                        'pessary' => 'Ring / pessary fitting', 'laparoscopy' => 'Laparoscopy', 'myomectomy' => 'Myomectomy',
                        'hysterectomy' => 'Hysterectomy', 'cystectomy' => 'Ovarian cystectomy', 'other' => 'Other',
                    ], ['required' => true]),
                    F::text('indication', 'Indication'),
                    F::radio('consent', 'Consent', ['written' => 'Written', 'verbal' => 'Verbal']),
                    F::select('anaesthesia', 'Anaesthesia', ['none' => 'None', 'local' => 'Local', 'sedation' => 'Sedation', 'regional' => 'Regional', 'general' => 'General']),
                    F::textarea('findings', 'Findings', ['required' => true]),
                    F::text('specimens', 'Specimens sent'),
                    F::integer('ebl_ml', 'Estimated blood loss', 'mL', 0, 10000),
                    F::textarea('complications', 'Complications'),
                    F::textarea('plan', 'Post-procedure plan'),
                ],
            ],
            [
                'key' => 'postnatal', 'title' => 'Postnatal check',
                'date_field' => 'check_date',
                'fields' => [
                    F::date('check_date', 'Check date', ['required' => true, 'default' => 'today']),
                    F::date('delivery_date', 'Delivery date'),
                    F::select('mode', 'Mode of delivery', ['svd' => 'Spontaneous vaginal', 'assisted' => 'Assisted vaginal', 'elcs' => 'Elective caesarean', 'emcs' => 'Emergency caesarean']),
                    F::integer('sbp', 'Systolic BP', 'mmHg', 60, 260),
                    F::integer('dbp', 'Diastolic BP', 'mmHg', 30, 160),
                    F::select('uterus', 'Uterine involution', ['normal' => 'Normal', 'subinvolution' => 'Subinvolution', 'tender' => 'Tender']),
                    F::select('lochia', 'Lochia', ['normal' => 'Normal', 'heavy' => 'Heavy', 'offensive' => 'Offensive']),
                    F::select('wound', 'Perineum / wound', ['healed' => 'Healed / healing', 'infected' => 'Infected', 'dehisced' => 'Breakdown', 'na' => 'N/A']),
                    F::select('feeding', 'Infant feeding', ['exclusive' => 'Exclusive breastfeeding', 'mixed' => 'Mixed', 'formula' => 'Formula']),
                    F::integer('epds', 'Edinburgh Postnatal Depression Scale total', null, 0, 30),
                    F::integer('epds_q10', 'EPDS item 10 (self-harm)', null, 0, 3),
                    F::select('contraception', 'Contraception plan', ['discussed' => 'Discussed — method chosen', 'undecided' => 'Undecided', 'declined' => 'Declined']),
                    F::textarea('notes', 'Notes'),
                ],
            ],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'sfh', 'title' => 'Symphysis-fundal height vs gestation', 'form' => 'anc_visit',
             'x' => ['computed' => 'ga_weeks_num'], 'x_type' => 'linear', 'x_label' => 'Gestation (weeks)', 'x_min' => 20, 'x_max' => 42,
             'series' => [['field' => 'sfh_cm', 'label' => 'SFH (cm)']], 'unit' => 'cm',
             'reference' => ['type' => 'sfh'],
             'note' => 'Reference band: SFH in cm ≈ gestation in weeks ± 2 cm (20–36 weeks). Use national/customised charts where available.'],
            ['key' => 'anc_bp', 'title' => 'Blood pressure in pregnancy', 'form' => 'anc_visit', 'unit' => 'mmHg',
             'series' => [['field' => 'sbp', 'label' => 'Systolic'], ['field' => 'dbp', 'label' => 'Diastolic']],
             'bands' => [['from' => 140, 'to' => 260, 'label' => 'Hypertensive', 'color' => 'rgba(220,38,38,0.07)']]],
            ['key' => 'anc_weight', 'title' => 'Weight in pregnancy', 'form' => 'anc_visit', 'unit' => 'kg',
             'series' => [['field' => 'weight_kg', 'label' => 'Weight']]],
            ['key' => 'efw', 'title' => 'Estimated fetal weight', 'form' => 'ob_us', 'unit' => 'g',
             'x' => ['computed' => 'ga_us_weeks'], 'x_type' => 'linear', 'x_label' => 'Gestation (weeks)',
             'series' => [['computed' => 'efw', 'label' => 'EFW (g)']]],
            ['key' => 'endometrium', 'title' => 'Endometrial thickness', 'form' => 'gyn_us', 'unit' => 'mm',
             'series' => [['field' => 'endometrium_mm', 'label' => 'Endometrium']]],
            ['key' => 'follicles', 'title' => 'Dominant follicle tracking', 'form' => 'gyn_us', 'unit' => 'mm',
             'series' => [['field' => 'ro_dominant', 'label' => 'Right ovary'], ['field' => 'lo_dominant', 'label' => 'Left ovary']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        switch ($formKey) {
            case 'history':
                if (isset($d['gravida'])) {
                    $out[] = self::result('gp', 'Obstetric summary', 'G' . (int) $d['gravida'] . ' P' . (int) ($d['para'] ?? 0)
                        . '+' . ((int) ($d['miscarriages'] ?? 0) + (int) ($d['terminations'] ?? 0) + (int) ($d['ectopics'] ?? 0)));
                }
                break;

            case 'anc_booking':
                if (!empty($d['lmp'])) {
                    $cycle = (int) ($d['cycle_length'] ?? 28);
                    $edd = Carbon::parse($d['lmp'])->addDays(280 + ($cycle - 28));
                    $out[] = self::result('edd_lmp', 'EDD by LMP (Naegele, cycle-adjusted)', $edd->format('d M Y'));
                    if (!empty($d['edd_scan'])) {
                        $diff = abs($edd->diffInDays(Carbon::parse($d['edd_scan']), false));
                        $out[] = self::result('edd_diff', 'LMP vs scan EDD difference', (int) $diff, $diff > 7 ? 'Check ACOG redating thresholds' : null, $diff > 7 ? 'warn' : 'normal', 'days');
                    }
                }
                if (!empty($d['edd_final'])) {
                    $out[] = self::result('ga_booking', 'Gestation at booking', self::gaText($d['edd_final'], $d['booking_date'] ?? null));
                }
                if ($b = self::bmi($d)) $out[] = $b;
                if (($d['rhesus'] ?? null) === 'neg') $out[] = self::result('rh', 'Rhesus negative', 'Anti-D prophylaxis pathway', null, 'warn');
                if (($h = self::n($d, 'hb')) !== null && $h < 11) $out[] = self::result('anaemia', 'Anaemia', $h . ' g/dL', 'Hb < 11 g/dL in pregnancy', 'warn');
                foreach (['hiv' => 'HIV positive', 'syphilis' => 'Syphilis reactive', 'hbsag' => 'Hepatitis B positive'] as $k => $label) {
                    if (($d[$k] ?? null) === 'pos') $out[] = self::result($k, $label, 'Yes', 'Specialist pathway', 'alert');
                }
                if ($bp = self::bpCheck($d)) $out[] = $bp;
                break;

            case 'anc_visit':
                if (!empty($d['edd'])) {
                    $gaDays = self::gaDays($d['edd'], $d['visit_date'] ?? null);
                    $out[] = self::result('ga', 'Gestation', self::gaText($d['edd'], $d['visit_date'] ?? null));
                    $out[] = ['key' => 'ga_weeks_num', 'label' => 'GA (weeks, decimal)', 'value' => round($gaDays / 7, 2), 'hidden' => true, 'level' => 'normal'];
                    $sfh = self::n($d, 'sfh_cm');
                    $w = $gaDays / 7;
                    if ($sfh !== null && $w >= 20 && $w <= 36) {
                        $delta = $sfh - $w;
                        $level = abs($delta) > 2 ? 'warn' : 'normal';
                        $interp = $delta < -2 ? 'Smaller than dates — consider growth scan' : ($delta > 2 ? 'Larger than dates — consider scan' : 'Consistent with dates');
                        $out[] = self::result('sfh_check', 'SFH vs gestation', sprintf('%+.1f', $delta), $interp, $level, 'cm');
                    }
                }
                if ($bp = self::bpCheck($d)) $out[] = $bp;
                $prot = $d['urine_protein'] ?? null;
                if (in_array($prot, ['2', '3', '4'], true)) $out[] = self::result('proteinuria', 'Proteinuria', self::URINE[$prot], 'Assess for pre-eclampsia', 'alert');
                if (($d['fetal_movements'] ?? null) === 'reduced') $out[] = self::result('rfm', 'Reduced fetal movements', 'Yes', 'Same-day CTG/assessment', 'alert');
                if (!empty($d['warning_symptoms'])) $out[] = self::result('warning', 'Warning symptoms reported', count($d['warning_symptoms']), null, 'alert');
                break;

            case 'ob_us':
                $efw = self::n($d, 'efw_entered');
                $method = 'from machine';
                if ($efw === null && ($hc = self::n($d, 'hc')) && ($ac = self::n($d, 'ac')) && ($fl = self::n($d, 'fl'))) {
                    // Hadlock 1985 (HC, AC, FL in cm): log10 EFW = 1.326 − 0.00326·AC·FL + 0.0107·HC + 0.0438·AC + 0.158·FL
                    [$hc, $ac, $fl] = [$hc / 10, $ac / 10, $fl / 10];
                    $efw = 10 ** (1.326 - 0.00326 * $ac * $fl + 0.0107 * $hc + 0.0438 * $ac + 0.158 * $fl);
                    $method = 'Hadlock HC/AC/FL';
                }
                if ($efw !== null) $out[] = self::result('efw', 'Estimated fetal weight', (int) round($efw), $method, in_array($d['efw_centile'] ?? '', ['<3', '3-10'], true) ? 'warn' : 'normal', 'g');
                if (isset($d['ga_weeks'])) {
                    $gaDays = (int) $d['ga_weeks'] * 7 + (int) ($d['ga_days'] ?? 0);
                    $out[] = self::result('ga_us', 'Gestation by scan', ((int) $d['ga_weeks']) . '+' . ((int) ($d['ga_days'] ?? 0)) . ' weeks');
                    $out[] = ['key' => 'ga_us_weeks', 'label' => 'GA by scan (weeks)', 'value' => round($gaDays / 7, 2), 'hidden' => true, 'level' => 'normal'];
                    if (!empty($d['scan_date'])) {
                        $out[] = self::result('edd_us', 'EDD by this scan', Carbon::parse($d['scan_date'])->addDays(280 - $gaDays)->format('d M Y'));
                    }
                }
                $bppKeys = ['bpp_breathing', 'bpp_movement', 'bpp_tone', 'bpp_liquor', 'bpp_nst'];
                $bppPartial = self::sum($d, array_slice($bppKeys, 0, 4));
                if ($bppPartial !== null) {
                    $total = self::sum($d, $bppKeys) ?? $bppPartial;
                    $max = isset($d['bpp_nst']) ? 10 : 8;
                    [$i, $l] = $max === 10
                        ? self::band($total, [[5, 'Abnormal — consider delivery', 'alert'], [8, 'Equivocal — repeat', 'warn'], [null, 'Normal', 'normal']])
                        : self::band($total, [[6, 'Abnormal', 'alert'], [8, 'Equivocal', 'warn'], [null, 'Normal', 'normal']]);
                    $out[] = self::result('bpp', 'Biophysical profile', $total . '/' . $max, $i, $l);
                }
                if (($afi = self::n($d, 'afi')) !== null) {
                    [$i, $l] = self::band($afi, [[5, 'Oligohydramnios', 'alert'], [24.01, 'Normal', 'normal'], [null, 'Polyhydramnios', 'warn']]);
                    $out[] = self::result('afi', 'AFI', $afi, $i, $l, 'cm');
                } elseif (($dvp = self::n($d, 'dvp')) !== null) {
                    [$i, $l] = self::band($dvp, [[2, 'Oligohydramnios', 'alert'], [8.01, 'Normal', 'normal'], [null, 'Polyhydramnios', 'warn']]);
                    $out[] = self::result('dvp', 'DVP', $dvp, $i, $l, 'cm');
                }
                if (($cl = self::n($d, 'cervical_length')) !== null && $cl < 25) $out[] = self::result('short_cx', 'Short cervix', $cl, '< 25 mm', 'alert', 'mm');
                if (($nt = self::n($d, 'nt')) !== null && $nt >= 3.5) $out[] = self::result('nt', 'Increased NT', $nt, '≥ 3.5 mm — offer counselling / further testing', 'alert', 'mm');
                if (in_array($d['ua_edf'] ?? null, ['absent', 'reversed'], true)) $out[] = self::result('ua', 'Umbilical artery EDF', $d['ua_edf'], 'Urgent obstetric review', 'alert');
                if (in_array($d['placenta'] ?? null, ['low', 'praevia'], true)) $out[] = self::result('placenta', 'Placenta', $d['placenta'] === 'praevia' ? 'Praevia' : 'Low-lying', 'Rescan at 32 weeks', 'warn');
                if (($fhr = self::n($d, 'fhr')) !== null && ($fhr < 110 || $fhr > 160)) $out[] = self::result('fhr', 'Fetal heart rate', (int) $fhr, 'Outside 110–160 bpm', 'warn', 'bpm');
                break;

            case 'gyn_us':
                foreach (['ro' => 'Right', 'lo' => 'Left'] as $p => $side) {
                    if (($l = self::n($d, "{$p}_l")) && ($w = self::n($d, "{$p}_w")) && ($h = self::n($d, "{$p}_h"))) {
                        $vol = 0.523 * $l * $w * $h / 1000; // ellipsoid, mm³ → mL
                        $out[] = self::result("{$p}_vol", "$side ovarian volume", round($vol, 1), $vol > 10 ? '> 10 mL' : null, $vol > 10 ? 'warn' : 'normal', 'mL');
                    }
                }
                $afc = self::sum($d, ['ro_afc', 'lo_afc'], true);
                if ($afc !== null) $out[] = self::result('afc', 'Total antral follicle count', (int) $afc);
                if (($l = self::n($d, 'uterus_l')) && ($ap = self::n($d, 'uterus_ap')) && ($w = self::n($d, 'uterus_w'))) {
                    $out[] = self::result('uterus_vol', 'Uterine volume', round(0.523 * $l * $ap * $w / 1000, 1), null, 'normal', 'mL');
                }
                if (($e = self::n($d, 'endometrium_mm')) !== null && ($d['menopausal'] ?? null) === 'post' && $e > 4) {
                    $out[] = self::result('pmb_endo', 'Endometrium (postmenopausal)', $e, '> 4 mm — consider sampling', 'alert', 'mm');
                }
                $maxOrads = null;
                foreach ($d['adnexal'] ?? [] as $lesion) {
                    if (isset($lesion['orads'])) $maxOrads = max($maxOrads ?? 0, (int) $lesion['orads']);
                }
                if ($maxOrads !== null) {
                    $mgmt = [
                        0 => ['Incomplete — repeat or alternative imaging', 'warn'],
                        1 => ['Normal — no follow-up', 'normal'],
                        2 => ['Almost certainly benign — follow size-based guidance', 'normal'],
                        3 => ['Low risk — gynaecology review; consider specialist US or MRI', 'warn'],
                        4 => ['Intermediate risk — specialist US/MRI and gynaecology / gyn-oncology', 'alert'],
                        5 => ['High risk — refer to gynaecological oncology', 'alert'],
                    ][$maxOrads];
                    $out[] = self::result('orads', 'Highest O-RADS category', $maxOrads, $mgmt[0], $mgmt[1]);
                }
                if (in_array($d['iud'] ?? null, ['low', 'cervical', 'embedded', 'not_seen'], true)) $out[] = self::result('iud', 'IUD position', 'Abnormal', 'Review contraception / removal', 'alert');
                if (!empty($d['fibroids'])) $out[] = self::result('fibroids', 'Fibroids', count($d['fibroids']));
                break;

            case 'contraception':
                if (($d['method'] ?? null) === 'dmpa' && !empty($d['start_date'])) {
                    $out[] = self::result('dmpa_due', 'Next DMPA injection due', Carbon::parse($d['start_date'])->addWeeks(13)->format('d M Y'), 'Every 13 weeks');
                }
                if (isset($d['ukmec']) && (int) $d['ukmec'] >= 3) {
                    $out[] = self::result('ukmec', 'UKMEC category', (int) $d['ukmec'], (int) $d['ukmec'] === 4 ? 'Unacceptable risk — do not use' : 'Specialist judgement required', (int) $d['ukmec'] === 4 ? 'alert' : 'warn');
                }
                if (($d['pregnancy_excluded'] ?? null) === 'no') $out[] = self::result('preg', 'Pregnancy not excluded', 'Yes', 'Consider bridging / pregnancy test', 'warn');
                if ($bp = self::bpCheck($d)) $out[] = $bp;
                break;

            case 'cervical':
                $high = in_array($d['cytology'] ?? null, ['asch', 'hsil', 'agc', 'ais', 'scc'], true)
                    || in_array($d['histology'] ?? null, ['cin2', 'cin3', 'cgin', 'invasive'], true)
                    || in_array($d['colpo_impression'] ?? null, ['high', 'invasion'], true);
                $hpvPos = in_array($d['hpv'] ?? null, ['pos_16_18', 'pos_other'], true);
                if ($high) $out[] = self::result('cx_risk', 'Result', 'High grade / suspicious', 'Colposcopy / treatment pathway', 'alert');
                elseif ($hpvPos || in_array($d['cytology'] ?? null, ['ascus', 'lsil'], true)) $out[] = self::result('cx_risk', 'Result', 'Abnormal — low grade / HPV+', 'Follow screening programme triage', 'warn');
                elseif (($d['cytology'] ?? null) === 'unsat') $out[] = self::result('cx_risk', 'Result', 'Unsatisfactory', 'Repeat sample', 'warn');
                elseif (($d['hpv'] ?? null) === 'neg' || ($d['cytology'] ?? null) === 'nilm') $out[] = self::result('cx_risk', 'Result', 'Normal / negative');
                break;

            case 'postnatal':
                if (($e = self::n($d, 'epds')) !== null) {
                    [$i, $l] = self::band($e, [[10, 'Low likelihood of depression', 'normal'], [13, 'Possible depression — rescreen', 'warn'], [null, 'Probable depression — assess', 'alert']]);
                    $out[] = self::result('epds', 'EPDS', (int) $e, $i, $l);
                }
                if ((self::n($d, 'epds_q10') ?? 0) > 0) $out[] = self::result('epds_q10', 'Self-harm thoughts (EPDS item 10)', 'Positive', 'Urgent safety assessment', 'alert');
                if ($bp = self::bpCheck($d)) $out[] = $bp;
                break;
        }
        return $out;
    }

    private static function bpCheck(array $d): ?array
    {
        $s = self::n($d, 'sbp'); $di = self::n($d, 'dbp');
        if ($s === null || $di === null) return null;
        if ($s >= 160 || $di >= 110) return self::result('bp', 'Blood pressure', "$s/$di", 'Severe hypertension — urgent review', 'alert', 'mmHg');
        if ($s >= 140 || $di >= 90) return self::result('bp', 'Blood pressure', "$s/$di", 'Hypertension', 'warn', 'mmHg');
        return self::result('bp', 'Blood pressure', "$s/$di", 'Normal', 'normal', 'mmHg');
    }

    private static function gaDays(string $edd, ?string $on): int
    {
        $on = $on ? Carbon::parse($on) : Carbon::today();
        return 280 - (int) $on->diffInDays(Carbon::parse($edd), false);
    }

    private static function gaText(string $edd, ?string $on): string
    {
        $days = self::gaDays($edd, $on);
        return $days < 0 ? 'Before LMP' : intdiv($days, 7) . '+' . ($days % 7) . ' weeks';
    }
}
