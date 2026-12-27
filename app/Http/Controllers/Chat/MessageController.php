<?php

namespace App\Http\Controllers\Chat;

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

        return to_route('channels.show', $channel);
    }
}
