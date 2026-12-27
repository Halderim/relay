<?php

namespace App\Console\Commands;

use App\Models\Member;
use Illuminate\Console\Command;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/**
 * The way back for a Member who lost both their authenticator and their recovery
 * codes, such as an Owner locked out of the Admin Panel. There is deliberately no
 * button for this in the app (ticket 15): only who runs the server can do it.
 */
class ResetTwoFactor extends Command
{
    protected $signature = 'members:reset-two-factor
        {member : The Member\'s email address or username}
        {--force : Skip the confirmation}';

    protected $description = 'Turn off two-factor authentication for one Member';

    public function handle(DisableTwoFactorAuthentication $disable): int
    {
        /** @var string $argument */
        $argument = $this->argument('member');
        $identifier = trim($argument);
        $member = Member::query()
            ->where('email', $identifier)
            ->orWhere('username', mb_strtolower($identifier))
            ->first();

        if ($member === null) {
            $this->error("No Member has the email address or username \"{$identifier}\".");

            return self::FAILURE;
        }

        $name = "{$member->display_name} ({$member->username}, {$member->email})";

        if ($member->two_factor_secret === null) {
            $this->info("{$name} doesn't use two-factor authentication. Nothing changed.");

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Turn off two-factor authentication for {$name}?")) {
            $this->info('Nothing changed.');

            return self::FAILURE;
        }

        $disable($member);

        $this->info("Two-factor authentication is off for {$name}. They can log in with their password and set it up again.");

        return self::SUCCESS;
    }
}
