<?php

require __DIR__.'/../../vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('SESSION_DRIVER=array');
putenv('CACHE_STORE=array');
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo view('admin.partials.consultation-add-condition', [
    'medicalConditionCategories' => collect([
        (object) ['id' => 11, 'code' => 'A', 'name' => 'Synthetic Medical Category'],
        (object) ['id' => 12, 'code' => 'B', 'name' => 'Another Medical Category'],
        (object) ['id' => 13, 'code' => 'C', 'name' => 'Category Three'],
        (object) ['id' => 14, 'code' => 'D', 'name' => 'Category Four'],
        (object) ['id' => 15, 'code' => 'E', 'name' => 'Category Five'],
    ]),
])->render();
