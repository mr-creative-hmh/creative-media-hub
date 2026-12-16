<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ShiftSubtitleTimingRequest extends FormRequest
{
    /**
     * Access is enforced by the route middleware.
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
            'subtitle_id' => $this->route('subtitle') ? 'nullable|exists:subtitles,id' : 'required|exists:subtitles,id',
            'offset_seconds' => 'required|numeric|between:-3600,3600',
        ];
    }
}
