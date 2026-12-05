<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Models\User;
use App\Services\ParentalControlService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Hides titles above the signed-in profile's rating cap or in its blocked genres from every query
 * (listings, search, collections, route model binding). Admins, guests and console runs are unaffected.
 *
 * @template TModel of Model
 *
 * @implements Scope<TModel>
 */
class ParentalControlScope implements Scope
{
    /**
     * @param  Builder<covariant TModel>  $builder
     * @param  TModel  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        $user = Auth::user();

        if ($user instanceof User) {
            app(ParentalControlService::class)->applyScope($builder, $user);
        }
    }
}
