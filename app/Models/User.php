<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string|null $locale
 * @property string|null $mobile
 * @property string|null $member_number
 * @property Carbon|null $email_verified_at
 * @property CarbonImmutable|null $suspended_at
 * @property bool $must_change_password
 * @property bool|null $require_password_reconfirmation
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /** @return HasMany<LoginHistory, $this> */
    public function loginHistory(): HasMany
    {
        return $this->hasMany(LoginHistory::class);
    }

    public function hasPermission(string $code): bool
    {
        return $this->roles()
            ->whereHas('permissions', fn ($query) => $query->where('permissions.code', $code))
            ->exists();
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function isOrdinaryMemberAccount(): bool
    {
        return $this->roles()->pluck('roles.code')->all() === ['member'];
    }

    public function hasNonEmailIdentifier(): bool
    {
        return filled($this->mobile) || filled($this->member_number);
    }

    public function markEmailAsVerified(): bool
    {
        return $this->email !== null && parent::markEmailAsVerified();
    }

    public function sendEmailVerificationNotification(): void
    {
        if ($this->email !== null) {
            parent::sendEmailVerificationNotification();
        }
    }

    public function twoFactorQrCodeUrl(): string
    {
        return app(TwoFactorAuthenticationProvider::class)->qrCodeUrl(
            config()->string('app.name'),
            $this->email ?? $this->member_number ?? $this->mobile ?? (string) $this->getKey(),
            Fortify::currentEncrypter()->decrypt($this->two_factor_secret),
        );
    }

    public function replacePassword(string $password, bool $temporary = false): void
    {
        $this->forceFill([
            'password' => $password,
            'must_change_password' => $temporary,
            'remember_token' => Str::random(60),
        ])->save();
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
            'suspended_at' => 'immutable_datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'require_password_reconfirmation' => 'boolean',
            /* @chisel-2fa */
            'two_factor_confirmed_at' => 'datetime',
            /* @end-chisel-2fa */
        ];
    }
}
