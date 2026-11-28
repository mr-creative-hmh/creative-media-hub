<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ScoutTorrentSearchRequest extends FormRequest
{
    /**
     * The Media Scout routes are admin-only; the route middleware already enforces that.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Gaps, discover results and upgrade rows name the title differently; resolve one `title`.
     */
    protected function prepareForValidation(): void
    {
        $title = $this->input('title')
            ?: $this->input('name')
            ?: $this->input('series_title')
            ?: $this->input('movie_title')
            ?: $this->input('original_title')
            ?: $this->input('original_name');

        if (! empty($title)) {
            $this->merge(['title' => $title]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => 'required',
            'type' => 'required|in:movie,collection_movie,episode,season,series,season_pack,tv',
        ];
    }

    /**
     * The search type, with TMDb's 'tv' mapped to 'series'.
     */
    public function searchType(): string
    {
        $type = (string) $this->input('type');

        return $type === 'tv' ? 'series' : $type;
    }

    public function originalTitle(): ?string
    {
        return $this->input('original_title') ?: $this->input('original_name');
    }

    public function year(): ?int
    {
        if ($this->filled('year')) {
            return (int) $this->input('year');
        }

        return $this->filled('release_year') ? (int) $this->input('release_year') : null;
    }
}
