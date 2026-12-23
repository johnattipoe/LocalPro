<?php

use Illuminate\Http\Request;
use App\Http\Controllers\PaymentController\PaymentController;
use App\Http\Controllers\Api\MobileAuthController\MobileAuthController;
use App\Http\Controllers\Api\MobileDataController\MobileDataController;
use App\Http\Controllers\PhoneVerificationController\PhoneVerificationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('mobile/auth')->group(function () {
    Route::get('/config', [MobileAuthController::class, 'publicConfig']);
    Route::post('/register', [MobileAuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/login', [MobileAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/verify-phone', [PhoneVerificationController::class, 'mobileVerify'])->middleware('throttle:10,1');
    Route::post('/resend-phone', [PhoneVerificationController::class, 'mobileResend'])->middleware('throttle:5,1');
    Route::post('/change-phone', [PhoneVerificationController::class, 'mobileChangePhone'])->middleware('throttle:5,1');
    Route::post('/forgot-password', [MobileAuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/reset-password', [MobileAuthController::class, 'resetPassword'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [MobileAuthController::class, 'logout']);
        Route::middleware('phone.verified')->group(function () {
            Route::get('/user', [MobileAuthController::class, 'user']);
            Route::patch('/password', [MobileDataController::class, 'changeMobilePassword'])->middleware('throttle:5,1');
        });
    });
});

Route::prefix('mobile')->middleware(['auth:sanctum', 'phone.verified'])->group(function () {
    Route::get('/customer/home', [MobileDataController::class, 'customerHome']);
    Route::get('/customer/services', [MobileDataController::class, 'services']);
    Route::get('/customer/professionals/{providerProfile}', [MobileDataController::class, 'customerProfessional']);
    Route::get('/customer/requests', [MobileDataController::class, 'customerRequests']);
    Route::post('/customer/requests', [MobileDataController::class, 'createRequest'])->middleware('throttle:20,1');
    Route::patch('/customer/requests/{serviceRequest}/cancel', [MobileDataController::class, 'cancelCustomerRequest']);
    Route::get('/customer/bookings', [MobileDataController::class, 'customerBookings']);
    Route::get('/customer/payments', [MobileDataController::class, 'customerPayments']);
    Route::post('/customer/requests/{serviceRequest}/pay', [MobileDataController::class, 'initializeCustomerPayment'])->middleware('throttle:10,1');
    Route::post('/customer/payments/verify', [MobileDataController::class, 'verifyCustomerPayment'])->middleware('throttle:20,1');
    Route::get('/customer/profile', [MobileDataController::class, 'customerProfile']);
    Route::patch('/customer/profile', [MobileDataController::class, 'updateCustomerProfile']);
    Route::get('/customer/favorites', [MobileDataController::class, 'customerFavorites']);
    Route::put('/customer/favorites/{providerProfile}', [MobileDataController::class, 'saveCustomerFavorite']);
    Route::delete('/customer/favorites/{providerProfile}', [MobileDataController::class, 'removeCustomerFavorite']);
    Route::get('/customer/reviews', [MobileDataController::class, 'customerReviews']);
    Route::post('/customer/requests/{serviceRequest}/review', [MobileDataController::class, 'storeCustomerReview'])->middleware('throttle:10,1');

    Route::get('/provider/dashboard', [MobileDataController::class, 'providerDashboard']);
    Route::get('/provider/profile', [MobileDataController::class, 'providerAccount']);
    Route::patch('/provider/profile', [MobileDataController::class, 'updateProviderAccount']);
    Route::patch('/provider/availability', [MobileDataController::class, 'updateProviderAvailability']);
    Route::get('/provider/verifications', [MobileDataController::class, 'providerVerifications']);
    Route::post('/provider/verifications', [MobileDataController::class, 'uploadProviderVerification'])->middleware('throttle:10,1');
    Route::post('/provider/profile/photo', [MobileDataController::class, 'uploadProviderPhoto'])->middleware('throttle:10,1');
    Route::get('/provider/reviews', [MobileDataController::class, 'providerReviews']);
    Route::get('/provider/requests', [MobileDataController::class, 'providerRequests']);
    Route::patch('/provider/requests/{serviceRequest}', [MobileDataController::class, 'updateProviderRequest'])->middleware('throttle:30,1');
    Route::get('/provider/services', [MobileDataController::class, 'providerServices']);
    Route::post('/provider/services', [MobileDataController::class, 'createProviderService'])->middleware('throttle:20,1');
    Route::put('/provider/services/{service}', [MobileDataController::class, 'updateProviderService']);
    Route::patch('/provider/services/{service}', [MobileDataController::class, 'toggleProviderService']);
    Route::get('/provider/earnings', [MobileDataController::class, 'providerEarnings']);
    Route::post('/provider/payouts', [MobileDataController::class, 'requestProviderPayout'])->middleware('throttle:5,1');

    Route::get('/messages', [MobileDataController::class, 'conversations']);
    Route::get('/messages/{serviceRequest}', [MobileDataController::class, 'conversation']);
    Route::post('/messages/{serviceRequest}', [MobileDataController::class, 'sendMessage'])->middleware('throttle:60,1');

    Route::get('/notifications', [MobileDataController::class, 'mobileNotifications']);
    Route::patch('/notifications/{notification}/read', [MobileDataController::class, 'markMobileNotificationRead']);
    Route::post('/notifications/read-all', [MobileDataController::class, 'markAllMobileNotificationsRead']);
    Route::post('/notifications/push-token', [MobileDataController::class, 'registerMobilePushToken'])->middleware('throttle:10,1');
    Route::delete('/notifications/push-token', [MobileDataController::class, 'removeMobilePushToken'])->middleware('throttle:10,1');
});

Route::post('/paystack/webhook', [PaymentController::class,'webhook'])->name('paystack.webhook');
