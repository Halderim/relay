<?php

namespace App\Http\Controllers\Chat;

use App\Chat\Conversation;
use App\Chat\LiveUpdates;
use App\Events\ReactionAdded;
use App\Events\ReactionRemoved;
use App\Http\Controllers\Controller;
use App\Http\Resources\MessageResource;
use App\Models\CustomEmoji;
use App\Models\Member;
use App\Models\Message;
use App\Models\Reaction;
use App\Settings\Setting;
use App\Settings\Settings;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Adding and removing one's own Reactions. Both answer with the Message's grouped
 * Reactions, which the client puts in place.
 */
class ReactionController extends Controller
{
    public function store(Request $request, Conversation $conversation, Message $message, Settings $settings): JsonResponse
    {
        Gate::authorize('view', $conversation);
        Gate::authorize('react', $message);

        $emoji = $this->emoji($request);
        /** @var Member $member */
        $member = $request->user();

        $known = $message->reactions()->where('emoji', $emoji)->exists();
        if (! $known && $message->reactions()->distinct()->count('emoji') >= $settings->int(Setting::ReactionMaxEmoji)) {
            throw ValidationException::withMessages(['emoji' => __('chat.too_many_reactions')]);
        }

        $reaction = DB::transaction(function () use ($message, $member, $emoji): Reaction {
            $this->holdCustomEmoji($emoji);

            // createOrFirst leans on the unique index, so a double click adds one Reaction.
            return Reaction::unguarded(fn (): Reaction => Reaction::query()->createOrFirst([
                'message_id' => $message->id,
                'member_id' => $member->id,
                'emoji' => $emoji,
            ]));
        });

        if ($reaction->wasRecentlyCreated) {
            LiveUpdates::send(new ReactionAdded($conversation, $message->id, $member->id, $emoji));
        }

        return $this->reactions($message);
    }

    /**
     * Taking back one's own Reaction needs no Permission, only sight of the Conversation.
     */
    public function destroy(Request $request, Conversation $conversation, Message $message): JsonResponse
    {
        Gate::authorize('view', $conversation);

        $emoji = $this->emoji($request);
        /** @var Member $member */
        $member = $request->user();

        $deleted = $message->reactions()->where('member_id', $member->id)->where('emoji', $emoji)->delete();

        if ($deleted > 0) {
            LiveUpdates::send(new ReactionRemoved($conversation, $message->id, $member->id, $emoji));
        }

        return $this->reactions($message);
    }

    private function emoji(Request $request): string
    {
        $request->validate(
            ['emoji' => ['required', 'string', 'max:64', function (string $attribute, mixed $value, Closure $fail): void {
                if (preg_match(Reaction::EMOJI_PATTERN, (string) $value) !== 1 && preg_match(CustomEmoji::REACTION_PATTERN, (string) $value) !== 1) {
                    $fail(__('chat.not_an_emoji'));
                }
            }]],
        );

        return $request->string('emoji')->toString();
    }

    /**
     * A Custom Emoji has to exist, and to stay until the Reaction is stored, so
     * that deleting it leaves no Reaction behind.
     */
    private function holdCustomEmoji(string $emoji): void
    {
        if (preg_match(CustomEmoji::REACTION_PATTERN, $emoji) === 1
            && CustomEmoji::query()->where('name', trim($emoji, ':'))->sharedLock()->first() === null) {
            throw ValidationException::withMessages(['emoji' => __('chat.no_such_custom_emoji')]);
        }
    }

    private function reactions(Message $message): JsonResponse
    {
        return response()->json([
            'message_id' => $message->id,
            'reactions' => MessageResource::reactions($message->load('reactions')),
        ]);
    }
}
