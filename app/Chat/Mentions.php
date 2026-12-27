<?php

namespace App\Chat;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Models\Member;
use App\Models\Message;
use App\Models\Role;
use Illuminate\Support\Collection;

/**
 * Parses Mentions from a Message body and stores them. `@username` Mentions a
 * Member, `@role-name` a Role (see Role::mentionName()), `@everyone` the Everyone
 * Role; a Username wins over a Role of the same name. Mentioning a Role needs
 * the Mention Roles Permission in the Channel; without it the Role isn't
 * stored, so it isn't notified. Text in code is never a Mention.
 */
class Mentions
{
    public function __construct(private readonly Authorisation $authorisation) {}

    /**
     * The lowercased names after "@" in the body, outside code.
     *
     * @return list<string>
     */
    public function names(string $body): array
    {
        // Fenced code blocks first, then inline code spans.
        $text = (string) preg_replace('/^(```|~~~).*?^\1/ms', ' ', $body);
        $text = (string) preg_replace('/(`+).+?\1/s', ' ', $text);

        // Not inside a word, so an email address doesn't Mention anyone.
        preg_match_all('/(?<![\p{L}\p{N}_@.\/-])@([A-Za-z0-9_][A-Za-z0-9_-]{0,63})/u', $text, $matches);

        return array_values(array_unique(array_map(
            fn (string $name): string => rtrim(mb_strtolower($name), '-'),
            $matches[1],
        )));
    }

    /**
     * Store the Message's Mentions as its body now reads, and return the Members
     * newly Mentioned (directly or through a Role) who may read the Conversation,
     * without the author: the ones to notify.
     *
     * @return Collection<int, Member>
     */
    public function sync(Message $message, Member $author): Collection
    {
        $names = $this->names($message->body);
        $before = $this->recipients($message->loadMissing('mentions'), $author);

        $members = $names === [] ? collect() : Member::query()->whereIn('username', $names)->pluck('id', 'username');
        $roleNames = array_diff($names, $members->keys()->all());

        $roles = collect();
        // In a Channel its Overrides apply; in a Direct Conversation the Instance-wide Permission.
        if ($roleNames !== [] && $this->authorisation->can($author, Permission::MentionRoles, $message->channel)) {
            $roles = Role::query()->get()
                ->filter(fn (Role $role): bool => in_array($role->mentionName(), $roleNames, true))
                ->pluck('id');
        }

        $message->mentions()->delete();
        $message->mentions()->insert([
            ...$members->values()->map(fn (int $id): array => ['message_id' => $message->id, 'member_id' => $id, 'role_id' => null])->all(),
            ...$roles->values()->map(fn (int $id): array => ['message_id' => $message->id, 'member_id' => null, 'role_id' => $id])->all(),
        ]);
        $message->unsetRelation('mentions');

        $after = $this->recipients($message->load('mentions'), $author);

        return $after->reject(fn (Member $member): bool => $before->contains('id', $member->id))->values();
    }

    /**
     * Everyone the Message's stored Mentions reach and who may read its Channel or
     * Direct Conversation, without the author.
     *
     * @return Collection<int, Member>
     */
    public function recipients(Message $message, Member $author): Collection
    {
        $mentions = $message->mentions;

        if ($mentions->isEmpty()) {
            return collect();
        }

        $memberIds = $mentions->pluck('member_id')->filter()->all();
        $roles = Role::query()->whereIn('id', $mentions->pluck('role_id')->filter())->get();
        $everyone = $roles->contains(fn (Role $role): bool => $role->isEveryone());

        // Nobody is notified by a Member they Blocked.
        $query = Member::query()->with('roles')->whereKeyNot($author->id)
            ->whereDoesntHave('blocking', fn ($query) => $query->whereKey($author->id));

        if (! $everyone) {
            $roleIds = $roles->pluck('id')->all();
            $query->where(fn ($query) => $query
                ->whereIn('id', $memberIds)
                ->orWhereHas('roles', fn ($query) => $query->whereIn('roles.id', $roleIds)));
        }

        // In a Direct Conversation only its participants can be reached, @everyone included.
        if ($message->direct_conversation_id !== null) {
            return $query->whereHas('directConversations', fn ($query) => $query->whereKey($message->direct_conversation_id))
                ->get()
                ->toBase();
        }

        $channel = $message->channel?->loadMissing('overrides');

        return $query->get()
            ->filter(fn (Member $member): bool => $this->authorisation->can($member, Permission::ViewChannel, $channel))
            ->values()
            ->toBase();
    }
}
