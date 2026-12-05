<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Support\SearchText;
use Illuminate\Database\Eloquent\Builder;

/**
 * Keeps a normalised `search_text` column (title, original and Arabic title) for forgiving search.
 */
trait HasSearchText
{
    protected static function bootHasSearchText(): void
    {
        static::saving(function (self $model): void {
            $columns = ['title', 'original_title', 'title_ar'];
            if ($model->exists && ! $model->isDirty($columns)) {
                return;
            }

            // A model loaded with only some columns (select([...])) still gets a full index.
            $values = $model->getAttributes();
            $missing = array_values(array_diff($columns, array_keys($values)));
            if ($missing !== [] && $model->exists) {
                $values += (array) static::query()->withoutGlobalScopes()->whereKey($model->getKey())->toBase()->first($missing);
            }

            $model->setAttribute('search_text', SearchText::forIndex(
                $values['title'] ?? null,
                $values['original_title'] ?? null,
                $values['title_ar'] ?? null,
            ));
        });
    }

    /** Internal column: never sent to pages or JSON. */
    protected function initializeHasSearchText(): void
    {
        $this->mergeHidden(['search_text']);
    }

    /**
     * Titles containing the query once both are normalised (spaces optional).
     *
     * @param  Builder<static>  $query
     */
    public function scopeMatchingSearch(Builder $query, string $term): void
    {
        $normalized = SearchText::normalize($term);
        if ($normalized === '') {
            return;
        }

        $query->where(function (Builder $q) use ($normalized): void {
            $q->where('search_text', 'like', '%'.$normalized.'%')
                ->orWhere('search_text', 'like', '%'.str_replace(' ', '', $normalized).'%');
        });
    }
}
