<?php

return [
    'view_label' => 'View Industry Manager',
    'view_description' => 'Grants read access to the dashboard, blueprint library, structures view, jobs board, invention chains and reactions.',

    'calculate_label' => 'Use the production calculator',
    'calculate_description' => 'Allows the user to run the calculator (pick a blueprint, ME/TE, qty, get material + time output with best-structure recommendation).',

    'manage_label' => 'Manage Industry Manager settings',
    'manage_description' => 'Allows changes to per-corp configuration (e.g. default ME tax assumption, future routing map).',

    'corp_hangars_label' => 'Industry Manager: count corporation hangars',
    'corp_hangars_description' => 'Lets the calculator count what sits in this corporation\'s hangar divisions, and the output of its running jobs, as stock. Without it only the user\'s own characters\' hangars count. A role can limit it to chosen corporations.',

    'admin_label' => 'Administer Industry Manager',
    'admin_description' => 'Grants access to the Diagnostic page (URL: /industry-manager/diagnostic). Intended for operators checking the static data imports or troubleshooting calculator discrepancies.',
];
