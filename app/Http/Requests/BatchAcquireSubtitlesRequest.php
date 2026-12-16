<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class BatchAcquireSubtitlesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mode' => 'required|string|in:download,translate,auto',
            'target_lang' => 'nullable|string|min:2|max:12',
            'series_id' => 'nullable|integer|exists:series,id',
            'season_number' => 'nullable|integer|min:0',
            'items' => 'nullable|array|min:1|max:500',
            'items.*.type' => 'required_with:items|string|in:movie,episode',
            'items.*.id' => 'required_with:items|integer|min:1',
        ];
    }
}
