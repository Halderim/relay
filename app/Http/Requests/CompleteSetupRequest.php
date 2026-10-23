<?php

namespace App\Http\Requests;

use App\Concerns\MemberValidationRules;
use App\Concerns\PasswordValidationRules;
use App\Settings\Setting;
use Illuminate\Foundation\Http\FormRequest;

class CompleteSetupRequest extends FormRequest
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
            Setting::InstanceName->value => Setting::InstanceName->rules(),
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
            'instance_name' => __('setup.instance_name'),
            'email' => __('setup.email'),
            'username' => __('members.username'),
            'display_name' => __('members.display_name'),
            'password' => __('setup.password'),
        ];
    }

    /**
     * @return array{instance_name: string, email: string, username: string, display_name: string, password: string}
     */
    public function setupInput(): array
    {
        /** @var array{instance_name: string, email: string, username: string, display_name: string, password: string} */
        return $this->safe()->only(['instance_name', 'email', 'username', 'display_name', 'password']);
    }
}
