<?php

// Synthetic, database-free markup for the production inventory filter controls.
require __DIR__.'/../../vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('SESSION_DRIVER=array');
putenv('CACHE_STORE=array');
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-11-29 12:00:00', config('app.timezone')));
$source = file_get_contents(resource_path('views/admin/inventory.blade.php'));
$start = strpos($source, '<tbody>', strpos($source, '<table id="inventoryTable">'));
$end = strpos($source, '<td class="inventory-cell-strong">', $start);
$rows = substr($source, $start, $end - $start).'<td>{{ $item->name }}</td><td>{{ $item->quantity }}</td><td>{{ $item->expiration_date?->format("Y-m-d") ?: "Not set" }}</td></tr>'."\n@empty\n@endforelse\n</tbody>";
$items = [];
$cases = [
    ['Medicine today', 'Medicine', 5, '2026-11-29'],
    ['Supply near', 'Supplies', 5, '2026-12-15'],
    ['Medicine last day', 'Medicine', 12, '2027-03-01'],
    ['Medicine expired', 'Medicine', 4, '2026-11-28'],
    ['Medicine distant', 'Medicine', 20, '2027-03-02'],
    ['Medicine undated', 'Medicine', 20, null],
    ['Supply empty', 'Supplies', 0, '2026-12-01'],
    ['Equipment', 'Equipment', 20, '2026-12-01'],
];
for ($i = 0; $i < 21; $i++) $cases[] = ['Medicine extra '.$i, 'Medicine', 20, '2026-12-01'];
foreach ($cases as $id => [$name, $category, $quantity, $expiry]) {
    $items[] = (new \App\Models\Item())->forceFill(['id' => $id + 1, 'name' => $name, 'category' => $category,
        'quantity' => $quantity, 'minimum_stock' => 10, 'medicine_type' => 'Tablet', 'expiration_date' => $expiry]);
}
$start = strpos($source, '<div class="inventory-summary-head">');
$end = strpos($source, '<div class="inventory-table-scroll">', $start);
$head = substr($source, $start, $end - $start);
// Pagination DOM is kept small; the production filter/pagination JavaScript runs unchanged.
$pagination = '<div id="inventoryTablePagination"><span id="inventoryPaginationSummary"></span><button id="inventoryPaginationPrevious" type="button">Previous</button><span id="inventoryPaginationPages"></span><button id="inventoryPaginationNext" type="button">Next</button></div>';
$markup = \Illuminate\Support\Facades\Blade::render($head.'<div class="inventory-table-scroll"><table id="inventoryTable"><thead><tr><th>Item</th><th>Stock</th><th>Expiry</th></tr></thead>'.$rows.'</table></div>'.$pagination,
    ['items' => collect($items), 'highlightItemId' => '', 'medicineTypes' => collect([(object) ['name' => 'Tablet']])], true);
$css = '';
foreach (['layouts/admin', 'admin/inventory'] as $view) {
    preg_match_all('~<style\b[^>]*>(.*?)</style>~s', file_get_contents(resource_path('views/'.$view.'.blade.php')), $matches);
    foreach ($matches[1] as $style) $css .= preg_replace('~\{\{.*?\}\}~s', '', $style)."\n";
}
echo json_encode(['markup' => $markup, 'css' => $css], JSON_THROW_ON_ERROR);
