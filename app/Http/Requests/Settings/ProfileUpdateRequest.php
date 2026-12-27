<?php

namespace App\Http\Requests\Settings;

use App\Concerns\MemberValidationRules;
use App\Settings\Branding;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    use MemberValidationRules;

    protected function prepareForValidation(): void
    {
        $this->lowercaseUsername($this);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->profileRules($this->user()->id),
            // Empty follows the Instance's default language.
            'locale' => ['sometimes', 'nullable', 'string', Rule::in(Branding::LOCALES)],
        ];
    }
}
