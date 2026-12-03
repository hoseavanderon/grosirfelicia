<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RememberLogin
{
    /**
     * Keep every successful login in a persistent cookie until logout or the
     * browser data is cleared. Browsers cap a cookie at about 400 days, so
     * each visit renews that window.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && $request->is('login', 'admin/login', 'two-factor-challenge')) {
            $request->merge(['remember' => true]);
        }

        $response = $next($request);

        if ($request->is('logout', '*/logout')) {
            return $response;
        }

        $this->refreshRememberCookie();

        return $response;
    }

    protected function refreshRememberCookie(): void
    {
        $guard = Auth::guard('web');

        if (! $guard->check() || ! method_exists($guard, 'getRecallerName')) {
            return;
        }

        $user = $guard->user();

        if ($user === null || ! method_exists($user, 'getRememberToken')) {
            return;
        }

        if ($user->getRememberToken() === null || $user->getRememberToken() === '') {
            $user->setRememberToken(Str::random(60));
            $timestamps = $user->timestamps;
            $user->timestamps = false;
            $user->save();
            $user->timestamps = $timestamps;
        }

        Cookie::queue(Cookie::forever(
            $guard->getRecallerName(),
            $user->getAuthIdentifier().'|'.$user->getRememberToken().'|'.$user->getAuthPassword(),
        ));
    }
}
