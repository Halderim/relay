<?php

namespace App\Http\Controllers\Chat;

use App\Events\MessageDeleted;
use App\Events\MessageEdited;
use App\Events\MessagePosted;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\StoreMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\Channel;
use App\Models\Member;
use App\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MessageController extends Controller
{
    public function store(StoreMessageRequest $request, Channel $channel): RedirectResponse
    {
        /** @var Member $author */
        $author = $request->user();

        $message = $channel->messages()->make(['body' => $request->string('body')->toString()]);
        $message->author()->associate($author);

        if ($request->filled('reply_to_id')) {
            $message->replyingTo($channel->messages()->findOrFail($request->integer('reply_to_id')));
        }

        $message->save();

        self::broadcast(new MessagePosted($message));

        return to_route('channels.show', $channel);
    }

    /**
     * Overwrite the body of one's own Message. Answers with the updated Message,
     * which the client puts in place of the old one.
     */
    public function update(Request $request, Channel $channel, Message $message): JsonResponse
    {
        Gate::authorize('view', $channel);
        Gate::authorize('update', $message);

        $request->validate(['body' => ['required', 'string', 'max:4000']], attributes: ['body' => __('chat.message')]);

        $message->edit($request->string('body')->toString());
        $message->load(Message::displayRelations());

        self::broadcast(new MessageEdited($message));

        return response()->json(['message' => (new MessageResource($message))->resolve()]);
    }

    /**
     * Erase one's own Message for good (ADR 0004).
     */
    public function destroy(Channel $channel, Message $message): JsonResponse
    {
        Gate::authorize('view', $channel);
        Gate::authorize('delete', $message);

        $message->delete();

        self::broadcast(new MessageDeleted($channel->id, $message->id));

        return response()->json(['id' => $message->id]);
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
