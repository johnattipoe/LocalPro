<?php

namespace App\Http\Middleware\EnsurePhoneVerified;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePhoneVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->phone_verification_required && ! $user->phone_verified) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Verify your phone number to continue.',
                    'phone_verification_required' => true,
                ], 403);
            }

            return redirect()->route('phone.verify');
        }

        return $next($request);
    }
}
