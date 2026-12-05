<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Subtitle;
use App\Services\ParentalControlService;
use App\Services\Streaming\WatchTimeLimitService;
use App\Support\StreamAccessToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates stateless stream / instant-search requests from the stream access cookie and
 * enforces the profile's parental controls on the requested movie, episode or subtitle.
 */
class AuthorizeStreamAccess
{
    public function __construct(
        private ParentalControlService $parentalControl,
        private WatchTimeLimitService $watchTimeLimit,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookie(StreamAccessToken::COOKIE);
        $user = StreamAccessToken::resolve(is_string($token) ? $token : null);

        abort_unless($user !== null, 401, 'Sign in to stream media.');

        Auth::setUser($user);

        foreach (['mediaItem', 'episode', 'subtitle'] as $parameter) {
            $model = $request->route($parameter);

            if (($model instanceof MediaItem || $model instanceof Episode || $model instanceof Subtitle)
                && ! $this->parentalControl->canAccess($user, $model)) {
                abort(403, 'This title is not available for this profile.');
            }
        }

        $isVideo = $request->route('mediaItem') instanceof MediaItem || $request->route('episode') instanceof Episode;
        if ($isVideo && $this->watchTimeLimit->hasReachedLimit($user)) {
            abort(403, 'Today\'s watch time is used up for this profile.');
        }

        return $next($request);
    }
}
