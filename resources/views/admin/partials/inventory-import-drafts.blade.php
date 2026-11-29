<div id="inventoryImportDraftsModal" class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="inventoryImportDraftsTitle">
    <div class="modal-box">
        <div class="inventory-modal-head">
            <div class="inventory-modal-head-main">
                <div class="inventory-modal-title-row">
                    <span class="inventory-modal-title-icon" aria-hidden="true"><x-outline-icon name="document-clock" /></span>
                    <h3 class="inventory-modal-title" id="inventoryImportDraftsTitle">Inventory Import Drafts</h3>
                </div>
                <p class="inventory-modal-copy">Choose a file to review. Each file keeps its own pending rows.</p>
            </div>
            <button type="button" class="inventory-btn-cancel inventory-modal-close" data-inventory-action="open-import-manager" aria-label="Back to inventory import options"><x-outline-icon name="x-mark" /></button>
        </div>
        <div class="inventory-modal-body">
            <div class="inventory-import-draft-list">
                @forelse(($inventoryImportDrafts ?? []) as $draft)
                    <div class="inventory-import-draft-file">
                        <span class="inventory-import-draft-icon" aria-hidden="true"><x-outline-icon name="document-clock" /></span>
                        <div class="inventory-import-draft-info">
                            <strong>{{ $draft['source_name'] }}</strong>
                            <small>{{ $draft['row_count'] }} pending {{ $draft['row_count'] === 1 ? 'row' : 'rows' }} &bull; Saved {{ $draft['updated_at']->format('M d, Y, g:i A') }}</small>
                        </div>
                        <a class="inventory-import-draft-open" href="{{ route('admin.inventory.import.drafts.open', ['draft' => $draft['id']]) }}" data-loader-message="Opening import draft" data-loader-detail="Loading the selected file and its pending rows." aria-label="Open {{ $draft['source_name'] }}">Open <span aria-hidden="true">&rarr;</span></a>
                    </div>
                @empty
                    <p class="inventory-import-drafts-empty">No pending import drafts yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
