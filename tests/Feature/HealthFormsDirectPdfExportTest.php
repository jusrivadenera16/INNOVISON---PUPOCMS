<?php

namespace Tests\Feature;

use App\Http\Controllers\HealthFormsPdfExportController;
use App\Http\Controllers\ReportsController;
use App\Models\HealthProfile;
use App\Services\HealthFormsPdfExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Queue, Schema, Storage};
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\HealthPdfExportFixture;
use Tests\TestCase;

class HealthFormsDirectPdfExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HealthPdfExportFixture::schema();
        Schema::drop('health_pdf_jobs');
        Schema::drop('health_pdf_exports');
        config(['health_pdf_exports.scan_size' => 3, 'health_pdf_exports.batch_size' => 2, 'queue.connections.health_pdf.driver' => 'sync']);
        $this->actingAs(HealthPdfExportFixture::owner(), 'admin');
        Queue::fake();
    }

    private function filters(array $extra = []): array
    {
        return $extra + ['date_from' => '2026-01-01', 'date_to' => '2026-11-28', 'output' => 'pdf'];
    }

    public function test_eight_records_download_directly_without_a_worker_or_export_tables(): void
    {
        HealthPdfExportFixture::records(8);
        $before = DB::table('health_profiles')->get()->toJson();
        $response = app(ReportsController::class)->exportHealthForms(Request::create('/admin/reports/export-health-forms', 'GET', $this->filters()));
        $this->assertSame(200, $response->status());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename="health-forms-20260101-20261128.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $pdf = new Fpdi();
        $this->assertGreaterThanOrEqual(4, $pdf->setSourceFile(StreamReader::createByString($response->getContent())));
        $pdf->cleanUp(true);
        $this->assertFalse(Schema::hasTable('health_pdf_exports'));
        $this->assertFalse(Schema::hasTable('health_pdf_jobs'));
        $this->assertSame($before, DB::table('health_profiles')->get()->toJson());
        $this->assertSame([], Storage::disk('health_private')->allFiles('report-exports/health-forms'));
        Queue::assertNothingPushed();
    }

    public function test_direct_export_keeps_filters_and_builds_empty_results_without_leaving_files(): void
    {
        HealthPdfExportFixture::records(8);
        HealthProfile::first()->update(['sex' => 'Male']);
        $builder = app(HealthFormsPdfExport::class);
        $result = $builder->buildDirect(auth('admin')->user(), $this->filters(['gender' => 'female', 'sort' => 'name_desc']));
        $this->assertSame(7, $result['rows']);
        $this->assertStringStartsWith('%PDF-', $result['bytes']);
        $empty = $builder->buildDirect(auth('admin')->user(), $this->filters(['course' => 'Nonexistent course']));
        $this->assertSame(0, $empty['rows']);
        $this->assertGreaterThanOrEqual(1, $empty['pages']);
        $this->assertSame([], Storage::disk('health_private')->allFiles('report-exports/health-forms'));
        Queue::assertNothingPushed();
    }

    public function test_direct_export_still_rejects_a_non_superadmin(): void
    {
        $user = auth('admin')->user();
        $user->user_role = 'admin';
        try {
            app(HealthFormsPdfExportController::class)->direct(Request::create('/', 'GET', $this->filters()), app(HealthFormsPdfExport::class));
            $this->fail('Export permission must remain enforced.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        Queue::assertNothingPushed();
    }

    public function test_direct_failure_cleans_temporary_export_files_without_touching_patient_files(): void
    {
        HealthPdfExportFixture::records(4);
        Storage::disk('health_private')->put('health_profiles/keep.pdf', 'patient-file-placeholder');
        $reports = \Mockery::mock(ReportsController::class)->makePartial();
        $reports->shouldReceive('healthFormsPdfScan')->once()->ordered()->passthru();
        $reports->shouldReceive('healthFormsPdfScan')->once()->ordered()->andReturnUsing(function () {
            $this->assertNotEmpty(Storage::disk('health_private')->allFiles('report-exports/health-forms'));
            throw new \RuntimeException('Synthetic scan failure');
        });
        $this->app->instance(ReportsController::class, $reports);
        try {
            app(HealthFormsPdfExport::class)->buildDirect(auth('admin')->user(), $this->filters());
            $this->fail('Synthetic failure must propagate.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic scan failure', $exception->getMessage());
        }
        Storage::disk('health_private')->assertExists('health_profiles/keep.pdf');
        $this->assertSame([], Storage::disk('health_private')->allFiles('report-exports/health-forms'));
    }
}
