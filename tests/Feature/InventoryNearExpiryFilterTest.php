<?php

namespace Tests\Feature;

use App\Models\Item;
use Carbon\Carbon;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class InventoryNearExpiryFilterTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function flags(array $items): array
    {
        $source = file_get_contents(resource_path('views/admin/inventory.blade.php'));
        $start = strpos($source, '<tbody>', strpos($source, '<table id="inventoryTable">'));
        $end = strpos($source, '<td class="inventory-cell-strong">', $start);
        $fragment = substr($source, $start, $end - $start)."</tr>\n@empty\n@endforelse\n</tbody>";
        $html = Blade::render('<table>'.$fragment.'</table>', ['items' => collect($items), 'highlightItemId' => ''], true);
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $flags = [];
        foreach ($dom->getElementsByTagName('tr') as $row) {
            $flags[$row->getAttribute('id')] = $row->getAttribute('data-near-expiry');
        }
        return $flags;
    }

    public function test_row_flags_use_the_same_three_month_calendar_window_as_the_dashboard(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-29 23:59:59', config('app.timezone')));
        $today = Carbon::today();
        $end = $today->copy()->addMonths(3);
        $cases = [
            'today' => ['Medicine', 5, $today->toDateString(), true],
            'supply' => ['Supplies', 2, $today->copy()->addDay()->toDateString(), true],
            'last-day' => ['Medicine', 2, $end->toDateString(), true],
            'fractional' => ['Medicine', 0.01, $today->toDateString(), true],
            'too-late' => ['Medicine', 2, $end->copy()->addDay()->toDateString(), false],
            'expired' => ['Medicine', 2, $today->copy()->subDay()->toDateString(), false],
            'no-date' => ['Medicine', 2, null, false],
            'empty' => ['Supplies', 0, $today->toDateString(), false],
            'negative' => ['Medicine', -1, $today->toDateString(), false],
            'equipment' => ['Equipment', 2, $today->toDateString(), false],
        ];
        $items = [];
        $ids = [];
        foreach ($cases as $id => [$category, $quantity, $expiry]) {
            $ids[$id] = count($items) + 1;
            $items[] = (new Item())->forceFill(['id' => $ids[$id], 'category' => $category, 'quantity' => $quantity, 'expiration_date' => $expiry]);
        }
        $flags = $this->flags($items);
        foreach ($cases as $id => [, , , $expected]) {
            $this->assertSame($expected ? 'true' : 'false', $flags['inventory-item-'.$ids[$id]], $id);
        }
    }

    public function test_an_item_expiring_today_is_excluded_on_the_following_day(): void
    {
        $item = (new Item())->forceFill(['id' => 1, 'category' => 'Medicine', 'quantity' => 1, 'expiration_date' => '2026-11-29']);
        Carbon::setTestNow(Carbon::parse('2026-11-29 23:59:59', config('app.timezone')));
        $this->assertSame('true', $this->flags([$item])['inventory-item-1']);
        Carbon::setTestNow(Carbon::parse('2026-11-30 00:00:00', config('app.timezone')));
        $this->assertSame('false', $this->flags([$item])['inventory-item-1']);
    }
}
