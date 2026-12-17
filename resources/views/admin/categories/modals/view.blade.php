<dialog class="admin-category-dialog" data-category-dialog="view-{{ $category->id }}" aria-labelledby="view-category-title-{{ $category->id }}">
    <div class="admin-category-dialog-content">
        <header class="admin-category-dialog-header">
            <div>
                <span class="admin-eyebrow">CATEGORY DETAILS</span>
                <h2 id="view-category-title-{{ $category->id }}">{{ $category->name }}</h2>
            </div>
            <button class="admin-category-dialog-close" type="button" data-close-category-dialog aria-label="Close category details">×</button>
        </header>
        <dl class="admin-category-detail-list">
            <div><dt>Slug</dt><dd>{{ $category->slug }}</dd></div>
            <div><dt>Description</dt><dd>{{ $category->description ?: 'No description provided.' }}</dd></div>
            <div><dt>Icon</dt><dd>{{ $category->icon }}</dd></div>
            <div><dt>Sort order</dt><dd>{{ $category->sort_order }}</dd></div>
            <div><dt>Status</dt><dd>{{ $category->is_active ? 'Active' : 'Hidden' }}</dd></div>
            <div><dt>Customer requests</dt><dd>{{ $category->service_requests_count }}</dd></div>
            <div><dt>Provider services</dt><dd>{{ $category->provider_services_count }}</dd></div>
        </dl>
        <div class="admin-category-dialog-actions">
            <button class="button" type="button" data-open-category-dialog="edit-{{ $category->id }}">Edit category</button>
            <button class="button button-secondary" type="button" data-close-category-dialog>Close</button>
        </div>
    </div>
</dialog>
