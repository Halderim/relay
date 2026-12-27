<?php

namespace App\Http\Requests\Chat;

use App\Models\Channel;
use App\Settings\Setting;
use App\Settings\Settings;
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

        return Gate::allows('post', $channel)
            && (! $this->hasFile('files') || Gate::allows('attach', $channel));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Channel $channel */
        $channel = $this->route('channel');

        $settings = app(Settings::class);

        return [
            // A Message may be only Attachments.
            'body' => ['required_without:files', 'nullable', 'string', 'max:4000'],
            // nginx and PHP cap the whole request at 256 MB (docker/php.ini).
            'files' => ['array', 'max:'.$settings->int(Setting::AttachmentMaxFiles)],
            'files.*' => [
                'file',
                'max:'.($settings->int(Setting::AttachmentMaxSize) * 1024),
                'extensions:'.implode(',', $settings->attachmentTypes()),
            ],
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
            'files' => __('chat.attachments'),
            'files.*' => __('chat.attachment'),
        ];
    }
}
