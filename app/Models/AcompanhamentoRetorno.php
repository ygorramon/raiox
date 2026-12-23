<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcompanhamentoRetorno extends Model
{
    protected $fillable = ['acompanhamento_id', 'dia', 'descanso', 'respondido_em', 'decisao', 'decisao_nota', 'decidido_por', 'decidido_em'];

    protected $casts = [
        'descanso' => 'array',
        'respondido_em' => 'datetime',
        'decidido_em' => 'datetime',
    ];

    public function acompanhamento()
    {
        return $this->belongsTo(Acompanhamento::class);
    }

    public function decididoPor()
    {
        return $this->belongsTo(\App\User::class, 'decidido_por');
    }
}
