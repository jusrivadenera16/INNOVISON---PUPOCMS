<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\InventoryImportDraft;
use App\Models\Item;
use App\Models\User;
use App\Services\InventoryResetService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryResetTest extends TestCase
{
    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::statement('PRAGMA foreign_keys = ON');
        Schema::create('users', function (Blueprint $table) { $table->id(); $table->string('name'); });
        DB::table('users')->insert(['id' => 1, 'name' => 'Synthetic admin']);
        foreach ([new Item(), new ActivityLog()] as $model) {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();
                foreach ($model->getFillable() as $column) $table->text($column)->nullable();
                $table->timestamps();
            });
        }
        Schema::create('consultations', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id')->nullable(); $table->string('name')->nullable();
            $table->foreignId('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->string('medicine')->nullable(); $table->decimal('medicine_quantity', 12, 4)->nullable();
            $table->date('consultation_date')->nullable(); $table->text('comments')->nullable();
            $table->timestamps(); $table->softDeletes();
        });
        (require database_path('migrations/2026_09_01_000000_create_consultation_medicines_table.php'))->up();
        (require database_path('migrations/2026_11_04_000003_create_consultation_supplies_table.php'))->up();
        (require database_path('migrations/2026_11_29_000004_preserve_issued_medicine_units.php'))->up();
        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id(); $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('type'); $table->decimal('quantity', 12, 4);
        });
        Schema::create('inventory_logs', function (Blueprint $table) {
            $table->id(); $table->foreignId('item_id')->constrained('items')->cascadeOnDelete(); $table->string('notes');
        });
        Schema::create('medicine_types', function (Blueprint $table) { $table->id(); $table->string('name'); });
        (require database_path('migrations/2026_11_29_000002_create_inventory_import_drafts.php'))->up();
        (require database_path('migrations/2026_11_29_000003_allow_multiple_inventory_import_drafts.php'))->up();
        $this->actor = (new User())->forceFill(['id' => 1, 'name' => 'Synthetic admin', 'user_role' => 'superadmin']);
        $this->actingAs($this->actor);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function seedIssuances(): array
    {
        $medicine = Item::create(['name' => 'Current medicine name', 'category' => 'Medicine', 'unit' => 'box',
            'dispensing_unit' => 'tablet', 'units_per_stock_unit' => 100, 'quantity' => 4, 'consumed' => 10]);
        $supply = Item::create(['name' => 'Current supply name', 'category' => 'Supplies', 'unit' => 'pcs', 'quantity' => 8]);
        DB::table('consultations')->insert([
            ['id' => 1, 'user_id' => 51, 'name' => 'Synthetic recipient', 'item_id' => $medicine->id,
                'medicine' => 'Original issued medicine', 'medicine_quantity' => 10, 'consultation_date' => '2026-11-12',
                'comments' => 'Preserve clinical notes', 'created_at' => '2026-11-12 09:00:00', 'updated_at' => '2026-11-12 09:00:00'],
            ['id' => 2, 'user_id' => 52, 'name' => 'Unrelated recipient', 'item_id' => null,
                'medicine' => 'None', 'medicine_quantity' => 0, 'consultation_date' => '2026-11-10',
                'comments' => 'Do not touch', 'created_at' => '2026-11-10 09:00:00', 'updated_at' => '2026-11-10 09:00:00'],
        ]);
        DB::table('consultation_medicines')->insert(['consultation_id' => 1, 'item_id' => $medicine->id,
            'medicine' => ' Original issued medicine ', 'quantity' => 10, 'created_at' => '2026-11-12 09:00:00', 'updated_at' => '2026-11-12 09:00:00']);
        DB::table('consultation_supplies')->insert(['consultation_id' => 1, 'item_id' => $supply->id,
            'supply' => 'Original issued gloves', 'quantity' => 2, 'unit' => 'pair', 'created_at' => '2026-11-12 09:00:00', 'updated_at' => '2026-11-12 09:00:00']);
        DB::table('inventory_movements')->insert(['item_id' => $medicine->id, 'type' => 'consumed', 'quantity' => -10]);
        DB::table('inventory_logs')->insert(['item_id' => $supply->id, 'notes' => 'Synthetic stock movement']);
        DB::table('medicine_types')->insert(['name' => 'Analgesic']);
        return [$medicine, $supply];
    }

    private function records(): array
    {
        $result = [];
        foreach (['items', 'inventory_movements', 'inventory_logs', 'consultations', 'consultation_medicines', 'consultation_supplies', 'medicine_types', 'inventory_import_drafts', 'activity_logs'] as $table) {
            $result[$table] = DB::table($table)->orderBy('id')->get()->toArray();
        }
        return $result;
    }

    private function clear(array $preview): array
    {
        return app(InventoryResetService::class)->clear($this->actor, $preview['confirmation_token'], 'DELETE INVENTORY');
    }

    public function test_preview_is_read_only_and_clear_keeps_every_issued_patient_record(): void
    {
        $this->seedIssuances();
        $before = $this->records();
        $preview = app(InventoryResetService::class)->preview($this->actor);
        $this->assertTrue($preview['can_clear']);
        $this->assertSame(2, $preview['item_count']);
        $this->assertSame(1, $preview['patient_record_count']);
        $this->assertEquals($before, $this->records(), 'Opening the preview must not alter any data');
        $result = $this->clear($preview);
        $this->assertSame(2, $result['deleted_items']);
        $this->assertSame(0, Item::count());
        $this->assertSame(0, DB::table('inventory_movements')->count());
        $this->assertSame(0, DB::table('inventory_logs')->count());
        $after = $this->records();
        foreach (['consultations', 'consultation_medicines', 'consultation_supplies'] as $table) {
            $this->assertCount(count($before[$table]), $after[$table]);
            foreach ($before[$table] as $index => $record) {
                foreach ((array) $record as $field => $value) {
                    if (in_array($field, ['item_id', 'medicine_unit', 'unit'], true)) continue;
                    $this->assertSame($value, $after[$table][$index]->{$field}, "$table.$field must remain unchanged");
                }
            }
        }
        $this->assertNull($after['consultations'][0]->item_id);
        $this->assertSame('tablet', $after['consultations'][0]->medicine_unit);
        $this->assertSame('tablet', $after['consultation_medicines'][0]->unit);
        $this->assertSame('pair', $after['consultation_supplies'][0]->unit);
        $this->assertSame(' Original issued medicine ', $after['consultation_medicines'][0]->medicine);
        $this->assertEquals($before['consultations'][1], $after['consultations'][1]);
        $this->assertEquals($before['medicine_types'], $after['medicine_types']);
        $this->assertSame('Inventory Cleared', ActivityLog::firstOrFail()->action);
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_existing_and_soft_deleted_legacy_issuances_keep_names_quantities_and_dates(): void
    {
        [$medicine] = $this->seedIssuances();
        DB::table('consultations')->insert(['id' => 3, 'user_id' => 53, 'name' => 'Inactive recipient',
            'item_id' => $medicine->id, 'medicine' => '', 'medicine_quantity' => 3,
            'consultation_date' => '2026-10-01', 'deleted_at' => '2026-11-01 10:00:00']);
        $this->clear(app(InventoryResetService::class)->preview($this->actor));
        $old = DB::table('consultations')->where('id', 3)->first();
        $this->assertNotNull($old);
        $this->assertSame('Current medicine name', $old->medicine);
        $this->assertSame('tablet', $old->medicine_unit);
        $this->assertSame(3.0, (float) $old->medicine_quantity);
        $this->assertSame('2026-10-01', $old->consultation_date);
        $this->assertSame('2026-11-01 10:00:00', $old->deleted_at);
    }

    public function test_drafts_for_all_owners_are_retained_and_only_deleted_item_matches_are_refreshed(): void
    {
        [$medicine] = $this->seedIssuances();
        DB::table('users')->insert(['id' => 2, 'name' => 'Other admin']);
        $payload = ['source_name' => 'first.csv', 'rows' => [
            ['row_id' => 'row-one', 'name' => 'Pending medicine', 'quantity' => 15, 'selected' => true,
                'matched_item_id' => $medicine->id, 'matched_item_name' => $medicine->name, 'match_status' => 'Existing item'],
            ['row_id' => 'row-two', 'name' => 'Other pending item', 'quantity' => 9, 'selected' => false, 'matched_item_id' => null],
        ]];
        $first = InventoryImportDraft::create(['user_id' => 1, 'payload' => $payload]);
        $second = InventoryImportDraft::create(['user_id' => 2, 'payload' => array_replace($payload, ['source_name' => 'second.csv'])]);
        $this->clear(app(InventoryResetService::class)->preview($this->actor));
        $this->assertSame(2, InventoryImportDraft::count());
        foreach ([$first, $second] as $draft) {
            $saved = $draft->fresh();
            $this->assertSame(2, $saved->version);
            $this->assertSame($draft->payload['source_name'], $saved->payload['source_name']);
            $this->assertNull($saved->payload['rows'][0]['matched_item_id']);
            $this->assertSame('New item', $saved->payload['rows'][0]['match_status']);
            $this->assertSame(15, $saved->payload['rows'][0]['quantity']);
            $this->assertTrue($saved->payload['rows'][0]['selected']);
            $this->assertSame($payload['rows'][1], $saved->payload['rows'][1]);
        }
    }

    public function test_invalid_patient_issuance_blocks_both_preview_and_execution_without_deleting_stock(): void
    {
        $this->seedIssuances();
        $validPreview = app(InventoryResetService::class)->preview($this->actor);
        DB::table('consultation_medicines')->update(['quantity' => 0]);
        $before = $this->records();
        $blocked = app(InventoryResetService::class)->preview($this->actor);
        $this->assertFalse($blocked['can_clear']);
        $this->assertNull($blocked['confirmation_token']);
        try { $this->clear($validPreview); $this->fail('An unsafe reset was accepted'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('clear_inventory', $exception->errors()); }
        $this->assertEquals($before, $this->records());
    }

    public function test_stock_changes_new_items_and_replayed_tokens_cannot_clear_unreviewed_inventory(): void
    {
        [$medicine] = $this->seedIssuances();
        $old = app(InventoryResetService::class)->preview($this->actor);
        $medicine->update(['quantity' => 3]);
        try { $this->clear($old); $this->fail('Changed stock was cleared'); }
        catch (ValidationException $exception) { $this->assertStringContainsString('changed after', $exception->getMessage()); }
        $new = app(InventoryResetService::class)->preview($this->actor);
        Item::create(['name' => 'Newly received item', 'unit' => 'pcs', 'quantity' => 30]);
        try { $this->clear($new); $this->fail('A newly added item was cleared'); }
        catch (ValidationException $exception) { $this->assertSame(3, Item::count()); }
        $latest = app(InventoryResetService::class)->preview($this->actor);
        $this->clear($latest);
        Item::create(['name' => 'Fresh inventory', 'quantity' => 12, 'unit' => 'pcs']);
        try { $this->clear($latest); $this->fail('An old reset token deleted new stock'); }
        catch (ValidationException $exception) { $this->assertSame('Fresh inventory', Item::firstOrFail()->name); }
    }

    public function test_unexpected_patient_deletion_rolls_back_items_history_snapshots_drafts_and_audit(): void
    {
        $this->seedIssuances();
        $preview = app(InventoryResetService::class)->preview($this->actor);
        $before = $this->records();
        DB::unprepared('CREATE TRIGGER synthetic_bad_cascade AFTER DELETE ON items BEGIN DELETE FROM consultations WHERE id = 1; END');
        try { $this->clear($preview); $this->fail('Patient deletion was not detected'); }
        catch (ValidationException $exception) { $this->assertStringContainsString('rolled back', $exception->getMessage()); }
        $this->assertEquals($before, $this->records(), 'The entire reset, including preserved snapshots, must roll back');
    }

    public function test_permission_exact_phrase_expiration_and_token_ownership_are_enforced(): void
    {
        $this->seedIssuances();
        $service = app(InventoryResetService::class);
        $preview = $service->preview($this->actor);
        foreach ([['DELETE', $preview['confirmation_token']], ['DELETE INVENTORY', 'forged-token']] as [$phrase, $token]) {
            try { $service->clear($this->actor, $token, $phrase); $this->fail('An invalid confirmation was accepted'); }
            catch (ValidationException $exception) { $this->assertArrayHasKey('clear_inventory', $exception->errors()); }
        }
        $other = (new User())->forceFill(['id' => 2, 'name' => 'Other admin', 'user_role' => 'superadmin']);
        try { $service->clear($other, $preview['confirmation_token'], 'DELETE INVENTORY'); $this->fail('Another admin used the token'); }
        catch (ValidationException $exception) { $this->assertSame(2, Item::count()); }
        $this->travel(16)->minutes();
        try { $this->clear($preview); $this->fail('An expired token was accepted'); }
        catch (ValidationException $exception) { $this->assertSame(2, Item::count()); }
        $this->travelBack();
        $viewer = (new User())->forceFill(['id' => 3, 'user_role' => 'admin', 'module_permissions' => ['inventory.view']]);
        foreach (['preview', 'clear'] as $method) {
            try {
                $method === 'preview' ? $service->preview($viewer) : $service->clear($viewer, $preview['confirmation_token'], 'DELETE INVENTORY');
                $this->fail('A view-only admin could reset inventory');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) { $this->assertSame(403, $exception->getStatusCode()); }
        }
        foreach (['admin.inventory.reset', 'admin.inventory.reset.preview'] as $name) {
            $this->assertContains('module.permission:inventory.manage', app('router')->getRoutes()->getByName($name)->gatherMiddleware());
        }
    }

    public function test_missing_snapshot_schema_blocks_reset_and_the_additive_migration_keeps_existing_values(): void
    {
        $this->seedIssuances();
        Schema::table('consultation_medicines', fn (Blueprint $table) => $table->dropColumn('unit'));
        $preview = app(InventoryResetService::class)->preview($this->actor);
        $this->assertFalse($preview['can_clear']);
        $this->assertStringContainsString('migration', $preview['message']);
        $before = DB::table('consultations')->get()->toJson();
        $migration = require database_path('migrations/2026_11_29_000004_preserve_issued_medicine_units.php');
        $migration->up();
        $migration->down();
        $this->assertTrue(Schema::hasColumn('consultation_medicines', 'unit'));
        $this->assertSame($before, DB::table('consultations')->get()->toJson());
        $this->assertTrue(app(InventoryResetService::class)->preview($this->actor)['can_clear']);
    }

    public function test_confirmed_stock_only_issuance_history_is_deleted_while_patient_issuances_remain(): void
    {
        [$medicine] = $this->seedIssuances();
        $stockOnly = Item::create(['name' => 'Stock-only item', 'unit' => 'pcs', 'quantity' => 5]);
        DB::table('inventory_movements')->insert(['item_id' => $medicine->id, 'type' => 'issued', 'quantity' => -1]);
        DB::table('inventory_movements')->insert(['item_id' => $stockOnly->id, 'type' => 'issued', 'quantity' => -2]);
        $before = $this->records();
        $preview = app(InventoryResetService::class)->preview($this->actor);
        $this->assertTrue($preview['can_clear']);
        $this->assertEquals($before, $this->records(), 'Preview must not delete even explicitly included stock-only history');
        $this->clear($preview);
        $this->assertSame(0, Item::count());
        $this->assertSame(0, DB::table('inventory_movements')->count());
        $this->assertSame(0, DB::table('inventory_logs')->count());
        foreach (['consultations', 'consultation_medicines', 'consultation_supplies'] as $table) {
            $after = DB::table($table)->orderBy('id')->get();
            $this->assertCount(count($before[$table]), $after);
            foreach ($before[$table] as $index => $record) {
                foreach ((array) $record as $field => $value) {
                    if (in_array($field, ['item_id', 'medicine_unit', 'unit'], true)) continue;
                    $this->assertSame($value, $after[$index]->{$field}, "$table.$field must survive stock-only history deletion");
                }
            }
        }
        $this->assertSame('tablet', DB::table('consultation_medicines')->value('unit'));
        $this->assertSame('pair', DB::table('consultation_supplies')->value('unit'));
    }

    public function test_http_preview_confirmation_validation_and_reset_wire_to_the_protected_service(): void
    {
        // Isolate account/IDP/profile infrastructure; retain the real admin guard and module permission middleware.
        $this->withoutMiddleware([
            \App\Http\Middleware\EnsureAccountIsActive::class,
            \App\Http\Middleware\EnsureIdpSessionIsActive::class,
            \App\Http\Middleware\AuditTrailMiddleware::class,
            \App\Http\Middleware\RoleMiddleware::class,
        ]);
        $this->seedIssuances();
        $this->actingAs($this->actor, 'admin');
        $preview = $this->getJson(route('admin.inventory.reset.preview'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        $this->assertTrue($preview['can_clear']);
        $this->postJson(route('admin.inventory.reset'), ['confirmation_token' => $preview['confirmation_token'], 'confirmation' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('confirmation');
        $this->assertSame(2, Item::count());
        $this->post(route('admin.inventory.reset'), ['confirmation_token' => $preview['confirmation_token'], 'confirmation' => 'DELETE INVENTORY'])
            ->assertRedirect(route('admin.inventory'));
        $this->assertSame(0, Item::count());
        $this->assertSame(2, DB::table('consultations')->count());
        $this->assertSame(1, DB::table('consultation_medicines')->count());
        $this->assertSame(1, DB::table('consultation_supplies')->count());
        $viewer = (new User())->forceFill(['id' => 2, 'user_role' => 'admin', 'module_permissions' => ['inventory.view']]);
        $this->actingAs($viewer, 'admin');
        $this->getJson(route('admin.inventory.reset.preview'))->assertForbidden();
        $this->postJson(route('admin.inventory.reset'), ['confirmation_token' => $preview['confirmation_token'], 'confirmation' => 'DELETE INVENTORY'])->assertForbidden();
    }

    public function test_any_unexpected_clinical_value_change_during_snapshot_preservation_rolls_back(): void
    {
        $this->seedIssuances();
        $preview = app(InventoryResetService::class)->preview($this->actor);
        $before = $this->records();
        DB::unprepared('CREATE TRIGGER synthetic_bad_update AFTER UPDATE OF item_id ON consultations BEGIN UPDATE consultations SET comments = "unexpected clinical edit" WHERE id = NEW.id; END');
        try { $this->clear($preview); $this->fail('An unexpected clinical change was accepted'); }
        catch (ValidationException $exception) { $this->assertStringContainsString('rolled back', $exception->getMessage()); }
        $this->assertEquals($before, $this->records());
    }
}
