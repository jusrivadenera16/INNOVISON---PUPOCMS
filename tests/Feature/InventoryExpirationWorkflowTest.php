<?php

namespace Tests\Feature;

use App\Http\Controllers\AdminController;
use App\Models\ActivityLog;
use App\Models\InventoryMovement;
use App\Models\InventoryImportDraft;
use App\Models\Item;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InventoryExpirationWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        // Isolated synthetic schema: never migrate or write to the clinic database.
        foreach ([new Item(), new InventoryMovement(), new ActivityLog()] as $model) {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();
                foreach ($model->getFillable() as $column) {
                    $table->text($column)->nullable();
                }
                $table->timestamps();
            });
        }
        Schema::create('users', function (Blueprint $table) { $table->id(); $table->string('name'); });
        DB::table('users')->insert(['id' => 1, 'name' => 'Inventory test admin']);
        Schema::create('medicine_types', function (Blueprint $table) { $table->id(); $table->string('name')->unique(); $table->timestamps(); });
        Schema::create('inventory_illness_categories', function (Blueprint $table) { $table->id(); $table->string('name'); });
        (require database_path('migrations/2026_11_29_000002_create_inventory_import_drafts.php'))->up();
        (require database_path('migrations/2026_11_29_000003_allow_multiple_inventory_import_drafts.php'))->up();
        $this->actingAs((new User())->forceFill(['id' => 1, 'name' => 'Inventory test admin']));
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function itemRequest(array $values): Request
    {
        $request = Request::create('/admin/inventory/store', 'POST', $values + [
            'name' => 'Synthetic supply', 'category' => 'Supplies', 'quantity' => 12,
            'unit' => 'pcs', 'date_added' => '2026-11-29',
        ]);
        $request->setLaravelSession(app('session')->driver());
        return $request;
    }

    public function test_add_and_edit_item_accept_gallon_as_the_stock_unit(): void
    {
        $controller = app(AdminController::class);
        $controller->storeItem($this->itemRequest(['unit' => 'gallon']));
        $item = Item::firstOrFail();
        $this->assertSame('gallon', $item->unit);
        $this->assertSame(12.0, (float) $item->quantity);
        $controller->updateItem($item->id, $this->itemRequest(['unit' => 'gallon', 'quantity' => 15]));
        $this->assertSame('gallon', $item->fresh()->unit);
        $this->assertSame(15.0, (float) $item->fresh()->quantity);
    }

    public function test_matching_dispensing_unit_is_saved_as_a_direct_one_to_one_unit(): void
    {
        $controller = app(AdminController::class);
        $controller->storeItem($this->itemRequest([
            'unit' => 'Sachet',
            'dispensing_unit' => 'sachet',
            'units_per_stock_unit' => 12,
        ]));

        $item = Item::firstOrFail();
        $this->assertSame('sachet', $item->dispensing_unit);
        $this->assertSame(1, (int) $item->units_per_stock_unit);
        $this->assertTrue($item->hasDispensingSetup());
        $this->assertSame(12.0, $item->availableDispensingQuantity());

        $controller->updateItem($item->id, $this->itemRequest([
            'unit' => ' Sachet ',
            'dispensing_unit' => 'SACHET',
            'units_per_stock_unit' => 24,
        ]));
        $this->assertSame(1, (int) $item->fresh()->units_per_stock_unit);
    }

    public function test_distinct_items_can_share_a_stock_number_when_added_and_edited(): void
    {
        $controller = app(AdminController::class);
        $controller->storeItem($this->itemRequest(['name' => 'Gauze', 'stock_number' => '03-005']));
        $controller->storeItem($this->itemRequest(['name' => 'Bandage', 'stock_number' => '03-005']));
        $items = Item::orderBy('id')->get();

        $controller->updateItem($items[1]->id, $this->itemRequest([
            'name' => 'Bandage', 'stock_number' => '03-005', 'quantity' => 15,
        ]));

        $this->assertSame(['03-005', '03-005'], Item::orderBy('id')->pluck('stock_number')->all());
        $this->assertSame(12.0, (float) $items[0]->fresh()->quantity);
        $this->assertSame(15.0, (float) $items[1]->fresh()->quantity);
    }

    public function test_shared_stock_number_migration_preserves_item_records(): void
    {
        Schema::table('items', function (Blueprint $table): void {
            $table->unique('stock_number', 'items_stock_number_unique');
        });
        $migration = require database_path('migrations/2026_11_30_000001_allow_shared_inventory_stock_numbers.php');
        $migration->up();

        Item::create(['name' => 'Gauze', 'category' => 'Supplies', 'stock_number' => '03-005']);
        Item::create(['name' => 'Bandage', 'category' => 'Supplies', 'stock_number' => '03-005']);

        $this->assertFalse(Schema::hasIndex('items', 'items_stock_number_unique'));
        $this->assertSame(2, Item::where('stock_number', '03-005')->count());
    }

    public function test_store_and_edit_save_month_exact_date_and_not_indicated_without_changing_stock(): void
    {
        $controller = app(AdminController::class);
        $controller->storeItem($this->itemRequest(['expiration_date' => '2028-02', 'expiration_precision' => 'month']));
        $item = Item::firstOrFail();
        $this->assertSame('2028-02-29', $item->expiration_date->format('Y-m-d'));
        $this->assertSame('month', $item->expiration_precision);
        foreach ([['2028-02-15', 'date'], ['2028-02-29', 'date'], ['', 'not_indicated']] as [$date, $precision]) {
            $controller->updateItem($item->id, $this->itemRequest(['expiration_date' => $date, 'expiration_precision' => $precision]));
            $item->refresh();
            $this->assertSame($date ?: null, $item->expiration_date?->format('Y-m-d'));
            $this->assertSame($precision, $item->expiration_precision);
            $this->assertSame(12.0, (float) $item->quantity);
        }
        $this->assertSame(4, InventoryMovement::count());
        $this->assertSame(4, ActivityLog::count());
    }

    public function test_legacy_edit_keeps_exact_day_and_reviewed_import_only_updates_selected_item(): void
    {
        $controller = app(AdminController::class);
        $controller->storeItem($this->itemRequest(['expiration_date' => '2028-04-15']));
        $item = Item::firstOrFail();
        $controller->updateItem($item->id, $this->itemRequest(['expiration_date' => '2028-04-15']));
        $this->assertSame('2028-04-15', $item->fresh()->expiration_date->format('Y-m-d'));
        $other = Item::create(['name' => 'Untouched supply', 'category' => 'Supplies', 'quantity' => 9, 'unit' => 'pcs', 'expiration_date' => '2029-01-01']);
        $row = ['selected' => 1, 'action' => 'update', 'matched_item_id' => $item->id, 'name' => 'Synthetic supply',
            'category' => 'Supplies', 'quantity' => 12, 'unit' => 'pcs', 'date_added' => '2026-11-29', 'expiration_date' => '04/2028'];
        $draft = $this->draft([$row, ['selected' => 0, 'name' => 'Not selected']]);
        $request = $this->draftRequest($draft);
        $controller->commitInventoryImport($request);
        $this->assertSame('2028-04-30', $item->fresh()->expiration_date->format('Y-m-d'));
        $this->assertNull($item->fresh()->expiration_precision);
        $this->assertSame('2029-01-01', $other->fresh()->expiration_date->format('Y-m-d'));
        $this->assertSame(2, Item::count());
    }

    private function draft(array $rows): InventoryImportDraft
    {
        return InventoryImportDraft::create(['user_id' => auth()->id(), 'payload' => [
            'source_name' => 'synthetic.csv', 'source_type' => 'csv', 'quality' => ['confidence' => 100],
            'rows' => array_map(fn ($row) => $row + [
                'row_id' => (string) \Illuminate\Support\Str::uuid(), 'selected' => 1,
                'name' => 'Synthetic item', 'category' => 'Supplies', 'stock_number' => '', 'unit' => 'pcs',
                'consumed' => 0, 'quantity' => 12, 'minimum_stock' => 10, 'date_added' => '2026-11-29',
                'expiration_date' => '', 'medicine_type' => '', 'matched_item_id' => null,
            ], $rows),
        ]])->fresh();
    }

    private function draftRequest(InventoryImportDraft $draft, ?array $rows = null): Request
    {
        return $this->itemRequest(['draft_id' => $draft->id, 'draft_version' => $draft->version,
            'import_items' => $rows ?? $draft->payload['rows']]);
    }

    public function test_partial_import_keeps_unchecked_and_failed_rows_and_edits_in_pending(): void
    {
        $draft = $this->draft([
            ['name' => 'Imported item'], ['name' => 'Unchecked edit', 'selected' => 0, 'quantity' => '27'],
            ['name' => 'Invalid item', 'quantity' => '-1'],
        ]);
        app(AdminController::class)->commitInventoryImport($this->draftRequest($draft));
        $this->assertSame(['Imported item'], Item::pluck('name')->all());
        $pending = $draft->fresh();
        $this->assertSame(2, $pending->version);
        $this->assertCount(2, $pending->payload['rows']);
        $this->assertSame('27', $pending->payload['rows'][0]['quantity']);
        $this->assertFalse($pending->payload['rows'][0]['selected']);
        $this->assertNotEmpty($pending->payload['rows'][1]['import_error']);
        $view = app(AdminController::class)->inventory();
        $this->assertNull($view->getData()['inventoryImportPreview']);
        $this->assertSame(2, $view->getData()['inventoryImportDrafts'][0]['row_count']);
        $this->assertFalse((bool) session('inventory_import_open'));
        $opened = app(AdminController::class)->openInventoryImportDraft($draft->id);
        $this->assertCount(2, $opened->getData()['inventoryImportPreview']['rows']);
        $rows = $pending->payload['rows'];
        $rows[0]['selected'] = 1;
        $rows[1]['quantity'] = '8';
        app(AdminController::class)->commitInventoryImport($this->draftRequest($pending, $rows));
        $this->assertSame(3, Item::count());
        $this->assertSame(0, InventoryImportDraft::count());
        $this->flushSession();
        $this->assertNull(app(AdminController::class)->inventory()->getData()['inventoryImportPreview']);
    }

    public function test_save_pending_persists_unfinished_rows_without_changing_inventory(): void
    {
        $draft = $this->draft([['name' => 'Before']]);
        $rows = $draft->payload['rows'];
        $rows[0]['name'] = 'Saved edit'; $rows[0]['selected'] = 0; $rows[0]['quantity'] = 'not yet corrected';
        app(AdminController::class)->savePendingInventoryImport($this->draftRequest($draft, $rows));
        $saved = $draft->fresh();
        $this->assertSame('Saved edit', $saved->payload['rows'][0]['name']);
        $this->assertSame('not yet corrected', $saved->payload['rows'][0]['quantity']);
        $this->assertFalse($saved->payload['rows'][0]['selected']);
        $this->assertSame(2, $saved->version);
        $this->assertSame(0, Item::count());
        $this->assertSame(0, InventoryMovement::count());
    }

    public function test_discard_only_removes_owned_pending_draft_not_imported_items(): void
    {
        $item = Item::create(['name' => 'Already imported', 'quantity' => 45]);
        $draft = $this->draft([['name' => 'Pending']]);
        app(AdminController::class)->clearInventoryImportPreview($this->draftRequest($draft));
        $this->assertSame(0, InventoryImportDraft::count());
        $this->assertSame(45.0, (float) $item->fresh()->quantity);
        $this->assertSame(0, InventoryMovement::count());
    }

    public function test_stale_tabs_cannot_save_import_or_discard_newer_pending_work(): void
    {
        $draft = $this->draft([['name' => 'Pending']]);
        app(AdminController::class)->savePendingInventoryImport($this->draftRequest($draft));
        foreach (['savePendingInventoryImport', 'commitInventoryImport', 'clearInventoryImportPreview'] as $method) {
            try {
                app(AdminController::class)->{$method}($this->draftRequest($draft));
                $this->fail('Stale request was accepted');
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $this->assertArrayHasKey('import_items', $exception->errors());
            }
        }
        $this->assertSame(0, Item::count());
        $this->assertSame(2, $draft->fresh()->version);
    }

    public function test_other_admin_cannot_read_save_import_or_discard_another_admins_draft(): void
    {
        $draft = $this->draft([['name' => 'Private pending']]);
        $this->actingAs((new User())->forceFill(['id' => 2, 'name' => 'Other admin']));
        $this->assertNull(app(AdminController::class)->inventory()->getData()['inventoryImportPreview']);
        $this->assertCount(0, app(AdminController::class)->inventory()->getData()['inventoryImportDrafts']);
        try {
            app(AdminController::class)->openInventoryImportDraft($draft->id);
            $this->fail('Another admin opened the pending file');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            $this->assertSame(InventoryImportDraft::class, $exception->getModel());
        }
        foreach (['savePendingInventoryImport', 'commitInventoryImport', 'clearInventoryImportPreview'] as $method) {
            try {
                app(AdminController::class)->{$method}($this->draftRequest($draft));
                $this->fail('Another admin accessed the pending draft');
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
                $this->assertSame(InventoryImportDraft::class, $exception->getModel());
            }
        }
        $this->assertSame(1, InventoryImportDraft::count());
        $this->assertSame(0, Item::count());
    }

    public function test_import_replay_does_not_duplicate_successful_items(): void
    {
        $draft = $this->draft([['name' => 'Import exactly once']]);
        $request = $this->draftRequest($draft);
        app(AdminController::class)->commitInventoryImport($request);
        try {
            app(AdminController::class)->commitInventoryImport($request);
            $this->fail('Completed draft was replayed');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            $this->assertSame(1, Item::count());
            $this->assertSame(1, InventoryMovement::count());
        }
    }

    public function test_new_matching_items_are_not_silently_overwritten_and_can_be_reviewed_then_retried(): void
    {
        $draft = $this->draft([['name' => 'New matching item', 'quantity' => '25']]);
        $item = Item::create(['name' => 'New matching item', 'category' => 'Supplies', 'quantity' => 9]);
        app(AdminController::class)->commitInventoryImport($this->draftRequest($draft));
        $this->assertSame(9.0, (float) $item->fresh()->quantity);
        $pending = $draft->fresh();
        $this->assertSame($item->id, $pending->payload['rows'][0]['matched_item_id']);
        $this->assertNotEmpty($pending->payload['rows'][0]['import_error']);
        app(AdminController::class)->commitInventoryImport($this->draftRequest($pending));
        $this->assertSame(25.0, (float) $item->fresh()->quantity);
        $this->assertSame(1, Item::count());
        $this->assertSame(0, InventoryImportDraft::count());
    }

    public function test_import_with_shared_stock_number_updates_only_the_matching_item(): void
    {
        $existing = Item::create([
            'name' => 'Gauze', 'category' => 'Supplies', 'stock_number' => '03-005',
            'quantity' => 9, 'unit' => 'pcs',
        ]);
        $draft = $this->draft([
            ['name' => 'Bandage', 'stock_number' => '03-005', 'quantity' => '15'],
            ['name' => 'Gauze', 'stock_number' => '03-005', 'quantity' => '20', 'matched_item_id' => $existing->id],
        ]);

        app(AdminController::class)->commitInventoryImport($this->draftRequest($draft));

        $this->assertSame(2, Item::count());
        $this->assertSame(20.0, (float) $existing->fresh()->quantity);
        $this->assertSame(15.0, (float) Item::where('name', 'Bandage')->firstOrFail()->quantity);
        $this->assertSame(['03-005', '03-005'], Item::orderBy('id')->pluck('stock_number')->all());
    }

    public function test_edited_import_row_refreshes_its_target_before_updating_shared_stock(): void
    {
        $gauze = Item::create(['name' => 'Gauze', 'category' => 'Supplies', 'stock_number' => '03-005', 'quantity' => 9]);
        $bandage = Item::create(['name' => 'Bandage', 'category' => 'Supplies', 'stock_number' => '03-005', 'quantity' => 7]);
        $draft = $this->draft([[
            'name' => 'Gauze', 'stock_number' => '03-005', 'quantity' => '20', 'matched_item_id' => $gauze->id,
        ]]);
        $editedRows = $draft->payload['rows'];
        $editedRows[0]['name'] = 'Bandage';

        app(AdminController::class)->commitInventoryImport($this->draftRequest($draft, $editedRows));

        $this->assertSame(9.0, (float) $gauze->fresh()->quantity);
        $this->assertSame(7.0, (float) $bandage->fresh()->quantity);
        $pending = $draft->fresh();
        $this->assertSame($bandage->id, $pending->payload['rows'][0]['matched_item_id']);
        $this->assertNotEmpty($pending->payload['rows'][0]['import_error']);

        app(AdminController::class)->commitInventoryImport($this->draftRequest($pending));
        $this->assertSame(20.0, (float) $bandage->fresh()->quantity);
        $this->assertSame(9.0, (float) $gauze->fresh()->quantity);
    }

    public function test_incomplete_or_forged_rows_cannot_drop_pending_work_or_target_other_items(): void
    {
        $item = Item::create(['name' => 'Unrelated item', 'category' => 'Supplies', 'quantity' => 88]);
        $draft = $this->draft([['name' => 'Valid new item'], ['name' => 'Still pending', 'selected' => 0]]);
        try {
            app(AdminController::class)->commitInventoryImport($this->draftRequest($draft, [$draft->payload['rows'][0]]));
            $this->fail('Incomplete rows were accepted');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertSame(1, Item::count());
            $this->assertCount(2, $draft->fresh()->payload['rows']);
        }
        $rows = $draft->payload['rows'];
        $rows[0]['matched_item_id'] = $item->id; // Client-supplied targets must be ignored.
        app(AdminController::class)->commitInventoryImport($this->draftRequest($draft, $rows));
        $this->assertSame(88.0, (float) $item->fresh()->quantity);
        $this->assertSame(2, Item::count());
    }

    public function test_microphones_are_disabled_only_on_inventory_and_pending_route_keeps_import_permission(): void
    {
        $source = file_get_contents(resource_path('views/admin/inventory.blade.php'));
        $this->assertStringContainsString("@section('disable_voice_inputs', 'true')", $source);
        $layout = file_get_contents(resource_path('views/layouts/admin.blade.php'));
        $start = strpos($layout, "@hasSection('disable_voice_inputs')");
        $conditional = substr($layout, $start, strpos($layout, '@endif', $start) - $start + strlen('@endif'));
        $this->assertStringNotContainsString('voice-field-inline-mic', \Illuminate\Support\Facades\Blade::render("@section('disable_voice_inputs', 'true')".$conditional, [], true));
        $this->assertStringContainsString('voice-field-inline-mic', \Illuminate\Support\Facades\Blade::render($conditional, [], true));
        $route = app('router')->getRoutes()->getByName('admin.inventory.import.pending');
        $this->assertContains('module.permission:inventory.import', $route->gatherMiddleware());
        $openRoute = app('router')->getRoutes()->getByName('admin.inventory.import.drafts.open');
        $this->assertContains('module.permission:inventory.import', $openRoute->gatherMiddleware());
        $this->assertStringNotContainsString('>Discard Pending</button>', $source);
    }

    public function test_three_uploads_create_separate_file_drafts_and_only_the_opened_file_is_reviewed(): void
    {
        $analyzer = \Mockery::mock(\App\Services\InventoryImportAnalyzer::class);
        foreach (['first.csv', 'second.csv', 'third.csv'] as $name) {
            $analyzer->shouldReceive('analyze')->once()->ordered()->andReturn(['ok' => true, 'source_name' => $name,
                'source_type' => 'csv', 'quality' => ['confidence' => 100], 'rows' => [
                    ['name' => 'Supply from '.$name, 'category' => 'Supplies', 'quantity' => 10, 'unit' => 'pcs', 'date_added' => '2026-11-29'],
                ]]);
            $request = $this->itemRequest([]);
            $request->files->set('inventory_import_file', \Illuminate\Http\UploadedFile::fake()->create($name, 1, 'text/csv'));
            $response = app(AdminController::class)->analyzeInventoryImport($request, $analyzer);
            $uploaded = InventoryImportDraft::orderByDesc('id')->firstOrFail();
            $this->assertSame(route('admin.inventory.import.drafts.open', ['draft' => $uploaded->id]), $response->getTargetUrl());
            $this->assertSame($name, app(AdminController::class)->openInventoryImportDraft($uploaded->id)->getData()['inventoryImportPreview']['source_name']);
        }
        $drafts = InventoryImportDraft::orderBy('id')->get();
        $this->assertCount(3, $drafts);
        $draft = $drafts[0];
        $this->assertSame(1, (int) $draft->user_id);
        $this->assertSame('Supply from first.csv', $draft->payload['rows'][0]['name']);
        $this->assertTrue(\Illuminate\Support\Str::isUuid($draft->payload['rows'][0]['row_id']));
        $this->assertSame(0, Item::count());
        $this->flushSession();
        $view = app(AdminController::class)->inventory()->getData();
        $this->assertNull($view['inventoryImportPreview']);
        $this->assertCount(3, $view['inventoryImportDrafts']);
        $this->assertArrayNotHasKey('rows', $view['inventoryImportDrafts'][0]);
        $opened = app(AdminController::class)->openInventoryImportDraft($drafts[1]->id);
        $this->assertSame($drafts[1]->id, $opened->getData()['inventoryImportPreview']['draft_id']);
        $otherTab = app(AdminController::class)->openInventoryImportDraft($drafts[2]->id);
        $this->assertSame($drafts[2]->id, $otherTab->getData()['inventoryImportPreview']['draft_id']);
        $this->assertSame($drafts[1]->id, $opened->getData()['inventoryImportPreview']['draft_id']);
        $this->assertNull(app(AdminController::class)->inventory()->getData()['inventoryImportPreview']);
        $rows = $drafts[1]->payload['rows'];
        $rows[0]['name'] = 'Edited second file';
        app(AdminController::class)->savePendingInventoryImport($this->draftRequest($drafts[1], $rows));
        $this->assertSame('Edited second file', $drafts[1]->fresh()->payload['rows'][0]['name']);
        $this->assertSame('Supply from first.csv', $drafts[0]->fresh()->payload['rows'][0]['name']);
        $this->assertSame('Supply from third.csv', $drafts[2]->fresh()->payload['rows'][0]['name']);
        app(AdminController::class)->commitInventoryImport($this->draftRequest($drafts[1]->fresh()));
        $this->assertSame(['Edited second file'], Item::pluck('name')->all());
        $this->assertSame(2, InventoryImportDraft::count());
        $this->assertSame(1, $drafts[0]->fresh()->version);
        $this->assertSame(1, $drafts[2]->fresh()->version);
    }

    public function test_rows_from_another_file_cannot_be_submitted_for_the_opened_draft(): void
    {
        $first = $this->draft([['name' => 'First file']]);
        $second = $this->draft([['name' => 'Second file']]);
        foreach (['savePendingInventoryImport', 'commitInventoryImport'] as $method) {
            try {
                app(AdminController::class)->{$method}($this->draftRequest($first, $second->payload['rows']));
                $this->fail('Rows from another file were accepted');
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $this->assertArrayHasKey('import_items', $exception->errors());
            }
        }
        $this->assertSame(0, Item::count());
        $this->assertSame(2, InventoryImportDraft::count());
        $this->assertSame(1, $first->fresh()->version);
        $this->assertSame(1, $second->fresh()->version);
    }

    public function test_multi_file_migration_preserves_existing_drafts_and_refuses_a_lossy_rollback(): void
    {
        $migration = require database_path('migrations/2026_11_29_000003_allow_multiple_inventory_import_drafts.php');
        $first = $this->draft([['name' => 'Existing draft']]);
        $migration->down();
        $migration->up();
        $second = $this->draft([['name' => 'Additional file']]);
        try {
            $migration->down();
            $this->fail('A rollback restored a unique owner constraint despite multiple files');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('No drafts were removed', $exception->getMessage());
        }
        $this->assertSame('Existing draft', $first->fresh()->payload['rows'][0]['name']);
        $this->assertSame('Additional file', $second->fresh()->payload['rows'][0]['name']);
        $this->assertSame(2, InventoryImportDraft::count());
    }

    public function test_import_medicine_type_uses_configured_choices_is_optional_and_does_not_create_unknown_types(): void
    {
        $this->assertCount(0, app(AdminController::class)->inventory()->getData()['inventoryImportMedicineTypes']);
        $type = \App\Models\MedicineType::create(['name' => 'Configured analgesic']);
        $this->assertSame([$type->name], app(AdminController::class)->inventory()->getData()['inventoryImportMedicineTypes']->pluck('name')->all());
        $draft = $this->draft([
            ['name' => 'Medicine with type', 'category' => 'Medicine', 'medicine_type' => $type->name],
            ['name' => 'Medicine without type', 'category' => 'Medicine', 'medicine_type' => ''],
            ['name' => 'Supply ignores medicine type', 'category' => 'Supplies', 'medicine_type' => 'Not configured'],
            ['name' => 'Medicine unknown type', 'category' => 'Medicine', 'medicine_type' => 'Not configured'],
        ]);
        app(AdminController::class)->savePendingInventoryImport($this->draftRequest($draft));
        $this->assertSame($type->name, $draft->fresh()->payload['rows'][0]['medicine_type']);
        $this->assertSame(0, Item::count());
        app(AdminController::class)->commitInventoryImport($this->draftRequest($draft->fresh()));
        $withType = Item::where('name', 'Medicine with type')->firstOrFail();
        $this->assertSame($type->id, (int) $withType->medicine_type_id);
        $this->assertSame($type->name, $withType->medicine_type);
        $this->assertNull(Item::where('name', 'Medicine without type')->firstOrFail()->medicine_type_id);
        $this->assertNull(Item::where('name', 'Supply ignores medicine type')->firstOrFail()->medicine_type_id);
        $this->assertSame(3, Item::count());
        $this->assertSame(1, \App\Models\MedicineType::count());
        $pending = $draft->fresh();
        $this->assertCount(1, $pending->payload['rows']);
        $this->assertStringContainsString('Choose an existing medicine type', $pending->payload['rows'][0]['import_error']);
        $rows = $pending->payload['rows'];
        $rows[0]['medicine_type'] = '';
        app(AdminController::class)->commitInventoryImport($this->draftRequest($pending, $rows));
        $this->assertSame(4, Item::count());
        $this->assertSame(0, InventoryImportDraft::count());
        $this->assertSame(1, \App\Models\MedicineType::count());
    }
}
