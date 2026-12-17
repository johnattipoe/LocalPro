@php($reopenEdit = old('_category_modal') === 'edit' && (string) old('_category_id') === (string) $category->id)
<dialog class="admin-category-dialog" data-category-dialog="edit-{{ $category->id }}" aria-labelledby="edit-category-title-{{ $category->id }}" @if($reopenEdit) data-auto-open @endif>
    <div class="admin-category-dialog-content">
        <header class="admin-category-dialog-header">
            <div>
                <span class="admin-eyebrow">MARKETPLACE SETUP</span>
                <h2 id="edit-category-title-{{ $category->id }}">Edit category</h2>
            </div>
            <button class="admin-category-dialog-close" type="button" data-close-category-dialog aria-label="Close edit category dialog">×</button>
        </header>
        <p class="admin-category-dialog-intro">Update the details for {{ $category->name }}.</p>
        <form method="POST" action="{{ route('admin.categories.update', $category) }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="_category_modal" value="edit">
            <input type="hidden" name="_category_id" value="{{ $category->id }}">
            <div class="form-row">
                <label for="category-name-{{ $category->id }}">{{ __('ui.name') }}</label>
                <input id="category-name-{{ $category->id }}" name="name" required maxlength="100" value="{{ $reopenEdit ? old('name', $category->name) : $category->name }}">
            </div>
            <div class="form-row">
                <label for="category-description-{{ $category->id }}">{{ __('ui.description') }}</label>
                <input id="category-description-{{ $category->id }}" name="description" maxlength="255" value="{{ $reopenEdit ? old('description', $category->description) : $category->description }}">
            </div>
            <div class="form-row">
                <label for="category-icon-{{ $category->id }}">Icon name</label>
                <input id="category-icon-{{ $category->id }}" name="icon" required maxlength="50" value="{{ $reopenEdit ? old('icon', $category->icon) : $category->icon }}">
            </div>
            <div class="form-row">
                <label for="category-sort-order-{{ $category->id }}">Sort order</label>
                <input id="category-sort-order-{{ $category->id }}" name="sort_order" type="number" min="0" max="65535" required value="{{ $reopenEdit ? old('sort_order', $category->sort_order) : $category->sort_order }}">
            </div>
            <div class="admin-category-dialog-actions">
                <button class="button" type="submit">Save changes</button>
                <button class="button button-secondary" type="button" data-close-category-dialog>Cancel</button>
            </div>
        </form>
    </div>
</dialog>
