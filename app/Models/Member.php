<?php

namespace App\Models;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Members\Avatars;
use App\Settings\Branding;
use Database\Factories\MemberFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;

/**
 * A person with an account on the Instance.
 *
 * @property int $id
 * @property string $username
 * @property string $display_name
 * @property string|null $locale null follows the Instance's default language
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool|null $is_owner
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $avatar_disk
 * @property string|null $avatar_path
 * @property-read string|null $avatar
 * @property Carbon|null $banned_at
 * @property Carbon|null $timeout_until
 * @property-read Collection<int, Role> $roles
 * @property-read Collection<int, DirectConversation> $directConversations
 * @property-read Collection<int, Member> $blocking
 */
#[Fillable(['username', 'display_name', 'locale', 'email', 'password'])]
#[Hidden(['password', 'is_owner', 'banned_at', 'roles', 'avatar_disk', 'avatar_path', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class Member extends Authenticatable implements FilamentUser, HasLocalePreference, HasName, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<MemberFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * @var list<string>
     */
    protected $appends = ['avatar'];

    protected static function booted(): void
    {
        // Erasure (ADR 0004): the avatar goes with the account.
        static::deleted(fn (Member $member) => app(Avatars::class)->forget($member));
    }

    /**
     * The URL of the avatar, or null without one. Relative, so it works under any host.
     *
     * @return Attribute<string|null, never>
     */
    protected function avatar(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->avatar_path === null
            ? null
            : route('avatars.show', ['member' => $this->id, 'version' => $this->avatarVersion()], absolute: false));
    }

    /**
     * Changes with every new avatar, so its URL can be cached for good.
     */
    public function avatarVersion(): string
    {
        return substr(hash('sha256', (string) $this->avatar_path), 0, 16);
    }

    /**
     * The Owner, or null before Setup has been completed.
     */
    public static function owner(): ?self
    {
        return static::query()->where('is_owner', true)->first();
    }

    /**
     * A Banned Member's account is locked: they can't log in and may do nothing.
     */
    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    /**
     * In Timeout, a Member can read but not post or react, until the time set.
     */
    public function isInTimeout(): bool
    {
        return $this->timeout_until !== null && $this->timeout_until->isFuture();
    }

    /**
     * @param  Builder<Member>  $query
     */
    public function scopeNotBanned(Builder $query): void
    {
        $query->whereNull('banned_at');
    }

    /**
     * Whether this Member is the Owner of the Instance.
     */
    public function isOwner(): bool
    {
        return $this->is_owner === true;
    }

    /**
     * The Admin Panel access check: the Owner, and every Member whose Roles grant
     * the access Admin Panel Permission.
     */
    /**
     * Mails and notifications go out in the Member's language.
     */
    public function preferredLocale(): string
    {
        return app(Branding::class)->localeFor($this);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return ! $this->isBanned() && app(Authorisation::class)->can($this, Permission::AccessAdminPanel);
    }

    /**
     * The Members this Member has Blocked.
     *
     * @return BelongsToMany<Member, $this>
     */
    public function blocking(): BelongsToMany
    {
        return $this->belongsToMany(Member::class, 'blocks', 'blocker_id', 'blocked_id')->withPivot('created_at');
    }

    /**
     * The Members who have Blocked this Member.
     *
     * @return BelongsToMany<Member, $this>
     */
    public function blockedBy(): BelongsToMany
    {
        return $this->belongsToMany(Member::class, 'blocks', 'blocked_id', 'blocker_id');
    }

    public function hasBlocked(Member $other): bool
    {
        return $this->blocking()->whereKey($other->id)->exists();
    }

    /**
     * The Direct Conversations the Member takes part in.
     *
     * @return BelongsToMany<DirectConversation, $this>
     */
    public function directConversations(): BelongsToMany
    {
        return $this->belongsToMany(DirectConversation::class)->withPivot('joined_at');
    }

    /**
     * The Member's assigned Roles. Everyone is held implicitly and never listed here.
     *
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function getFilamentName(): string
    {
        return $this->display_name;
    }

    /**
     * Usernames are always stored in lowercase.
     *
     * @return Attribute<string, string>
     */
    protected function username(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => Str::lower(trim($value)));
    }

    /**
     * The passkeys package hard-codes the `user_id` column on its table.
     *
     * @return HasMany<Passkey, Model>
     */
    public function passkeys(): HasMany
    {
        /** @var HasMany<Passkey, Model> */
        return $this->hasMany(Passkeys::passkeyModel(), 'user_id');
    }

    public function getPasskeyDisplayName(): string
    {
        return $this->display_name;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_owner' => 'boolean',
            'banned_at' => 'datetime',
            'timeout_until' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
