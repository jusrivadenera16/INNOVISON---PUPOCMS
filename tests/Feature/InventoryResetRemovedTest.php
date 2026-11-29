<?php

namespace Tests\Feature;

use App\Http\Controllers\AdminController;
use App\Models\Consultation;
use App\Models\ConsultationMedicine;
use Tests\TestCase;

class InventoryResetRemovedTest extends TestCase
{
    public function test_bulk_inventory_reset_has_no_routes_handlers_or_service(): void
    {
        $routes = app('router')->getRoutes();
        foreach (['admin.inventory.reset', 'admin.inventory.reset.preview'] as $name) {
            $this->assertNull($routes->getByName($name));
        }
        foreach ($routes as $route) {
            $this->assertNotContains($route->uri(), ['admin/inventory/reset', 'admin/inventory/reset-preview']);
        }
        $this->assertFalse(method_exists(AdminController::class, 'previewInventoryReset'));
        $this->assertFalse(method_exists(AdminController::class, 'clearCurrentInventory'));
        $this->assertFileDoesNotExist(app_path('Services/InventoryResetService.php'));
        $this->assertFileDoesNotExist(resource_path('views/admin/partials/inventory-reset-dialog.blade.php'));
        foreach (['admin.inventory', 'admin.inventory.store', 'admin.inventory.update', 'admin.inventory.import.commit'] as $name) {
            $this->assertNotNull($routes->getByName($name), $name);
        }
    }

    public function test_reset_controls_are_absent_but_issued_record_unit_support_is_retained(): void
    {
        $view = file_get_contents(resource_path('views/admin/inventory.blade.php'));
        foreach (['inventoryReset', 'open-inventory-reset', 'Clear Current Inventory', 'inventory-reset-dialog'] as $control) {
            $this->assertStringNotContainsString($control, $view);
        }
        $this->assertContains('medicine_unit', (new Consultation())->getFillable());
        $this->assertContains('unit', (new ConsultationMedicine())->getFillable());
        $this->assertFileExists(database_path('migrations/2026_11_29_000004_preserve_issued_medicine_units.php'));
    }
}
