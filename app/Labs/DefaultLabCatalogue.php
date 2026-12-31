<?php

namespace App\Labs;

/**
 * The starting lab test list for a medical centre in Trinidad and Tobago: what local centres
 * routinely order given the national disease profile (diabetes, hypertension, kidney disease),
 * antenatal care, and infections that are endemic or seasonal here (dengue, leptospirosis,
 * chikungunya, Zika).
 *
 * Reference ranges are typical adult values for guidance only; each lab's report carries its
 * own ranges, and centres can edit them. Prices start at zero ("price not set") because lab
 * prices vary by centre and partner lab: each centre enters its own.
 *
 * Every test starts as an outside-lab test except simple point-of-care tests most centres do
 * themselves (finger-prick glucose, urine dipstick, urine pregnancy test). Centres switch any
 * test between "in-house" and "outside lab" in Settings → Lab tests & prices.
 */
class DefaultLabCatalogue
{
    public const CATEGORIES = [
        'HAEM' => 'Haematology',
        'CHEM' => 'Chemistry',
        'DIAB' => 'Diabetes',
        'LIPID' => 'Lipids and cardiac',
        'ENDO' => 'Hormones and endocrine',
        'SERO' => 'Infectious disease and serology',
        'URINE' => 'Urine',
        'STOOL' => 'Stool',
        'MICRO' => 'Microbiology and cultures',
        'CYTO' => 'Cytology and women\'s health',
        'TUMOUR' => 'Tumour markers',
        'POC' => 'Point of care',
    ];

