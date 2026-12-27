<?php

namespace App\Http\Requests\Chat;

use App\Models\Channel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $channel = $this->route('channel');

        if (! $channel instanceof Channel) {
            return false;
        }

        // A Channel the Member can't see is not found; one they can see but not post in is forbidden.
        Gate::authorize('view', $channel);

        return Gate::allows('post', $channel);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Channel $channel */
        $channel = $this->route('channel');

        return [
            'body' => ['required', 'string', 'max:4000'],
            // A Reply answers an earlier Message of the same Channel.
            'reply_to_id' => ['nullable', 'integer', Rule::exists('messages', 'id')->where('channel_id', $channel->id)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'body' => __('chat.message'),
            'reply_to_id' => __('chat.reply_to'),
        ];
    }
}
