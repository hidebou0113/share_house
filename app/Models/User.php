<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use App\Notifications\QueuedResetPassword;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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
            'role' => UserRole::class,
            'move_in_date' => 'immutable_date',
            'move_out_date' => 'immutable_date',
        ];
    }

    /**
     * Get the duty rotation memberships of the resident.
     *
     * @return HasMany<RotationMembership, $this>
     */
    public function rotationMemberships(): HasMany
    {
        return $this->hasMany(RotationMembership::class);
    }

    /**
     * Determine whether the user has administrator powers: an administrator account or the master account.
     */
    public function isAdmin(): bool
    {
        return $this->role->isOperator();
    }

    /**
     * Determine whether the user is the master account, the only one that may add and stop administrators.
     */
    public function isMaster(): bool
    {
        return $this->role === UserRole::Master;
    }

    /**
     * Determine whether the account may sign in on a Japanese calendar date.
     *
     * The master and administrator accounts may always sign in. Resident accounts may sign in only while resident.
     */
    public function canSignInOn(CarbonInterface $date): bool
    {
        return $this->isAdmin() || $this->isResidentOn($date);
    }

    /**
     * Determine whether the user is a resident on a Japanese calendar date.
     *
     * The master and administrator accounts are operators, not residents, so they are never residents.
     */
    public function isResidentOn(CarbonInterface $date): bool
    {
        if ($this->role !== UserRole::Resident || $this->move_in_date === null) {
            return false;
        }

        $targetDate = $date->toDateString();

        return $this->move_in_date->toDateString() <= $targetDate
            && ($this->move_out_date === null
                || $targetDate <= $this->move_out_date->toDateString());
    }

    /**
     * Queue the password reset email, so the forgotten-password answer does not depend on the mail server.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }
}
