<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class GenerateArabicSubtitleRequest extends FormRequest
{
    /**
     * Any signed-in profile may translate subtitles from the player; the route middleware enforces sign-in.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'media_id' => 'required|integer',
            'media_type' => 'required|in:movie,episode',
            'subtitle_id' => 'nullable|integer',
        ];
    }
}
