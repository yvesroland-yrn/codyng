<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'email', 'phone', 'password', 'manager_id', 'ai_provider_id',
        'is_active', 'locale', 'timezone', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = [
        'is_active' => true,
        'locale' => 'fr',
        'timezone' => 'Africa/Abidjan',
        'ai_provider_id' => null,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    // ---- Relations -------------------------------------------------------

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function team(): HasMany
    {
        return $this->hasMany(User::class, 'manager_id');
    }

    public function aiProvider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class);
    }

    public function prospects(): HasMany
    {
        return $this->hasMany(Prospect::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(ProspectReminder::class);
    }

    public function aiConversations(): HasMany
    {
        return $this->hasMany(AiConversation::class);
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    // ---- Administration web ----------------------------------------------

    /** Rôles autorisés à ouvrir l'espace d'administration web. */
    public const PANEL_ROLES = [Role::SuperAdmin, Role::Admin, Role::SalesManager];

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active
            && $this->hasAnyRole(array_map(fn (Role $r) => $r->value, self::PANEL_ROLES));
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SuperAdmin->value);
    }

    /** Rôle principal (un seul rôle par compte dans CODYNG). */
    public function primaryRole(): ?Role
    {
        $name = $this->roles->first()?->name;

        return $name ? Role::tryFrom($name) : null;
    }

    // ---- Cloisonnement des données --------------------------------------

    public function canSeeAllData(): bool
    {
        return $this->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value]);
    }

    /**
     * Identifiants des utilisateurs dont les données sont visibles.
     *
     * @return list<int>
     */
    public function visibleUserIds(): array
    {
        if ($this->hasRole(Role::SalesManager->value)) {
            return $this->team()->pluck('id')->push($this->id)->all();
        }

        return [$this->id];
    }

    public function canAccessOwnedRecord(int $ownerId): bool
    {
        return $this->canSeeAllData() || in_array($ownerId, $this->visibleUserIds(), true);
    }

    /** Jetons des appareils pour les notifications push (FcmChannel). */
    public function routeNotificationForFcm(): array
    {
        return $this->deviceTokens()->pluck('token')->all();
    }
}
