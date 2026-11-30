<div id="medicineExpiryField" class="form-group inventory-expiration-field">
    <label>Expiration <small id="iExpDateHint" hidden></small></label>
    <div class="inventory-expiration-modes" role="group" aria-label="Expiration information on the item label">
        <button type="button" data-expiration-mode="month" aria-pressed="true">Month &amp; Year</button>
        <button type="button" data-expiration-mode="date" aria-pressed="false">Exact Date</button>
        <button type="button" data-expiration-mode="not_indicated" aria-pressed="false">Not Indicated</button>
    </div>
    <input type="hidden" name="expiration_precision" id="iExpPrecision" value="month">
    <input type="hidden" name="expiration_date" id="iExpDate">
    <div class="inventory-expiration-month" data-expiration-panel="month">
        <div>
            <label for="iExpMonth">Month</label>
            <x-inventory-field icon="calendar">
            <select id="iExpMonth" class="form-control" required>
                <option value="">Choose month</option>
                @foreach(range(1, 12) as $month)
                    <option value="{{ str_pad($month, 2, '0', STR_PAD_LEFT) }}">{{ \Carbon\Carbon::create(2000, $month, 1)->format('F') }}</option>
                @endforeach
            </select>
            </x-inventory-field>
        </div>
        <div>
            <label for="iExpYear">Year</label>
            <x-inventory-field icon="calendar">
                <input type="number" id="iExpYear" class="form-control" min="1900" max="2100" step="1" placeholder="YYYY" required>
            </x-inventory-field>
        </div>
    </div>
    <div data-expiration-panel="date" hidden>
        <label for="iExpExact">Expiration date on label</label>
        <x-inventory-field icon="calendar">
            <input type="date" id="iExpExact" class="form-control" min="1900-01-01" max="2100-12-31" disabled>
        </x-inventory-field>
    </div>
    <p class="inventory-expiration-help" id="iExpHelp" aria-live="polite">Choose the month and year printed on the label. No day is required.</p>
</div>
