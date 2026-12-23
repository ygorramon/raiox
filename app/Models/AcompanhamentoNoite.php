<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcompanhamentoNoite extends Model
{
    protected $fillable = ['acompanhamento_id', 'noite', 'data', 'dados'];

    protected $casts = [
        'dados' => 'array',
        'data' => 'date',
    ];

    public function acompanhamento()
    {
        return $this->belongsTo(Acompanhamento::class);
    }
}
