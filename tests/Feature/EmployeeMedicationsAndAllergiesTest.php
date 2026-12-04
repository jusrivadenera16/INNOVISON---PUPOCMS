<?php

namespace Tests\Feature;

use App\Models\EmployeeHealthProfile;
use App\Models\User;
use App\Services\EmployeeHealthFormHistoryService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Blade, DB, Schema};
use Tests\TestCase;

class EmployeeMedicationsAndAllergiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'health_data_encryption.enabled' => false]);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) { $table->id(); $table->string('name'); });
        Schema::create('health_profile_emp', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id')->nullable();
            $table->text('current_medications')->nullable(); $table->text('allergies')->nullable();
            $table->timestamps(); $table->softDeletes();
        });
    }

    public function test_employee_and_dependent_forms_have_separate_optional_prefilled_fields_with_allergies_below(): void
    {
        foreach (['health_form_employee', 'dependent_form'] as $form) {
            $source = file_get_contents(resource_path("views/student/{$form}.blade.php"));
            $start = strpos($source, '<h3 class="section-title mt-4 student-health-form-employee-csp-1">Current Medications</h3>');
            $end = strpos($source, '<div class="btn-row">', $start);
            $html = Blade::render(substr($source, $start, $end - $start), [
                'employeeValue' => fn ($field) => ['current_medications' => 'Synthetic medicine A', 'allergies' => 'Synthetic allergy B'][$field] ?? '',
            ]);
            $document = new \DOMDocument();
            @$document->loadHTML($html);
            $xpath = new \DOMXPath($document);
            $fields = $xpath->query('//textarea');
            $this->assertCount(2, $fields);
            $this->assertSame('current_medications', $fields->item(0)->getAttribute('name'));
            $this->assertSame('Synthetic medicine A', $fields->item(0)->textContent);
            $this->assertSame('allergies', $fields->item(1)->getAttribute('name'));
            $this->assertSame('Synthetic allergy B', $fields->item(1)->textContent);
            foreach ($fields as $field) {
                $this->assertFalse($field->hasAttribute('required'));
                $this->assertSame('1000', $field->getAttribute('maxlength'));
                $this->assertSame(1, $xpath->query('//label[@for="'.$field->getAttribute('id').'"]')->length);
            }
        }
    }

    public function test_saved_values_and_submission_snapshot_keep_medications_and_allergies_separate(): void
    {
        $profile = EmployeeHealthProfile::create(['current_medications' => 'Synthetic medicine A', 'allergies' => 'Synthetic allergy B']);
        $profile = $profile->fresh();
        $this->assertSame('Synthetic medicine A', $profile->current_medications);
        $this->assertSame('Synthetic allergy B', $profile->allergies);
        $profile->setRelation('user', null)->setRelation('approvedBy', null);
        $snapshot = app(EmployeeHealthFormHistoryService::class)->capture($profile)['profile'];
        $this->assertSame('Synthetic medicine A', $snapshot['current_medications']);
        $this->assertSame('Synthetic allergy B', $snapshot['allergies']);
    }

    public function test_pdf_template_maps_each_value_to_its_own_row_for_employee_and_dependent(): void
    {
        foreach (['Faculty', 'Dependent'] as $type) {
            $user = new User(['name' => 'Synthetic record owner', 'user_type' => $type, 'idp_role' => strtolower($type)]);
            $profile = new EmployeeHealthProfile(['name' => 'Synthetic record owner', 'current_medications' => 'Synthetic medicine A', 'allergies' => 'Synthetic allergy B']);
            $profile->setRelation('user', $user);
            $html = view('student.print_employee_health_form', ['employeeProfile' => $profile, 'pdfMode' => true])->render();
            $document = new \DOMDocument();
            @$document->loadHTML($html);
            $xpath = new \DOMXPath($document);
            $medication = $xpath->query('//td[span[@class="label" and normalize-space(.)="Current Medications:"]]')->item(0);
            $allergy = $xpath->query('//td[span[@class="label" and normalize-space(.)="Allergies:"]]')->item(0);
            $this->assertNotNull($medication);
            $this->assertNotNull($allergy);
            $this->assertStringContainsString('Synthetic medicine A', $medication->textContent);
            $this->assertStringNotContainsString('Synthetic allergy B', $medication->textContent);
            $this->assertStringContainsString('Synthetic allergy B', $allergy->textContent);
            $this->assertStringNotContainsString('Synthetic medicine A', $allergy->textContent);
            $this->assertSame($allergy->parentNode->getNodePath(), $xpath->query('following-sibling::tr[1]', $medication->parentNode)->item(0)->getNodePath());
        }
    }
}
