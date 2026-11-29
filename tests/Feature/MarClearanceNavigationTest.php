<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class MarClearanceNavigationTest extends TestCase
{
    public function test_mar_button_opens_the_existing_clearance_types_page_but_export_has_no_shortcut(): void
    {
        $actor = new class extends User {
            public bool $allowMedicalSettings = true;
            public function canAccessPermission(string $permission): bool { return $this->allowMedicalSettings; }
        };
        $this->actingAs($actor);
        $source = file_get_contents(resource_path('views/admin/reports/mar.blade.php'));
        $start = strpos($source, '<div class="mar-header-bar">');
        $header = substr($source, $start, strpos($source, '</div>', $start) - $start + strlen('</div>'));
        $html = Blade::render($header, [], true);
        $this->assertStringContainsString('href="'.route('mar-clearance-types.index').'"', $html);
        $this->assertStringContainsString('Manage Clearance Types', $html);
        $route = app('router')->getRoutes()->getByName('mar-clearance-types.index');
        $this->assertSame(\App\Http\Controllers\MarClearanceTypeController::class.'@index', $route->getActionName());
        foreach (['export-report-page', 'mar-clearance-settings'] as $partial) {
            $this->assertStringNotContainsString("route('mar-clearance-types.index')", file_get_contents(resource_path('views/admin/reports/partials/'.$partial.'.blade.php')));
        }
        $this->assertStringContainsString("route('mar-clearance-types.index')", file_get_contents(resource_path('views/admin/settings-medical-configuration.blade.php')));
        $actor->allowMedicalSettings = false;
        $this->assertStringNotContainsString('Manage Clearance Types', Blade::render($header, [], true));
    }
}
