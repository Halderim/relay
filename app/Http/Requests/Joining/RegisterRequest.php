<?php

namespace App\Http\Requests\Joining;

use App\Concerns\MemberValidationRules;
use App\Concerns\PasswordValidationRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The account data of someone joining, through an Invite or a Join Request.
 */
class RegisterRequest extends FormRequest
{
    use MemberValidationRules, PasswordValidationRules;

    protected function prepareForValidation(): void
    {
        $this->lowercaseUsername($this);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'email' => __('access.email'),
            'username' => __('members.username'),
            'display_name' => __('members.display_name'),
            'password' => __('setup.password'),
        ];
    }

    /**
     * @return array{email: string, username: string, display_name: string, password: string}
     */
    public function account(): array
    {
        /** @var array{email: string, username: string, display_name: string, password: string} */
        return $this->safe()->only(['email', 'username', 'display_name', 'password']);
    }
}
