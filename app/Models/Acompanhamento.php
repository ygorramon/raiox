<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Fase 4: uma rodada de acompanhamento, ligada à versão do plano (página 15 do documento D7)
class Acompanhamento extends Model
{
    protected $fillable = ['challenge_id', 'rodada', 'plano_versao', 'ajuste', 'd0', 'status', 'aberto_por', 'encerrado_por', 'encerrado_em'];

    protected $casts = [
        'd0' => 'array',
        'encerrado_em' => 'datetime',
    ];

    public function challenge()
    {
        return $this->belongsTo(Challenge::class);
    }

    public function noites()
    {
        return $this->hasMany(AcompanhamentoNoite::class)->orderBy('noite');
    }

    public function retornos()
    {
        return $this->hasMany(AcompanhamentoRetorno::class)->orderBy('dia');
    }

    public function versoes()
    {
        return $this->hasMany(AcompanhamentoVersao::class)->orderBy('id');
    }

    public function abertoPor()
    {
        return $this->belongsTo(\App\User::class, 'aberto_por');
    }

    public function aberto()
    {
        return $this->status === 'aberto';
    }
}
