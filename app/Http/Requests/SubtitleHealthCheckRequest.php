<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SubtitleHealthCheckRequest extends FormRequest
{
    /**
     * The subtitle diagnostics routes are admin-only; the route middleware already enforces that.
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
            'dry_run' => 'nullable|boolean',
            'delete_invalid' => 'nullable|boolean',
            'auto_rename' => 'nullable|boolean',
            'deduplicate' => 'nullable|boolean',
            'prune_orphans' => 'nullable|boolean',
            'repair_embedded' => 'nullable|boolean',
            'target_path' => 'nullable|string',
        ];
    }
}
