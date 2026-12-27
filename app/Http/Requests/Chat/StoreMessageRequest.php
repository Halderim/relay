<?php

namespace App\Http\Requests\Chat;

use App\Chat\Conversation;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class StoreMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $conversation = $this->conversation();

        // A Conversation the Member can't see is not found; one they can see but not post in is forbidden.
        Gate::authorize('view', $conversation);

        return Gate::allows('post', $conversation)
            && (! $this->hasFile('files') || Gate::allows('attach', $conversation));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $conversation = $this->conversation();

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
            // A Reply answers an earlier Message of the same Conversation.
            'reply_to_id' => ['nullable', 'integer', Rule::exists('messages', 'id')->where($conversation->foreignKeyColumn(), $conversation->reference()['id'])],
        ];
    }

    /**
     * The Channel or Direct Conversation posted in.
     */
    public function conversation(): Conversation
    {
        $conversation = $this->route('channel') ?? $this->route('conversation');

        if (! $conversation instanceof Conversation) {
            throw new NotFoundHttpException;
        }

        return $conversation;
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
