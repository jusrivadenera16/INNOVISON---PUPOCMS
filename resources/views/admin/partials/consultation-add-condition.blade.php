<template id="consultationAddConditionButtonTemplate">
    <button type="button" class="consult-add-subcategory-button" id="consultAddConditionButton" aria-haspopup="dialog" aria-controls="consultationConditionModal">
        <x-outline-icon name="plus-circle" /><span>Add Condition</span>
    </button>
</template>
<div class="consultation-mar-modal" id="consultationConditionModal" aria-hidden="true" hidden>
    <div class="consultation-mar-dialog" role="dialog" aria-modal="true" aria-labelledby="consultationConditionTitle" tabindex="-1">
        <div class="consultation-mar-dialog-header">
            <div class="consultation-mar-dialog-heading">
                <span class="consultation-mar-dialog-icon" aria-hidden="true"><x-outline-icon name="plus-circle" /></span>
                <div><h2 id="consultationConditionTitle">Add Condition</h2><p>Add a medical condition under an existing MAR medical category.</p></div>
            </div>
            <button type="button" class="consultation-mar-dialog-close" data-close-consultation-condition aria-label="Close Add Condition"><x-outline-icon name="x-mark" /></button>
        </div>
        <form id="consultationConditionForm" class="consultation-mar-dialog-body" action="{{ route('conditions.store') }}" method="POST">
            @csrf
            <div class="consultation-mar-field">
                <label for="consultationConditionCategorySelect" id="consultationConditionCategoryLabel">Medical Category</label>
                <select id="consultationConditionCategorySelect" name="category_id" class="form-control" data-clinic-select required>
                    <option value="">Select medical category</option>
                    @foreach($medicalConditionCategories ?? [] as $category)
                        <option value="{{ $category->id }}">Category {{ $category->code }} - {{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="consultation-mar-field">
                <label for="consultationConditionName">Condition Name</label>
                <input type="text" id="consultationConditionName" name="name" maxlength="255" placeholder="Enter condition name" required>
            </div>
            <p class="consultation-mar-error" id="consultationConditionError" role="alert" hidden></p>
            <div class="consultation-mar-dialog-actions">
                <button type="button" class="consultation-mar-cancel" data-close-consultation-condition>Cancel</button>
                <button type="submit" class="consultation-mar-save" id="consultationConditionSave">Save Condition</button>
            </div>
        </form>
    </div>
</div>
