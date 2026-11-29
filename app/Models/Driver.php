<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Driver extends Model
{
    protected $table = 'drivers';
    public $timestamps = false;
    /** Tipos: conductor (con vehículo) o personal de nómina que no maneja (p. ej. Gheidy). */
    public const KINDS = ['conductor' => 'Conductor', 'personal' => 'Personal (no maneja)'];

    /** Nóminas propias para la seguridad social de los puertos. Vacío = de otra empresa. */
    public const PAYROLLS = ['vidrios_jyp' => 'VIDRIOS JYP SAS', 'pablo_rojas' => 'PABLO ANDRES ROJAS'];

    protected $fillable = [
        'name',
        'kind',
        'payroll',
        'identity',
        'identity_document_path',
        'phone',
        'photo_path',
        'vehicle_plate',
        'vehicle_photo_path',
        'social_security_date',
        'social_security_pdf',
        'vehicle_owner',
        'active',
        'capacity',
    ];

    /**
     * Usuarios "placas" que tienen asignado este conductor.
     */
    public function placasUsers()
    {
        return $this->belongsToMany(User::class, 'user_driver')->withTimestamps();
    }

    /**
     * Check if social security is expired (more than 1 day past expiration date)
     */
    public function isSocialSecurityExpired()
    {
        if (!$this->social_security_date) {
            return false; // Si no hay fecha, no se considera vencida
        }

        $expirationDate = Carbon::parse($this->social_security_date);
        $today = Carbon::today();

        // Se considera vencida si pasó más de 1 día desde la fecha de vencimiento
        return $today->greaterThan($expirationDate);
    }

    /**
     * Scope to get only drivers with valid social security
     */
    public function scopeWithValidSocialSecurity($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('social_security_date')
                ->orWhere('social_security_date', '>=', Carbon::today()->toDateString());
        });
    }

    /**
     * Scope to get active drivers with valid social security
     */
    public function scopeActiveWithValidSocialSecurity($query)
    {
        return $query->where('active', true)
            ->vehicles()
            ->where(function ($q) {
                $q->whereNull('social_security_date')
                    ->orWhere('social_security_date', '>=', Carbon::today()->toDateString());
            });
    }
    /** Solo quienes manejan: el personal de nómina no sale en los selectores de conductor. */
    public function scopeVehicles($query)
    {
        return $query->where(function ($q) {
            $q->where('kind', 'conductor')->orWhereNull('kind');
        });
    }

    public function isPersonal(): bool
    {
        return $this->kind === 'personal';
    }

    public function getPayrollLabelAttribute(): ?string
    {
        return self::PAYROLLS[$this->payroll] ?? null;
    }
}
