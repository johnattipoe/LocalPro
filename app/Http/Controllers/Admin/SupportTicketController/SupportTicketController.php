<?php

namespace App\Http\Controllers\Admin\SupportTicketController;

use App\Http\Controllers\Controller\Controller;
use App\Models\SupportTicket;
use App\Notifications\SupportTicketUpdateEmailNotification\SupportTicketUpdateEmailNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Throwable;

class SupportTicketController extends Controller
{
    public function index(Request $request)
    {
        $showSystemFeedback = $request->query('topic') === 'system_feedback';
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:open,in_progress,resolved'],
        ]);
        $search = trim($filters['q'] ?? '');
        $feedbackCount = SupportTicket::where('topic', 'system_feedback')->count();
        $openFeedbackCount = SupportTicket::where('topic', 'system_feedback')
            ->whereIn('status', ['open', 'in_progress'])
            ->count();

        $tickets = SupportTicket::with(['user', 'serviceRequest'])
            ->when($showSystemFeedback, fn ($query) => $query->where('topic', 'system_feedback'))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $term = '%' . $search . '%';
                $query->where(function ($query) use ($term) {
                    $query->where('name', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('message', 'like', $term)
                        ->orWhereHas('user', fn ($related) => $related->where('name', 'like', $term));
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.support.index', compact('tickets', 'showSystemFeedback', 'feedbackCount', 'openFeedbackCount', 'filters', 'search'));
    }

    public function update(Request $request, SupportTicket $ticket)
    {
        $data = $request->validate([
            'status' => ['required', 'in:open,in_progress,resolved'],
            'admin_response' => ['nullable', 'string', 'max:5000'],
        ]);

        $wasAnswered = filled($ticket->admin_response);
        $ticket->update(array_merge($data, [
            'resolved_at' => $data['status'] === 'resolved' ? now() : null,
        ]));

        $statusChanged = $ticket->wasChanged('status');
        $responseChanged = filled($data['admin_response'])
            && (! $wasAnswered || $ticket->wasChanged('admin_response'));

        if ($statusChanged || $responseChanged) {
            try {
                Notification::route('mail', $ticket->email)->notify(
                    new SupportTicketUpdateEmailNotification(
                        $ticket->topic,
                        $ticket->status,
                        $ticket->admin_response
                    )
                );
            } catch (Throwable $exception) {
                report($exception);
                return back()->with('status', 'Ticket updated. Email delivery failed, so the update was saved but not emailed.');
            }
        }

        return back()->with('status', 'Support ticket updated.');
    }
}
