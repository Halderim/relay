<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Http\Resources\MessageResource;
use App\Models\Channel;
use App\Models\DirectConversation;
use App\Models\Member;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Searching Message text, only where the Member can look right now: Channels
 * they may view (Channel Overrides included) and Direct Conversations they take
 * part in. The query is limited to those up front, and every result is checked
 * again through the policies before it is shown.
 */
class SearchController extends Controller
{
    private const PER_PAGE = 20;

    /** Shorter queries would match nearly everything. */
    private const MIN_LENGTH = 2;

    public function __invoke(Request $request): Response
    {
        $request->validate(['q' => ['nullable', 'string', 'max:200']]);

        /** @var Member $member */
        $member = $request->user();
        $query = trim((string) $request->input('q'));

        return Inertia::render('search/Index', [
            'query' => $query,
            'results' => mb_strlen($query) >= self::MIN_LENGTH ? $this->search($member, $query) : null,
        ]);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, nextPageUrl: string|null, previousPageUrl: string|null}
     */
    private function search(Member $member, string $query): array
    {
        $channelIds = Channel::query()->with('overrides')->get()
            ->filter(fn (Channel $channel): bool => $member->can('view', $channel))
            ->pluck('id');
        $directIds = $member->directConversations()->pluck('direct_conversations.id');
        // Blocked Members' Messages are hidden from the blocker, here too.
        $blocked = $member->blocking()->pluck('members.id');

        $page = Message::search($query)
            ->query(fn ($messages) => $messages
                ->where(fn ($where) => $where
                    ->whereIn('channel_id', $channelIds)
                    ->orWhereIn('direct_conversation_id', $directIds))
                ->when($blocked->isNotEmpty(), fn ($where) => $where->where(fn ($where) => $where
                    ->whereNull('member_id')
                    ->orWhereNotIn('member_id', $blocked)))
                ->with(['author', 'channel.overrides', 'directConversation.participants']))
            ->orderBy('id', 'desc')
            ->simplePaginate(self::PER_PAGE)
            ->withQueryString();

        $items = collect($page->items())
            ->filter(fn (Message $message): bool => Gate::forUser($member)->allows('view', $message->conversation()))
            ->map(fn (Message $message): array => $this->result($message, $member))
            ->values()
            ->all();

        return [
            'items' => $items,
            'nextPageUrl' => $page->nextPageUrl(),
            'previousPageUrl' => $page->previousPageUrl(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function result(Message $message, Member $member): array
    {
        $conversation = $message->conversation();
        $routeName = $conversation instanceof Channel ? 'channels.show' : 'direct.show';

        return [
            'id' => $message->id,
            'excerpt' => MessageResource::excerpt($message->body),
            'author' => $message->author?->only(['id', 'display_name', 'avatar']),
            'created_at' => $message->created_at?->toIso8601String(),
            'conversation' => [
                ...$conversation->reference(),
                'name' => match (true) {
                    $conversation instanceof Channel => '#'.$conversation->name,
                    $conversation instanceof DirectConversation => $conversation->titleFor($member),
                    default => '',
                },
            ],
            'url' => route($routeName, [$conversation->reference()['id'], 'message' => $message->id]).'#message-'.$message->id,
        ];
    }
}
