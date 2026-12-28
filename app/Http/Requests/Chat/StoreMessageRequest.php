<?php

namespace App\Http\Requests\Chat;

use App\Attachments\UploadLimits;
use App\Chat\Conversation;
use App\Settings\Setting;
use App\Settings\Settings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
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
            // All files together stay within what the server accepts in one
            // request (UploadLimits); the Admin Panel keeps the Settings below it.
            'files' => ['array', 'max:'.$settings->int(Setting::AttachmentMaxFiles), $this->withinRequestLimit(...)],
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
     * @param  Closure(string): mixed  $fail
     */
    private function withinRequestLimit(string $attribute, mixed $files, Closure $fail): void
    {
        $limit = app(UploadLimits::class)->filesBytes();
        $total = collect(is_array($files) ? $files : [])
            ->sum(fn (mixed $file): int => $file instanceof UploadedFile ? (int) $file->getSize() : 0);

        if ($total > $limit) {
            $fail(__('chat.attachments_too_large_total', ['size' => UploadLimits::megabytes($limit).' MB']));
        }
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
