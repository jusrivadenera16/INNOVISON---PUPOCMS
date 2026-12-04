<?php

namespace Tests\Feature;

use App\Models\{EmployeeHealthProfile, User};
use App\Services\EmployeeHealthFormHistoryService;
use App\Support\LatestTravelDetails;
use App\Support\EmployeeDisabilityDetails;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Blade, DB, Schema, Validator};
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class EmployeePersonalHistoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'health_data_encryption.enabled' => false]);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) { $table->id(); $table->string('name'); });
        Schema::create('health_profile_emp', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id')->nullable(); $table->boolean('traveled_abroad')->nullable();
            $table->boolean('has_disability')->nullable(); $table->string('disability_type')->nullable();
            $table->timestamps(); $table->softDeletes();
        });
        (require database_path('migrations/2026_12_04_000003_add_latest_travel_details_to_employee_health_profiles.php'))->up();
    }

    private function renderStep(string $form, array $values = []): string
    {
        $source = file_get_contents(resource_path("views/student/{$form}.blade.php"));
        $start = strpos($source, '$personalHistoryAnswer =');
        $end = strpos($source, '@endphp', $start);
        $stepStart = strrpos(substr($source, 0, strpos($source, 'id="stepPanel4"')), '<div class="step-panel');
        $stepEnd = strpos($source, '<div class="btn-row">', $stepStart);
        return Blade::render('@php '.substr($source, $start, $end - $start).' @endphp'.substr($source, $stepStart, $stepEnd - $stepStart), [
            'employeeValue' => fn ($field, $fallback = '') => array_key_exists($field, $values) ? $values[$field] : $fallback,
            'startStep' => 4, 'isDependentAccount' => $form === 'dependent_form', 'errors' => new ViewErrorBag(),
        ]);
    }

    public function test_new_employee_and_dependent_forms_start_without_any_personal_history_answer(): void
    {
        foreach (['health_form_employee', 'dependent_form'] as $form) {
            $html = $this->renderStep($form);
            $document = new \DOMDocument(); @$document->loadHTML($html); $xpath = new \DOMXPath($document);
            $this->assertSame(0, $xpath->query('//input[@type="radio" and @checked]')->length);
            $this->assertSame(4, $xpath->query('//input[@type="radio" and @required]')->length);
            $this->assertSame(1, $xpath->query('//*[@id="employeeLatestTravelFields" and @hidden]')->length);
            $this->assertSame(4, $xpath->query('//*[@id="employeeLatestTravelFields"]//*[self::input or self::select][@disabled]')->length);
        }
    }

    public function test_explicit_saved_answers_are_preserved_but_empty_answers_are_not_treated_as_no(): void
    {
        foreach (['health_form_employee', 'dependent_form'] as $form) {
            $html = $this->renderStep($form, ['cigarette_smoking' => false, 'alcohol_drinking' => true, 'traveled_abroad' => '1', 'has_disability' => '', 'latest_travel_date' => '2025-01-02', 'latest_travel_destination' => 'Tokyo, Japan']);
            $document = new \DOMDocument(); @$document->loadHTML($html); $xpath = new \DOMXPath($document);
            $this->assertSame('0', $xpath->query('//input[@name="cigarette_smoking" and @checked]')->item(0)->getAttribute('value'));
            $this->assertSame('1', $xpath->query('//input[@name="alcohol_drinking" and @checked]')->item(0)->getAttribute('value'));
            $this->assertSame(0, $xpath->query('//input[@name="has_disability" and @checked]')->length);
            $this->assertSame(0, $xpath->query('//*[@id="employeeLatestTravelFields" and @hidden]')->length);
            $this->assertSame('2025-01-02', $xpath->query('//input[@name="latest_travel_date"]')->item(0)->getAttribute('value'));
            $this->assertSame('__other__', $xpath->query('//select[@name="latest_travel_destination"]/option[@selected]')->item(0)->getAttribute('value'));
            $this->assertSame('Tokyo, Japan', $xpath->query('//input[@name="latest_travel_other_country"]')->item(0)->getAttribute('value'));
        }
    }

    public function test_latest_trip_is_required_only_when_yes_and_cannot_be_a_future_date(): void
    {
        $validator = Validator::make(['traveled_abroad' => '1'], LatestTravelDetails::rules());
        $this->assertSame(['latest_travel_date', 'latest_travel_destination'], array_keys($validator->errors()->toArray()));
        $this->assertTrue(Validator::make(['traveled_abroad' => '1', 'latest_travel_date' => now()->addDay()->toDateString(), 'latest_travel_destination' => 'Tokyo, Japan'], LatestTravelDetails::rules())->fails());
        $this->assertTrue(Validator::make(['traveled_abroad' => '1', 'latest_travel_date' => now()->toDateString(), 'latest_travel_destination' => str_repeat('a', 151)], LatestTravelDetails::rules())->fails());
        $validated = Validator::make(['traveled_abroad' => '0', 'latest_travel_date' => 'invalid stale date', 'latest_travel_destination' => 'Old trip'], LatestTravelDetails::rules())->validated();
        $this->assertSame(['latest_travel_date' => null, 'latest_travel_destination' => null], LatestTravelDetails::values(false, $validated));
    }

    public function test_latest_trip_is_saved_captured_and_printed_only_for_yes(): void
    {
        $data = ['traveled_abroad' => '1', 'latest_travel_date' => '2025-01-02', 'latest_travel_destination' => 'Tokyo, Japan'];
        $validated = Validator::make($data, LatestTravelDetails::rules())->validated();
        $profile = EmployeeHealthProfile::create(['traveled_abroad' => true] + LatestTravelDetails::values(true, $validated));
        $profile = $profile->fresh();
        $profile->setRelation('user', new User(['name' => 'Synthetic owner', 'user_type' => 'Dependent', 'idp_role' => 'dependent']))->setRelation('approvedBy', null);
        $snapshot = app(EmployeeHealthFormHistoryService::class)->capture($profile)['profile'];
        $this->assertSame('2025-01-02', $snapshot['latest_travel_date']);
        $this->assertSame('Tokyo, Japan', $snapshot['latest_travel_destination']);
        $html = view('student.print_employee_health_form', ['employeeProfile' => $profile, 'pdfMode' => true])->render();
        $this->assertStringContainsString('2025-01-02', $html);
        $this->assertStringContainsString('Tokyo, Japan', $html);
        $profile->traveled_abroad = false;
        $html = view('student.print_employee_health_form', ['employeeProfile' => $profile, 'pdfMode' => true])->render();
        $this->assertStringNotContainsString('Tokyo, Japan', $html);
    }

    public function test_country_dropdown_and_others_save_the_destination_without_changing_existing_storage(): void
    {
        $base = ['traveled_abroad' => '1', 'latest_travel_date' => '2025-01-02'];
        foreach (['Japan', '__other__'] as $country) {
            $data = $base + ['latest_travel_destination' => $country, 'latest_travel_other_country' => 'Example country'];
            $validated = Validator::make($data, LatestTravelDetails::rules())->validated();
            $profile = EmployeeHealthProfile::create(['traveled_abroad' => true] + LatestTravelDetails::values(true, $validated));
            $this->assertSame($country === '__other__' ? 'Example country' : 'Japan', $profile->fresh()->latest_travel_destination);
            $this->assertSame($country === '__other__', array_key_exists('latest_travel_other_country', $validated));
        }
        foreach ([null, '', '   ', str_repeat('x', 151), '__other__'] as $invalid) {
            $validator = Validator::make($base + ['latest_travel_destination' => '__other__', 'latest_travel_other_country' => $invalid], LatestTravelDetails::rules());
            $this->assertTrue($validator->errors()->has('latest_travel_other_country'));
        }
        $data = ['traveled_abroad' => '0', 'latest_travel_destination' => '__other__', 'latest_travel_other_country' => 'Example country'];
        $this->assertSame([], Validator::make($data, LatestTravelDetails::rules())->validated());
        foreach (['health_form_employee', 'dependent_form'] as $form) {
            $html = $this->renderStep($form, $base + ['latest_travel_destination' => 'Japan']);
            $document = new \DOMDocument(); @$document->loadHTML($html); $xpath = new \DOMXPath($document);
            $this->assertSame('Japan', $xpath->query('//select[@name="latest_travel_destination"]/option[@selected]')->item(0)->getAttribute('value'));
            $this->assertGreaterThan(240, $xpath->query('//select[@name="latest_travel_destination"]/option')->length);
            $this->assertSame(1, $xpath->query('//*[@id="latestTravelOtherFields" and @hidden]')->length);
        }
    }

    public function test_latest_trip_details_are_encrypted_at_rest_using_existing_health_field_policy(): void
    {
        config(['health_data_encryption.enabled' => true, 'health_data_encryption.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
        $profile = EmployeeHealthProfile::create(['traveled_abroad' => true, 'latest_travel_date' => '2025-01-02', 'latest_travel_destination' => 'Tokyo, Japan']);
        $raw = DB::table('health_profile_emp')->find($profile->id);
        $this->assertNull($raw->latest_travel_date);
        $this->assertNull($raw->latest_travel_destination);
        $this->assertNotEmpty($raw->latest_travel_date_encrypted);
        $this->assertNotEmpty($raw->latest_travel_destination_encrypted);
        $this->assertNotSame('Tokyo, Japan', $raw->latest_travel_destination_encrypted);
        $this->assertNotSame('2025-01-02', $raw->latest_travel_date_encrypted);
        $fresh = $profile->fresh();
        $this->assertSame('Tokyo, Japan', $fresh->latest_travel_destination);
        $this->assertSame('2025-01-02', $fresh->latest_travel_date);
    }

    public function test_disability_dropdown_preserves_standard_and_custom_saved_values_on_both_forms(): void
    {
        foreach (['health_form_employee', 'dependent_form'] as $form) {
            foreach (['Physical', 'Existing custom disability'] as $value) {
                $html = $this->renderStep($form, ['has_disability' => '1', 'disability_type' => $value]);
                $document = new \DOMDocument(); @$document->loadHTML($html); $xpath = new \DOMXPath($document);
                $expected = $value === 'Physical' ? 'Physical' : '__other__';
                $this->assertSame($expected, $xpath->query('//select[@name="disability_type"]/option[@selected]')->item(0)->getAttribute('value'));
                $this->assertSame(10, $xpath->query('//select[@name="disability_type"]/option')->length);
                $this->assertSame($expected === '__other__' ? $value : '', $xpath->query('//input[@name="disability_type_other"]')->item(0)->getAttribute('value'));
                $this->assertSame($expected === '__other__' ? 0 : 1, $xpath->query('//*[@id="employeeDisabilityOtherFields" and @hidden]')->length);
            }
        }
    }

    public function test_disability_others_requires_a_detail_and_saves_it_in_the_existing_profile_and_snapshot(): void
    {
        $this->assertTrue(Validator::make(['has_disability' => '1'], EmployeeDisabilityDetails::rules())->errors()->has('disability_type'));
        foreach ([null, '', '   ', str_repeat('x', 256), '__other__'] as $invalid) {
            $validator = Validator::make(['has_disability' => '1', 'disability_type' => '__other__', 'disability_type_other' => $invalid], EmployeeDisabilityDetails::rules());
            $this->assertTrue($validator->errors()->has('disability_type_other'));
        }
        foreach (['Physical', '__other__', 'Existing custom disability'] as $value) {
            $data = ['has_disability' => '1', 'disability_type' => $value, 'disability_type_other' => 'Custom disability'];
            $validated = Validator::make($data, EmployeeDisabilityDetails::rules())->validated();
            $profile = EmployeeHealthProfile::create(['has_disability' => true, 'disability_type' => EmployeeDisabilityDetails::value(true, $validated)]);
            $expected = $value === '__other__' ? 'Custom disability' : $value;
            $this->assertSame($expected, $profile->fresh()->disability_type);
            $this->assertSame($expected, app(EmployeeHealthFormHistoryService::class)->capture($profile)['profile']['disability_type']);
            $this->assertSame($value === '__other__', array_key_exists('disability_type_other', $validated));
        }
        $validated = Validator::make(['has_disability' => '0', 'disability_type' => '__other__', 'disability_type_other' => 'Stale detail'], EmployeeDisabilityDetails::rules())->validated();
        $this->assertSame([], $validated);
        $this->assertNull(EmployeeDisabilityDetails::value(false, $validated));
    }

    public function test_clinic_record_displays_latest_trip_details_only_for_yes(): void
    {
        $profile = new EmployeeHealthProfile(['traveled_abroad' => true, 'latest_travel_date' => '2025-01-02', 'latest_travel_destination' => 'Tokyo, Japan']);
        $profile->setRelation('user', new User(['name' => 'Synthetic owner']));
        $method = new \ReflectionMethod(\App\Http\Controllers\AdminController::class, 'employeeMedicalAssessmentSnapshot');
        $method->setAccessible(true);
        $section = $method->invoke(app(\App\Http\Controllers\AdminController::class), $profile)['Medications, Allergies & Lifestyle'];
        $this->assertSame('2025-01-02', $section['Latest travel date']);
        $this->assertSame('Tokyo, Japan', $section['Latest travel destination']);
        $profile->traveled_abroad = false;
        $section = $method->invoke(app(\App\Http\Controllers\AdminController::class), $profile)['Medications, Allergies & Lifestyle'];
        $this->assertArrayNotHasKey('Latest travel date', $section);
        $this->assertArrayNotHasKey('Latest travel destination', $section);
    }
}
