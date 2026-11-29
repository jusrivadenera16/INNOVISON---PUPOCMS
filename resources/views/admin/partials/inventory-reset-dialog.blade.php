<dialog class="inventory-post-confirm-dialog inventory-reset-dialog" id="inventoryResetDialog" aria-labelledby="inventoryResetTitle" aria-describedby="inventoryResetDescription" data-reset-error="{{ optional($errors ?? null)->first('clear_inventory') ?: optional($errors ?? null)->first('confirmation_token') ?: optional($errors ?? null)->first('confirmation') }}">
    <form class="inventory-post-confirm-card" id="inventoryResetForm" method="POST" action="{{ route('admin.inventory.reset') }}" data-preview-url="{{ route('admin.inventory.reset.preview') }}" data-loader-message="Clearing current inventory" data-loader-detail="Removing inventory items while verifying that patient consultation and issuance records are retained.">
        @csrf
        <span class="inventory-post-confirm-icon" aria-hidden="true"><x-outline-icon name="exclamation-triangle" /></span>
        <h3 class="inventory-post-confirm-title" id="inventoryResetTitle">Clear Current Inventory</h3>
        <p class="inventory-post-confirm-copy" id="inventoryResetDescription">Permanently delete <strong>all current inventory items</strong> and their stock-movement history, including manual stock-only issuances and items outside the current filter. There is no undo.</p>
        <p class="inventory-reset-preserved">Patient consultations and issued medicine/supply records, Medicine Types, and saved import drafts will stay.</p>
        <p id="inventoryResetStatus" class="inventory-reset-status" role="status" aria-live="polite">Checking issuance protection...</p>
        <input type="hidden" name="confirmation_token" id="inventoryResetToken">
        <label class="inventory-reset-label" for="inventoryResetConfirmation">Type <strong>DELETE INVENTORY</strong> to confirm</label>
        <input class="inventory-reset-confirmation" id="inventoryResetConfirmation" name="confirmation" type="text" autocomplete="off" spellcheck="false" required pattern="DELETE INVENTORY" placeholder="DELETE INVENTORY" disabled>
        <div class="inventory-post-confirm-actions">
            <button type="button" data-inventory-action="close-inventory-reset">Cancel</button>
            <button type="submit" id="inventoryResetSubmit" disabled>Clear Inventory Permanently</button>
        </div>
    </form>
</dialog>
