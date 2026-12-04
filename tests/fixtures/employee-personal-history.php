<?php

require __DIR__.'/../../vendor/autoload.php';
putenv('APP_ENV=testing'); putenv('DB_CONNECTION=sqlite'); putenv('DB_DATABASE=:memory:');
putenv('SESSION_DRIVER=array'); putenv('CACHE_STORE=array');
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$form = ($argv[1] ?? '') === 'dependent_form' ? 'dependent_form' : 'health_form_employee';
$source = file_get_contents(resource_path("views/student/{$form}.blade.php"));
$start = strpos($source, '$personalHistoryAnswer =');
$end = strpos($source, '@endphp', $start);
$stepStart = strrpos(substr($source, 0, strpos($source, 'id="stepPanel4"')), '<div class="step-panel');
$stepEnd = strpos($source, '<div class="btn-row">', $stepStart);
$values = ($argv[2] ?? '') === 'saved' ? [
    'traveled_abroad' => '1', 'latest_travel_date' => '2025-01-02', 'latest_travel_destination' => 'Tokyo, Japan',
    'has_disability' => '1', 'disability_type' => 'Existing custom disability',
] : [];
echo Illuminate\Support\Facades\Blade::render('@php '.substr($source, $start, $end - $start).' @endphp'.substr($source, $stepStart, $stepEnd - $stepStart), [
    'employeeValue' => fn ($field, $fallback = '') => array_key_exists($field, $values) ? $values[$field] : $fallback,
    'startStep' => 4, 'isDependentAccount' => $form === 'dependent_form', 'errors' => new Illuminate\Support\ViewErrorBag(),
]);
