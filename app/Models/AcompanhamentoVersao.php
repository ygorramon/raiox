<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcompanhamentoVersao extends Model
{
    protected $table = 'acompanhamento_versoes';

    protected $fillable = ['acompanhamento_id', 'tipo', 'ref', 'dados', 'autor'];

    protected $casts = ['dados' => 'array'];

    public function acompanhamento()
    {
        return $this->belongsTo(Acompanhamento::class);
    }
}