    /**
     * code => [name, category, specimen, container, unit, low, high, range text, fasting, turnaround hours, in-house]
     */
    public const TESTS = [
        // Haematology
        'FBC' => ['Full blood count (CBC)', 'HAEM', 'Blood', 'EDTA (purple)', null, null, null, 'See report for each index', false, 24, false],
        'HB' => ['Haemoglobin', 'HAEM', 'Blood', 'EDTA (purple)', 'g/dL', '12.0', '17.5', 'Women 12.0–15.5, men 13.5–17.5', false, 24, false],
        'ESR' => ['Erythrocyte sedimentation rate (ESR)', 'HAEM', 'Blood', 'EDTA (purple)', 'mm/hr', '0', '20', null, false, 24, false],
        'RETIC' => ['Reticulocyte count', 'HAEM', 'Blood', 'EDTA (purple)', '%', '0.5', '2.5', null, false, 24, false],
        'FILM' => ['Peripheral blood film', 'HAEM', 'Blood', 'EDTA (purple)', null, null, null, null, false, 48, false],
        'SICKLE' => ['Sickle cell screen', 'HAEM', 'Blood', 'EDTA (purple)', null, null, null, 'Negative', false, 24, false],
        'HBELEC' => ['Haemoglobin electrophoresis', 'HAEM', 'Blood', 'EDTA (purple)', null, null, null, 'HbA pattern', false, 72, false],
        'G6PD' => ['G6PD screen', 'HAEM', 'Blood', 'EDTA (purple)', null, null, null, 'Normal activity', false, 48, false],
        'GROUP' => ['Blood group and Rh', 'HAEM', 'Blood', 'EDTA (purple)', null, null, null, null, false, 24, false],
        'ABSCR' => ['Antibody screen', 'HAEM', 'Blood', 'EDTA (purple)', null, null, null, 'Negative', false, 48, false],
        'PTINR' => ['Prothrombin time / INR', 'HAEM', 'Blood', 'Citrate (blue)', 'INR', '0.8', '1.2', 'On warfarin: usually 2.0–3.0', false, 24, false],
        'APTT' => ['Activated partial thromboplastin time (APTT)', 'HAEM', 'Blood', 'Citrate (blue)', 'seconds', '25', '35', null, false, 24, false],
        'DDIMER' => ['D-dimer', 'HAEM', 'Blood', 'Citrate (blue)', 'mg/L FEU', '0', '0.5', null, false, 24, false],
        'FERR' => ['Ferritin', 'HAEM', 'Blood', 'Plain / SST (red/gold)', 'ng/mL', '15', '300', null, false, 48, false],
        'IRON' => ['Iron studies (iron, TIBC, saturation)', 'HAEM', 'Blood', 'Plain / SST (red/gold)', null, null, null, 'See report', true, 48, false],
        'B12' => ['Vitamin B12', 'HAEM', 'Blood', 'Plain / SST (red/gold)', 'pg/mL', '200', '900', null, false, 72, false],
        'FOLATE' => ['Folate', 'HAEM', 'Blood', 'Plain / SST (red/gold)', 'ng/mL', '3', '20', null, false, 72, false],

        // Chemistry
        'UREA' => ['Urea (BUN)', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'mmol/L', '2.5', '7.1', null, false, 24, false],
        'CREAT' => ['Creatinine with eGFR', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'µmol/L', '53', '115', 'eGFR above 90 mL/min/1.73m²', false, 24, false],
        'LYTES' => ['Electrolytes (sodium, potassium, chloride, bicarbonate)', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'mmol/L', null, null, 'Na 135–145, K 3.5–5.0, Cl 98–107, HCO3 22–29', false, 24, false],
        'CA' => ['Calcium', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'mmol/L', '2.15', '2.55', null, false, 24, false],
        'PHOS' => ['Phosphate', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'mmol/L', '0.8', '1.5', null, false, 24, false],
        'MG' => ['Magnesium', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'mmol/L', '0.7', '1.0', null, false, 24, false],
        'URIC' => ['Uric acid', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'µmol/L', '150', '420', null, false, 24, false],
        'ALB' => ['Albumin', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'g/L', '35', '50', null, false, 24, false],
        'TP' => ['Total protein', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'g/L', '60', '80', null, false, 24, false],
        'BILI' => ['Bilirubin (total and direct)', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'µmol/L', '0', '21', 'Total under 21, direct under 5', false, 24, false],
        'ALT' => ['ALT (SGPT)', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'U/L', '7', '56', null, false, 24, false],
        'AST' => ['AST (SGOT)', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'U/L', '10', '40', null, false, 24, false],
        'ALP' => ['Alkaline phosphatase', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'U/L', '44', '147', null, false, 24, false],
        'GGT' => ['Gamma GT', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'U/L', '9', '48', null, false, 24, false],
        'AMYL' => ['Amylase', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'U/L', '30', '110', null, false, 24, false],
        'LIPASE' => ['Lipase', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'U/L', '0', '160', null, false, 24, false],
        'CRP' => ['C-reactive protein (CRP)', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'mg/L', '0', '5', null, false, 24, false],
        'VITD' => ['Vitamin D (25-OH)', 'CHEM', 'Blood', 'Plain / SST (red/gold)', 'ng/mL', '30', '100', '20–29 insufficient, under 20 deficient', false, 72, false],

        // Diabetes
        'FBS' => ['Fasting blood glucose', 'DIAB', 'Blood', 'Fluoride (grey)', 'mmol/L', '3.9', '5.5', '5.6–6.9 impaired, 7.0 and above diabetes', true, 24, false],
        'RBS' => ['Random blood glucose', 'DIAB', 'Blood', 'Fluoride (grey)', 'mmol/L', '3.9', '7.8', '11.1 and above with symptoms suggests diabetes', false, 24, false],
        'PPBS' => ['2-hour post-meal glucose', 'DIAB', 'Blood', 'Fluoride (grey)', 'mmol/L', '3.9', '7.8', null, false, 24, false],
        'HBA1C' => ['HbA1c', 'DIAB', 'Blood', 'EDTA (purple)', '%', '4.0', '5.6', '5.7–6.4 prediabetes, 6.5 and above diabetes', false, 24, false],
        'OGTT' => ['Oral glucose tolerance test (75 g)', 'DIAB', 'Blood', 'Fluoride (grey)', 'mmol/L', null, null, 'Fasting and 2-hour values; pregnancy uses separate cut-offs', true, 24, false],
        'UMALB' => ['Urine microalbumin / creatinine ratio', 'DIAB', 'Urine', 'Sterile urine container', 'mg/mmol', '0', '3', null, false, 48, false],
        'INSULIN' => ['Fasting insulin', 'DIAB', 'Blood', 'Plain / SST (red/gold)', 'µIU/mL', '2', '25', null, true, 72, false],

        // Lipids and cardiac
        'CHOL' => ['Total cholesterol', 'LIPID', 'Blood', 'Plain / SST (red/gold)', 'mmol/L', '0', '5.2', null, true, 24, false],
        'HDL' => ['HDL cholesterol', 'LIPID', 'Blood', 'Plain / SST (red/gold)', 'mmol/L', '1.0', null, 'Above 1.0 (men), above 1.3 (women)', true, 24, false],
        'LDL' => ['LDL cholesterol', 'LIPID', 'Blood', 'Plain / SST (red/gold)', 'mmol/L', '0', '2.6', 'Target depends on risk', true, 24, false],
        'TRIG' => ['Triglycerides', 'LIPID', 'Blood', 'Plain / SST (red/gold)', 'mmol/L', '0', '1.7', null, true, 24, false],
        'TROP' => ['Troponin', 'LIPID', 'Blood', 'Plain / SST (red/gold)', 'ng/L', '0', '14', 'Urgent: same-day result', false, 4, false],
        'CK' => ['Creatine kinase (CK)', 'LIPID', 'Blood', 'Plain / SST (red/gold)', 'U/L', '30', '200', null, false, 24, false],
        'BNP' => ['NT-proBNP', 'LIPID', 'Blood', 'EDTA (purple)', 'pg/mL', '0', '125', null, false, 48, false],

        // Hormones and endocrine
        'TSH' => ['TSH', 'ENDO', 'Blood', 'Plain / SST (red/gold)', 'mIU/L', '0.4', '4.0', null, false, 48, false],
        'FT4' => ['Free T4', 'ENDO', 'Blood', 'Plain / SST (red/gold)', 'pmol/L', '10', '23', null, false, 48, false],
        'FT3' => ['Free T3', 'ENDO', 'Blood', 'Plain / SST (red/gold)', 'pmol/L', '3.1', '6.8', null, false, 48, false],
        'BHCG' => ['Pregnancy test, blood (β-hCG)', 'ENDO', 'Blood', 'Plain / SST (red/gold)', 'mIU/mL', null, null, 'Under 5 negative', false, 24, false],
        'FSH' => ['FSH', 'ENDO', 'Blood', 'Plain / SST (red/gold)', 'IU/L', null, null, 'Varies with cycle and age', false, 72, false],
        'LH' => ['LH', 'ENDO', 'Blood', 'Plain / SST (red/gold)', 'IU/L', null, null, 'Varies with cycle and age', false, 72, false],
        'PRL' => ['Prolactin', 'ENDO', 'Blood', 'Plain / SST (red/gold)', 'ng/mL', '4', '25', null, false, 72, false],
        'TESTO' => ['Testosterone', 'ENDO', 'Blood', 'Plain / SST (red/gold)', 'nmol/L', '8.6', '29', 'Adult men; take before 10 am', false, 72, false],
        'E2' => ['Oestradiol', 'ENDO', 'Blood', 'Plain / SST (red/gold)', 'pmol/L', null, null, 'Varies with cycle', false, 72, false],
        'PROG' => ['Progesterone (day 21)', 'ENDO', 'Blood', 'Plain / SST (red/gold)', 'nmol/L', '30', null, 'Above 30 suggests ovulation', false, 72, false],
        'CORT' => ['Cortisol (morning)', 'ENDO', 'Blood', 'Plain / SST (red/gold)', 'nmol/L', '140', '690', 'Take 8–9 am', false, 72, false],

        // Infectious disease and serology
        'HIV' => ['HIV 1 and 2 antigen/antibody', 'SERO', 'Blood', 'Plain / SST (red/gold)', null, null, null, 'Non-reactive', false, 48, false],
        'HBSAG' => ['Hepatitis B surface antigen (HBsAg)', 'SERO', 'Blood', 'Plain / SST (red/gold)', null, null, null, 'Non-reactive', false, 48, false],
        'HBSAB' => ['Hepatitis B surface antibody', 'SERO', 'Blood', 'Plain / SST (red/gold)', 'mIU/mL', '10', null, 'Above 10 immune', false, 72, false],
        'HCV' => ['Hepatitis C antibody', 'SERO', 'Blood', 'Plain / SST (red/gold)', null, null, null, 'Non-reactive', false, 48, false],
        'HAV' => ['Hepatitis A IgM', 'SERO', 'Blood', 'Plain / SST (red/gold)', null, null, null, 'Negative', false, 72, false],
        'VDRL' => ['Syphilis screen (VDRL / RPR)', 'SERO', 'Blood', 'Plain / SST (red/gold)', null, null, null, 'Non-reactive', false, 48, false],
        'RUBELLA' => ['Rubella IgG', 'SERO', 'Blood', 'Plain / SST (red/gold)', 'IU/mL', '10', null, 'Above 10 immune', false, 72, false],
        'DENGNS1' => ['Dengue NS1 antigen', 'SERO', 'Blood', 'Plain / SST (red/gold)', null, null, null, 'Negative. Best in the first 5 days of fever', false, 24, false],
        'DENGAB' => ['Dengue IgM / IgG', 'SERO', 'Blood', 'Plain / SST (red/gold)', null, null, null, 'Negative. Best after day 5 of fever', false, 48, false],
        'LEPTO' => ['Leptospirosis IgM', 'SERO', 'Blood', 'Plain / SST (red/gold)', null, null, null, 'Negative', false, 72, false],
        'CHIK' => ['Chikungunya IgM', 'SERO', 'Blood', 'Plain / SST (red/gold)', null, null, null, 'Negative', false, 72, false],
        'ZIKA' => ['Zika IgM', 'SERO', 'Blood', 'Plain / SST (red/gold)', null, null, null, 'Negative', false, 72, false],
        'MALARIA' => ['Malaria smear / rapid test', 'SERO', 'Blood', 'EDTA (purple)', null, null, null, 'No parasites seen. Ask about recent travel', false, 24, false],
        'HPYLAG' => ['H. pylori stool antigen', 'SERO', 'Stool', 'Stool container', null, null, null, 'Negative', false, 48, false],
        'HPYLAB' => ['H. pylori antibody', 'SERO', 'Blood', 'Plain / SST (red/gold)', null, null, null, 'Negative', false, 48, false],
        'ASOT' => ['ASO titre', 'SERO', 'Blood', 'Plain / SST (red/gold)', 'IU/mL', '0', '200', null, false, 48, false],
        'RF' => ['Rheumatoid factor', 'SERO', 'Blood', 'Plain / SST (red/gold)', 'IU/mL', '0', '14', null, false, 48, false],
        'ANA' => ['Antinuclear antibody (ANA)', 'SERO', 'Blood', 'Plain / SST (red/gold)', null, null, null, 'Negative', false, 72, false],
        'COVID' => ['COVID-19 antigen / PCR', 'SERO', 'Swab', 'Nasopharyngeal swab', null, null, null, 'Not detected', false, 24, false],

        // Urine
        'UA' => ['Urinalysis (full, with microscopy)', 'URINE', 'Urine', 'Urine container', null, null, null, 'See report', false, 24, false],
        'UCS' => ['Urine culture and sensitivity', 'URINE', 'Urine', 'Sterile urine container (midstream)', null, null, null, 'No significant growth', false, 72, false],
        'UPREG' => ['Pregnancy test, urine', 'URINE', 'Urine', 'Urine container', null, null, null, 'Negative', false, 1, true],
        'UDIP' => ['Urine dipstick', 'POC', 'Urine', 'Urine container', null, null, null, 'All negative', false, 1, true],
        'U24P' => ['24-hour urine protein', 'URINE', 'Urine', '24-hour urine bottle', 'g/24h', '0', '0.15', null, false, 72, false],

        // Stool
        'STOOLOP' => ['Stool ova and parasites', 'STOOL', 'Stool', 'Stool container', null, null, null, 'None seen', false, 48, false],
        'FOBT' => ['Faecal occult blood', 'STOOL', 'Stool', 'Stool container', null, null, null, 'Negative', false, 48, false],
        'STOOLCS' => ['Stool culture', 'STOOL', 'Stool', 'Stool container', null, null, null, 'No pathogens isolated', false, 72, false],

        // Microbiology and cultures
        'HVS' => ['High vaginal swab culture', 'MICRO', 'Swab', 'Swab with transport medium', null, null, null, 'No pathogens isolated', false, 72, false],
        'THROAT' => ['Throat swab culture', 'MICRO', 'Swab', 'Swab with transport medium', null, null, null, 'Normal flora', false, 72, false],
        'WOUND' => ['Wound swab culture', 'MICRO', 'Swab', 'Swab with transport medium', null, null, null, 'No pathogens isolated', false, 72, false],
        'BLOODCS' => ['Blood culture', 'MICRO', 'Blood', 'Blood culture bottles', null, null, null, 'No growth after 5 days', false, 120, false],
        'SPUTUM' => ['Sputum culture / AFB', 'MICRO', 'Sputum', 'Sterile sputum container', null, null, null, 'No pathogens isolated; AFB not seen', false, 72, false],
        'GCCT' => ['Gonorrhoea and chlamydia test', 'MICRO', 'Swab / urine', 'Swab or first-catch urine', null, null, null, 'Not detected', false, 72, false],

        // Cytology and women's health
        'PAP' => ['Pap smear (cervical cytology)', 'CYTO', 'Cervical sample', 'Liquid-based cytology vial', null, null, null, 'Negative for intraepithelial lesion', false, 168, false],
        'HPV' => ['HPV test', 'CYTO', 'Cervical sample', 'Liquid-based cytology vial', null, null, null, 'Not detected', false, 168, false],

        // Tumour markers
        'PSA' => ['PSA (prostate specific antigen)', 'TUMOUR', 'Blood', 'Plain / SST (red/gold)', 'ng/mL', '0', '4.0', 'Age-related; above 4.0 needs review', false, 48, false],
        'CEA' => ['CEA', 'TUMOUR', 'Blood', 'Plain / SST (red/gold)', 'ng/mL', '0', '3.0', null, false, 72, false],
        'CA125' => ['CA-125', 'TUMOUR', 'Blood', 'Plain / SST (red/gold)', 'U/mL', '0', '35', null, false, 72, false],
        'AFP' => ['Alpha-fetoprotein (AFP)', 'TUMOUR', 'Blood', 'Plain / SST (red/gold)', 'ng/mL', '0', '10', null, false, 72, false],

        // Point of care (done in the centre)
        'CBG' => ['Finger-prick glucose (glucometer)', 'POC', 'Capillary blood', 'Glucometer strip', 'mmol/L', '3.9', '7.8', null, false, 1, true],
        'POCHB' => ['Finger-prick haemoglobin', 'POC', 'Capillary blood', 'Point-of-care device', 'g/dL', '12.0', '17.5', null, false, 1, false],
        'POCA1C' => ['HbA1c, point of care', 'POC', 'Capillary blood', 'Point-of-care device', '%', '4.0', '5.6', null, false, 1, false],
    ];

