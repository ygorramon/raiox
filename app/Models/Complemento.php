<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Pedido de complemento à família depois do envio (página 8 do documento D7)
class Complemento extends Model
{
    protected $fillable = ['challenge_id', 'user_id', 'itens', 'respostas', 'status', 'respondido_em'];

    protected $casts = [
        'itens' => 'array',
        'respostas' => 'array',
        'respondido_em' => 'datetime',
    ];

    public function challenge()
    {
        return $this->belongsTo(Challenge::class);
    }

    public function user()
    {
        return $this->belongsTo(\App\User::class);
    }

    public function aberto()
    {
        return $this->status === 'aberto';
    }
}
