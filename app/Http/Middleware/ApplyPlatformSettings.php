<?php

namespace App\Http\Middleware;

use App\Services\PlatformSettings\PlatformSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplyPlatformSettings
{
    public function handle(Request $request, Closure $next): Response
    {
        $settings = app(PlatformSettings::class);
        config([
            'app.name' => $settings->get('app_name'),
            'platform.service_region' => $settings->get('service_region'),
            'platform.registration_open' => (bool) $settings->get('registration_open'),
        ]);

        return $next($request);
    }
}
