<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMovieCollectionRequest extends FormRequest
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
            'collection_name' => 'nullable|string|max:255',
            'collection_id' => 'nullable|string|max:100',
            'collection_id_source' => 'nullable|string|in:tmdb,imdb,anilist,tvdb,custom',
            'reorganize_folder' => 'nullable|boolean',
        ];
    }
}
