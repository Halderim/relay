<?php

namespace App\Joining;

/**
 * How someone becomes a Member. Invites work under every Join Policy.
 */
enum JoinPolicy: string
{
    // Registration with email verification; needs a working SMTP setup (ticket 09).
    case Open = 'open';
    case InviteOnly = 'invite_only';
    case Approval = 'approval';

    /**
     * Whether the Join Policy can be chosen yet. Open stays locked until ticket 09
     * brings the SMTP test it depends on.
     */
    public function isAvailable(): bool
    {
        return $this !== self::Open;
    }

    public function label(): string
    {
        return __('joining.policies.'.$this->value);
    }

    /**
     * @return list<string>
     */
    public static function availableValues(): array
    {
        return array_values(array_map(
            fn (self $policy): string => $policy->value,
            array_filter(self::cases(), fn (self $policy): bool => $policy->isAvailable()),
        ));
    }
}
