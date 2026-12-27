<?php

namespace App\Joining;

enum JoinRequestStatus: string
{
    case Pending = 'pending';
    case Rejected = 'rejected';

    public function label(): string
    {
        return __('joining.request_statuses.'.$this->value);
    }
}
