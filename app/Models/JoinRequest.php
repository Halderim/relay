<?php

namespace App\Models;

use App\Joining\JoinRequestStatus;
use Database\Factories\JoinRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * An application for an account that waits for approval under the Approval Join
 * Policy. Approving it turns it into a Member and deletes it. Rejecting it erases
 * the password at once; the rest goes after the retention Setting (ADR 0004).
 *
 * @property int $id
 * @property string $email
 * @property string $username
 * @property string $display_name
 * @property string|null $password null once rejected
 * @property JoinRequestStatus $status
 * @property Carbon|null $decided_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['email', 'username', 'display_name', 'password'])]
#[Hidden(['password'])]
class JoinRequest extends Model
{
    /** @use HasFactory<JoinRequestFactory> */
    use HasFactory;

    public function isPending(): bool
    {
        return $this->status === JoinRequestStatus::Pending;
    }

    /**
     * Create the Member from the request and delete the request. The email counts as
     * verified, as for an Invite: an Administrator vouched for the applicant.
     */
    public function approve(): Member
    {
        return DB::transaction(function (): Member {
            // The password is already hashed, and the "hashed" cast keeps a hash as it is.
            $member = new Member([
                'email' => $this->email,
                'username' => $this->username,
                'display_name' => $this->display_name,
                'password' => $this->password,
            ]);
            $member->forceFill(['email_verified_at' => now()])->save();

            $this->delete();

            return $member;
        });
    }

    public function reject(): void
    {
        $this->forceFill(['status' => JoinRequestStatus::Rejected, 'decided_at' => now(), 'password' => null])->save();
    }

    /**
     * The uniqueness rule for an email address or username: only pending requests
     * reserve them, so a rejected person can apply again or join through an Invite.
     */
    public static function uniquePendingRule(): Unique
    {
        return Rule::unique(self::class)->where('status', JoinRequestStatus::Pending->value);
    }

    /**
     * Pending requests: only these reserve an email address and a username.
     *
     * @param  Builder<JoinRequest>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->where('status', JoinRequestStatus::Pending);
    }

    /**
     * @return Attribute<string, string>
     */
    protected function username(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => Str::lower(trim($value)));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => JoinRequestStatus::class,
            'decided_at' => 'datetime',
        ];
    }
}
