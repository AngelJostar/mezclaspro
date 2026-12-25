<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Institucion extends Model
{
    protected $table = 'clientes';

    protected $fillable = [
        'nombre',
        'razon_social',
        'rfc',
        'telefono',
        'is_active',
        'enabled_services',
        'internal_key',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'enabled_services' => 'array',
    ];

    public function hospitals()
    {
        return $this->belongsToMany(Hospital::class, 'cliente_hospital', 'cliente_id', 'hospital_id');
    }

    public function account()
    {
        return $this->hasOne(User::class, 'institution_id');
    }
}
