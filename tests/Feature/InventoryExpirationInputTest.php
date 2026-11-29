<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Services\InventoryExpirationInput;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryExpirationInputTest extends TestCase
{
    private function resolve(?string $date, ?string $precision, ?Item $item = null, string $category = 'Medicine'): array
    {
        return (new InventoryExpirationInput())->resolve([
            'category' => $category, 'expiration_date' => $date, 'expiration_precision' => $precision,
        ], $item);
    }

    public function test_month_only_uses_existing_month_end_cutoff_and_preserves_precision(): void
    {
        $this->assertSame(['expiration_date' => '2028-02-29', 'expiration_precision' => 'month'], $this->resolve('2028-02', 'month'));
        $this->assertSame(['expiration_date' => '2027-02-28', 'expiration_precision' => 'month'], $this->resolve('2027-02', 'month'));
    }

    public function test_exact_date_including_month_end_is_not_changed(): void
    {
        foreach (['2027-04-15', '2027-04-30'] as $date) {
            $this->assertSame(['expiration_date' => $date, 'expiration_precision' => 'date'], $this->resolve($date, 'date'));
        }
    }

    public function test_not_indicated_has_no_fabricated_date_and_equipment_is_untracked(): void
    {
        $this->assertSame(['expiration_date' => null, 'expiration_precision' => 'not_indicated'], $this->resolve('', 'not_indicated'));
        $this->assertSame(['expiration_date' => null, 'expiration_precision' => null], $this->resolve('2027-04-15', 'date', null, 'Equipment'));
    }

    public function test_invalid_or_inconsistent_inputs_are_rejected(): void
    {
        foreach ([['2027-02-29', 'date'], ['2027-04-31', 'date'], ['2027-13', 'month'], ['', 'month'], ['', 'date'], ['2027-04-15', 'month'], ['2027-04', 'date'], ['2027-04', 'not_indicated'], ['', 'never']] as [$date, $precision]) {
            try {
                $this->resolve($date, $precision);
                $this->fail('Accepted invalid input: '.$date.' / '.$precision);
            } catch (ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
            }
        }
    }

    public function test_legacy_callers_and_imports_keep_normalization_but_cannot_keep_stale_precision(): void
    {
        $item = new Item(['expiration_date' => '2027-04-30', 'expiration_precision' => 'month']);
        $this->assertSame('month', $this->resolve('2027-04-30', null, $item)['expiration_precision']);
        $this->assertNull($this->resolve('2027-05-15', null, $item)['expiration_precision']);
        $this->assertSame('2027-04-30', $this->resolve('04/2027', null)['expiration_date']);
        $this->assertSame('2027-04-15', $this->resolve('2027-04-15', null)['expiration_date']);
        $this->assertNull($this->resolve('', null)['expiration_date']);
    }

    public function test_migration_preserves_existing_dates_and_precision_survives_database_roundtrip(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('items', function (Blueprint $table) {
            $table->id(); $table->string('category'); $table->date('expiration_date')->nullable(); $table->timestamps();
        });
        DB::table('items')->insert(['category' => 'Medicine', 'expiration_date' => '2027-04-15']);
        (require database_path('migrations/2026_11_29_000001_add_expiration_precision_to_items.php'))->up();
        $legacy = Item::findOrFail(1);
        $this->assertSame('2027-04-15', $legacy->expiration_date->format('Y-m-d'));
        $this->assertNull($legacy->expiration_precision);
        foreach ([['2028-02', 'month'], ['2027-04-30', 'date'], ['', 'not_indicated']] as [$value, $precision]) {
            $item = Item::create(['category' => 'Medicine'] + $this->resolve($value, $precision))->fresh();
            $this->assertSame($precision, $item->expiration_precision);
            $this->assertSame($this->resolve($value, $precision)['expiration_date'], $item->expiration_date?->format('Y-m-d'));
        }
        DB::disconnect('sqlite');
    }
}
