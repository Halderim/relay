<?php

namespace App\Http\Resources;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /** Characters of the answered Message shown above a Reply. */
    private const EXCERPT_LENGTH = 200;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => $this->author === null ? null : [
                'id' => $this->author->id,
                'username' => $this->author->username,
                'display_name' => $this->author->display_name,
                'avatar' => $this->author->avatar,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'edited_at' => $this->edited_at?->toIso8601String(),
            'is_reply' => $this->is_reply,
            // The answered Message, shortened; null when it was deleted.
            'reply_to' => $this->replyTo === null ? null : [
                'id' => $this->replyTo->id,
                'author' => $this->replyTo->author === null ? null : [
                    'id' => $this->replyTo->author->id,
                    'username' => $this->replyTo->author->username,
                    'display_name' => $this->replyTo->author->display_name,
                ],
                'excerpt' => self::excerpt($this->replyTo->body),
            ],
            'reactions' => self::reactions($this->resource),
            'attachments' => AttachmentResource::collection($this->attachments)->resolve(),
            // Who the Message Mentions, so each viewer can tell whether it is meant for them.
            'mentions' => [
                'member_ids' => $this->mentions->pluck('member_id')->filter()->map(fn ($id): int => (int) $id)->values()->all(),
                'role_ids' => $this->mentions->pluck('role_id')->filter()->map(fn ($id): int => (int) $id)->values()->all(),
            ],
        ];
    }

    /**
     * Cut by code points, the same way the client does (lib/messageUpdates.ts).
     */
    public static function excerpt(string $body): string
    {
        return mb_strlen($body) > self::EXCERPT_LENGTH ? mb_substr($body, 0, self::EXCERPT_LENGTH).'...' : $body;
    }

    /**
     * Reactions grouped by emoji, in the order each emoji was first used, with the
     * Members who chose it: the same for every viewer, so it can be broadcast.
     *
     * @return array<int, array{emoji: string, member_ids: array<int, int>}>
     */
    public static function reactions(Message $message): array
    {
        return $message->reactions
            ->sortBy('id')
            ->groupBy('emoji')
            ->map(fn ($reactions, string $emoji): array => [
                'emoji' => $emoji,
                'member_ids' => $reactions->pluck('member_id')->map(fn ($id): int => (int) $id)->values()->all(),
            ])
            ->values()
            ->all();
    }
}
