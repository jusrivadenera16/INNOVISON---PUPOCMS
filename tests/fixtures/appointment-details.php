<?php

// Database-free modal rendered from the actual view, with synthetic browser data only.
require __DIR__.'/../../vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('SESSION_DRIVER=array');
putenv('CACHE_STORE=array');
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$source = file_get_contents(resource_path('views/admin/appointments.blade.php'));
$start = strpos($source, '<div id="infoModal"');
$end = strpos($source, '<div id="statusActionModal"', $start);
if ($start === false || $end === false) {
    throw new RuntimeException('Appointment details fixture anchors missing.');
}
$markup = Illuminate\Support\Facades\Blade::render(substr($source, $start, $end - $start), [
    'canApproveAppointments' => false, 'canRejectAppointments' => false,
    'canRescheduleAppointments' => false, 'canOpenConsultation' => false,
], true);
preg_match_all('/<style\b[^>]*>([\s\S]*?)<\/style>/', $source, $styles);
echo json_encode(['markup' => $markup, 'css' => implode("\n", $styles[1])], JSON_THROW_ON_ERROR);
