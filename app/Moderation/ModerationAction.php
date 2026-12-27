<?php

namespace App\Moderation;

enum ModerationAction: string
{
    case DeleteMessage = 'delete_message';
    case Timeout = 'timeout';
    case LiftTimeout = 'lift_timeout';
    case Ban = 'ban';
    case LiftBan = 'lift_ban';

    public function label(): string
    {
        return __('moderation.actions.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $action) {
            $options[$action->value] = $action->label();
        }

        return $options;
    }
}
