<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UploadSubtitleRequest extends FormRequest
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
            'type' => 'required|string|in:movie,episode',
            'id' => 'required|integer|min:1',
            'language' => 'nullable|string|min:2|max:16',
            'is_default' => 'nullable|boolean',
            'file' => 'required|file|max:10240',
        ];
    }
}
