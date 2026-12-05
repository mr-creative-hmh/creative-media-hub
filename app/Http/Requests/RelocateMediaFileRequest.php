<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RelocateMediaFileRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'new_path' => ['required', 'string', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'new_path.required' => 'New path is required.',
        ];
    }

    /**
     * The target path, trimmed and forward-slashed.
     */
    public function newPath(): string
    {
        return str_replace('\\', '/', trim((string) $this->validated('new_path')));
    }
}
