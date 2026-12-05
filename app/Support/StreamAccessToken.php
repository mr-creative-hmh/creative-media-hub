<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

/**
 * Signed cookie that identifies the profile on stateless stream requests.
 *
 * Stream routes skip the session (so parallel byte-range requests never wait on session locks), which
 * means they cannot see the logged-in user. This HMAC-signed `{id}.{signature}` cookie restores that
 * identity cheaply. The signature covers the profile's PIN and password hashes, so changing either one
 * invalidates every device's stream access for that profile.
 */
final class StreamAccessToken
{
    public const COOKIE = 'stream_access';

    public static function for(User $user): string
    {
        return $user->getKey().'.'.self::signature($user);
    }

    public static function resolve(?string $token): ?User
    {
        if (! is_string($token) || ! preg_match('/^(\d+)\.([a-f0-9]{64})$/', $token, $matches)) {
            return null;
        }

        $user = User::find((int) $matches[1]);

        if (! $user || ! $user->is_active || ! hash_equals(self::signature($user), $matches[2])) {
            return null;
        }

        return $user;
    }

    private static function signature(User $user): string
    {
        $material = $user->getKey().'|'.$user->getRawOriginal('pin').'|'.$user->getRawOriginal('password');

        return hash_hmac('sha256', $material, (string) config('app.key'));
    }
}
