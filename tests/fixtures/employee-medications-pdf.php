<?php

require __DIR__.'/../../vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('SESSION_DRIVER=array');
putenv('CACHE_STORE=array');
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['health_data_encryption.enabled' => false]);
$user = new App\Models\User(['name' => 'Synthetic Record Owner', 'user_type' => 'Faculty', 'idp_role' => 'faculty']);
$profile = new App\Models\EmployeeHealthProfile([
    'name' => 'Synthetic Record Owner', 'employee_number' => '00001', 'age' => 26,
    'sex' => 'Male', 'civil_status' => 'Single', 'birthday' => '2000-01-01', 'form_date' => '2026-12-04',
    'current_medications' => 'Synthetic medicine A', 'allergies' => 'Synthetic allergy B',
    'traveled_abroad' => true, 'latest_travel_date' => '2025-01-02',
    'latest_travel_destination' => ($argv[1] ?? '') === 'long-travel'
        ? substr(str_repeat('Synthetic city and country destination details ', 4), 0, 150)
        : 'Tokyo, Japan',
]);
$profile->setRelation('user', $user);
$pdf = Barryvdh\DomPDF\Facade\Pdf::loadView('student.print_employee_health_form', [
    'employeeProfile' => $profile, 'pdfMode' => true,
])->setPaper([0, 0, 612, 936]);
$outputDirectory = base_path('tmp/pdfs');
Illuminate\Support\Facades\File::ensureDirectoryExists($outputDirectory);
$path = $outputDirectory.'/employee-medications-check.pdf';
file_put_contents($path, $pdf->output());
echo $path.PHP_EOL;
