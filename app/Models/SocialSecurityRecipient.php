<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Correos que reciben la seguridad social de los trabajadores (puertos de Buenaventura). */
class SocialSecurityRecipient extends Model
{
    protected $fillable = ['email', 'name'];
}
