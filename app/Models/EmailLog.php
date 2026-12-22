<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Correo enviado desde el módulo Correo (spec 010). */
class EmailLog extends Model
{
    protected $fillable = [
        'user_id', 'mailbox_id', 'to', 'cc', 'subject', 'message_id', 'attachments', 'in_reply_to', 'context', 'status', 'error',
    ];

    protected $casts = [
        'attachments' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
