<?php

namespace App\Http\Controllers\Chat;

use App\Attachments\Attachments;
use App\Chat\Conversation;
use App\Chat\LiveUpdates;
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

        LiveUpdates::send(new MessagePosted($message));
        $this->tellViewers($message, $author, $mentioned);

        return redirect()->to($conversation->url());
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

        LiveUpdates::send(new MessageEdited($message));

        $this->tellMentioned($message, $mentioned);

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

        LiveUpdates::send(new MessageDeleted($conversation, $message->id));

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
            LiveUpdates::send(new ConversationActivity($viewers, $message));
        }

        // Sidebar order of Direct Conversations.
        if ($conversation instanceof DirectConversation) {
            $conversation->forceFill(['last_message_at' => $message->created_at])->save();
        }

        $this->tellMentioned($message, $mentioned);
    }

    /**
     * @param  Collection<int, Member>  $mentioned  the Members newly Mentioned
     */
    private function tellMentioned(Message $message, Collection $mentioned): void
    {
        if ($mentioned->isNotEmpty()) {
            LiveUpdates::send(new MemberMentioned($mentioned->pluck('id')->map(fn ($id): int => (int) $id)->all(), $message));
        }
    }
}
