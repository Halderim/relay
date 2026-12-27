<?php

namespace App\Joining;

use App\Models\Invite;
use App\Models\JoinRequest;
use App\Models\Member;
use App\Settings\Settings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * How visitors become Members: through an Invite under every Join Policy, or
 * through a Join Request under Approval.
 */
class Joining
{
    public function __construct(private readonly Settings $settings) {}

    public function policy(): JoinPolicy
    {
        return $this->settings->joinPolicy();
    }

    /**
     * Create a Member through the Invite and count the use. The email counts as
     * verified: the Invite's creator vouched for the person they sent it to.
     *
     * @param  array{email: string, username: string, display_name: string, password: string}  $input  validated input
     *
     * @throws ValidationException when the Invite cannot be used
     */
    public function registerWithInvite(string $code, array $input): Member
    {
        return DB::transaction(function () use ($code, $input): Member {
            // Locked, so two registrations can't both take the last use.
            $invite = Invite::query()->where('code', $code)->lockForUpdate()->first();
            $state = $invite?->state();

            if ($invite === null || $state !== InviteState::Usable) {
                throw ValidationException::withMessages([
                    'invite' => $state?->message() ?? __('joining.invite_unknown'),
                ]);
            }

            $invite->increment('uses');

            $member = new Member($input);
            $member->forceFill(['email_verified_at' => now()])->save();

            return $member;
        });
    }

    /**
     * Register under the Open Join Policy. The email must be verified before the
     * Member can use the Instance; the Registered event sends the link.
     *
     * @param  array{email: string, username: string, display_name: string, password: string}  $input  validated input
     *
     * @throws ValidationException when the Join Policy isn't Open
     */
    public function registerOpenly(array $input): Member
    {
        if ($this->policy() !== JoinPolicy::Open) {
            throw ValidationException::withMessages(['email' => __('joining.requests_closed')]);
        }

        $member = Member::query()->create($input);

        event(new Registered($member));

        return $member;
    }

    /**
     * Submit a Join Request under the Approval Join Policy.
     *
     * @param  array{email: string, username: string, display_name: string, password: string}  $input  validated input
     *
     * @throws ValidationException when the Join Policy isn't Approval
     */
    public function requestToJoin(array $input): JoinRequest
    {
        if ($this->policy() !== JoinPolicy::Approval) {
            throw ValidationException::withMessages(['email' => __('joining.requests_closed')]);
        }

        try {
            return JoinRequest::query()->create($input);
        } catch (UniqueConstraintViolationException) {
            // Validation passed, but an identical request was sent at the same moment.
            $attribute = trans()->has('validation.attributes.email') ? __('validation.attributes.email') : 'email';

            throw ValidationException::withMessages(['email' => __('validation.unique', ['attribute' => $attribute])]);
        }
    }
}
