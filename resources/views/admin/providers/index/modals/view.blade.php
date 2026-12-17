@php($providerName = $provider->user->name ?? 'Deleted account')

<dialog
    class="admin-provider-view-dialog"
    data-provider-dialog="view-{{ $provider->id }}"
    aria-labelledby="provider-view-title-{{ $provider->id }}"
>
    <div class="admin-provider-view-content">
        <header class="admin-provider-view-header">
            <div>
                <span class="eyebrow muted">PROVIDER REVIEW</span>
                <h2 id="provider-view-title-{{ $provider->id }}">{{ $providerName }}</h2>
                <p>{{ $provider->profession }} · {{ $provider->city }}{{ $provider->region ? ', '.$provider->region : '' }}</p>
            </div>
            <button class="admin-provider-view-close" type="button" data-close-provider-dialog aria-label="Close provider details">&times;</button>
        </header>

        <section class="admin-provider-review-section" aria-label="Provider details">
            <h3>Provider details</h3>
            <div class="admin-provider-review-facts">
                <p><strong>Email</strong><span>{{ $provider->user->email ?? 'Not available' }}</span></p>
                <p><strong>Phone</strong><span>{{ $provider->user->phone ?? 'Not provided' }}</span></p>
                <p><strong>Years of experience</strong><span>{{ $provider->years_experience !== null ? $provider->years_experience : 'Not provided' }}</span></p>
                <p><strong>Areas served</strong><span>{{ $provider->service_area ?: 'Not provided' }}</span></p>
            </div>
            <div class="admin-provider-review-description">
                <h4>About their work</h4>
                <p>{{ $provider->bio ?: 'No professional description provided.' }}</p>
            </div>
            <div class="admin-provider-review-description">
                <h4>Experience and service history</h4>
                <p>{{ $provider->experience_summary ?: 'No experience summary provided.' }}</p>
            </div>
        </section>

        <section class="admin-provider-review-section" aria-label="Submitted verification documents">
            <h3>Submitted documents <span>{{ $provider->verifications_count }}</span></h3>
            @if($provider->verifications->isNotEmpty())
                <ul class="admin-provider-document-list">
                    @foreach($provider->verifications as $document)
                        <li>
                            <div>
                                <strong>{{ ucwords(str_replace('_', ' ', $document->document_type)) }}</strong>
                                <small>Submitted {{ $document->created_at->format('M j, Y') }}</small>
                            </div>
                            <span class="status-pill status-{{ str_replace('_', '-', $document->status) }}">{{ ucfirst($document->status) }}</span>
                            <a class="admin-provider-document-download" href="{{ route('admin.verification.download', $document) }}">Download</a>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="admin-provider-no-documents">No supporting documents submitted yet.</p>
            @endif
        </section>

        @unless($provider->user)
            <p class="admin-provider-no-documents" role="note">This profile is no longer linked to an account and cannot be reviewed.</p>
        @endunless
    </div>
</dialog>
