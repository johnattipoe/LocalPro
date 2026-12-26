@extends('layouts.admin.admin')

@section('title', 'Service categories | LocalPro')

@section('content')
<div class="admin-page-content admin-category-management">
    <div class="requests-heading">
        <div>
            <div class="eyebrow muted">MARKETPLACE SETUP</div>
            <h1>Service categories</h1>
            <p>Manage services customers can discover and providers can select.</p>
        </div>
        <button class="button" type="button" data-open-category-dialog="create">Add category</button>
    </div>

    @if(session('status'))
        <div class="flash-note">✓ {{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="flash-note admin-flash-error" role="alert">{{ $errors->first() }}</div>
    @endif

    <form class="admin-search" method="GET" action="{{ route('admin.categories.index') }}">
        <label class="sr-only" for="category-search">Search categories</label>
        <input
            id="category-search"
            type="search"
            name="search"
            value="{{ $search }}"
            maxlength="100"
            placeholder="Search category, slug, or description"
        >
        <select name="visibility" aria-label="Filter categories by visibility">
            <option value="">All categories</option>
            <option value="active" @selected($visibility === 'active')>Active</option>
            <option value="hidden" @selected($visibility === 'hidden')>Hidden</option>
        </select>
        <button class="button" type="submit">Search</button>
        @if($search !== '' || $visibility !== '')
            <a class="button button-secondary" href="{{ route('admin.categories.index') }}">Clear</a>
        @endif
    </form>

    <div class="admin-table-wrap">
        <table class="admin-table admin-category-table">
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Category</th>
                    <th scope="col">Description</th>
                    <th scope="col">Usage</th>
                    <th scope="col">Status</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($categories as $category)
                    <tr>
                        <td class="admin-category-row-number">{{ $categories->firstItem() + $loop->index }}</td>
                        <td>
                            <strong>{{ $category->name }}</strong>
                            <small>{{ $category->slug }}</small>
                        </td>
                        <td>{{ $category->description ?: 'No description' }}</td>
                        <td>
                            <small>{{ $category->service_requests_count }} requests</small>
                            <small>{{ $category->provider_services_count }} provider services</small>
                        </td>
                        <td>
                            <span class="status-pill {{ $category->is_active ? 'status-approved' : 'status-rejected' }}">
                                {{ $category->is_active ? 'Active' : 'Hidden' }}
                            </span>
                        </td>
                        <td>
                            <div class="admin-category-actions">
                                <button class="button button-secondary" type="button" data-open-category-dialog="view-{{ $category->id }}">View</button>
                                <button class="button button-secondary" type="button" data-open-category-dialog="edit-{{ $category->id }}">Edit</button>
                                <form method="POST" action="{{ route('admin.categories.toggle', $category) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button class="button button-secondary" type="submit">{{ $category->is_active ? 'Hide' : 'Activate' }}</button>
                                </form>
                                <button class="button button-secondary category-delete-trigger" type="button" data-open-category-dialog="delete-{{ $category->id }}">Delete</button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="admin-empty">
                            {{ $search !== '' ? 'No categories match your search.' : 'No service categories are configured yet.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $categories->links('vendor.pagination.admin-list') }}
    @foreach($categories as $category)
        @include('admin.categories.modals.view', ['category' => $category])
        @include('admin.categories.modals.edit', ['category' => $category])
        @include('admin.categories.modals.delete', ['category' => $category])
    @endforeach
</div>

@include('admin.categories.modals.create')
@endsection
