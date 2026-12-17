<dialog
    class="admin-user-view-dialog"
    data-user-dialog="view-{{ $user->id }}"
    aria-labelledby="user-view-title-{{ $user->id }}"
>
    <div class="admin-user-view-content">
        <header class="admin-user-view-header">
            <div>
                <span class="eyebrow muted">ACCOUNT DETAILS</span>
                <h2 id="user-view-title-{{ $user->id }}">{{ $user->name }}</h2>
                <p>{{ $user->email }}</p>
            </div>
            <button class="admin-user-view-close" type="button" data-close-user-dialog aria-label="Close user details">&times;</button>
        </header>

        <dl class="admin-user-detail-list">
            <div>
                <dt>Role</dt>
                <dd>{{ ucfirst($user->role) }}</dd>
            </div>
            <div>
                <dt>Phone</dt>
                <dd>{{ $user->phone ?: 'Not provided' }}</dd>
            </div>
            <div>
                <dt>Location</dt>
                <dd>{{ $user->city ?: 'Not provided' }}</dd>
            </div>
            <div>
                <dt>Account status</dt>
                <dd>{{ $user->is_active ? 'Active' : 'Suspended' }}</dd>
            </div>
            <div>
                <dt>Joined</dt>
                <dd>{{ $user->created_at->format('M j, Y') }}</dd>
            </div>
            @if($user->providerProfile)
                <div>
                    <dt>Profession</dt>
                    <dd>{{ $user->providerProfile->profession }}</dd>
                </div>
                <div>
                    <dt>Verification status</dt>
                    <dd>{{ ucfirst($user->providerProfile->verification_status) }}</dd>
                </div>
                <div>
                    <dt>Years of experience</dt>
                    <dd>{{ $user->providerProfile->years_experience ?? 'Not provided' }}</dd>
                </div>
                <div>
                    <dt>Service area</dt>
                    <dd>{{ $user->providerProfile->service_area ?: 'Not provided' }}</dd>
                </div>
            @endif
        </dl>
    </div>
</dialog>
