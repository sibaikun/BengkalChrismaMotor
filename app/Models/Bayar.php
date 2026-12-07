<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Bayar extends Model
{
    protected $table = 'bayar';

    protected $fillable = [
        'nota_id', 'kode', 'metode', 'status', 'jumlah', 'snap_token', 'dibayar_pada',

    ];

    protected $casts = [
    'dibayar_pada' => 'datetime',
    ];

    public function nota()
    {
        return $this->belongsTo(Nota::class);
    }
}