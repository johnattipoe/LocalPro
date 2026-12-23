<?php

namespace App\Providers\AppServiceProvider;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use App\Models\Notification;
use App\Mail\SendlibertyTransport;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use App\Models\ServiceCategory;
use App\Services\PlatformSettings\PlatformSettings;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Mail::extend('sendliberty', function () {
            return new SendlibertyTransport(
                (string) env('SL_API_KEY', ''),
                env('SL_FROM'),
            );
        });

        ResetPassword::createUrlUsing(function ($notifiable, string $token) {
            return url(route('home', [
                'reset_token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]));
        });

        ResetPassword::toMailUsing(function ($notifiable, string $token) {
            $resetUrl = url(route('home', [
                'reset_token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]));

            return (new MailMessage)
                ->subject('Reset your LocalPro password')
                ->greeting('Reset your password')
                ->line('We received a request to reset the password for your LocalPro account.')
                ->action('Reset Password', $resetUrl)
                ->line('Or copy and open this link: '.$resetUrl)
                ->line('This link expires in 60 minutes.')
                ->line('If you did not request a password reset, no action is required.');
        });

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        $this->loadMigrationsFrom(File::directories(database_path('migrations')));

        View::composer('layouts.admin.admin', function ($view) {
            $data = $view->getData();
            if (array_key_exists('adminPendingCount', $data)
                && array_key_exists('adminOpenTicketsCount', $data)
                && array_key_exists('adminUnreadCount', $data)) {
                return;
            }

            $userId = auth()->id();
            $counts = DB::selectOne(
                "SELECT
                    (SELECT COUNT(*) FROM provider_profiles WHERE verification_status = 'pending') AS pending_count,
                    (SELECT COUNT(*) FROM support_tickets WHERE status IN ('open', 'in_progress')) AS open_tickets_count,
                    (SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL) AS unread_count",
                [$userId ?? 0]
            );

            $view->with([
                'adminPendingCount' => (int) ($counts->pending_count ?? 0),
                'adminOpenTicketsCount' => (int) ($counts->open_tickets_count ?? 0),
                'adminUnreadCount' => (int) ($counts->unread_count ?? 0),
            ]);
        });

        View::composer('components.auth-modals.auth-modals', function ($view) {
            $view->with(
                'authServiceCategories',
                ServiceCategory::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
            );
        });

        View::composer([
            'auth.register.register',
            'components.auth-modals.auth-modals',
            'pages.home.home',
            'services.index.index',
            'providers.index.index',
            'providers.index.map',
            'customer.requests.create',
            'customer.profile.edit',
            'customer.dashboard',
            'admin.profile.edit',
            'provider.profile.edit',
        ], function ($view) {
            $settings = app(PlatformSettings::class);
            $view->with([
                'supportedCities' => $settings->cities(),
                'registrationOpen' => (bool) $settings->get('registration_open'),
                'supportEmail' => $settings->get('support_email'),
                'supportPhone' => $settings->get('support_phone'),
                'serviceRegion' => $settings->get('service_region'),
            ]);
        });

        View::composer(['components.footer.footer', 'pages.contact.contact'], function ($view) {
            $settings = app(PlatformSettings::class);
            $view->with([
                'supportedCities' => $settings->cities(),
                'registrationOpen' => (bool) $settings->get('registration_open'),
                'supportEmail' => $settings->get('support_email'),
                'supportPhone' => $settings->get('support_phone'),
                'serviceRegion' => $settings->get('service_region'),
            ]);
        });
    }
}
