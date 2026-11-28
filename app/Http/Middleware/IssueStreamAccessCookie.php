<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\StreamAccessToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the stream access cookie in sync with the signed-in profile (issued on login, cleared on logout).
 */
class IssueStreamAccessCookie
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();
        $current = $request->cookie(StreamAccessToken::COOKIE);

        if ($user) {
            $expected = StreamAccessToken::for($user);
            if ($current !== $expected) {
                $response->headers->setCookie(Cookie::make(StreamAccessToken::COOKIE, $expected, 60 * 24 * 365 * 5, httpOnly: true, sameSite: 'lax'));
            }
        } elseif ($current !== null) {
            $response->headers->setCookie(Cookie::forget(StreamAccessToken::COOKIE));
        }

        return $response;
    }
}
