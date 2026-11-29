<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cliente de las remisiones (no es un usuario del sistema). */
class RemissionCustomer extends Model
{
    protected $fillable = ['name', 'nit', 'phone', 'address', 'city', 'email', 'rut_path', 'rut_original_name'];

    public function remissions()
    {
        return $this->hasMany(Remission::class);
    }
}
