<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DownloadSubtitleRequest extends FormRequest
{
    /**
     * Any signed-in profile may attach subtitles from the player; the route middleware enforces sign-in.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accept the alias keys the different subtitle modals send (id/type/release_name/file_name).
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'media_id' => $this->input('media_id', $this->input('id')),
            'media_type' => $this->input('media_type', $this->input('type')),
            'release' => $this->input('release', $this->input('release_name', $this->input('file_name'))),
        ]);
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
            'language' => ['required', 'string', 'regex:/^[a-zA-Z]{2,3}(-[a-zA-Z0-9]{2,4})?$/'],
            'download_url' => 'nullable|string',
            'release' => 'nullable|string',
            'file_name' => 'nullable|string',
            'source' => 'nullable|string',
            'file_id' => 'nullable',
        ];
    }
}
