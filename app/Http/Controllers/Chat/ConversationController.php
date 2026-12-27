<?php

namespace App\Http\Controllers\Chat;

use App\Chat\Conversation;
use App\Chat\LiveUpdates;
use App\Chat\Unread;
use App\Events\MemberTyping;
use App\Http\Controllers\Controller;
use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * What a reader does in any Channel or Direct Conversation besides posting.
 */
class ConversationController extends Controller
{
    /**
     * The Member is typing; the others' clients show it for a few seconds.
     */
    public function typing(Request $request, Conversation $conversation): Response
    {
        Gate::authorize('view', $conversation);
        Gate::authorize('post', $conversation);

        /** @var Member $member */
        $member = $request->user();
        LiveUpdates::send(new MemberTyping($conversation, $member));

        return response()->noContent();
    }

    /**
     * The Member read up to a Message, such as one that arrived live.
     */
    public function read(Request $request, Conversation $conversation, Unread $unread): Response
    {
        Gate::authorize('view', $conversation);

        $request->validate(['message_id' => [
            'required',
            'integer',
            Rule::exists('messages', 'id')->where($conversation->foreignKeyColumn(), $conversation->reference()['id']),
        ]]);

        /** @var Member $member */
        $member = $request->user();
        $unread->markRead($member, $conversation, $request->integer('message_id'));

        return response()->noContent();
    }
}
