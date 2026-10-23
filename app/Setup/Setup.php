<?php

namespace App\Setup;

use App\Models\Member;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Support\Facades\DB;

/**
 * The one-time step on a fresh Instance that names it and creates the Owner.
 * Setup is pending exactly as long as no Owner exists; ownership can only be
 * handed on, never removed, so once complete it stays complete.
 */
class Setup
{
    public function __construct(private Settings $settings) {}

    public function isComplete(): bool
    {
        return Member::query()->where('is_owner', true)->exists();
    }

    /**
     * Create the Owner and name the Instance in one transaction.
     *
     * @param  array{instance_name: string, email: string, username: string, display_name: string, password: string}  $input  validated input
     *
     * @throws SetupAlreadyCompleted
     */
    public function complete(array $input): Member
    {
        return DB::transaction(function () use ($input) {
            // The unique index on members.is_owner backs this check against concurrent Setups.
            if ($this->isComplete()) {
                throw new SetupAlreadyCompleted;
            }

            $owner = new Member([
                'email' => $input['email'],
                'username' => $input['username'],
                'display_name' => $input['display_name'],
                'password' => $input['password'],
            ]);
            $owner->forceFill(['is_owner' => true, 'email_verified_at' => now()])->save();

            $this->settings->set(Setting::InstanceName, $input['instance_name']);

            return $owner;
        });
    }
}
