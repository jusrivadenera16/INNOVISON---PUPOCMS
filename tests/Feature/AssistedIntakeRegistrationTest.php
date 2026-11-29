<?php

namespace Tests\Feature;

use App\Http\Controllers\WalkInController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AssistedIntakeRegistrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('student_id')->unique();
            $table->string('student_number')->nullable()->unique();
            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('last_name');
            $table->string('suffix_name')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('user_role');
            $table->string('barcode')->nullable();
            $table->date('DOB')->nullable();
            $table->string('gender', 50)->nullable();
            $table->string('contact_no', 20)->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function test_assisted_registration_persists_optional_middle_name_and_suffix(): void
    {
        $request = Request::create('/admin/walkin/register', 'POST', [
            'student_number' => '2026-00001-TG-0',
            'first_name' => 'Maria',
            'middle_name' => 'Santos',
            'last_name' => 'Reyes',
            'suffix_name' => 'Jr.',
            'email' => 'maria.reyes@example.test',
            'user_role' => 'Dependent',
            'dob' => '2000-01-02',
            'gender' => 'Female',
            'contact_no' => '09171234567',
            'barcode' => '2026-00001-TG-0',
        ]);

        $response = app(WalkInController::class)->registerStudent($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseHas('users', [
            'student_number' => '2026-00001-TG-0',
            'first_name' => 'Maria',
            'middle_name' => 'Santos',
            'last_name' => 'Reyes',
            'suffix_name' => 'Jr.',
            'name' => 'Maria Santos Reyes Jr.',
            'user_role' => 'Dependent',
        ]);
    }

    public function test_assisted_registration_accepts_blank_optional_name_parts(): void
    {
        $request = Request::create('/admin/walkin/register', 'POST', [
            'student_number' => '2026-00002-TG-0',
            'first_name' => 'Alex',
            'middle_name' => '',
            'last_name' => 'Cruz',
            'suffix_name' => '',
            'email' => 'alex.cruz@example.test',
            'user_role' => 'Guest',
        ]);

        $response = app(WalkInController::class)->registerStudent($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseHas('users', [
            'student_number' => '2026-00002-TG-0',
            'middle_name' => null,
            'suffix_name' => null,
            'name' => 'Alex Cruz',
        ]);
    }

    public function test_assisted_registration_rejects_an_oversized_suffix(): void
    {
        $request = Request::create('/admin/walkin/register', 'POST', [
            'student_number' => '2026-00003-TG-0',
            'first_name' => 'Jamie',
            'last_name' => 'Reyes',
            'suffix_name' => str_repeat('X', 51),
            'email' => 'jamie.reyes@example.test',
            'user_role' => 'Student',
        ]);

        try {
            app(WalkInController::class)->registerStudent($request);
            $this->fail('Expected suffix validation to reject more than 50 characters.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('suffix_name', $exception->errors());
        }

        $this->assertDatabaseCount('users', 0);
    }
}
