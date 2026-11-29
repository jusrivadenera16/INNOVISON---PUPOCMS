<?php

// Database-free, synthetic import and item modals, rendered from the real Blade markup.
require __DIR__.'/../../vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('SESSION_DRIVER=array');
putenv('CACHE_STORE=array');
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\URL::forceRootUrl('http://localhost');
session()->regenerateToken();
$source = file_get_contents(resource_path('views/admin/inventory.blade.php'));
$start = strpos($source, '<div id="inventoryImportModal"');
$end = strpos($source, '<div id="restockModal"', $start);
$fragment = substr($source, $start, $end - $start);
$buttonStart = strpos($source, '<button type="button" class="inventory-modern-card inventory-action-card is-clickable" data-inventory-action="open-import-manager">');
$fragment = substr($source, $buttonStart, strpos($source, '</button>', $buttonStart) - $buttonStart + strlen('</button>'))."\n@include('admin.partials.inventory-import-manager')\n@include('admin.partials.inventory-import-drafts')\n".$fragment;
$dialogStart = strpos($source, '<dialog class="inventory-post-confirm-dialog"');
$fragment .= substr($source, $dialogStart, strpos($source, '</dialog>', $dialogStart) - $dialogStart + strlen('</dialog>'));
$fragment .= '<button type="button" class="inventory-btn-cancel inventory-clear-button" data-inventory-action="open-inventory-reset">Clear Current Inventory</button>'."\n@include('admin.partials.inventory-reset-dialog')\n";
$rows = [];
for ($i = 0; $i < 31; $i++) {
    $rows[] = ['name' => $i === 0 ? '' : 'Synthetic item '.$i, 'category' => 'Supplies', 'unit' => 'pcs',
        'row_id' => (string) Illuminate\Support\Str::uuid(), 'selected' => $i !== 0,
        'quantity' => 10, 'date_added' => '2026-11-29', 'expiration_date' => '2028-04-30',
        'ready_to_import' => $i !== 0, 'issues' => $i === 0 ? ['Missing item name'] : [],
        'matched_item_id' => $i === 2 ? 22 : null, 'match_status' => $i === 2 ? 'Existing item' : 'New item'];
}
$data = [
    'inventoryImportPreview' => ['draft_id' => (string) Illuminate\Support\Str::uuid(), 'draft_version' => 1,
        'source_name' => 'Synthetic-inventory.csv', 'source_type' => 'csv', 'quality' => ['confidence' => 100], 'rows' => $rows],
    'medicineTypes' => collect(),
    'inventoryImportMedicineTypes' => collect([(object) ['id' => 11, 'name' => 'Analgesic'], (object) ['id' => 12, 'name' => 'Antihistamine']]),
    'inventoryImportFeedback' => null, 'inventoryImportValidationError' => null,
];
$previews = [$data['inventoryImportPreview']];
foreach (['Second-inventory.csv', 'Third-inventory.csv'] as $name) {
    $preview = $data['inventoryImportPreview'];
    $preview['draft_id'] = (string) Illuminate\Support\Str::uuid();
    $preview['source_name'] = $name;
    $preview['rows'] = array_slice($rows, 1, 2);
    foreach ($preview['rows'] as &$row) {
        $row['row_id'] = (string) Illuminate\Support\Str::uuid();
        $row['name'] = $name.' item';
        $row['matched_item_id'] = null;
    }
    unset($row);
    $previews[] = $preview;
}
$data['inventoryImportDrafts'] = collect($previews)->map(fn ($preview) => [
    'id' => $preview['draft_id'], 'source_name' => $preview['source_name'],
    'row_count' => count($preview['rows']), 'updated_at' => now(),
]);
$markup = Illuminate\Support\Facades\Blade::render($fragment, $data, true);
$draftMarkups = [];
foreach ($previews as $preview) {
    $draftMarkups[$preview['draft_id']] = Illuminate\Support\Facades\Blade::render($fragment, array_replace($data, ['inventoryImportPreview' => $preview]), true);
}
$pendingMarkup = Illuminate\Support\Facades\Blade::render($fragment, array_replace($data, ['inventoryImportPreview' => null]), true);
$css = '';
foreach (['layouts/admin', 'admin/inventory'] as $view) {
    preg_match_all('~<style\b[^>]*>(.*?)</style>~s', file_get_contents(resource_path('views/'.$view.'.blade.php')), $matches);
    foreach ($matches[1] as $style) $css .= preg_replace('~\{\{.*?\}\}~s', '', $style)."\n";
}
echo json_encode(['markup' => $markup, 'pendingMarkup' => $pendingMarkup, 'draftMarkups' => $draftMarkups, 'css' => $css], JSON_THROW_ON_ERROR);
