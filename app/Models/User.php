<?php

namespace App\Models;

use App\Enums\PlatformRole;
use App\Services\EmailVerificationCodes;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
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
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function sendEmailVerificationNotification(): void
    {
        app(EmailVerificationCodes::class)->send($this);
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
        'platform_role' => PlatformRole::class,
        ];
    }
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(
            Company::class,
            'company_user'
        )
            ->withPivot('id', 'role', 'is_active')
            ->withTimestamps();
    }
     public function branches(): BelongsToMany
    {
        return $this->belongsToMany(
            Branch::class,
            'branch_user'
        )
            ->withPivot('id', 'company_id', 'is_active')
            ->withTimestamps();
    }
    public function companyMemberships(): HasMany
    {
        return $this->hasMany(CompanyUser::class);
    }

    public function branchMemberships(): HasMany
    {
        return $this->hasMany(BranchUser::class);
    }

    public function createdCompanies(): HasMany
    {
        return $this->hasMany(
            Company::class,
            'created_by'
        );
    }

    public function isSuperAdmin(): bool
    {
        return $this->platform_role === PlatformRole::SuperAdmin;
    }
}
