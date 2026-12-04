<?php

return [
    'employee_departments' => [
        'Accounting Office', 'Admission Office', 'Cashier', 'CWTS', 'Dental Clinic',
        'Directors Office', 'DOST Laboratory', 'Guidance and Counseling Office',
        'Head of Academics Programs', 'Library', 'Medical Clinic',
        'Office of Administration', 'Property and Quality Assurance Center',
        'Registrar', 'Research Extension', 'Student Services',
    ],
    'emergency_contact_relationships' => [
        'Child', 'Father', 'Friend', 'Guardian', 'Mother', 'Relative', 'Sibling', 'Spouse',
    ],
    'allow_local_test_references' => env('HEALTH_FORM_ALLOW_LOCAL_TEST_REFERENCES', false),
    'local_test_references' => array_values(array_filter(array_map(
        static fn ($reference) => strtoupper(trim((string) $reference)),
        explode(',', env('HEALTH_FORM_LOCAL_TEST_REFERENCES', 'TEST-LOCAL-0001,TEST-LOCAL-0002,TEST-LOCAL-0003'))
    ))),
];
