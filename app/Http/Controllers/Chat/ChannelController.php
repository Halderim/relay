<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\StoreChannelRequest;
use App\Http\Resources\MessageResource;
use App\Models\Category;
use App\Models\Channel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ChannelController extends Controller
{
    /**
     * Messages per history page.
     */
    public const int HISTORY_PAGE_SIZE = 50;

    /**
     * The chat home: the first Channel in the sidebar the Member may view, or an
     * empty state while there is none.
     */
    public function home(): Response|RedirectResponse
    {
        $channel = Channel::firstInSidebar(fn (Channel $channel): bool => Gate::allows('view', $channel));

        if ($channel !== null) {
            return to_route('channels.show', $channel);
        }

        return Inertia::render('Dashboard');
    }

    public function show(Channel $channel): Response
    {
        Gate::authorize('view', $channel);

        return Inertia::render('channels/Show', [
            'channel' => $channel->only(['id', 'name', 'description']),
            'canPost' => Gate::allows('post', $channel),
            // Newest first. The client shows each page reversed, and older pages
            // are appended as the Member scrolls up (InfiniteScroll in reverse mode).
            'messages' => Inertia::scroll(fn () => MessageResource::collection(
                $channel->messages()
                    ->with('author')
                    ->orderByDesc('id')
                    ->cursorPaginate(self::HISTORY_PAGE_SIZE)
            )),
        ]);
    }

    public function store(StoreChannelRequest $request): RedirectResponse
    {
        $channel = Channel::createLast(
            Category::query()->findOrFail($request->integer('category_id')),
            $request->string('name')->toString(),
            $request->filled('description') ? $request->string('description')->toString() : null,
        );

        return to_route('channels.show', $channel);
    }
}
