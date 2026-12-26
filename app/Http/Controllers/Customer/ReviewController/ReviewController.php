<?php

namespace App\Http\Controllers\Customer\ReviewController;

use App\Http\Controllers\Controller\Controller;
use App\Models\ServiceRequest;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
        ]);
        $search = trim($filters['q'] ?? '');

        $reviews = Review::with(['provider.user', 'booking.serviceRequest.category'])
            ->where('customer_id', $request->user()->id)
            ->when($filters['rating'] ?? null, fn ($query, $rating) => $query->where('rating', $rating))
            ->when($search !== '', function ($query) use ($search) {
                $term = '%' . $search . '%';
                $query->where(function ($matches) use ($term) {
                    $matches->where('comment', 'like', $term)
                        ->orWhereHas('provider.user', fn ($related) => $related->where('name', 'like', $term))
                        ->orWhereHas('booking.serviceRequest.category', fn ($related) => $related->where('name', 'like', $term));
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('customer.reviews.index', compact('reviews', 'filters', 'search'));
    }

    public function create(Request $request, ServiceRequest $serviceRequest)
    {
        abort_unless((int) $serviceRequest->customer_id === (int) $request->user()->id, 404);
        abort_unless($serviceRequest->status === 'completed' && $serviceRequest->booking, 404);
        abort_if($serviceRequest->booking->review()->exists(), 404);
        return view('customer.reviews.create', compact('serviceRequest'));
    }

    public function store(Request $request, ServiceRequest $serviceRequest)
    {
        abort_unless((int) $serviceRequest->customer_id === (int) $request->user()->id, 404);
        abort_unless($serviceRequest->status === 'completed' && $serviceRequest->booking, 404);
        abort_if($serviceRequest->booking->review()->exists(), 404);
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:2000']]);

        DB::transaction(function () use ($request, $serviceRequest, $data) {
            Review::create([
                'booking_id' => $serviceRequest->booking->id,
                'customer_id' => $request->user()->id,
                'provider_profile_id' => $serviceRequest->provider_profile_id,
                'rating' => $data['rating'],
                'comment' => $data['comment'] ?? null,
                'status' => 'published',
            ]);
            $provider = $serviceRequest->provider;
            $provider->review_count = $provider->reviews()->count();
            $provider->average_rating = $provider->reviews()->avg('rating') ?? 0;
            $provider->save();
        });

        return redirect()->route('customer.requests.show', $serviceRequest)->with('status', 'Thanks for sharing your review.');
    }
}
