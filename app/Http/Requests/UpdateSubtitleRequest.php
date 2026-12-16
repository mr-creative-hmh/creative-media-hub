<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSubtitleRequest extends FormRequest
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
            'language' => 'sometimes|string|min:2|max:16',
            'language_name' => 'sometimes|nullable|string|max:64',
            'is_default' => 'sometimes|boolean',
        ];
    }
}
