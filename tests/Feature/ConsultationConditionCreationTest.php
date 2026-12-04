<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureModulePermission;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Route, Schema};
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ConsultationConditionCreationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('categories', function (Blueprint $table) {
            $table->id(); $table->string('code'); $table->string('name'); $table->timestamps();
        });
        Schema::create('medical_conditions', function (Blueprint $table) {
            $table->id(); $table->foreignId('category_id'); $table->string('name'); $table->timestamps(); $table->softDeletes();
        });
        DB::table('categories')->insert(['id' => 11, 'code' => 'B', 'name' => 'Synthetic medical category']);
        $this->withoutMiddleware();
    }

    public function test_inline_creation_uses_the_existing_medical_category_and_returns_the_saved_option(): void
    {
        $response = $this->postJson(route('conditions.store'), ['category_id' => 11, 'name' => '  Test wound  ']);
        $response->assertCreated()->assertJsonPath('condition.name', 'Test wound')->assertJsonPath('condition.category_id', 11);
        $this->assertDatabaseHas('medical_conditions', ['id' => $response->json('condition.id'), 'category_id' => 11, 'name' => 'Test wound']);
        $this->assertDatabaseCount('medical_conditions', 1);
    }

    public function test_duplicate_invalid_and_empty_entries_do_not_create_conditions(): void
    {
        $this->postJson(route('conditions.store'), ['category_id' => 11, 'name' => 'Test wound'])->assertCreated();
        foreach ([['category_id' => 11, 'name' => ' TEST WOUND '], ['category_id' => 11, 'name' => '  '], ['category_id' => 11, 'name' => ['invalid']], ['category_id' => 999, 'name' => 'Another condition']] as $data) {
            $this->postJson(route('conditions.store'), $data)->assertUnprocessable();
        }
        $this->assertDatabaseCount('medical_conditions', 1);
    }

    public function test_settings_form_still_redirects_and_creates_the_same_kind_of_condition(): void
    {
        $this->from('/admin/reports/manage-mar')->post(route('conditions.store'), ['category_id' => 11, 'name' => 'Settings condition'])
            ->assertRedirect('/admin/reports/manage-mar')->assertSessionHas('success');
        $this->assertDatabaseHas('medical_conditions', ['category_id' => 11, 'name' => 'Settings condition']);
    }

    public function test_creation_keeps_existing_settings_medical_permission(): void
    {
        $this->assertContains('module.permission:settings.medical', Route::getRoutes()->getByName('conditions.store')->gatherMiddleware());
        $request = Request::create(route('conditions.store'), 'POST');
        $user = (new User())->forceFill(['id' => 8, 'user_role' => 'admin', 'module_permissions' => ['walkin.view', 'walkin.encode_assessment']]);
        $request->setUserResolver(fn () => $user);
        try {
            app(EnsureModulePermission::class)->handle($request, fn () => response('unexpected'), 'settings.medical');
            $this->fail('Consultation permissions must not grant settings configuration access.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $user->module_permissions = ['settings.view', 'settings.medical'];
        $this->assertSame('allowed', app(EnsureModulePermission::class)->handle($request, fn () => response('allowed'), 'settings.medical')->getContent());
        $this->assertDatabaseCount('medical_conditions', 0);
    }

    public function test_modal_displays_medical_categories_not_clearance_types(): void
    {
        $html = view('admin.partials.consultation-add-condition', ['medicalConditionCategories' => DB::table('categories')->get()])->render();
        $this->assertStringContainsString('Category B - Synthetic medical category', $html);
        $this->assertStringContainsString('name="category_id"', $html);
        $this->assertStringNotContainsString('Clearance Type', $html);
    }
}
