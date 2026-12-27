<?php

namespace App\Models;

use App\Access\Authorisation;
use App\Access\Permission;
use Database\Factories\MemberFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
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
 * @property-read Collection<int, Role> $roles
 */
#[Fillable(['username', 'display_name', 'email', 'password'])]
#[Hidden(['password', 'is_owner', 'roles', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class Member extends Authenticatable implements FilamentUser, HasName, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<MemberFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * The Owner, or null before Setup has been completed.
     */
    public static function owner(): ?self
    {
        return static::query()->where('is_owner', true)->first();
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
    public function canAccessPanel(Panel $panel): bool
    {
        return app(Authorisation::class)->can($this, Permission::AccessAdminPanel);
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
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
