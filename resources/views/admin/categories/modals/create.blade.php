<dialog class="admin-category-dialog" data-category-dialog="create" aria-labelledby="create-category-title" @if(old('_category_modal') === 'create') data-auto-open @endif>
    <div class="admin-category-dialog-content">
        <header class="admin-category-dialog-header">
            <div>
                <span class="admin-eyebrow">MARKETPLACE SETUP</span>
                <h2 id="create-category-title">Add a category</h2>
            </div>
            <button class="admin-category-dialog-close" type="button" data-close-category-dialog aria-label="Close add category dialog">×</button>
        </header>
        <p class="admin-category-dialog-intro">Create a service category for customers and providers to use.</p>
        <form method="POST" action="{{ route('admin.categories.store') }}">
            @csrf
            <input type="hidden" name="_category_modal" value="create">
            <div class="form-row">
                <label for="new-category-name">{{ __('ui.name') }}</label>
                <input id="new-category-name" name="name" required maxlength="100" value="{{ old('_category_modal') === 'create' ? old('name') : '' }}" placeholder="e.g. Solar technician">
            </div>
            <div class="form-row">
                <label for="new-category-description">{{ __('ui.description') }}</label>
                <input id="new-category-description" name="description" maxlength="255" value="{{ old('_category_modal') === 'create' ? old('description') : '' }}" placeholder="Short customer-facing description">
            </div>
            <div class="admin-category-dialog-actions">
                <button class="button" type="submit">Create category</button>
                <button class="button button-secondary" type="button" data-close-category-dialog>Cancel</button>
            </div>
        </form>
    </div>
</dialog>
