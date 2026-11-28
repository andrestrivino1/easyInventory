<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Buzón de correo de GoDaddy registrado por el admin (spec 011). La contraseña
 * va cifrada con APP_KEY y nunca se serializa.
 */
class Mailbox extends Model
{
    /** Roles que pueden usar el módulo Correo. */
    public const ROLES = ['admin', 'funcionario', 'asistente_contable'];

    protected $fillable = [
        'email', 'name', 'password', 'imap_host', 'imap_port', 'imap_encryption', 'sent_folder', 'for_everyone', 'active',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'password' => 'encrypted',
        'imap_port' => 'integer',
        'for_everyone' => 'boolean',
        'active' => 'boolean',
    ];

    public function users()
    {
        return $this->belongsToMany(User::class);
    }

    /** Buzones activos que el usuario puede usar: asignados a él o "para todos". */
    public function scopeVisibleTo($query, ?User $user)
    {
        if (! $user || ! in_array($user->rol, self::ROLES, true)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('active', true)
            ->where(fn ($q) => $q->where('for_everyone', true)->orWhereHas('users', fn ($u) => $u->whereKey($user->id)))
            ->orderBy('email');
    }

    public static function visibleTo(?User $user)
    {
        return static::query()->visibleTo($user)->get();
    }

    public function getLabelAttribute(): string
    {
        return $this->name ? "{$this->name} <{$this->email}>" : $this->email;
    }

    /** Configuración para ImapMailbox: lo propio del buzón y, si falta, lo del .env. */
    public function connectionConfig(): array
    {
        return array_merge(config('mailbox'), array_filter([
            'host' => $this->imap_host,
            'port' => $this->imap_port,
            'encryption' => $this->imap_encryption,
            'sent_folder' => $this->sent_folder,
        ], fn ($v) => $v !== null && $v !== ''), [
            'username' => $this->email,
            'password' => $this->password,
        ]);
    }
}
