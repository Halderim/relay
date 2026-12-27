<?php

namespace App\Http\Controllers\Chat;

use App\Events\MessagePosted;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\StoreMessageRequest;
use App\Models\Channel;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;

class MessageController extends Controller
{
    public function store(StoreMessageRequest $request, Channel $channel): RedirectResponse
    {
        /** @var Member $author */
        $author = $request->user();

        $message = $channel->messages()->make(['body' => $request->string('body')->toString()]);
        $message->author()->associate($author);
        $message->save();

        // The Message is stored either way; a Reverb outage only costs live delivery,
        // and the author still sees it in the reloaded history. The pending broadcast
        // is sent when it is destructed, so it must not outlive the closure.
        rescue(function () use ($message): void {
            broadcast(new MessagePosted($message));
        });

        return to_route('channels.show', $channel);
    }
}
