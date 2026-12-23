<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Versão anterior de um dia do diário (T32): guarda os valores como estavam gravados
class RotinaVersao extends Model
{
    protected $table = 'rotina_versoes';

    protected $fillable = ['rotina_id', 'challenge_id', 'day', 'dados', 'origem', 'complemento_id'];

    protected $casts = ['dados' => 'array'];

    const CAMPOS = [
        'data', 'inicioDia', 'observacoes', 'historicoSonecas', 'ritualNoturno',
        'historicoDespertares', 'resumo', 'idadeBebe', 'tempoAcordadoEsperado',
    ];

    // O dia mudou de fato? (MySQL devolve "07:00:00" para "07:00": não conta como mudança)
    public static function mudou(Rotina $rotina)
    {
        foreach (array_keys($rotina->getDirty()) as $campo) {
            if (!in_array($campo, self::CAMPOS, true)) {
                continue;
            }
            if ($campo === 'inicioDia'
                && substr((string) $rotina->getOriginal($campo), 0, 5) === substr((string) $rotina->getAttributes()[$campo], 0, 5)) {
                continue;
            }

            return true;
        }

        return false;
    }

    // Grava a versão atual do dia antes de alterá-la
    public static function guardar(Rotina $rotina, $origem, $complementoId = null)
    {
        $dados = [];
        foreach (self::CAMPOS as $campo) {
            $dados[$campo] = $rotina->getOriginal($campo);
        }
        $dados['updated_at'] = (string) $rotina->getOriginal('updated_at');

        return self::create([
            'rotina_id' => $rotina->id,
            'challenge_id' => $rotina->challenge_id,
            'day' => (string) $rotina->day,
            'dados' => $dados,
            'origem' => $origem,
            'complemento_id' => $complementoId,
        ]);
    }
}
