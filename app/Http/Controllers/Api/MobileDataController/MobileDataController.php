<?php

namespace App\Http\Controllers\Api\MobileDataController;

use App\Events\MessageSent\MessageSent as MessageSentEvent;
use App\Http\Controllers\Controller\Controller;
use App\Models\Booking;
use App\Models\AdminSettingChange;
use App\Models\FavoriteProvider;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\ProviderPayout;
use App\Models\ProviderService;
use App\Models\ProviderVerification;
use App\Models\QuickReplyTemplate;
use App\Models\Review;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\SupportTicket;
use App\Notifications\SupportTicketUpdateEmailNotification\SupportTicketUpdateEmailNotification;
use App\Models\User;
use App\Services\BookingService\BookingService;
use App\Services\NotificationService\NotificationService;
use App\Services\PayoutService\PayoutService;
use App\Services\PaymentService\PaymentService;
use App\Services\ProviderVerificationService\ProviderVerificationService;
use App\Services\PhoneVerificationService\GhanaPhoneNumber;
use App\Services\PhoneVerificationService\PhoneVerificationService;
use App\Services\PlatformSettings\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MobileDataController extends Controller
{
    public function __construct(private BookingService $bookings, private NotificationService $notifications, private PayoutService $payouts, private PaymentService $payments, private ProviderVerificationService $verification)
    {
    }

    public function customerHome(Request $request): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        $requests = ServiceRequest::where('customer_id', $user->id);
        $bookings = Booking::where('customer_id', $user->id);

        return response()->json([
            'stats' => [
                'open_requests' => (clone $requests)->whereIn('status', ['pending', 'accepted', 'in_progress'])->count(),
                'completed' => (clone $requests)->where('status', 'completed')->count(),
                'upcoming' => (clone $bookings)->whereIn('status', ['accepted', 'pending'])->where('scheduled_at', '>=', now())->count(),
                'unread_messages' => Message::where('recipient_id', $user->id)->whereNull('read_at')->count(),
            ],
            'categories' => ServiceCategory::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'slug', 'icon']),
            'professionals' => $this->approvedProviders()->limit(8)->get()->map(fn ($provider) => $this->providerPayload($provider)),
            'favorite_provider_ids' => $user->favoriteProviders()->pluck('provider_profiles.id'),
            'requests' => (clone $requests)->with(['provider.user', 'category', 'booking.payments'])->latest()->limit(5)->get()->map(fn ($item) => $this->requestPayload($item)),
            'bookings' => (clone $bookings)->with(['serviceRequest.category', 'provider.user'])->latest()->limit(4)->get()->map(fn ($item) => $this->bookingPayload($item)),
        ]);
    }

    public function services(Request $request): JsonResponse
    {
        $this->requireRole($request, 'customer');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', app(PlatformSettings::class)->cityRule()],
            'min_rating' => ['nullable', 'numeric', 'between:0,5'],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'availability' => ['nullable', Rule::in(['accepting', 'not_accepting'])],
            'years_in_business' => ['nullable', Rule::in(['1-2', '3-5', '6-10', '10+'])],
            'view' => ['nullable', Rule::in(['list', 'map'])],
        ]);

        $providers = $this->approvedProviders()
            ->when($filters['q'] ?? null, function ($query, $term) {
                $like = '%'.$term.'%';
                $query->where(fn ($matches) => $matches->where('profession', 'like', $like)
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like))
                    ->orWhereHas('services', fn ($service) => $service->where('is_active', true)->where('title', 'like', $like)));
            })
            ->when($filters['category'] ?? null, function ($query, $category) {
                $like = '%'.$category.'%';
                $query->where(fn ($matches) => $matches->where('profession', 'like', $like)
                    ->orWhereHas('services', fn ($service) => $service->where('is_active', true)->whereHas('category', fn ($c) => $c->where('name', 'like', $like))));
            })
            ->when($filters['city'] ?? null, fn ($query, $city) => $query->where('city', $city))
            ->when(isset($filters['min_rating']), fn ($query) => $query->where('average_rating', '>=', $filters['min_rating']))
            ->when(isset($filters['min_price']), fn ($query) => $query->whereNotNull('starting_price')->where('starting_price', '>=', $filters['min_price']))
            ->when(isset($filters['max_price']), fn ($query) => $query->whereNotNull('starting_price')->where('starting_price', '<=', $filters['max_price']))
            ->when(($filters['availability'] ?? null) === 'accepting', fn ($query) => $query->where('accepting_requests', true))
            ->when(($filters['availability'] ?? null) === 'not_accepting', fn ($query) => $query->where('accepting_requests', false))
            ->when(($filters['years_in_business'] ?? null) === '1-2', fn ($query) => $query->whereBetween('years_experience', [1, 2]))
            ->when(($filters['years_in_business'] ?? null) === '3-5', fn ($query) => $query->whereBetween('years_experience', [3, 5]))
            ->when(($filters['years_in_business'] ?? null) === '6-10', fn ($query) => $query->whereBetween('years_experience', [6, 10]))
            ->when(($filters['years_in_business'] ?? null) === '10+', fn ($query) => $query->where('years_experience', '>=', 10))
            ->when(($filters['view'] ?? null) === 'map', fn ($query) => $query->whereNotNull('location_latitude')->whereNotNull('location_longitude'))
            ->paginate(20)->withQueryString();

        return response()->json([
            'categories' => ServiceCategory::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'slug', 'icon']),
            'professionals' => $providers->getCollection()->map(fn ($provider) => $this->providerPayload($provider)),
            'favorite_provider_ids' => $request->user()->favoriteProviders()->pluck('provider_profiles.id'),
            'pagination' => ['current_page' => $providers->currentPage(), 'last_page' => $providers->lastPage(), 'total' => $providers->total()],
        ]);
    }

    public function customerProfessional(Request $request, ProviderProfile $providerProfile): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        $provider = $this->approvedProviders()->whereKey($providerProfile->getKey())->firstOrFail();
        $reviews = Review::with(['customer', 'booking.serviceRequest.category'])
            ->where('provider_profile_id', $provider->id)->where('status', 'published')->latest()->paginate(10);

        return response()->json([
            'professional' => array_merge($this->providerPayload($provider), [
                'bio' => $provider->bio,
                'years_experience' => $provider->years_experience,
                'experience_summary' => $provider->experience_summary,
                'service_area' => $provider->service_area,
                'location_address' => $provider->location_address,
                'availability' => $provider->availability,
                'member_since' => $provider->user?->created_at?->toIso8601String(),
            ]),
            'reviews' => $reviews->getCollection()->map(fn (Review $review) => [
                'id' => $review->id,
                'customer' => $review->customer?->name ?? 'LocalPro customer',
                'service' => $review->booking?->serviceRequest?->category?->name ?? $provider->profession,
                'rating' => (int) $review->rating,
                'comment' => $review->comment,
                'created_at' => $review->created_at?->toIso8601String(),
            ]),
            'reviews_pagination' => [
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
                'total' => $reviews->total(),
            ],
            'is_favorite' => $user->favoriteProviders()->whereKey($provider->id)->exists(),
        ]);
    }

    public function customerRequests(Request $request): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        $items = ServiceRequest::with(['provider.user', 'category', 'booking.payments'])
            ->where('customer_id', $user->id)->latest()->paginate(30);

        return response()->json(['requests' => $items->getCollection()->map(fn ($item) => $this->requestPayload($item)), 'pagination' => [
            'current_page' => $items->currentPage(), 'last_page' => $items->lastPage(), 'total' => $items->total(),
        ], 'verification_status' => null]);
    }

    public function createRequest(Request $request): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        $data = $request->validate([
            'provider_profile_id' => ['required', 'integer', 'exists:provider_profiles,id'],
            'service_category_id' => ['nullable', 'integer', 'exists:service_categories,id'],
            'description' => ['required', 'string', 'min:10', 'max:4000'],
            'city' => ['required', app(PlatformSettings::class)->cityRule()],
            'address' => ['nullable', 'string', 'max:255'],
            'preferred_at' => ['nullable', 'date', 'after:now'],
        ]);
        $provider = ProviderProfile::with('user')->whereKey($data['provider_profile_id'])
            ->where('verification_status', 'approved')->where('accepting_requests', true)
            ->whereHas('user', fn ($query) => $query->where('is_active', true))->firstOrFail();

        if (! empty($data['service_category_id'])) {
            $category = ServiceCategory::whereKey($data['service_category_id'])->where('is_active', true)->firstOrFail();
            abort_unless(mb_strtolower($category->name) === mb_strtolower($provider->profession), 422, 'Choose a service offered by this professional.');
        }

        $item = DB::transaction(function () use ($data, $provider, $user) {
            $item = ServiceRequest::create([
                'customer_id' => $user->id,
                'provider_profile_id' => $provider->id,
                'service_category_id' => $data['service_category_id'] ?? null,
                'description' => $data['description'],
                'city' => $data['city'],
                'address' => $data['address'] ?? null,
                'preferred_at' => $data['preferred_at'] ?? null,
                'status' => 'pending',
            ]);
            Booking::create([
                'customer_id' => $user->id,
                'provider_profile_id' => $provider->id,
                'service_request_id' => $item->id,
                'scheduled_at' => $item->preferred_at,
                'status' => 'pending',
            ]);
            $this->notifications->send($provider->user, 'New service request', $user->name.' sent you a request for '.$provider->profession.'.', ['in_app', 'push', 'sms'], ['path' => '/requests', 'request_id' => $item->id]);
            $this->notifications->send($user, 'Request sent', 'Your service request was sent to '.$provider->user->name.'.', ['in_app', 'push', 'sms'], ['path' => '/requests', 'request_id' => $item->id]);
            return $item;
        });

        return response()->json(['message' => 'Your request was sent.', 'request' => $this->requestPayload($item->load(['provider.user', 'category', 'booking']))], 201);
    }

    public function customerBookings(Request $request): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        $items = Booking::with(['serviceRequest.category', 'provider.user'])->where('customer_id', $user->id)->latest()->paginate(30);
        return response()->json(['bookings' => $items->getCollection()->map(fn ($item) => $this->bookingPayload($item)), 'pagination' => [
            'current_page' => $items->currentPage(), 'last_page' => $items->lastPage(), 'total' => $items->total(),
        ]]);
    }

    public function updateCustomerBookingRecurrence(Request $request, Booking $booking): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        abort_unless((int) $booking->customer_id === (int) $user->id && $booking->parent_booking_id === null, 404);
        abort_unless(in_array($booking->status, ['pending', 'accepted'], true), 422, 'Only active bookings can change recurrence.');
        $data = $request->validate([
            'recurrence_pattern' => ['required', Rule::in(['none', 'weekly', 'monthly'])],
            'occurrence_count' => ['nullable', 'integer', 'min:1', 'max:52'],
        ]);
        if ($data['recurrence_pattern'] === 'none') {
            $booking->update(['recurrence_pattern' => 'none', 'occurrence_count' => 1, 'next_occurrence' => null]);
        } else {
            $this->bookings->createRecurringBooking($booking, $data['recurrence_pattern'], (int) ($data['occurrence_count'] ?? 4));
        }
        return response()->json(['message' => 'Booking recurrence updated.', 'booking' => $this->bookingPayload($booking->fresh())]);
    }

    public function customerPayments(Request $request): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        $payments = Payment::with(['booking.serviceRequest.category', 'booking.provider.user'])
            ->where('customer_id', $user->id)->latest()->paginate(20);

        return response()->json(['payments' => $payments->getCollection()->map(fn (Payment $payment) => [
            'id' => $payment->id, 'amount' => (float) $payment->amount, 'currency' => $payment->currency,
            'status' => $payment->status, 'reference' => $payment->provider_reference, 'paid_at' => $payment->paid_at?->toIso8601String(),
            'service' => $payment->booking?->serviceRequest?->category?->name ?? 'Service booking',
            'provider' => $payment->booking?->provider?->user?->name ?? 'LocalPro professional',
            'request_id' => $payment->booking?->service_request_id,
        ])->values(), 'next_page_url' => $payments->nextPageUrl()]);
    }

    public function initializeCustomerPayment(Request $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        abort_unless((int) $serviceRequest->customer_id === (int) $user->id, 404);
        abort_unless($serviceRequest->status === 'completed' && $serviceRequest->booking, 422, 'Payment is available after the provider marks the job complete.');
        abort_unless(filled(config('services.paystack.secret_key')), 503, 'Online payments are not configured yet. Please contact LocalPro support.');

        $payment = DB::transaction(function () use ($request, $serviceRequest, $user) {
            $booking = Booking::whereKey($serviceRequest->booking->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $booking->customer_id === (int) $user->id, 404);
            $amount = (int) round(((float) $booking->final_price) * 100);
            abort_unless($amount > 0, 422, 'The provider has not added a final price for this job.');
            abort_if($booking->payments()->where('status', 'paid')->exists(), 409, 'This job has already been paid.');
            $payment = $booking->payments()->where('status', 'pending')->latest('id')->lockForUpdate()->first();
            if ($payment) {
                abort_if((int) $payment->customer_id !== (int) $user->id || (int) round(((float) $payment->amount) * 100) !== $amount || $payment->currency !== 'GHS', 409, 'A payment for a different amount is already awaiting confirmation.');
                return $payment;
            }
            return Payment::create([
                'booking_id' => $booking->id, 'customer_id' => $user->id,
                'amount' => number_format($amount / 100, 2, '.', ''), 'currency' => 'GHS',
                'provider_reference' => 'LP-' . strtoupper(Str::random(24)), 'status' => 'pending',
            ]);
        });

        $checkoutUrl = $this->payments->startCheckout($payment, $user->email, route('mobile.payments.callback'), [
            'payment_id' => $payment->id, 'booking_id' => $payment->booking_id,
            'service_request_id' => $serviceRequest->id, 'customer_id' => $user->id,
        ]);
        abort_unless($checkoutUrl, 502, 'Secure checkout could not be started. Please try again.');

        return response()->json(['checkout_url' => $checkoutUrl, 'reference' => $payment->provider_reference, 'amount' => (float) $payment->amount]);
    }

    public function verifyCustomerPayment(Request $request): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        $data = $request->validate(['reference' => ['required', 'string', 'max:80']]);
        $payment = Payment::where('customer_id', $user->id)->where('provider_reference', $data['reference'])->firstOrFail();
        $confirmed = $this->payments->confirm($payment);
        $payment->refresh();

        return response()->json(['confirmed' => $confirmed, 'status' => $payment->status, 'message' => $confirmed ? 'Payment confirmed.' : 'Payment is not confirmed yet.']);
    }

    public function mobileNotifications(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = Notification::where('user_id', $user->id)->latest()->paginate(30);
        return response()->json([
            'unread_count' => Notification::where('user_id', $user->id)->whereNull('read_at')->count(),
            'notifications' => $items->getCollection()->map(fn (Notification $item) => [
                'id' => $item->id, 'title' => $item->title, 'body' => $item->body, 'data' => $item->data ?? [],
                'read_at' => $item->read_at?->toIso8601String(), 'created_at' => $item->created_at?->toIso8601String(),
            ])->values(), 'next_page_url' => $items->nextPageUrl(),
        ]);
    }

    public function markMobileNotificationRead(Request $request, Notification $notification): JsonResponse
    {
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 404);
        $notification->update(['read_at' => $notification->read_at ?? now()]);
        return response()->json(['message' => 'Notification marked as read.']);
    }

    public function markAllMobileNotificationsRead(Request $request): JsonResponse
    {
        Notification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);
        return response()->json(['message' => 'All notifications marked as read.']);
    }

    public function registerMobilePushToken(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255', 'regex:/^(Expo|Exponent)PushToken\\[[A-Za-z0-9_-]+\\]$/'],
            'platform' => ['required', Rule::in(['ios', 'android'])],
        ]);
        DB::table('mobile_push_tokens')->updateOrInsert(
            ['token' => $data['token']],
            ['user_id' => $request->user()->id, 'platform' => $data['platform'], 'updated_at' => now(), 'created_at' => now()],
        );
        return response()->json(['message' => 'This device is registered for LocalPro push updates.']);
    }

    public function removeMobilePushToken(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255']]);
        DB::table('mobile_push_tokens')->where('user_id', $request->user()->id)->where('token', $data['token'])->delete();
        return response()->json(['message' => 'This device was removed from push updates.']);
    }

    public function providerVerifications(Request $request): JsonResponse
    {
        [, $profile] = $this->provider($request);
        return response()->json([
            'verification_status' => $profile->verification_status,
            'documents' => $profile->verifications()->latest()->get()->map(fn (ProviderVerification $item) => [
                'id' => $item->id, 'document_type' => $item->document_type,
                'status' => $item->status, 'review_notes' => $item->review_notes,
                'created_at' => $item->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function uploadProviderVerification(Request $request): JsonResponse
    {
        [, $profile] = $this->provider($request);
        $data = $request->validate([
            'document_type' => ['required', Rule::in(['ghana_card','passport','drivers_license','business_document','professional_certificate','business_registration','tax_document','proof_of_address','insurance','work_sample','reference','experience_history'])],
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);
        $verification = $this->verification->submit($profile, $data['document_type'], $data['document']);
        return response()->json(['message' => 'Document submitted for LocalPro review.', 'document' => [
            'id' => $verification->id, 'document_type' => $verification->document_type,
            'status' => $verification->status, 'created_at' => $verification->created_at?->toIso8601String(),
        ]], 201);
    }

    public function uploadProviderPhoto(Request $request): JsonResponse
    {
        [, $profile] = $this->provider($request);
        $data = $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        $disk = in_array(config('filesystems.default'), ['r2', 's3'], true) ? config('filesystems.default') : 'public';
        $path = $data['photo']->store('provider-photos/'.$request->user()->id, $disk);
        abort_unless(is_string($path) && $path !== '', 500, 'The profile photo could not be stored.');
        if ($profile->profile_photo_path) Storage::disk($profile->profile_photo_disk ?: 'public')->delete($profile->profile_photo_path);
        $profile->update(['profile_photo_path' => $path, 'profile_photo_disk' => $disk]);
        return response()->json(['message' => 'Profile photo updated.', 'photo_url' => Storage::disk($disk)->url($path)]);
    }

    public function changeMobilePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ]);

        $user = $request->user();
        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->forceFill(['password' => Hash::make($validated['password'])])->save();

        $currentToken = $user->currentAccessToken();
        if ($currentToken && method_exists($currentToken, 'getKey')) {
            $user->tokens()->where('id', '!=', $currentToken->getKey())->delete();
        }

        return response()->json(['message' => 'Your password was changed. Other mobile sessions have been signed out.']);
    }

    public function customerProfile(Request $request): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');

        return response()->json(['user' => $this->customerPayload($user)]);
    }

    public function updateCustomerProfile(Request $request, PhoneVerificationService $verification): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        $normalizedPhone = filled($request->input('phone'))
            ? GhanaPhoneNumber::normalize((string) $request->input('phone'))
            : null;
        if ($normalizedPhone) {
            $request->merge(['phone' => $normalizedPhone]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'city' => ['nullable', app(PlatformSettings::class)->cityRule()],
        ]);
        if (filled($request->input('phone')) && ! $normalizedPhone) {
            return response()->json(['message' => 'Enter a valid Ghanaian mobile number.'], 422);
        }
        if ($normalizedPhone) {
            $request->validate(['phone' => [Rule::unique('users', 'phone')->ignore($user->id)]]);
        }
        unset($data['phone']);
        $user->update($data);

        if ($normalizedPhone && $normalizedPhone !== $user->phone) {
            $result = $verification->send($user, $normalizedPhone, 'phone_change');

            return response()->json([
                'message' => $result['success']
                    ? 'Verify the code sent to your new phone number.'
                    : ($result['error'] ?? 'We could not send your verification code.'),
                'phone_verification_required' => true,
                'challenge_token' => $result['challenge_token'] ?? null,
                'phone' => $normalizedPhone,
            ], 202);
        }

        return response()->json(['message' => 'Your profile has been updated.', 'user' => $this->customerPayload($user->fresh())]);
    }

    public function customerFavorites(Request $request): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        $providers = $user->favoriteProviders()->with(['user', 'services' => fn ($query) => $query->where('is_active', true)->with('category')])
            ->where('verification_status', 'approved')->get();

        return response()->json(['professionals' => $providers->map(fn ($provider) => $this->providerPayload($provider))]);
    }

    public function saveCustomerFavorite(Request $request, ProviderProfile $providerProfile): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        abort_unless($providerProfile->verification_status === 'approved' && $providerProfile->user?->is_active, 404);
        FavoriteProvider::firstOrCreate(['user_id' => $user->id, 'provider_profile_id' => $providerProfile->id]);

        return response()->json(['message' => 'Professional saved to your favourites.']);
    }

    public function removeCustomerFavorite(Request $request, ProviderProfile $providerProfile): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        FavoriteProvider::where('user_id', $user->id)->where('provider_profile_id', $providerProfile->id)->delete();

        return response()->json(['message' => 'Professional removed from your favourites.']);
    }

    public function notificationPreferences(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['customer', 'provider'], true), 403);

        return response()->json([
            'sms_notifications_enabled' => (bool) $user->sms_notifications_enabled && (bool) $user->sms_consent_at,
            'sms_consent_at' => $user->sms_consent_at?->toIso8601String(),
            'phone_verified' => (bool) $user->phone_verified,
            'phone' => $user->phone,
        ]);
    }

    public function adminOverview(Request $request): JsonResponse
    {
        $this->requireRole($request, 'admin');
        return response()->json(['stats' => [
            'users' => User::count(),
            'providers' => ProviderProfile::where('verification_status', 'approved')->count(),
            'pending_verifications' => ProviderProfile::where('verification_status', 'pending')->count(),
            'bookings' => Booking::count(),
            'open_support' => DB::table('support_tickets')->whereIn('status', ['open', 'in_progress'])->count(),
            'paid_revenue' => (float) Payment::where('status', 'paid')->sum('amount'),
        ]]);
    }

    public function adminAnalytics(Request $request): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $bookingCounts = Booking::query()->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status');
        $requestsByCategory = ServiceRequest::query()->select('service_category_id', DB::raw('COUNT(*) as total'))
            ->with('category:id,name')->groupBy('service_category_id')->orderByDesc('total')->limit(10)->get()
            ->map(fn (ServiceRequest $item) => ['category' => $item->category?->name ?? 'Uncategorized', 'total' => (int) $item->total]);
        $recentBookings = Booking::where('created_at', '>=', now()->subDays(6)->startOfDay())->get(['created_at'])
            ->groupBy(fn (Booking $booking) => $booking->created_at?->toDateString())
            ->map(fn ($items) => $items->count());
        $trend = collect(range(6, 0))->map(function (int $offset) use ($recentBookings) {
            $date = now()->subDays($offset)->toDateString();
            return ['date' => $date, 'count' => (int) $recentBookings->get($date, 0)];
        });
        return response()->json([
            'booking_statuses' => collect($bookingCounts)->map(fn ($count, $status) => ['status' => $status, 'total' => (int) $count])->values(),
            'requests_by_category' => $requestsByCategory->values(),
            'recent_booking_trend' => $trend,
            'totals' => ['requests' => ServiceRequest::count(), 'reviews' => Review::count(), 'payments' => Payment::count()],
        ]);
    }

    public function adminPlatformSettings(Request $request, PlatformSettings $settings): JsonResponse
    {
        $this->requireRole($request, 'admin');
        return response()->json([
            'settings' => $settings->all(),
            'changes' => AdminSettingChange::with('admin:id,name')->latest()->limit(30)->get()->map(fn (AdminSettingChange $change) => [
                'id' => $change->id, 'admin' => $change->admin?->name, 'key' => $change->setting_key,
                'old_value' => $change->decodedOldValue(), 'new_value' => $change->decodedNewValue(), 'created_at' => $change->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function adminUpdatePlatformSettings(Request $request, PlatformSettings $settings): JsonResponse
    {
        $admin = $this->requireRole($request, 'admin');
        $cities = $request->input('cities');
        if (is_array($cities)) {
            $request->merge(['cities' => array_map(static fn ($city) => is_string($city) ? trim($city) : $city, $cities)]);
        }
        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:80'],
            'support_email' => ['nullable', 'email', 'max:180'],
            'support_phone' => ['nullable', 'string', 'max:32'],
            'service_region' => ['required', 'string', 'max:120'],
            'cities' => ['required', 'array', 'min:1', 'max:20'],
            'cities.*' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'registration_open' => ['required', 'boolean'],
            'commission_percentage' => ['required', 'numeric', 'min:0', 'max:50'],
            'minimum_payout' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'maximum_payout' => ['nullable', 'numeric', 'gt:minimum_payout', 'max:100000000'],
            'otp_expiry_minutes' => ['required', 'integer', 'min:5', 'max:30'],
            'otp_max_attempts' => ['required', 'integer', 'min:3', 'max:10'],
            'otp_resend_cooldown_seconds' => ['required', 'integer', 'min:30', 'max:300'],
            'otp_max_sends_per_hour' => ['required', 'integer', 'min:2', 'max:10'],
        ]);
        $data['cities'] = array_values(array_map('trim', $data['cities']));
        $data['registration_open'] = $request->boolean('registration_open');
        $data['maximum_payout'] = ($data['maximum_payout'] ?? null) === null ? null : (float) $data['maximum_payout'];
        $data['commission_percentage'] = (float) $data['commission_percentage'];
        $data['minimum_payout'] = (float) $data['minimum_payout'];
        $settings->save($data, $admin);
        return response()->json(['message' => 'Platform settings saved and recorded in the audit history.', 'settings' => $settings->all()]);
    }

    public function adminProviders(Request $request): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'all'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'pending';
        $providers = ProviderProfile::with(['user', 'verifications'])->withCount('verifications')
            ->when($status !== 'all', fn ($query) => $query->where('verification_status', $status))
            ->when(trim($filters['search'] ?? '') !== '', function ($query) use ($filters) {
                $term = '%'.trim($filters['search']).'%';
                $query->where(fn ($matches) => $matches->where('profession', 'like', $term)
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $term)->orWhere('email', 'like', $term)));
            })->latest()->paginate(20);
        return response()->json(['providers' => $providers->getCollection()->map(fn (ProviderProfile $provider) => [
            'id' => $provider->id, 'user_id' => $provider->user_id, 'name' => $provider->user?->name,
            'email' => $provider->user?->email, 'profession' => $provider->profession, 'city' => $provider->city,
            'status' => $provider->verification_status, 'documents_count' => $provider->verifications_count,
            'documents' => $provider->verifications->map(fn (ProviderVerification $document) => [
                'id' => $document->id, 'type' => $document->document_type, 'status' => $document->status,
                'notes' => $document->review_notes, 'uploaded_at' => $document->created_at?->toIso8601String(),
            ])->values(),
        ])->values(), 'pagination' => ['current_page' => $providers->currentPage(), 'last_page' => $providers->lastPage(), 'total' => $providers->total()]]);
    }

    public function adminProviderDocument(Request $request, ProviderVerification $verification): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $disk = Storage::disk($verification->document_disk ?: config('filesystems.default'));
        abort_unless($disk->exists($verification->document_path), 404);
        $mime = $disk->mimeType($verification->document_path) ?: 'application/octet-stream';
        $contents = $disk->get($verification->document_path);
        abort_if(strlen($contents) > 7 * 1024 * 1024, 413, 'This document is too large to preview on mobile. Download it from the admin website.');
        return response()->json([
            'id' => $verification->id, 'mime_type' => $mime,
            'file_name' => basename($verification->document_path), 'data' => base64_encode($contents),
        ]);
    }

    public function adminReviewProvider(Request $request, ProviderProfile $provider): JsonResponse
    {
        $admin = $this->requireRole($request, 'admin');
        abort_unless($provider->user()->exists(), 404);
        $data = $request->validate(['verification_status' => ['required', Rule::in(['approved', 'rejected'])]]);
        $this->verification->review($provider, $admin, $data['verification_status']);
        return response()->json(['message' => 'Provider '.$data['verification_status'].'.', 'status' => $data['verification_status']]);
    }

    public function adminUsers(Request $request): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'role' => ['nullable', Rule::in(['customer', 'provider', 'admin'])]]);
        $users = User::query()->when($filters['role'] ?? null, fn ($query, $role) => $query->where('role', $role))
            ->when(trim($filters['search'] ?? '') !== '', function ($query) use ($filters) {
                $term = '%'.trim($filters['search']).'%';
                $query->where(fn ($matches) => $matches->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })->orderBy('name')->paginate(25);
        return response()->json(['users' => $users->getCollection()->map(fn (User $user) => [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'is_active' => (bool) $user->is_active,
        ])->values(), 'pagination' => ['current_page' => $users->currentPage(), 'last_page' => $users->lastPage(), 'total' => $users->total()]]);
    }

    public function adminToggleUser(Request $request, User $user): JsonResponse
    {
        $admin = $this->requireRole($request, 'admin');
        abort_if($admin->is($user) || $user->role === 'admin', 403, 'Administrator accounts cannot be changed here.');
        $user->update(['is_active' => ! $user->is_active]);
        return response()->json(['message' => $user->is_active ? 'Account restored.' : 'Account suspended.', 'is_active' => (bool) $user->is_active]);
    }

    public function adminCategories(Request $request): JsonResponse
    {
        $this->requireRole($request, 'admin');
        return response()->json(['categories' => ServiceCategory::withCount(['serviceRequests', 'providerServices'])
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'description', 'icon', 'sort_order', 'is_active'])]);
    }

    public function adminToggleCategory(Request $request, ServiceCategory $category): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $category->update(['is_active' => ! $category->is_active]);
        return response()->json(['message' => $category->is_active ? 'Category activated.' : 'Category hidden.', 'is_active' => (bool) $category->is_active]);
    }

    public function adminCreateCategory(Request $request): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:service_categories,name'],
            'description' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);
        $slug = Str::slug($data['name']);
        abort_if(ServiceCategory::where('slug', $slug)->exists(), 422, 'A service category with a similar name already exists.');
        $category = ServiceCategory::create([
            'name' => $data['name'], 'slug' => $slug, 'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? 'tools', 'sort_order' => $data['sort_order'] ?? 0, 'is_active' => true,
        ]);
        return response()->json(['message' => 'Category created.', 'category' => $category], 201);
    }

    public function adminUpdateCategory(Request $request, ServiceCategory $category): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('service_categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'icon' => ['required', 'string', 'max:50'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ]);
        $slug = Str::slug($data['name']);
        abort_if(ServiceCategory::where('slug', $slug)->where('id', '!=', $category->id)->exists(), 422, 'A service category with a similar name already exists.');
        $category->update($data + ['slug' => $slug]);
        return response()->json(['message' => 'Category updated.']);
    }

    public function adminPayouts(Request $request): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $status = $request->validate(['status' => ['nullable', Rule::in(['requested', 'approved', 'rejected', 'paid'])]])['status'] ?? null;
        $payouts = ProviderPayout::with(['provider.user', 'requester'])->when($status, fn ($query) => $query->where('status', $status))->latest()->paginate(25);
        return response()->json(['payouts' => $payouts->getCollection()->map(fn (ProviderPayout $payout) => [
            'id' => $payout->id, 'provider' => $payout->provider?->user?->name, 'requested_by' => $payout->requester?->name,
            'amount' => (float) $payout->amount, 'status' => $payout->status, 'transfer_reference' => $payout->transfer_reference,
            'admin_note' => $payout->admin_note, 'created_at' => $payout->created_at?->toIso8601String(),
        ])->values()]);
    }

    public function adminUpdatePayout(Request $request, ProviderPayout $payout): JsonResponse
    {
        $admin = $this->requireRole($request, 'admin');
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected', 'paid'])],
            'transfer_reference' => ['nullable', 'string', 'max:120'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);
        abort_if($data['status'] === 'rejected' && blank($data['admin_note']), 422, 'Explain why the payout request was rejected.');
        abort_if($data['status'] === 'paid' && blank($data['transfer_reference']), 422, 'Add the transfer reference before marking a payout as paid.');
        $this->payouts->review($payout, $admin, $data['status'], $data['transfer_reference'] ?? null, $data['admin_note'] ?? null);
        return response()->json(['message' => 'Payout record updated.']);
    }

    public function adminSupportTickets(Request $request): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $status = $request->validate(['status' => ['nullable', Rule::in(['open', 'in_progress', 'resolved'])]])['status'] ?? null;
        $tickets = SupportTicket::with('user')->when($status, fn ($query) => $query->where('status', $status))->latest()->paginate(25);
        return response()->json(['tickets' => $tickets->getCollection()->map(fn (SupportTicket $ticket) => [
            'id' => $ticket->id, 'name' => $ticket->name, 'email' => $ticket->email, 'topic' => $ticket->topic,
            'message' => $ticket->message, 'status' => $ticket->status, 'admin_response' => $ticket->admin_response,
            'created_at' => $ticket->created_at?->toIso8601String(),
        ])->values()]);
    }

    public function adminBookings(Request $request): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $bookings = Booking::with(['customer', 'provider.user', 'serviceRequest.category'])->latest()->paginate(25);
        return response()->json(['bookings' => $bookings->getCollection()->map(fn (Booking $booking) => [
            'id' => $booking->id, 'customer' => $booking->customer?->name, 'provider' => $booking->provider?->user?->name,
            'service' => $booking->serviceRequest?->category?->name ?? $booking->provider?->profession ?? 'Service booking',
            'status' => $booking->status, 'scheduled_at' => $booking->scheduled_at?->toIso8601String(),
            'amount' => $booking->final_price === null ? ($booking->quoted_price === null ? null : (float) $booking->quoted_price) : (float) $booking->final_price,
        ])->values()]);
    }

    public function adminPayments(Request $request): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $payments = Payment::with(['customer', 'booking.provider.user', 'booking.serviceRequest.category'])->latest()->paginate(25);
        return response()->json(['payments' => $payments->getCollection()->map(fn (Payment $payment) => [
            'id' => $payment->id, 'customer' => $payment->customer?->name,
            'provider' => $payment->booking?->provider?->user?->name,
            'service' => $payment->booking?->serviceRequest?->category?->name ?? 'Service booking',
            'amount' => (float) $payment->amount, 'currency' => $payment->currency,
            'status' => $payment->status, 'reference' => $payment->provider_reference,
            'paid_at' => $payment->paid_at?->toIso8601String(),
        ])->values()]);
    }

    public function adminReviews(Request $request): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $reviews = Review::with(['customer', 'provider.user'])->latest()->paginate(25);
        return response()->json(['reviews' => $reviews->getCollection()->map(fn (Review $review) => [
            'id' => $review->id, 'customer' => $review->customer?->name, 'provider' => $review->provider?->user?->name,
            'rating' => (int) $review->rating, 'comment' => $review->comment, 'status' => $review->status,
            'created_at' => $review->created_at?->toIso8601String(),
        ])->values()]);
    }

    public function adminToggleReview(Request $request, Review $review): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $review->update(['status' => $review->status === 'published' ? 'hidden' : 'published']);
        $provider = $review->provider;
        if ($provider) {
            $provider->review_count = $provider->reviews()->where('status', 'published')->count();
            $provider->average_rating = $provider->reviews()->where('status', 'published')->avg('rating') ?? 0;
            $provider->save();
        }
        return response()->json(['message' => 'Review moderation updated.', 'status' => $review->status]);
    }

    public function adminUpdateSupportTicket(Request $request, SupportTicket $ticket): JsonResponse
    {
        $this->requireRole($request, 'admin');
        $data = $request->validate(['status' => ['required', Rule::in(['open', 'in_progress', 'resolved'])], 'admin_response' => ['nullable', 'string', 'max:5000']]);
        $hadResponse = filled($ticket->admin_response);
        $ticket->update($data + ['resolved_at' => $data['status'] === 'resolved' ? now() : null]);
        if ($ticket->wasChanged('status') || (filled($data['admin_response']) && (! $hadResponse || $ticket->wasChanged('admin_response')))) {
            try {
                \Illuminate\Support\Facades\Notification::route('mail', $ticket->email)
                    ->notify(new SupportTicketUpdateEmailNotification($ticket->topic, $ticket->status, $ticket->admin_response));
            } catch (\Throwable $exception) {
                report($exception);
                return response()->json(['message' => 'Ticket updated. Email delivery failed, so the update was saved but not emailed.']);
            }
        }
        return response()->json(['message' => 'Support ticket updated.']);
    }

    public function updateNotificationPreferences(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['customer', 'provider'], true), 403);
        $data = $request->validate(['sms_notifications_enabled' => ['required', 'boolean']]);
        $enabled = (bool) $data['sms_notifications_enabled'];
        abort_if($enabled && ! $user->phone_verified, 422, 'Verify your phone number before enabling SMS notifications.');

        $user->forceFill([
            'sms_notifications_enabled' => $enabled,
            'sms_consent_at' => $enabled ? now() : null,
            'sms_consent_source' => $enabled ? 'mobile_settings' : null,
        ])->save();

        return response()->json([
            'message' => $enabled ? 'SMS notifications enabled.' : 'SMS notifications disabled.',
            'sms_notifications_enabled' => $enabled,
            'sms_consent_at' => $user->sms_consent_at?->toIso8601String(),
            'phone_verified' => (bool) $user->phone_verified,
            'phone' => $user->phone,
        ]);
    }

    public function quickReplies(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['customer', 'provider'], true), 403);

        return response()->json(['replies' => QuickReplyTemplate::userTemplates($user->id)
            ->orderByDesc('is_system')->orderBy('title')->get(['id', 'title', 'body', 'is_system'])]);
    }

    public function createQuickReply(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['customer', 'provider'], true), 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'min:1', 'max:1000'],
        ]);

        $template = QuickReplyTemplate::create([
            'user_id' => $user->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'is_system' => false,
        ]);

        return response()->json($template->only(['id', 'title', 'body', 'is_system']), 201);
    }

    public function customerReviews(Request $request): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        $reviews = Review::with(['provider.user', 'booking.serviceRequest.category'])->where('customer_id', $user->id)->latest()->paginate(20);
        $reviewDueQuery = ServiceRequest::where('customer_id', $user->id)->where('status', 'completed')
            ->whereHas('booking', fn ($query) => $query->whereDoesntHave('review'));
        $reviewDueCount = (clone $reviewDueQuery)->count();
        $reviewDue = (clone $reviewDueQuery)->with(['provider.user', 'category', 'booking'])->latest()->limit(30)->get();

        return response()->json([
            'reviews' => $reviews->getCollection()->map(fn ($review) => ['id' => $review->id, 'request_id' => $review->booking?->serviceRequest?->id,
                'professional' => $review->provider?->user?->name ?? 'Professional', 'service' => $review->booking?->serviceRequest?->category?->name ?? 'Service',
                'rating' => (int) $review->rating, 'comment' => $review->comment, 'created_at' => $review->created_at?->toIso8601String()]),
            'reviews_pagination' => ['current_page' => $reviews->currentPage(), 'last_page' => $reviews->lastPage(), 'total' => $reviews->total()],
            'review_due_count' => $reviewDueCount,
            'review_due' => $reviewDue->map(fn ($item) => ['id' => $item->id, 'professional' => $item->provider?->user?->name ?? 'Professional',
                'service' => $item->category?->name ?? 'Service']),
        ]);
    }

    public function storeCustomerReview(Request $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        abort_unless((int) $serviceRequest->customer_id === (int) $user->id, 404);
        abort_unless($serviceRequest->status === 'completed' && $serviceRequest->booking, 422, 'Only completed bookings can be reviewed.');
        abort_if($serviceRequest->booking->review()->exists(), 409, 'You have already reviewed this booking.');
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:2000']]);

        DB::transaction(function () use ($serviceRequest, $user, $data) {
            Review::create(['booking_id' => $serviceRequest->booking->id, 'customer_id' => $user->id,
                'provider_profile_id' => $serviceRequest->provider_profile_id, 'rating' => $data['rating'],
                'comment' => $data['comment'] ?? null, 'status' => 'published']);
            $provider = $serviceRequest->provider;
            $provider->review_count = $provider->reviews()->count();
            $provider->average_rating = $provider->reviews()->avg('rating') ?? 0;
            $provider->save();
        });

        return response()->json(['message' => 'Thank you for reviewing your professional.']);
    }

    public function cancelCustomerRequest(Request $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $user = $this->requireRole($request, 'customer');
        abort_unless((int) $serviceRequest->customer_id === (int) $user->id, 404);
        $this->bookings->cancelByCustomer($serviceRequest, $user);
        return response()->json(['message' => 'Your request was cancelled.']);
    }

    public function providerDashboard(Request $request): JsonResponse
    {
        [$user, $profile] = $this->provider($request);
        $base = ServiceRequest::where('provider_profile_id', $profile->id);
        $payments = Payment::where('status', 'paid')->whereHas('booking', fn ($query) => $query->where('provider_profile_id', $profile->id));

        return response()->json([
            'profile' => $this->profilePayload($profile->load('user')),
            'stats' => [
                'pending' => (clone $base)->where('status', 'pending')->count(),
                'accepted' => (clone $base)->where('status', 'accepted')->count(),
                'completed' => (clone $base)->where('status', 'completed')->count(),
                'earnings' => (float) (clone $payments)->sum('amount'),
                'active_services' => $profile->services()->where('is_active', true)->count(),
                'unread_messages' => Message::where('recipient_id', $user->id)->whereNull('read_at')->count(),
            ],
            'requests' => (clone $base)->with(['customer', 'category', 'booking'])->latest()->limit(8)->get()->map(fn ($item) => $this->requestPayload($item)),
            'services' => $profile->services()->with('category')->latest()->limit(4)->get()->map(fn ($service) => $this->servicePayload($service)),
        ]);
    }

    public function providerAccount(Request $request): JsonResponse
    {
        [$user, $profile] = $this->provider($request);
        return response()->json(['profile' => $this->profilePayload($profile->load('user'))]);
    }

    public function updateProviderAccount(Request $request, PhoneVerificationService $verification): JsonResponse
    {
        [$user, $profile] = $this->provider($request);
        $normalizedPhone = filled($request->input('phone'))
            ? GhanaPhoneNumber::normalize((string) $request->input('phone'))
            : null;
        if ($normalizedPhone) {
            $request->merge(['phone' => $normalizedPhone]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'profession' => ['required', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'years_experience' => ['nullable', 'integer', 'min:0', 'max:80'],
            'experience_summary' => ['nullable', 'string', 'max:2000'],
            'city' => ['required', app(PlatformSettings::class)->cityRule()],
            'service_area' => ['nullable', 'string', 'max:255'],
            'location_address' => ['nullable', 'string', 'max:255'],
            'location_latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:location_longitude'],
            'location_longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:location_latitude'],
            'service_mode' => ['required', Rule::in(['provider_location', 'customer_location', 'both'])],
            'starting_price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ]);
        if (filled($request->input('phone')) && ! $normalizedPhone) {
            return response()->json(['message' => 'Enter a valid Ghanaian mobile number.'], 422);
        }
        if ($normalizedPhone) {
            $request->validate(['phone' => [Rule::unique('users', 'phone')->ignore($user->id)]]);
        }
        $user->update(['name' => $data['name'], 'email' => $data['email'], 'city' => $data['city']]);
        $profileChanges = collect($data)->only(['profession', 'bio', 'years_experience', 'experience_summary', 'city', 'service_area', 'location_address', 'location_latitude', 'location_longitude', 'service_mode', 'starting_price'])->merge([
            'region' => app(PlatformSettings::class)->get('service_region'),
        ]);
        if ($profile->profession !== $data['profession']) {
            $profileChanges->put('verification_status', 'pending');
        }
        $profile->update($profileChanges->all());

        if ($normalizedPhone && $normalizedPhone !== $user->phone) {
            $result = $verification->send($user, $normalizedPhone, 'phone_change');

            return response()->json([
                'message' => $result['success']
                    ? 'Verify the code sent to your new phone number.'
                    : ($result['error'] ?? 'We could not send your verification code.'),
                'phone_verification_required' => true,
                'challenge_token' => $result['challenge_token'] ?? null,
                'phone' => $normalizedPhone,
                'profile' => $this->profilePayload($profile->fresh()->load('user')),
            ], 202);
        }

        return response()->json(['message' => 'Your professional profile has been updated.', 'profile' => $this->profilePayload($profile->fresh()->load('user'))]);
    }

    public function updateProviderAvailability(Request $request): JsonResponse
    {
        [, $profile] = $this->provider($request);
        $data = $request->validate([
            'accepting_requests' => ['required', 'boolean'],
            'availability_days' => ['nullable', 'array'],
            'availability_days.*' => ['in:Monday,Tuesday,Wednesday,Thursday,Friday,Saturday,Sunday'],
            'availability_start' => ['nullable', 'date_format:H:i'],
            'availability_end' => ['nullable', 'date_format:H:i', 'after:availability_start'],
        ]);
        abort_if($request->filled('availability_start') !== $request->filled('availability_end'), 422, 'Enter both working-hour times, or leave both blank.');
        $profile->update([
            'accepting_requests' => (bool) $data['accepting_requests'],
            'availability' => ! empty($data['availability_days']) ? ['days' => array_values($data['availability_days']),
                'start' => $data['availability_start'] ?? null, 'end' => $data['availability_end'] ?? null] : null,
        ]);
        return response()->json(['message' => 'Your availability was saved.', 'profile' => $this->profilePayload($profile->fresh()->load('user'))]);
    }

    public function providerReviews(Request $request): JsonResponse
    {
        [, $profile] = $this->provider($request);
        $items = Review::with(['customer', 'booking.serviceRequest.category'])->where('provider_profile_id', $profile->id)
            ->where('status', 'published')->latest()->paginate(30);
        return response()->json(['average_rating' => (float) $profile->average_rating, 'review_count' => (int) $profile->review_count,
            'reviews' => $items->getCollection()->map(fn ($review) => ['id' => $review->id, 'customer' => $review->customer?->name ?? 'Customer',
                'service' => $review->booking?->serviceRequest?->category?->name ?? 'Service', 'rating' => (int) $review->rating,
                'comment' => $review->comment, 'created_at' => $review->created_at?->toIso8601String()]),
            'current_page' => $items->currentPage(), 'last_page' => $items->lastPage()]);
    }

    public function providerRequests(Request $request): JsonResponse
    {
        [, $profile] = $this->provider($request);
        $items = ServiceRequest::with(['customer', 'category', 'booking.payments'])->where('provider_profile_id', $profile->id)
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))->latest()->paginate(30);
        return response()->json(['requests' => $items->getCollection()->map(fn ($item) => $this->requestPayload($item)), 'pagination' => [
            'current_page' => $items->currentPage(), 'last_page' => $items->lastPage(), 'total' => $items->total(),
        ], 'verification_status' => $profile->verification_status]);
    }

    public function updateProviderRequest(Request $request, ServiceRequest $serviceRequest): JsonResponse
    {
        [$user, $profile] = $this->provider($request);
        abort_unless((int) $serviceRequest->provider_profile_id === (int) $profile->id, 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(['accepted', 'declined', 'completed'])],
            'quoted_price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'final_price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'scheduled_at' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        abort_if($data['status'] === 'accepted' && $profile->verification_status !== 'approved', 403, 'Your provider profile must be verified before accepting requests.');
        $fields = array_intersect_key($data, array_flip(['quoted_price', 'final_price', 'scheduled_at']));

        if ($data['status'] === 'accepted' && $serviceRequest->status === 'accepted') {
            abort_if($fields === [], 422, 'Include an updated quote or date.');
            $this->bookings->updateAcceptedDetails($serviceRequest, $user, $fields);
        } else {
            $this->bookings->transitionByProvider($serviceRequest, $user, $data['status'], $fields);
        }

        return response()->json(['message' => 'Request updated.', 'request' => $this->requestPayload($serviceRequest->fresh()->load(['customer', 'provider.user', 'category', 'booking']))]);
    }

    public function providerServices(Request $request): JsonResponse
    {
        [, $profile] = $this->provider($request);
        return response()->json([
            'services' => $profile->services()->with('category')->latest()->get()->map(fn ($service) => $this->servicePayload($service)),
            'categories' => ServiceCategory::where('is_active', true)->orderBy('sort_order')->get(['id', 'name']),
        ]);
    }

    public function createProviderService(Request $request): JsonResponse
    {
        [, $profile] = $this->provider($request);
        $data = $request->validate([
            'service_category_id' => ['required', 'integer', 'exists:service_categories,id'],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'pricing_type' => ['required', Rule::in(['quote', 'fixed', 'hourly', 'range'])],
            'price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ]);
        $category = ServiceCategory::whereKey($data['service_category_id'])->where('is_active', true)->firstOrFail();
        abort_unless(mb_strtolower($category->name) === mb_strtolower($profile->profession), 422, 'Choose your registered profession category.');
        $service = ProviderService::create($data + ['provider_profile_id' => $profile->id, 'is_active' => true]);
        return response()->json(['message' => 'Your service was added.', 'service' => $this->servicePayload($service->load('category'))], 201);
    }

    public function updateProviderService(Request $request, ProviderService $service): JsonResponse
    {
        [, $profile] = $this->provider($request);
        abort_unless((int) $service->provider_profile_id === (int) $profile->id, 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:2000'],
            'pricing_type' => ['required', Rule::in(['quote', 'fixed', 'hourly', 'range'])],
            'price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ]);
        $service->update($data);
        return response()->json(['message' => 'Your service details were updated.', 'service' => $this->servicePayload($service->fresh()->load('category'))]);
    }

    public function toggleProviderService(Request $request, ProviderService $service): JsonResponse
    {
        [, $profile] = $this->provider($request);
        abort_unless((int) $service->provider_profile_id === (int) $profile->id, 404);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $service->update(['is_active' => $data['is_active']]);
        return response()->json(['message' => 'Service visibility updated.', 'service' => $this->servicePayload($service->fresh()->load('category'))]);
    }

    public function providerEarnings(Request $request): JsonResponse
    {
        [, $profile] = $this->provider($request);
        $items = Payment::with(['booking.serviceRequest.category', 'booking.customer'])
            ->where('status', 'paid')->whereHas('booking', fn ($query) => $query->where('provider_profile_id', $profile->id))
            ->latest('paid_at')->paginate(20, ['*'], 'payments_page');
        $payouts = $profile->payouts()->latest()->paginate(20, ['*'], 'payouts_page');
        return response()->json([
            'total' => (float) Payment::where('status', 'paid')->whereHas('booking', fn ($query) => $query->where('provider_profile_id', $profile->id))->sum('amount'),
            'available' => $this->payouts->availableAmount($profile),
            'verification_status' => $profile->verification_status,
            'payouts' => $payouts->getCollection()->map(fn ($payout) => ['id' => $payout->id,
                'amount' => (float) $payout->amount, 'status' => $payout->status, 'currency' => $payout->currency,
                'created_at' => $payout->created_at?->toIso8601String(), 'processed_at' => $payout->processed_at?->toIso8601String()]),
            'payments' => $items->getCollection()->map(fn ($payment) => [
                'id' => $payment->id, 'amount' => (float) $payment->amount, 'paid_at' => $payment->paid_at?->toIso8601String(),
                'service' => $payment->booking?->serviceRequest?->category?->name ?? 'Service booking',
                'customer' => $payment->booking?->customer?->name ?? 'Customer', 'status' => $payment->status,
            ]),
            'payments_pagination' => ['current_page' => $items->currentPage(), 'last_page' => $items->lastPage(), 'total' => $items->total()],
            'payouts_pagination' => ['current_page' => $payouts->currentPage(), 'last_page' => $payouts->lastPage(), 'total' => $payouts->total()],
        ]);
    }

    public function requestProviderPayout(Request $request): JsonResponse
    {
        [, $profile] = $this->provider($request);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01', 'max:999999']]);
        $payout = $this->payouts->request($profile, $request->user(), (float) $data['amount']);
        return response()->json(['message' => 'Your payout request was sent for review.', 'payout' => ['id' => $payout->id,
            'amount' => (float) $payout->amount, 'status' => $payout->status]], 201);
    }

    public function conversations(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['customer', 'provider'], true), 403);
        $profileId = $user->providerProfile?->id;
        $requests = ServiceRequest::with(['provider.user', 'customer', 'category'])
            ->where(function ($query) use ($user, $profileId) {
                $query->where('customer_id', $user->id);
                if ($profileId) $query->orWhere('provider_profile_id', $profileId);
            })->whereHas('messages')->latest('updated_at')->paginate(30);

        return response()->json(['conversations' => $requests->getCollection()->map(function ($item) use ($user, $profileId) {
            $last = $item->messages()->latest('id')->first();
            $other = (int) $item->customer_id === (int) $user->id ? $item->provider?->user : $item->customer;
            return [
                'service_request_id' => $item->id, 'name' => $other?->name ?? 'LocalPro member',
                'service' => $item->category?->name ?? 'Service request', 'last_message' => $last?->body ?? '',
                'unread' => Message::where('service_request_id', $item->id)->where('recipient_id', $user->id)->whereNull('read_at')->count(),
            ];
        }), 'pagination' => ['current_page' => $requests->currentPage(), 'last_page' => $requests->lastPage(), 'total' => $requests->total()]]);
    }

    public function conversation(Request $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $user = $this->conversationParticipant($request->user(), $serviceRequest);
        $data = $request->validate(['before_id' => ['sometimes', 'integer', 'min:1']]);
        $query = Message::with('sender')->where('service_request_id', $serviceRequest->id);
        if (isset($data['before_id'])) $query->where('id', '<', (int) $data['before_id']);
        $messages = (clone $query)->latest('id')->limit(200)->get()->sortBy('id')->values();
        $hasMoreMessages = $messages->isNotEmpty() && (clone $query)->where('id', '<', $messages->first()->id)->exists();
        Message::whereIn('id', $messages->where('recipient_id', $user->id)->pluck('id'))->whereNull('read_at')->update(['read_at' => now()]);
        $other = (int) $serviceRequest->customer_id === (int) $user->id ? $serviceRequest->provider?->user : $serviceRequest->customer;
        return response()->json([
            'conversation' => ['service_request_id' => $serviceRequest->id, 'name' => $other?->name ?? 'LocalPro member', 'service' => $serviceRequest->category?->name ?? 'Service request'],
            'messages' => $messages->map(fn ($message) => ['id' => $message->id, 'sender_id' => $message->sender_id, 'sender_name' => $message->sender_id === $user->id ? 'You' : $message->sender?->name, 'body' => $message->body, 'created_at' => $message->created_at?->toIso8601String()]),
            'has_more_messages' => $hasMoreMessages,
        ]);
    }

    public function sendMessage(Request $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $user = $this->conversationParticipant($request->user(), $serviceRequest);
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:4000']]);
        $recipient = $serviceRequest->customer_id === $user->id ? $serviceRequest->provider?->user : $serviceRequest->customer;
        abort_unless($recipient, 404);
        $message = DB::transaction(function () use ($serviceRequest, $user, $recipient, $data) {
            $message = Message::create(['service_request_id' => $serviceRequest->id, 'sender_id' => $user->id, 'recipient_id' => $recipient->id, 'body' => $data['body']]);
            $this->notifications->send($recipient, 'New message from '.$user->name, 'You have a new message about service request #'.$serviceRequest->id.'.', ['in_app', 'push'], ['path' => '/messages/'.$serviceRequest->id, 'request_id' => $serviceRequest->id]);
            return $message;
        });
        try { event(new MessageSentEvent($message)); } catch (\Throwable $exception) { report($exception); }
        return response()->json(['message' => ['id' => $message->id, 'sender_id' => $user->id, 'sender_name' => 'You', 'body' => $message->body, 'created_at' => $message->created_at?->toIso8601String()]], 201);
    }

    private function approvedProviders()
    {
        return ProviderProfile::with(['user', 'services' => fn ($query) => $query->where('is_active', true)->with('category')])
            ->where('verification_status', 'approved')->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->orderByDesc('average_rating')->orderByDesc('review_count');
    }

    private function providerPayload(ProviderProfile $provider): array
    {
        return [
            'id' => $provider->id, 'name' => $provider->user?->name ?? 'LocalPro professional',
            'profession' => $provider->profession, 'city' => $provider->city, 'region' => $provider->region,
            'photo_url' => $provider->profile_photo_path && $provider->profile_photo_disk ? Storage::disk($provider->profile_photo_disk)->url($provider->profile_photo_path) : null,
            'rating' => (float) $provider->average_rating, 'review_count' => (int) $provider->review_count,
            'starting_price' => $provider->starting_price === null ? null : (float) $provider->starting_price,
            'accepting_requests' => (bool) $provider->accepting_requests, 'service_mode' => $provider->service_mode,
            'location_latitude' => $provider->location_latitude, 'location_longitude' => $provider->location_longitude,
            'services' => $provider->services->map(fn ($service) => $this->servicePayload($service)),
        ];
    }

    private function customerPayload(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
            'role' => $user->role, 'city' => $user->city, 'created_at' => $user->created_at?->toIso8601String()];
    }

    private function profilePayload(ProviderProfile $profile): array
    {
        return ['id' => $profile->id, 'name' => $profile->user?->name, 'profession' => $profile->profession,
            'email' => $profile->user?->email, 'phone' => $profile->user?->phone, 'city' => $profile->city, 'region' => $profile->region,
            'verification_status' => $profile->verification_status, 'bio' => $profile->bio, 'years_experience' => $profile->years_experience,
            'experience_summary' => $profile->experience_summary, 'service_area' => $profile->service_area,
            'location_address' => $profile->location_address, 'location_latitude' => $profile->location_latitude, 'location_longitude' => $profile->location_longitude, 'service_mode' => $profile->service_mode,
            'starting_price' => $profile->starting_price === null ? null : (float) $profile->starting_price,
            'photo_url' => $profile->profile_photo_path && $profile->profile_photo_disk ? Storage::disk($profile->profile_photo_disk)->url($profile->profile_photo_path) : null,
            'accepting_requests' => (bool) $profile->accepting_requests, 'availability' => $profile->availability,
            'rating' => (float) $profile->average_rating, 'review_count' => (int) $profile->review_count];
    }

    private function servicePayload(ProviderService $service): array
    {
        return ['id' => $service->id, 'title' => $service->title, 'description' => $service->description,
            'category_id' => $service->service_category_id, 'category' => $service->category?->name, 'price' => $service->price === null ? null : (float) $service->price,
            'pricing_type' => $service->pricing_type, 'is_active' => (bool) $service->is_active];
    }

    private function requestPayload(ServiceRequest $item): array
    {
        return ['id' => $item->id, 'description' => $item->description, 'city' => $item->city, 'address' => $item->address,
            'preferred_at' => $item->preferred_at?->toIso8601String(), 'status' => $item->status,
            'service' => $item->category?->name ?? $item->provider?->profession ?? 'Service request',
            'provider_id' => $item->provider_profile_id, 'provider_name' => $item->provider?->user?->name,
            'customer_name' => $item->customer?->name, 'booking_id' => $item->booking?->id,
            'quoted_price' => $item->booking?->quoted_price === null ? null : (float) $item->booking->quoted_price,
            'final_price' => $item->booking?->final_price === null ? null : (float) $item->booking->final_price,
            'scheduled_at' => $item->booking?->scheduled_at?->toIso8601String(), 'has_review' => (bool) $item->booking?->review,
            'has_paid' => (bool) $item->booking?->payments?->contains('status', 'paid'),
            'created_at' => $item->created_at?->toIso8601String()];
    }

    private function bookingPayload(Booking $booking): array
    {
        return ['id' => $booking->id, 'request_id' => $booking->service_request_id, 'service' => $booking->serviceRequest?->category?->name ?? $booking->provider?->profession ?? 'Service booking',
            'provider_name' => $booking->provider?->user?->name, 'status' => $booking->status,
            'scheduled_at' => $booking->scheduled_at?->toIso8601String(), 'recurrence_pattern' => $booking->recurrence_pattern, 'occurrence_count' => $booking->occurrence_count,
            'calendar_synced' => (bool) $booking->calendar_synced, 'quoted_price' => $booking->quoted_price === null ? null : (float) $booking->quoted_price,
            'final_price' => $booking->final_price === null ? null : (float) $booking->final_price];
    }

    private function requireRole(Request $request, string $role): User
    {
        abort_unless($request->user()?->is_active, 403);
        abort_unless($request->user()->role === $role, 403, 'This section is only available to '.$role.' accounts.');
        return $request->user();
    }

    private function provider(Request $request): array
    {
        $user = $this->requireRole($request, 'provider');
        $profile = $user->providerProfile;
        abort_unless($profile, 404, 'Provider profile was not found.');
        return [$user, $profile];
    }

    private function conversationParticipant(User $user, ServiceRequest $serviceRequest): User
    {
        $isCustomer = (int) $serviceRequest->customer_id === (int) $user->id;
        $isProvider = $user->providerProfile && (int) $serviceRequest->provider_profile_id === (int) $user->providerProfile->id;
        abort_unless($user->is_active && ($isCustomer || $isProvider), 404);
        return $user;
    }
}
