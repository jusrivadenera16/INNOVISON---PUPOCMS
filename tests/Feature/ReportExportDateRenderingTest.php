<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Tests\TestCase;

class ReportExportDateRenderingTest extends TestCase
{
    public function test_mar_export_uses_selected_as_of_and_submission_dates(): void
    {
        $html = view('admin.reports.print-reports', [
            'type' => 'mar',
            'title' => 'MAR Test',
            'monthFilter' => '2026-12',
            'dateFrom' => Carbon::parse('2026-12-01'),
            'dateTo' => Carbon::parse('2026-12-10'),
            'submissionDate' => Carbon::parse('2026-12-12'),
            'isPdf' => true,
            'data' => collect(),
            'marClearanceTypes' => collect(),
            'marClearanceIssuances' => collect(),
            'marExcusedLetterBreakdown' => [],
            'gadTables' => [],
            'marServiceSummary' => [
                'referrals' => [],
                'clinic_document_services' => ['student' => 0, 'faculty' => 0, 'admin' => 0, 'dependent' => 0],
                'other_services' => ['student' => 0, 'faculty' => 0, 'admin' => 0, 'dependent' => 0],
                'online_consultations' => [],
            ],
        ])->render();

        $this->assertStringContainsString('As of December 10, 2026', $html);
        $this->assertStringContainsString('December 12, 2026', $html);
    }

    public function test_inventory_export_uses_selected_as_of_and_submission_dates(): void
    {
        $html = view('admin.reports.print-reports', [
            'type' => 'inventory',
            'title' => 'Inventory Test',
            'monthFilter' => '2026-12',
            'inventoryScope' => 'all',
            'inventoryReportAsOf' => Carbon::parse('2026-12-10'),
            'inventoryPreparedBy' => null,
            'dateFrom' => Carbon::parse('2026-12-01'),
            'dateTo' => Carbon::parse('2026-12-10'),
            'submissionDate' => Carbon::parse('2026-12-12'),
            'isPdf' => true,
            'data' => collect(),
        ])->render();

        $this->assertStringContainsString('As of December 10, 2026', $html);
        $this->assertStringContainsString('December 12, 2026', $html);
    }

    public function test_appointment_export_shows_linked_consultation_condition_separately_from_service(): void
    {
        $appointment = (object) [
            'date' => '2026-12-10',
            'name' => 'Test Patient',
            'user' => null,
            'user_type' => 'Student',
            'service' => 'General Consultation',
            'remarks' => null,
            'status' => 'Completed',
            'consultation' => (object) [
                'medicalCondition' => (object) ['name' => 'Respiratory Disorder'],
            ],
        ];

        $html = view('admin.reports.print-reports', [
            'type' => 'appointment',
            'title' => 'Appointment Test',
            'monthFilter' => '2026-12',
            'dateFrom' => Carbon::parse('2026-12-01'),
            'dateTo' => Carbon::parse('2026-12-10'),
            'submissionDate' => Carbon::parse('2026-12-12'),
            'isPdf' => true,
            'data' => collect([$appointment]),
        ])->render();

        $this->assertStringContainsString('Purpose / Reason', $html);
        $this->assertStringContainsString('Medical Condition', $html);
        $this->assertStringContainsString('General Consultation', $html);
        $this->assertStringContainsString('Respiratory Disorder', $html);
    }

    public function test_health_forms_pdf_uses_selected_submission_date(): void
    {
        $html = view('admin.reports.health-forms-export-pdf', [
            'rows' => collect(),
            'reportCourse' => 'All Courses',
            'reportLevel' => '',
            'schoolYear' => '2026-2027',
            'dateFrom' => Carbon::parse('2026-12-01'),
            'dateTo' => Carbon::parse('2026-12-10'),
            'generatedAt' => Carbon::parse('2026-12-16'),
            'submissionDate' => Carbon::parse('2026-12-12'),
            'preparedByIdentityOverride' => ['name' => 'Test Staff', 'position' => 'Clinic Staff'],
            'showSignatures' => false,
            'showLetterhead' => false,
        ])->render();

        $this->assertStringContainsString('Dec 12, 2026', $html);
        $this->assertStringNotContainsString('Dec 16, 2026', $html);
    }
}
