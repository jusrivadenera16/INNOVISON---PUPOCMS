@props(['icon' => 'document-text', 'categoryIcon' => false])
<div class="inventory-field-control">
    @if($categoryIcon)
        <x-inventory-category-icon />
    @else
        <span class="inventory-field-icon" aria-hidden="true"><x-outline-icon :name="$icon" /></span>
    @endif
    {{ $slot }}
</div>
