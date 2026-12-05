<?php

namespace App\Http\Requests;

use App\Services\Metadata\EpisodeTitleLanguageService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEpisodeTitleLanguageRequest extends FormRequest
{
    /**
     * The metadata studio routes are admin-only; the route middleware already enforces that.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A season may send null to follow its series again.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'language' => ['nullable', 'string', Rule::in(EpisodeTitleLanguageService::Languages)],
        ];
    }
}
