<?php

namespace App\Models;

use App\Support\Access;
use App\Support\PersonName;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laragear\WebAuthn\Contracts\WebAuthnAuthenticatable;
use Laragear\WebAuthn\WebAuthnAuthentication;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'phone', 'status', 'must_change_password', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements WebAuthnAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, WebAuthnAuthentication;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_DEACTIVATED = 'deactivated';

    public const STATUSES = [
        self::STATUS_ACTIVE => 'Active',
        self::STATUS_PENDING => 'Pending approval',
        self::STATUS_SUSPENDED => 'Suspended',
        self::STATUS_DEACTIVATED => 'Deactivated',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'must_change_password' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function paymentSubmissions(): HasMany
    {
        return $this->hasMany(PaymentSubmission::class);
    }

    public function whatsappLink(): HasOne
    {
        return $this->hasOne(WhatsAppLink::class);
    }

    public function telegramLink(): HasOne
    {
        return $this->hasOne(TelegramLink::class);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function hasPasskey(): bool
    {
        return $this->webAuthnCredentials()->whereEnabled()->exists();
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function primaryRole(): ?string
    {
        return $this->roleKeys()[0] ?? null;
    }

    /**
     * Every role this person has, highest rank first (e.g. ['mt', 'bendahari']).
     *
     * @return list<string>
     */
    public function roleKeys(): array
    {
        $keys = array_values(array_filter(array_keys(Access::roles()), fn (string $role) => $this->hasRole($role)));

        // Highest rank first; among equal ranks the built-in role (e.g. MT) comes before add-ons.
        usort($keys, fn (string $a, string $b) => [Access::roles()[$b]['level'], (int) in_array($b, Access::CORE, true)]
            <=> [Access::roles()[$a]['level'], (int) in_array($a, Access::CORE, true)]);

        return $keys;
    }

    /** "Majlis Tertinggi · Bendahari" for someone with two roles. */
    public function roleLabel(): string
    {
        $keys = $this->roleKeys();

        return $keys ? implode(' · ', array_map(fn (string $r) => Access::roleLabel($r), $keys)) : Access::roleLabel(null);
    }

    public function level(): int
    {
        return Access::level($this);
    }

    public function initials(): string
    {
        return PersonName::initials($this->name);
    }

    /** What to call them: "Arif" for "MUHAMMAD ARIF HAKIM BIN ...". */
    public function shortName(): string
    {
        return PersonName::short($this->name);
    }

    /**
     * Active facilitators — the people who clock in and pay.
     */
    public function scopeFacilitators(Builder $query): Builder
    {
        return $query->role(Access::FACILITATOR)->where('status', self::STATUS_ACTIVE);
    }

    public function routeNotificationForTelegram(): ?string
    {
        return $this->telegramLink?->chat_id;
    }
}
