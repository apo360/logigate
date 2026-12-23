<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Sanctum\HasApiTokens;
use App\Models\Concerns\HasCompanyRoles;
use OwenIt\Auditing\Contracts\Auditable;

class User extends Authenticatable implements Auditable
{
    use HasCompanyRoles;
    use HasApiTokens;
    use HasFactory;
    use HasProfilePhoto;
    use Notifiable;
    use TwoFactorAuthenticatable;
    use \OwenIt\Auditing\Auditable;
    

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'otp',
        'otp_expires_at',
        'otp_verified_at',
        'is_active',
        'is_blocked',
        'password_changed',
        'last_change_password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'profile_photo_url',
    ];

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
            'is_active' => 'boolean',
            'is_blocked' => 'boolean',
            'password_changed' => 'boolean',
            'last_change_password' => 'datetime',
            'honga_disabled_at' => 'datetime',
        ];
    }

    public function hasAnyAppPermission($permissions): bool
    {
        return $this->hasAnyPermission($permissions); // chama o do Spatie
    }

    public function empresas(): BelongsToMany
    {
        return $this->belongsToMany(Empresa::class, 'empresa_users')
            ->withPivot(['id', 'conta', 'role'])
            ->withTimestamps();
    }

    /**
     * Empresa activa validada do actor autenticado, sem fallback de membership.
     */
    public function empresaAtiva(): ?Empresa
    {
        return \App\Support\TenantContext::empresa($this);
    }

    /** Role do utilizador NA empresa indicada. */
    public function roleNaEmpresa(?Empresa $empresa = null): ?string
    {
        $empresa ??= \App\Support\TenantContext::empresa();

        if (! $empresa) {
            return null;
        }

        if (\App\Support\TenantContext::empresaId() !== (int) $empresa->id) {
            return null;
        }
        if (! \App\Support\TenantContext::userBelongsToEmpresa($this, (int) $empresa->id)) {
            return null;
        }
        return $this->getRoleNames()->first();
    }

    public function hasActiveSubscription(): bool
    {
        $empresa = $this->empresaAtiva();

        if (! $empresa) {
            return false;
        }

        // Route dashboard access through the company-level relation so expired
        // records or legacy uppercase values do not bypass subscription checks.
        return $empresa->subscricaoAtiva()->exists();
    }
}
