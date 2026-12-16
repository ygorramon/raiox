<?php

namespace App\Support;

use Carbon\Carbon;

// Referências de observação do guia D7 (guia interno, 9ª edição, página 7).
// Única fonte para o formulário do dia, o histórico, os passos, a conclusão e o TXT.
class ReferenciaSono
{
    const VERSAO = 'D7-9ed-p7';

    // Abaixo disso (comparação estrita) a soneca é curta
    const SONECA_CURTA = 40;

    // [idade mínima em meses, idade máxima exclusiva, despertar→sinal mín, máx, sinal→sono máx]
    const FAIXAS = [
        [0, 2, 30, 50, 30, 'Menos de 2 meses'],
        [2, 4, 45, 60, 30, '2 a menos de 4 meses'],
        [4, 6, 70, 90, 30, '4 a menos de 6 meses'],
        [6, 9, 90, 120, 40, '6 a menos de 9 meses'],
        [9, 12, 120, 180, 40, '9 a menos de 12 meses'],
        [12, 18, 180, 210, 60, '12 a menos de 18 meses'],
        [18, 37, 300, 360, 60, '18 a 36 meses'],
    ];

    // Idade em meses completos na data informada; null se não der para confiar no dado
    public static function idadeMeses($nascimento, $data = null)
    {
        if (empty($nascimento)) {
            return null;
        }

        try {
            $nasc = Carbon::parse($nascimento)->startOfDay();
            $ref = $data ? Carbon::parse($data)->startOfDay() : now()->startOfDay();
        } catch (\Exception $e) {
            return null;
        }

        if ($nasc->gt($ref)) {
            return null;
        }

        return $nasc->diffInMonths($ref);
    }

    // Faixa do guia para a idade na data; null quando a idade precisa ser confirmada
    public static function faixa($nascimento, $data = null)
    {
        $meses = self::idadeMeses($nascimento, $data);

        if ($meses === null) {
            return null;
        }

        foreach (self::FAIXAS as $f) {
            if ($meses >= $f[0] && $meses < $f[1]) {
                return (object) [
                    'idadeMeses' => $meses,
                    'descricao' => $f[5],
                    'sinalMin' => $f[2],
                    'sinalMax' => $f[3],
                    'sinalAoSonoMax' => $f[4],
                    'versao' => self::VERSAO,
                ];
            }
        }

        return null;
    }

    // Diferença em minutos entre dois horários HH:MM, atravessando a meia-noite
    public static function minutos($inicio, $fim)
    {
        $a = self::paraMinutos($inicio);
        $b = self::paraMinutos($fim);

        if ($a === null || $b === null) {
            return null;
        }

        return ($b - $a + 1440) % 1440;
    }

    public static function paraMinutos($hora)
    {
        if (!is_string($hora) || !preg_match('/^(\d{1,2}):(\d{2})/', trim($hora), $m)) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    // abaixo | dentro | acima, em relação a um intervalo de referência
    public static function comparar($valor, $min, $max)
    {
        if ($valor === null) {
            return null;
        }
        if ($min !== null && $valor < $min) {
            return 'abaixo';
        }
        if ($max !== null && $valor > $max) {
            return 'acima';
        }

        return 'dentro';
    }
}
