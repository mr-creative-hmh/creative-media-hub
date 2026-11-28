<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LookupMetadataIdRequest extends FormRequest
{
    /**
     * The metadata studio routes are admin-only; the route middleware already enforces that.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The external ID may arrive as a number (27205) or a string (tt1375666 / a TMDb or IMDb URL),
     * so the ID fields are intentionally not type-restricted.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['nullable', 'string', 'max:20'],
            'id' => ['nullable'],
            'media_id' => ['nullable'],
            'external_id' => ['nullable'],
            'direct_id' => ['nullable'],
            'query' => ['nullable'],
        ];
    }

    /**
     * Normalized media type: 'series' for series/tv, otherwise 'movie'.
     */
    public function mediaType(): string
    {
        $type = strtolower((string) $this->input('type', 'movie'));

        return in_array($type, ['series', 'tv'], true) ? 'series' : 'movie';
    }

    /**
     * The TMDb / IMDb ID or URL to look up. Falls back to a non-numeric `id` value.
     */
    public function externalId(): string
    {
        $externalId = trim((string) ($this->input('external_id') ?: $this->input('direct_id') ?: $this->input('query')));

        if ($externalId === '' && $this->usesIdAsExternalId()) {
            return trim((string) $this->input('id'));
        }

        return $externalId;
    }

    /**
     * The library record to apply the metadata to, or null for a preview-only lookup.
     */
    public function databaseId(): mixed
    {
        $externalId = trim((string) ($this->input('external_id') ?: $this->input('direct_id') ?: $this->input('query')));

        if ($externalId === '' && $this->usesIdAsExternalId()) {
            return null;
        }

        return $this->input('id') ?: $this->input('media_id');
    }

    private function usesIdAsExternalId(): bool
    {
        return ! empty($this->input('id')) && ! is_numeric($this->input('id'));
    }
}
