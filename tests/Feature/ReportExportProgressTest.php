<?php

namespace Tests\Feature;

use App\Http\Middleware\{EnsureSuperAdminExportAccess, TrackReportExportProgress};
use App\Models\User;
use App\Support\ReportExportProgress;
use Illuminate\Support\Facades\{Cache, Route};
use Tests\TestCase;

class ReportExportProgressTest extends TestCase
{
    private int $builds = 0;
    private string $id = '371d72d4-02a4-4198-a0ac-68680a8041e6';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'cache.stores.file' => ['driver' => 'array'], 'session.driver' => 'array']);
        app('cache')->purge('file');
        foreach (['/testing/export', '/testing/other-export'] as $url) {
            Route::get($url, function () {
                $this->builds++;
                ReportExportProgress::report(35, 'Generating PDF pages');
                ReportExportProgress::report(10, 'Generating PDF pages');
                if (request()->attributes->has(ReportExportProgress::ATTRIBUTE)) {
                    $this->assertSame(35, ReportExportProgress::read(request()->attributes->get(ReportExportProgress::ATTRIBUTE)['key'])['percent']);
                }
                return response('%PDF-synthetic', 200, ['Content-Type' => 'application/pdf']);
            })->middleware([EnsureSuperAdminExportAccess::class, TrackReportExportProgress::class]);
        }
    }

    private function owner(int $id = 101, string $role = 'superadmin'): void
    {
        $this->actingAs((new User())->forceFill(['id' => $id, 'name' => 'Synthetic exporter', 'user_role' => $role]));
    }

    public function test_progress_is_monotonic_owner_and_endpoint_scoped_and_never_builds_during_polling(): void
    {
        $this->owner();
        $this->withHeaders(['X-Export-Progress-ID' => $this->id])->get('/testing/export')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Length', '14')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertFalse(request()->attributes->has(ReportExportProgress::ATTRIBUTE));
        $status = '/testing/export?export_progress_status='.$this->id;
        $this->getJson($status)->assertExactJson(['percent' => 85, 'label' => 'Receiving file'])->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(1, $this->builds);
        $this->getJson('/testing/other-export?export_progress_status='.$this->id)->assertJsonPath('percent', 0);
        $this->owner(102);
        $this->getJson($status)->assertJsonPath('percent', 0);
        $this->assertSame(1, $this->builds);
        $this->assertSame(['percent', 'label'], array_keys(ReportExportProgress::read(ReportExportProgress::key(101, 'testing/export', $this->id))));
    }

    public function test_progress_preserves_existing_role_gate_and_rejects_invalid_tokens_without_building(): void
    {
        $this->owner();
        $this->getJson('/testing/export?export_progress_status=bad')->assertStatus(422);
        $this->withHeaders(['X-Export-Progress-ID' => 'bad'])->getJson('/testing/export')->assertStatus(422);
        $this->owner(102, 'admin');
        $this->getJson('/testing/export?export_progress_status='.$this->id)->assertForbidden();
        $this->assertSame(0, $this->builds);
    }

    public function test_optional_cache_failure_does_not_prevent_downloading(): void
    {
        $this->owner();
        Cache::shouldReceive('store')->with('file')->andThrow(new \RuntimeException('Synthetic unavailable cache'));
        Route::get('/testing/no-cache', fn () => response('%PDF-synthetic', 200, ['Content-Type' => 'application/pdf']))
            ->middleware(TrackReportExportProgress::class);
        $this->withHeaders(['X-Export-Progress-ID' => $this->id])->get('/testing/no-cache')->assertOk();
        $this->getJson('/testing/no-cache?export_progress_status='.$this->id)->assertJsonPath('percent', 0);
    }

    public function test_existing_downloads_without_a_progress_header_still_work(): void
    {
        $this->owner();
        $this->get('/testing/export')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(1, $this->builds);
        $this->assertFalse(request()->attributes->has(ReportExportProgress::STATUS_ATTRIBUTE));
    }

    public function test_only_verified_status_polls_are_excluded_from_audit_logs(): void
    {
        $method = new \ReflectionMethod(\App\Http\Middleware\AuditTrailMiddleware::class, 'shouldSkipPassiveView');
        $audit = app(\App\Http\Middleware\AuditTrailMiddleware::class);
        $request = \Illuminate\Http\Request::create('/admin/reports/print-reports?export_progress_status='.$this->id);
        $this->assertFalse($method->invoke($audit, $request));
        $request->attributes->set(ReportExportProgress::STATUS_ATTRIBUTE, true);
        $this->assertTrue($method->invoke($audit, $request));
        $request->setMethod('POST');
        $this->assertFalse($method->invoke($audit, $request));
    }

    public function test_all_existing_export_routes_keep_their_permission_gates_before_progress_tracking(): void
    {
        $matched = 0;
        foreach (Route::getRoutes() as $route) {
            if (!in_array($route->uri(), ['admin/reports/print-reports', 'assistant/reports/print-reports',
                'admin/reports/health-forms/export', 'assistant/reports/health-forms/export',
                'admin/reports/health-forms-logbook/export', 'assistant/reports/health-forms-logbook/export'], true)) continue;
            $middleware = $route->gatherMiddleware();
            $this->assertContains('module.permission:reports.export_reports', $middleware);
            $this->assertContains('superadmin.export', $middleware);
            $this->assertGreaterThan(array_search('superadmin.export', $middleware, true), array_search(TrackReportExportProgress::class, $middleware, true));
            $matched++;
        }
        $this->assertSame(6, $matched);
    }
}
