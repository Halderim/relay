<?php

namespace App\Http\Controllers\Chat;

use App\Attachments\Attachments;
use App\Chat\Conversation;
use App\Chat\Mentions;
use App\Chat\Unread;
use App\Events\ConversationActivity;
use App\Events\MemberMentioned;
use App\Events\MessageDeleted;
use App\Events\MessageEdited;
use App\Events\MessagePosted;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\StoreMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\Channel;
use App\Models\DirectConversation;
use App\Models\Member;
use App\Models\Message;
use App\Moderation\Moderation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;

class MessageController extends Controller
{
    public function __construct(
        private readonly Mentions $mentions,
        private readonly Unread $unread,
        private readonly Attachments $attachments,
    ) {}

    public function store(StoreMessageRequest $request, Conversation $conversation): RedirectResponse
    {
        /** @var Member $author */
        $author = $request->user();

        $message = $conversation->messages()->make(['body' => $request->string('body')->toString()]);
        $message->author()->associate($author);

        if ($request->filled('reply_to_id')) {
            $message->replyingTo($conversation->messages()->findOrFail($request->integer('reply_to_id')));
        }

        /** @var array<int, UploadedFile> $files */
        $files = $request->file('files', []);

        try {
            DB::transaction(function () use ($message, $files): void {
                $message->save();
                $this->attachments->attach($message, $files);
            });
        } catch (FilesystemException $exception) {
            // The storage Settings point at storage that doesn't work right now.
            report($exception);

            throw ValidationException::withMessages(['files' => __('chat.attachment_storage_failed')]);
        }

        $mentioned = $this->mentions->sync($message, $author);
        // Writing in a Channel means having read it.
        $this->unread->markRead($author, $conversation, $message->id);

        self::broadcast(new MessagePosted($message));
        $this->tellViewers($message, $author, $mentioned);

        return redirect()->to(self::showUrl($conversation));
    }

    /**
     * Overwrite the body of one's own Message. Answers with the updated Message,
     * which the client puts in place of the old one.
     */
    public function update(Request $request, Conversation $conversation, Message $message): JsonResponse
    {
        Gate::authorize('view', $conversation);
        Gate::authorize('update', $message);

        // A Message of only Attachments may stay without text.
        $request->validate(
            ['body' => [$message->attachments()->exists() ? 'nullable' : 'required', 'string', 'max:4000']],
            attributes: ['body' => __('chat.message')],
        );

        /** @var Member $author */
        $author = $request->user();

        $message->edit((string) $request->input('body', ''));
        // Only Members the edit newly Mentions are notified.
        $mentioned = $this->mentions->sync($message, $author);
        $message->load(Message::displayRelations());

        self::broadcast(new MessageEdited($message));

        if ($mentioned->isNotEmpty()) {
            self::broadcast(new MemberMentioned($mentioned->pluck('id')->map(fn ($id): int => (int) $id)->all(), $message));
        }

        return response()->json(['message' => (new MessageResource($message))->resolve()]);
    }

    /**
     * Erase one's own Message for good (ADR 0004).
     */
    public function destroy(Request $request, Conversation $conversation, Message $message, Moderation $moderation): JsonResponse
    {
        Gate::authorize('view', $conversation);
        Gate::authorize('delete', $message);

        /** @var Member $member */
        $member = $request->user();

        if ($message->member_id === $member->id) {
            $message->delete();
        } else {
            // Someone else's: a moderation action, with an optional reason for the Log.
            $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
            $moderation->deleteMessage($member, $message, $request->input('reason'));
        }

        self::broadcast(new MessageDeleted($conversation, $message->id));

        return response()->json(['id' => $message->id]);
    }

    /**
     * Mark the Channel unread for everyone else who may see it, and notify the Mentioned.
     *
     * @param  Collection<int, Member>  $mentioned
     */
    private function tellViewers(Message $message, Member $author, Collection $mentioned): void
    {
        $conversation = $message->conversation();
        $viewers = $this->unread->viewers($conversation, $author)->pluck('id')->map(fn ($id): int => (int) $id)->all();

        if ($viewers !== []) {
            self::broadcast(new ConversationActivity($viewers, $message));
        }

        // Sidebar order of Direct Conversations.
        if ($conversation instanceof DirectConversation) {
            $conversation->forceFill(['last_message_at' => $message->created_at])->save();
        }

        if ($mentioned->isNotEmpty()) {
            self::broadcast(new MemberMentioned($mentioned->pluck('id')->map(fn ($id): int => (int) $id)->all(), $message));
        }
    }

    /**
     * The page of a Channel or Direct Conversation.
     */
    public static function showUrl(Conversation $conversation): string
    {
        return $conversation instanceof Channel
            ? route('channels.show', $conversation)
            : route('direct.show', $conversation);
    }

    /**
     * The change is stored either way; a Reverb outage only costs live delivery,
     * and the acting Member's own view is updated from the response. The pending
     * broadcast is sent when it is destructed, so it must not outlive the closure.
     */
    public static function broadcast(object $event): void
    {
        rescue(function () use ($event): void {
            broadcast($event);
        });
    }
}
