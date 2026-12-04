<?php

require __DIR__.'/../../vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('SESSION_DRIVER=array');
putenv('CACHE_STORE=array');
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$source = file_get_contents(resource_path('views/admin/inventory.blade.php'));
$start = strpos($source, '<div id="issueModal"');
$end = strpos($source, '<div id="viewItemModal"', $start);
echo Illuminate\Support\Facades\Blade::render(substr($source, $start, $end - $start));
