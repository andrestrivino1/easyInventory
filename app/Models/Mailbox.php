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
        'email', 'name', 'password', 'imap_host', 'imap_port', 'imap_encryption', 'smtp_host', 'smtp_port', 'smtp_encryption',
        'sent_folder', 'for_everyone', 'active',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'password' => 'encrypted',
        'imap_port' => 'integer',
        'smtp_port' => 'integer',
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
    /** Tiene servidor de salida propio (p. ej. Gmail); si no, se usa el SMTP del .env. */
    public function hasOwnSmtp(): bool
    {
        return trim((string) $this->smtp_host) !== '';
    }

    /** Gmail guarda solo la copia en Enviados al enviar por su SMTP: no se duplica. */
    public function savesSentCopyItself(): bool
    {
        return $this->hasOwnSmtp() && str_contains(strtolower($this->smtp_host), 'gmail.com');
    }

    /** Servidor de salida que se usa, para mostrarlo en la prueba de conexión. */
    public function smtpLabel(): string
    {
        return $this->hasOwnSmtp()
            ? $this->smtp_host . ':' . ($this->smtp_port ?: 465)
            : config('mail.mailers.smtp.host') . ':' . config('mail.mailers.smtp.port');
    }

    /**
     * Mailer con el que se envía como este buzón: su propio SMTP con su correo y
     * contraseña, o el mailer por defecto del .env.
     */
    public function mailer(): \Illuminate\Contracts\Mail\Mailer
    {
        if (! $this->hasOwnSmtp()) {
            return \Illuminate\Support\Facades\Mail::mailer();
        }

        $name = 'mailbox_' . $this->id;
        // Si ya está definido (p. ej. en las pruebas, con transporte "array"), se respeta.
        if (! config()->has("mail.mailers.{$name}")) {
            config(["mail.mailers.{$name}" => [
                'transport' => 'smtp',
                'host' => $this->smtp_host,
                'port' => $this->smtp_port ?: 465,
                'encryption' => $this->smtp_encryption ?: 'ssl',
                'username' => $this->email,
                'password' => $this->password,
                'timeout' => 30,
            ]]);
        }

        return \Illuminate\Support\Facades\Mail::mailer($name);
    }
}
