<?php

// In-memory view fixture only: no clinic database or patient data are read.
require __DIR__.'/../../vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('SESSION_DRIVER=array');
putenv('CACHE_STORE=array');
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\URL::forceRootUrl('http://clinic.test');
$actor = new App\Models\User(['user_role' => $argv[1] ?? 'admin', 'module_permissions' => [
    'walkin.view', 'walkin.employee_view', 'walkin.employee_lookup', 'walkin.prepare_medical_certificate',
]]);
auth()->shouldUse('admin');
auth()->guard('admin')->setUser($actor);
echo Illuminate\Support\Facades\Blade::render(
    '<div class="applicant-modal-shell">@include("admin.partials.approved-clearance-review")</div>'
    .'<div id="applicantRefModal">@include("admin.partials.review-medical-clearance")'
    .'<input name="height" value="5.6"><button id="btnSaveReviewDraft" type="button">Save as Draft</button></div>', [], true);
