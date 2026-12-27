<?php

namespace App\Chat;

use Illuminate\Database\Eloquent\Model;

/**
 * The page of a Conversation, or that page scrolled to one Message, which the
 * client reads from ?message= and the #message- anchor.
 */
class ConversationUrl
{
    public static function to(string $routeName, Model $conversation, ?int $focusMessageId = null): string
    {
        return $focusMessageId === null
            ? route($routeName, $conversation)
            : route($routeName, [$conversation, 'message' => $focusMessageId]).'#message-'.$focusMessageId;
    }
}
