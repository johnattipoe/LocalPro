@extends('layouts.admin.admin')

@section('title', 'Support inbox')

@section('content')
<section class="admin-content">
    <div class="admin-page-heading"><div><div class="eyebrow muted">CUSTOMER CARE</div><h1>Support inbox</h1><p class="request-intro">Review account questions, system feedback, verification concerns, and booking problems. Keep replies clear, factual, and tied to the case history.</p></div></div>

    @if(session('status'))<div class="flash-note">{{ session('status') }}</div>@endif

    <nav class="support-inbox-filters" aria-label="Filter support cases">
        <a @class(['is-active' => ! $showSystemFeedback]) href="{{ route('admin.support.index') }}">All support cases</a>
        <a @class(['is-active' => $showSystemFeedback]) href="{{ route('admin.support.index', ['topic' => 'system_feedback']) }}">System feedback <span>{{ $feedbackCount }}</span>@if($openFeedbackCount > 0)<small>{{ $openFeedbackCount }} open</small>@endif</a>
    </nav>

    @if($showSystemFeedback)
        <div class="support-feedback-note">
            <strong>System feedback</strong>
            <span>Reports and suggestions submitted by customers and providers to help improve LocalPro.</span>
        </div>
    @endif

    <form class="admin-search" method="GET" action="{{ route('admin.support.index') }}">
        @if($showSystemFeedback)<input type="hidden" name="topic" value="system_feedback">@endif
        <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Search name, email, or case message" aria-label="Search support cases">
        <select name="status" aria-label="Filter support cases by status">
            <option value="">All case statuses</option>
            @foreach(['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved'] as $state => $label)
                <option value="{{ $state }}" @selected(($filters['status'] ?? '') === $state)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="button" type="submit">Filter</button>
        @if($search !== '' || ($filters['status'] ?? '') !== '')
            <a class="button button-secondary" href="{{ route('admin.support.index', $showSystemFeedback ? ['topic' => 'system_feedback'] : []) }}">Clear</a>
        @endif
    </form>

    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead><tr><th>Received</th><th>Contact</th><th>Topic / job</th><th>Message</th><th>Update case</th></tr></thead>
            <tbody>
                @forelse($tickets as $ticket)
                    <tr @class(['support-feedback-row' => $ticket->topic === 'system_feedback'])>
                        <td>{{ $ticket->created_at->format('M j, Y') }}<br><small>{{ ucfirst(str_replace('_', ' ', $ticket->status)) }}</small></td>
                        <td><strong>{{ $ticket->name }}</strong><br><a href="mailto:{{ $ticket->email }}">{{ $ticket->email }}</a></td>
                        <td>@if($ticket->topic === 'system_feedback')<span class="support-feedback-badge">System feedback</span><br>@else{{ ucfirst(str_replace('_', ' ', $ticket->topic)) }}<br>@endif
                            @if($ticket->serviceRequest)<a href="{{ route('admin.bookings.index') }}">Request #{{ $ticket->service_request_id }}</a>@else<small>General support</small>@endif
                        </td>
                        <td class="support-message">{{ $ticket->message }}@if($ticket->admin_response)<hr><strong>Previous reply</strong><br>{{ $ticket->admin_response }}@endif</td>
                        <td>
                            <form method="POST" action="{{ route('admin.support.update', $ticket) }}" class="support-update-form">
                                @csrf @method('PATCH')
                                <label>Status<select name="status"><option value="open" @selected($ticket->status === 'open')>Open</option><option value="in_progress" @selected($ticket->status === 'in_progress')>In progress</option><option value="resolved" @selected($ticket->status === 'resolved')>Resolved</option></select></label>
                                <label>Reply by email<textarea name="admin_response" rows="3" maxlength="5000" placeholder="Write an update or resolution">{{ old('admin_response', $ticket->admin_response) }}</textarea></label>
                                <button class="button button-small" type="submit">Save and send</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">No support cases match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $tickets->links() }}
</section>
@endsection
