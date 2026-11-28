<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ScoutDownloadRequest extends FormRequest
{
    /**
     * The Media Scout routes are admin-only; the route middleware already enforces that.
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
            'title' => 'required|string',
            'magnet_url' => 'required|string',
            'media_type' => 'required|in:movie,series',
        ];
    }
}
