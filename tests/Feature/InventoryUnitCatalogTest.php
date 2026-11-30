<?php

namespace Tests\Feature;

use App\Models\InventoryUnit;
use App\Models\User;
use App\Services\InventoryDataNormalizer;
use App\Services\InventoryUnitCatalog;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryUnitCatalogTest extends TestCase
{
    private const REQUESTED = [
        'nebule' => 'Nebule', 'respule' => 'Respule', 'suppository' => 'Suppository',
        'lozenge' => 'Lozenge', 'patch' => 'Patch', 'packet' => 'Packet',
        'bundle' => 'Bundle', 'swab' => 'Swab', 'pad' => 'Pad',
        'cotton ball' => 'Cotton Ball', 'gauze pad' => 'Gauze Pad',
        'bandage' => 'Bandage', 'dressing' => 'Dressing', 'iv bag' => 'IV Bag',
        'pre-filled syringe' => 'Pre-filled Syringe', 'iu' => 'International Unit (IU)',
        'test' => 'Test', 'kit' => 'Kit',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        (require database_path('migrations/2026_11_30_000002_create_inventory_units_table.php'))->up();
        \Illuminate\Support\Facades\Schema::create('medicine_types', function ($table) {
            $table->id(); $table->string('name')->unique(); $table->timestamps();
        });
        // Controller permission checks remain active; no clinic database is used.
        $this->withoutMiddleware();
        $this->asRole('admin', ['inventory.view', 'inventory.manage']);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function asRole(string $role, array $permissions): void
    {
        $this->actingAs((new User())->forceFill([
            'id' => 7, 'name' => 'Synthetic unit manager', 'user_role' => $role,
            'module_permissions' => $permissions,
        ]));
    }

    public function test_all_eighteen_requested_units_are_standard_choices_and_normalize(): void
    {
        $catalog = new InventoryUnitCatalog();
        $units = array_merge(...array_values($catalog->groups()));
        foreach (self::REQUESTED as $value => $label) {
            $this->assertSame($label, $units[$value] ?? null);
            $this->assertTrue($catalog->isDefault($value));
            $this->assertTrue($catalog->isDefault($label));
            $this->assertSame($value, (new InventoryDataNormalizer())->normalizeUnit($label));
        }
    }

    public function test_custom_unit_is_saved_once_and_available_on_a_fresh_catalog_read(): void
    {
        $this->postJson(route('admin.inventory.units.store'), ['name' => '  Carton   Tray  '])
            ->assertCreated()->assertJsonPath('unit.value', 'Carton Tray')->assertJsonPath('unit.label', 'Carton Tray');
        $this->assertDatabaseCount('inventory_units', 1);
        $this->assertSame('Carton Tray', (new InventoryUnitCatalog())->groups()['Custom Units']['Carton Tray']);
        $this->postJson(route('admin.inventory.units.store'), ['name' => 'carton tray'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson(route('admin.inventory.units.store'), ['name' => 'CARTON    TRAY'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertDatabaseCount('inventory_units', 1);
    }

    public function test_standard_names_labels_and_plural_aliases_cannot_be_added_again(): void
    {
        foreach (['Set', 'sets', 'Nebule', 'NEBULES', 'International Unit (IU)', 'iu', 'Pre filled syringe', 'Pieces (pcs)'] as $name) {
            $this->postJson(route('admin.inventory.units.store'), ['name' => $name])
                ->assertUnprocessable()->assertJsonValidationErrors('name');
        }
        $this->assertDatabaseCount('inventory_units', 0);
    }

    public function test_invalid_names_are_rejected(): void
    {
        foreach (['', '   ', ['Bad'], '<script>alert(1)</script>', str_repeat('a', 51)] as $name) {
            $this->postJson(route('admin.inventory.units.store'), ['name' => $name])
                ->assertUnprocessable()->assertJsonValidationErrors('name');
        }
        $this->assertDatabaseCount('inventory_units', 0);
    }

    public function test_import_only_view_only_and_student_accounts_cannot_add_units(): void
    {
        foreach ([['admin', ['inventory.view', 'inventory.import']], ['admin', ['inventory.view']], ['student', ['inventory.view', 'inventory.manage']]] as [$role, $permissions]) {
            $this->asRole($role, $permissions);
            $this->postJson(route('admin.inventory.units.store'), ['name' => 'Carton'])->assertForbidden();
        }
        $this->assertDatabaseCount('inventory_units', 0);
        $route = app('router')->getRoutes()->getByName('admin.inventory.units.store');
        $this->assertContains('module.permission:inventory.manage', $route->gatherMiddleware());
        $this->assertContains('admin.guard', $route->gatherMiddleware());
    }

    public function test_historical_and_unknown_units_are_preserved_without_modifying_data(): void
    {
        InventoryUnit::create(['name' => 'Carton', 'normalized_name' => 'carton']);
        $before = InventoryUnit::first()->getAttributes();
        $groups = (new InventoryUnitCatalog())->groups(['g', 'piece', 'Legacy container', 'set', '', 'Carton']);
        $this->assertSame(['g' => 'g', 'piece' => 'piece', 'Legacy container' => 'Legacy container'], $groups['Existing Units']);
        $this->assertSame('Set', $groups['Count Units']['set']);
        $this->assertSame($before, InventoryUnit::first()->getAttributes());
    }

    public function test_inventory_medicine_type_saves_to_the_existing_catalog_and_rejects_duplicates(): void
    {
        $this->postJson(route('admin.inventory.medicine-types.store'), ['name' => '  New   Antihistamine  '])
            ->assertCreated()->assertJsonPath('medicine_type.label', 'New Antihistamine')->assertJsonPath('medicine_type.value', '1');
        $this->postJson(route('admin.inventory.medicine-types.store'), ['name' => 'new antihistamine'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertDatabaseCount('medicine_types', 1);
        $this->assertDatabaseHas('medicine_types', ['name' => 'New Antihistamine']);
        foreach (['', '  ', '<script>bad</script>', str_repeat('a', 256)] as $name) {
            $this->postJson(route('admin.inventory.medicine-types.store'), ['name' => $name])
                ->assertUnprocessable()->assertJsonValidationErrors('name');
        }
    }

    public function test_inventory_medicine_type_creation_requires_inventory_manage_permission(): void
    {
        $this->asRole('admin', ['inventory.view', 'inventory.import']);
        $this->postJson(route('admin.inventory.medicine-types.store'), ['name' => 'New Type'])->assertForbidden();
        $this->assertDatabaseCount('medicine_types', 0);
        $this->assertContains('module.permission:inventory.manage', app('router')->getRoutes()
            ->getByName('admin.inventory.medicine-types.store')->gatherMiddleware());
    }
}
