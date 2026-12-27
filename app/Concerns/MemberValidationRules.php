<?php

namespace App\Concerns;

use App\Joining\JoinRequestStatus;
use App\Models\JoinRequest;
use App\Models\Member;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

trait MemberValidationRules
{
    /**
     * Lowercase the submitted Username so uniqueness is checked on the stored form.
     * Call from a form request's prepareForValidation().
     */
    protected function lowercaseUsername(FormRequest $request): void
    {
        if (is_string($request->input('username'))) {
            $request->merge(['username' => Str::lower(trim($request->input('username')))]);
        }
    }

    /**
     * Get the validation rules used to validate a Member's profile.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function profileRules(?int $memberId = null): array
    {
        return [
            'username' => $this->usernameRules($memberId),
            'display_name' => $this->displayNameRules(),
            'email' => $this->emailRules($memberId),
        ];
    }

    /**
     * Usernames are unique and lowercase, so they can be Mentioned with `@username`.
     * A Join Request reserves its Username and email until it is decided or deleted.
     * Input is lowercased before validation (see lowercaseUsername()).
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function usernameRules(?int $memberId = null): array
    {
        return [
            'required',
            'string',
            'min:2',
            'max:32',
            'regex:/^[a-z0-9_]+$/',
            // @everyone Mentions the Everyone Role.
            'not_in:everyone',
            $memberId === null
                ? Rule::unique(Member::class)
                : Rule::unique(Member::class)->ignore($memberId),
            // A rejected request doesn't hold the name or address back.
            Rule::unique(JoinRequest::class)->where('status', JoinRequestStatus::Pending->value),
        ];
    }

    /**
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function displayNameRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function emailRules(?int $memberId = null): array
    {
        return [
            'required',
            'string',
            'email',
            'max:255',
            $memberId === null
                ? Rule::unique(Member::class)
                : Rule::unique(Member::class)->ignore($memberId),
            // A rejected request doesn't hold the name or address back.
            Rule::unique(JoinRequest::class)->where('status', JoinRequestStatus::Pending->value),
        ];
    }
}
