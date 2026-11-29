<div id="inventoryImportManagerModal" class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="inventoryImportManagerTitle">
    <div class="modal-box">
        <div class="inventory-modal-head">
            <div class="inventory-modal-head-main">
                <div class="inventory-modal-title-row">
                    <span class="inventory-modal-title-icon" aria-hidden="true"><x-outline-icon name="clipboard-document-list" /></span>
                    <h3 class="inventory-modal-title" id="inventoryImportManagerTitle">Inventory Import</h3>
                </div>
                <p class="inventory-modal-copy">Upload inventory files or resume saved drafts.</p>
            </div>
            <button type="button" class="inventory-btn-cancel inventory-modal-close" data-inventory-action="close-import-manager" aria-label="Close inventory import options"><x-outline-icon name="x-mark" /></button>
        </div>
        <div class="inventory-modal-body">
            <div class="inventory-import-manager-copy">
                <small>Proceed</small>
                <h4>Inventory Import</h4>
                <p>Select an action to continue.</p>
            </div>
            <div class="inventory-import-choice-grid">
                <button type="button" class="inventory-import-choice" data-inventory-action="open-import">
                    <span class="inventory-import-choice-icon"><x-outline-icon name="arrow-down-tray" /></span>
                    <strong>Import</strong>
                    <small>Upload an inventory photo or file, then review the extracted rows.</small>
                    <span class="inventory-import-choice-arrow"><x-outline-icon name="arrow-long-right" /></span>
                </button>
                <button type="button" class="inventory-import-choice" id="inventoryPendingImportsButton" data-inventory-action="open-pending-import" @disabled(empty($inventoryImportDrafts) || count($inventoryImportDrafts) === 0)>
                    <span class="inventory-import-choice-icon"><x-outline-icon name="document-clock" /></span>
                    <strong>Drafts @if(!empty($inventoryImportDrafts) && count($inventoryImportDrafts) > 0) ({{ count($inventoryImportDrafts) }}) @endif</strong>
                    <small>{{ !empty($inventoryImportDrafts) && count($inventoryImportDrafts) > 0 ? 'Choose a saved file and continue reviewing its pending rows.' : 'No pending import drafts yet.' }}</small>
                    <span class="inventory-import-choice-arrow"><x-outline-icon name="arrow-long-right" /></span>
                </button>
            </div>
        </div>
    </div>
</div>
