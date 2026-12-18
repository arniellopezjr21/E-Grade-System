<?php
/**
 * Mga label at patakaran ng School Forms. DITO LANG babaguhin kapag may bagong DepEd Order.
 * Tatlong term (SY 2026-2027). Ang mga threshold ay nasa settings table na grading_rules (default: DepEd Order No. 8, s. 2015).
 */
return [
    'policy' => 'DepEd Order No. 015, s. 2026',

    // Mga term na kapalit ng dating apat na quarter
    'terms' => [1 => 'Term 1', 2 => 'Term 2', 3 => 'Term 3'],
    'term_heading' => 'Term',

    // Antas ng kahusayan (DepEd Order No. 8, s. 2015): [pinakamababa, pinakamataas, label]
    'descriptors' => [
        [90, 100, 'Outstanding'],
        [85, 89, 'Very Satisfactory'],
        [80, 84, 'Satisfactory'],
        [75, 79, 'Fairly Satisfactory'],
        [0, 74, 'Did Not Meet Expectations'],
    ],
    'passing' => 75,

    // Promotion: pasado lahat = promoted; bagsak hanggang 2 = remedial; higit 2 = retained
    'actions' => ['promoted' => 'PROMOTED', 'remedial' => 'CONDITIONAL', 'retained' => 'RETAINED'],
    'max_failed_for_remedial' => 2,

    // Ang passing, descriptors, actions, promotion at honors sa itaas ay default lang ng file na ito:
    // pinapalitan ng sf_config() ng mga halaga mula sa settings table na grading_rules (tingnan ang rule_defaults() sa inc/grading.php).

    // Learning areas kada grade level. 'components' = mga bahagi na ina-average (hal. MAPEH).
    'learning_areas' => [
        'K' => [],
        '1' => ['Language', 'Reading and Literacy', 'Mathematics', 'Makabansa', 'GMRC'],
        '2' => ['Filipino', 'English', 'Mathematics', 'Makabansa', 'GMRC'],
        '3' => ['Filipino', 'English', 'Mathematics', 'Science', 'Makabansa', 'GMRC'],
        '4-6' => ['Filipino', 'English', 'Mathematics', 'Science', 'Araling Panlipunan', 'GMRC', 'EPP/TLE',
            ['MAPEH', ['Music and Arts', 'Physical Education and Health']]],
        '7-10' => ['Filipino', 'English', 'Mathematics', 'Science', 'Araling Panlipunan', 'Values Education', 'TLE',
            ['MAPEH', ['Music and Arts', 'Physical Education and Health']]],
        // Senior High: iba-iba kada strand, kaya ang mga naka-link na subject class ang ipinapakita.
        '11-12' => [],
    ],
    // Mungkahi lang sa dropdown ng SHS (puwedeng mag-type ng iba)
    'shs_suggestions' => ['Effective Communication', 'Mabisang Komunikasyon', 'General Mathematics', 'General Science',
        'Life and Career Skills', 'Pag-aaral ng Kasaysayan at Lipunang Pilipino'],

    // SF9: Core Values at mga behavior statement
    'core_values' => [
        'Maka-Diyos' => [
            'md1' => "Expresses one's spiritual beliefs while respecting the spiritual beliefs of others",
            'md2' => 'Shows adherence to ethical principles by upholding truth',
        ],
        'Makatao' => [
            'mt1' => 'Is sensitive to individual, social, and cultural differences',
            'mt2' => 'Demonstrates contributions toward solidarity',
        ],
        'Makakalikasan' => [
            'mk1' => 'Cares for the environment and utilizes resources wisely, judiciously, and economically',
        ],
        'Makabansa' => [
            'mb1' => 'Demonstrates pride in being a Filipino; exercises the rights and responsibilities of a Filipino citizen',
            'mb2' => 'Demonstrates appropriate behavior in carrying out activities in the school, community, and country',
        ],
    ],
    'value_marks' => ['AO' => 'Always Observed', 'SO' => 'Sometimes Observed', 'RO' => 'Rarely Observed', 'NO' => 'Not Observed'],

    // Enrolment status: code na lumalabas sa REMARKS ng SF1/SF2
    'enrol_status' => [
        'enrolled' => ['Naka-enrol', ''],
        'transferred_in' => ['Transferred In', 'T/I'],
        'late_enrolee' => ['Late Enrolee', 'LE'],
        'transferred_out' => ['Transferred Out', 'T/O'],
        'dropped' => ['Dropped', 'DRP'],
        'nls' => ['No Longer in School', 'NLS'],
    ],

    // SF3: code ng nawala o nasirang aklat
    'book_codes' => ['FM' => 'Force Majeure', 'TDO' => 'Transferred/Dropout', 'NEG' => 'Negligence'],

    // SF8: kategorya ayon sa WHO Growth Reference (z-score)
    'bmi_categories' => ['Severely Wasted', 'Wasted', 'Normal', 'Overweight', 'Obese'],
    'hfa_categories' => ['Severely Stunted', 'Stunted', 'Normal', 'Tall'],

    'modalities' => ['Face-to-Face', 'Modular (Print)', 'Modular (Digital)', 'Online', 'Blended', 'Homeschooling'],

    // Sino ang puwedeng magbukas ng bawat form: adviser (ng section), head (school head), admin (SuperAdmin)
    'access' => [
        'sf1' => ['adviser', 'head', 'admin'],
        'sf2' => ['adviser', 'head'],
        'sf3' => ['adviser', 'head'],
        'sf4' => ['head', 'admin'],
        'sf5' => ['adviser', 'head'],
        'sf5a' => ['adviser', 'head'],
        'sf5b' => ['adviser', 'head'],
        'sf6' => ['head', 'admin'],
        'sf7' => ['head', 'admin'],
        'sf8' => ['adviser', 'head'],
        'sf9' => ['adviser', 'head'],
        'sf10' => ['adviser', 'head', 'admin'],
    ],

    'forms' => [
        'sf1' => ['SF1', 'School Register', 'section', []],
        'sf2' => ['SF2', 'Daily Attendance Report of Learners', 'section', ['month']],
        'sf3' => ['SF3', 'Books Issued and Returned', 'section', []],
        'sf4' => ['SF4', "Monthly Learner's Movement and Attendance", 'school', ['month']],
        'sf5' => ['SF5', 'Report on Promotion and Level of Proficiency', 'section', []],
        'sf5a' => ['SF5A', 'End of Semester and School Year Status of Learners (SHS)', 'section', ['semester']],
        'sf5b' => ['SF5B', 'List of Learners with Complete SHS Requirements', 'section', []],
        'sf6' => ['SF6', 'Summarized Report on Promotion and Level of Proficiency', 'school', []],
        'sf7' => ['SF7', 'School Personnel Assignment List and Basic Profile', 'school', []],
        'sf8' => ['SF8', "Learner's Basic Health and Nutrition Report", 'section', []],
        'sf9' => ['SF9', "Learner's Progress Report Card", 'section', []],
        'sf10' => ['SF10', "Learner's Permanent Academic Record", 'section', []],
    ],
];
