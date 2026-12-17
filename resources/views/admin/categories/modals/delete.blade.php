@php($categoryInUse = $category->service_requests_count > 0 || $category->provider_services_count > 0)
@php($reopenDelete = old('_category_modal') === 'delete' && (string) old('_category_id') === (string) $category->id)
<dialog class="admin-category-dialog" data-category-dialog="delete-{{ $category->id }}" aria-labelledby="delete-category-title-{{ $category->id }}" @if($reopenDelete) data-auto-open @endif>
    <div class="admin-category-dialog-content">
        <header class="admin-category-dialog-header">
            <div>
                <span class="admin-eyebrow">REMOVE CATEGORY</span>
                <h2 id="delete-category-title-{{ $category->id }}">Delete {{ $category->name }}?</h2>
            </div>
            <button class="admin-category-dialog-close" type="button" data-close-category-dialog aria-label="Close delete category dialog">×</button>
        </header>
        @if($categoryInUse)
            <p class="admin-category-delete-warning">This category is used by {{ $category->service_requests_count }} customer requests and {{ $category->provider_services_count }} provider services. It cannot be deleted; hide it instead to keep those records intact.</p>
        @else
            <p class="admin-category-delete-warning">This category has no linked requests or provider services. Deleting it cannot be undone.</p>
        @endif
        <form method="POST" action="{{ route('admin.categories.destroy', $category) }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="_category_modal" value="delete">
            <input type="hidden" name="_category_id" value="{{ $category->id }}">
            <div class="admin-category-dialog-actions">
                @unless($categoryInUse)
                    <button class="button category-delete-trigger" type="submit">Delete category</button>
                @endunless
                <button class="button button-secondary" type="button" data-close-category-dialog>{{ $categoryInUse ? 'Close' : 'Cancel' }}</button>
            </div>
        </form>
    </div>
</dialog>