    /** code => [name, tests, fasting] */
    public const PANELS = [
        'P-LIPID' => ['Lipid profile', ['CHOL', 'HDL', 'LDL', 'TRIG'], true],
        'P-RENAL' => ['Renal function (U&E, creatinine, eGFR)', ['UREA', 'CREAT', 'LYTES'], false],
        'P-LFT' => ['Liver function tests', ['BILI', 'ALT', 'AST', 'ALP', 'GGT', 'ALB', 'TP'], false],
        'P-CMP' => ['Comprehensive metabolic panel', ['FBS', 'UREA', 'CREAT', 'LYTES', 'CA', 'ALB', 'TP', 'BILI', 'ALT', 'AST', 'ALP'], true],
        'P-THYROID' => ['Thyroid function', ['TSH', 'FT4', 'FT3'], false],
        'P-DIABETES' => ['Diabetes review', ['HBA1C', 'FBS', 'CREAT', 'UMALB', 'CHOL', 'HDL', 'LDL', 'TRIG'], true],
        'P-HTN' => ['Hypertension review', ['UREA', 'CREAT', 'LYTES', 'UA', 'CHOL', 'HDL', 'LDL', 'TRIG', 'FBS'], true],
        'P-ANTENATAL' => ['Antenatal booking bloods', ['FBC', 'GROUP', 'ABSCR', 'SICKLE', 'VDRL', 'HIV', 'HBSAG', 'RUBELLA', 'UA'], false],
        'P-FEVER' => ['Fever screen (dengue, lepto, FBC)', ['FBC', 'DENGNS1', 'DENGAB', 'LEPTO', 'CRP'], false],
        'P-STI' => ['Sexual health screen', ['HIV', 'VDRL', 'HBSAG', 'HCV', 'GCCT'], false],
        'P-ANAEMIA' => ['Anaemia work-up', ['FBC', 'FILM', 'FERR', 'IRON', 'B12', 'FOLATE'], false],
        'P-WELL' => ['Annual wellness check', ['FBC', 'FBS', 'HBA1C', 'CHOL', 'HDL', 'LDL', 'TRIG', 'CREAT', 'ALT', 'TSH', 'UA'], true],
        'P-WELLM' => ['Men\'s health check', ['FBC', 'FBS', 'CHOL', 'HDL', 'LDL', 'TRIG', 'CREAT', 'ALT', 'PSA', 'URIC'], true],
        'P-PREOP' => ['Pre-operative bloods', ['FBC', 'PTINR', 'APTT', 'UREA', 'CREAT', 'LYTES', 'RBS', 'GROUP'], false],
        'P-COAG' => ['Coagulation screen', ['PTINR', 'APTT'], false],
    ];

    /** Values that need a doctor straight away: code => [critical low, critical high]. Set by the stage 2 migration. */
    public const CRITICAL = [
        'FBS' => ['2.8', '22.2'], 'RBS' => ['2.8', '22.2'], 'PPBS' => ['2.8', '22.2'], 'CBG' => ['2.8', '22.2'], 'OGTT' => ['2.8', '22.2'],
        'HB' => ['7.0', '20.0'], 'POCHB' => ['7.0', '20.0'],
        'PTINR' => [null, '5.0'], 'CA' => ['1.75', '3.25'], 'MG' => ['0.4', null], 'PHOS' => ['0.3', null],
        'TROP' => [null, '52'], 'CREAT' => [null, '600'], 'HBA1C' => [null, '14.0'], 'POCA1C' => [null, '14.0'],
    ];

    /** Tests already on the default price list under these codes keep their price. */
    public const EXISTING_SERVICES = ['FBC' => 'LAB_FBC', 'P-CMP' => 'LAB_CMP'];
}
