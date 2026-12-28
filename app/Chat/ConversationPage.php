<?php

namespace App\Chat;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Attachments\UploadLimits;
use App\Http\Controllers\Chat\ChannelController;
use App\Http\Resources\MessageResource;
use App\Models\Channel;
use App\Models\Member;
use App\Models\Message;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * What every Conversation page gets, Channel or Direct Conversation: the
 * history, the reader's Permissions, the upload limits, the member list, and
 * the read marker. Opening the page counts as reading everything in it.
 */
class ConversationPage
{
    /** The largest first page loaded to reach a Message from search. */
    public const MAX_FOCUS_PAGE = 500;

    public function __construct(
        private readonly Unread $unread,
        private readonly Settings $settings,
        private readonly Authorisation $authorisation,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(Conversation $conversation, Member $reader, ?int $focusId = null): array
    {
        // Opened from a search result: the first page reaches back to that Message.
        $perPage = ChannelController::HISTORY_PAGE_SIZE;
        $focusId = $focusId !== null && $conversation->messages()->whereKey($focusId)->exists() ? $focusId : null;

        if ($focusId !== null) {
            $newer = $conversation->messages()->where('id', '>=', $focusId)->count();
            $perPage = min(max($perPage, $newer + 10), self::MAX_FOCUS_PAGE);
        }

        // Where the Member had read up to, for the "new" divider.
        $lastRead = $this->unread->lastRead($reader, $conversation);
        $newest = (int) $conversation->messages()->max('id');

        if ($newest > 0) {
            $this->unread->markRead($reader, $conversation, $newest);
        }

        return [
            'conversation' => $conversation->reference(),
            'focusId' => $focusId,
            'lastReadId' => $lastRead,
            'canPost' => Gate::allows('post', $conversation),
            'canReact' => Gate::allows('react', $conversation),
            'canAttach' => Gate::allows('attach', $conversation),
            // What the reader may moderate here. With each listed Member's rank, the
            // client offers only what the server would allow; the server checks again.
            'moderation' => [
                'rank' => $this->authorisation->rank($reader),
                'canDeleteOthers' => $this->authorisation->can($reader, Permission::DeleteOthersMessages, $conversation instanceof Channel ? $conversation : null),
                'canTimeout' => $this->authorisation->can($reader, Permission::TimeoutMembers),
                'canBan' => $this->authorisation->can($reader, Permission::BanMembers),
            ],
            // Everyone who can read it, for the member list; who is online comes live.
            'members' => fn () => $this->unread->viewers($conversation)
                ->sortBy(fn (Member $viewer): string => mb_strtolower($viewer->display_name))
                ->map(fn (Member $viewer): array => [
                    ...$viewer->only(['id', 'username', 'display_name', 'avatar']),
                    'rank' => $this->authorisation->rank($viewer),
                ])
                ->values()
                ->all(),
            // The limits uploads are checked against, so the client can tell before sending.
            'attachmentRules' => [
                'maxSize' => $this->settings->int(Setting::AttachmentMaxSize) * 1024 * 1024,
                'maxFiles' => $this->settings->int(Setting::AttachmentMaxFiles),
                // All files of one Message together, in bytes.
                'maxTotal' => app(UploadLimits::class)->filesBytes(),
                'types' => $this->settings->attachmentTypes(),
            ],
            // Newest first. The client shows each page reversed, and older pages
            // are appended as the Member scrolls up (InfiniteScroll in reverse mode).
            'messages' => Inertia::scroll(fn () => MessageResource::collection(
                $conversation->messages()
                    ->with(Message::displayRelations())
                    ->orderByDesc('id')
                    ->cursorPaginate($perPage)
            )),
        ];
    }
}
