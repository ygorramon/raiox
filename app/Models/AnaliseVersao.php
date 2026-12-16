<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Histórico de cada rascunho salvo e de cada aprovação da análise pessoal
class AnaliseVersao extends Model
{
    protected $table = 'analise_versoes';

    protected $fillable = ['challenge_id', 'user_id', 'acao', 'texto', 'arquivo', 'arquivo_nome'];

    public function user()
    {
        return $this->belongsTo('App\User');
    }
}
