<dialog id="inventoryMedicineTypeDialog" class="inventory-unit-dialog" aria-labelledby="inventoryMedicineTypeDialogTitle">
    <form id="inventoryMedicineTypeForm" action="{{ route('admin.inventory.medicine-types.store') }}" method="POST" data-no-navigation-loader>
        @csrf
        <div class="inventory-unit-dialog-body">
            <h3 id="inventoryMedicineTypeDialogTitle" class="inventory-unit-dialog-title">Add Medicine Type</h3>
            <label for="inventoryMedicineTypeName">Medicine Type Name</label>
            <input id="inventoryMedicineTypeName" name="name" type="text" maxlength="255" required autocomplete="off" placeholder="e.g. Antihistamine" aria-describedby="inventoryMedicineTypeError" data-no-voice>
            <p id="inventoryMedicineTypeError" class="inventory-unit-error" role="alert" hidden></p>
        </div>
        <footer class="inventory-unit-dialog-actions">
            <button type="button" class="inventory-unit-sweep-btn" data-close-medicine-type-dialog>Cancel</button>
            <button id="inventoryMedicineTypeSave" class="inventory-unit-sweep-btn" type="submit">Save</button>
        </footer>
    </form>
</dialog>
