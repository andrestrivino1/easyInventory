<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Correo de la agencia de aduanas que recibe los documentos para nacionalizar. */
class CustomsAgencyRecipient extends Model
{
    protected $fillable = ['email', 'name'];
}
