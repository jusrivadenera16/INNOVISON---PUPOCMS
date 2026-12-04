<?php

namespace Tests\Feature;

use App\Http\Controllers\AdminController;
use App\Support\HeightMeasurement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class HeightMeasurementTest extends TestCase
{
    public function test_feet_inches_are_converted_to_decimal_feet_and_back_without_treating_inches_as_tenths(): void
    {
        foreach (["5'5" => '5.42', "5'11" => '5.92', "6'0" => '6.00', "5’5" => '5.42', '5 ft 5 in' => '5.42', "10'0" => '10.00'] as $value => $expected) {
            $this->assertSame($expected, HeightMeasurement::decimalFeet($value));
        }
        $this->assertSame("5'5", HeightMeasurement::display('5.42'));
        $this->assertSame("5'11", HeightMeasurement::display('5.92'));
        $this->assertSame("5'6", HeightMeasurement::display('5.50')); // Legacy numeric values remain decimal feet.
        $this->assertSame("5'5", HeightMeasurement::display("5'5\""));
        $this->assertSame('', HeightMeasurement::display(null));
    }

    public function test_impossible_inches_and_out_of_range_values_are_rejected_on_the_server(): void
    {
        foreach (["5'12", "5'99", "10'1", "0'11", '-5', 'invalid', ['5']] as $value) {
            $this->assertNull(HeightMeasurement::decimalFeet($value));
            $this->assertTrue(Validator::make(['height' => $value], ['height' => HeightMeasurement::rules()])->fails());
        }
        $this->assertTrue(Validator::make(['height' => "8'1"], ['height' => HeightMeasurement::rules(8)])->fails());
        $this->assertFalse(Validator::make(['height' => null], ['height' => HeightMeasurement::rules()])->fails());
    }

    public function test_consultation_request_is_normalized_for_numeric_database_columns_while_blank_stays_optional(): void
    {
        $request = Request::create('/', 'POST', ['height' => "5'5", 'remarks' => 'Keep remarks']);
        HeightMeasurement::normalizeRequest($request);
        $this->assertSame('5.42', $request->input('height'));
        $this->assertSame('Keep remarks', $request->input('remarks'));
        $blank = Request::create('/', 'POST', ['height' => '']);
        HeightMeasurement::normalizeRequest($blank);
        $this->assertSame('', $blank->input('height'));
        try {
            HeightMeasurement::normalizeRequest(Request::create('/', 'POST', ['height' => "5'12"]));
            $this->fail('Invalid inches accepted.');
        } catch (ValidationException $exception) { $this->assertArrayHasKey('height', $exception->errors()); }
    }

    public function test_medical_information_accepts_feet_inches_for_student_employee_and_dependent_validation(): void
    {
        $method = new \ReflectionMethod(AdminController::class, 'validatedMedicalInformationUpdates');
        $method->setAccessible(true);
        foreach ([false, true] as $employee) {
            $request = Request::create('/', 'PUT', ['medical_information' => ['height' => "5'5"]]);
            $updates = $method->invoke(app(AdminController::class), $request, $employee);
            $this->assertSame('5.42', $updates['height']);
        }
    }
}
