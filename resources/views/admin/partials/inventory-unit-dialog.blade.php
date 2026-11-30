<dialog id="inventoryUnitDialog" class="inventory-unit-dialog" aria-labelledby="inventoryUnitDialogTitle">
    <form id="inventoryUnitForm" action="{{ route('admin.inventory.units.store') }}" method="POST" data-no-navigation-loader data-disable-voice="true">
        @csrf
        <div class="inventory-unit-dialog-body">
            <h3 id="inventoryUnitDialogTitle" class="inventory-unit-dialog-title">Add Unit</h3>
            <label for="inventoryUnitName">Unit Name</label>
            <input id="inventoryUnitName" name="name" type="text" maxlength="50" required autocomplete="off" placeholder="e.g. Carton" aria-describedby="inventoryUnitError" data-no-voice>
            <p id="inventoryUnitError" class="inventory-unit-error" role="alert" hidden></p>
        </div>
        <footer class="inventory-unit-dialog-actions">
            <button type="button" class="inventory-unit-sweep-btn" data-close-unit-dialog>Cancel</button>
            <button id="inventoryUnitSave" class="inventory-unit-sweep-btn" type="submit">Save</button>
        </footer>
    </form>
</dialog>
