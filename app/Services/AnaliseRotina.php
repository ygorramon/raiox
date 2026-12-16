<?php

namespace App\Services;

use App\Models\Challenge;
use App\Support\ReferenciaSono;
use Carbon\Carbon;

// Recalcula os intervalos de sono a partir dos horários registrados (desafio tipo 2).
// Os horários são a fonte; classificações gravadas pelo formulário não são usadas.
class AnaliseRotina
{
    // Os campos JSON de rotinas chegam codificados duas vezes
    public static function decodificar($valor)
    {
        $tentativas = 0;
        while (is_string($valor) && $tentativas < 3) {
            $decodificado = json_decode($valor, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return null;
            }
            $valor = $decodificado;
            $tentativas++;
        }

        return $valor;
    }

    public static function hora($valor)
    {
        if (!is_string($valor) || !preg_match('/^(\d{1,2}):(\d{2})/', trim($valor), $m)) {
            return null;
        }

        return str_pad($m[1], 2, '0', STR_PAD_LEFT) . ':' . $m[2];
    }

    public static function dia($rotina, $nascimento)
    {
        $faixa = ReferenciaSono::faixa($nascimento, $rotina->data);
        $sonecas = self::decodificar($rotina->historicoSonecas) ?: [];
        $ritual = self::decodificar($rotina->ritualNoturno) ?: [];
        $despertares = self::decodificar($rotina->historicoDespertares) ?: [];

        $acordou = self::hora($rotina->inicioDia);
        $lista = [];

        foreach (array_values(is_array($sonecas) ? $sonecas : []) as $i => $s) {
            $sinal = self::hora($s['sentiuSono'] ?? null);
            $inicio = self::hora($s['inicio'] ?? null);
            $fim = self::hora($s['termino'] ?? null);
            $tentativa = self::hora($s['inicioTentativa'] ?? null);

            $ateSinal = ReferenciaSono::minutos($acordou, $sinal);
            $sinalAoSono = ReferenciaSono::minutos($sinal, $inicio);
            $duracao = ReferenciaSono::minutos($inicio, $fim);

            $lista[] = (object) [
                'numero' => $i + 1,
                'acordou' => $acordou,
                'sinal' => $sinal,
                'tentativa' => $tentativa,
                'inicio' => $inicio,
                'fim' => $fim,
                'ateSinal' => $ateSinal,
                'sinalAoSono' => $sinalAoSono,
                'sinalAteTentativa' => ReferenciaSono::minutos($sinal, $tentativa),
                'tempoTentativa' => ReferenciaSono::minutos($tentativa, $inicio),
                'janela' => ReferenciaSono::minutos($acordou, $inicio),
                'duracao' => $duracao,
                'avalSinal' => $faixa ? ReferenciaSono::comparar($ateSinal, $faixa->sinalMin, $faixa->sinalMax) : null,
                'avalSinalAoSono' => $faixa ? ReferenciaSono::comparar($sinalAoSono, null, $faixa->sinalAoSonoMax) : null,
                'curta' => $duracao !== null && $duracao < ReferenciaSono::SONECA_CURTA,
                'codigoInterno' => self::codigo($faixa, $ateSinal, $sinalAoSono),
                'comoAdormeceu' => $s['associacoes']['comoAdormeceu'] ?? [],
                'depoisAdormecer' => $s['associacoes']['depoisAdormecer'] ?? [],
            ];

            // A próxima janela parte do último despertar real
            $acordou = $fim ?: $acordou;
        }

        $noite = null;
        if (is_array($ritual) && !empty($ritual)) {
            $inicioRitual = self::hora($ritual['inicioRitual'] ?? null);
            $sono = self::hora($ritual['sonoNoturno'] ?? null);
            $noite = (object) [
                'acordou' => $acordou,
                'inicioRitual' => $inicioRitual,
                'sono' => $sono,
                'janela' => ReferenciaSono::minutos($acordou, $sono),
                'duracaoRitual' => ReferenciaSono::minutos($inicioRitual, $sono),
                'local' => $ritual['localSono'] ?? null,
            ];
        }

        $listaDespertares = [];
        foreach (array_values(is_array($despertares) ? $despertares : []) as $i => $d) {
            $a = self::hora($d['horaAcordou'] ?? null);
            $b = self::hora($d['horaDormiu'] ?? null);
            $listaDespertares[] = (object) [
                'numero' => $i + 1,
                'acordou' => $a,
                'dormiu' => $b,
                'duracao' => ReferenciaSono::minutos($a, $b),
                'formasVolta' => $d['formasVolta'] ?? [],
            ];
        }

        $duracoes = array_filter(array_map(function ($s) {
            return $s->duracao;
        }, $lista), function ($v) {
            return $v !== null;
        });

        return (object) [
            'day' => $rotina->day,
            'data' => $rotina->data,
            'faixa' => $faixa,
            'inicioDia' => self::hora($rotina->inicioDia),
            'sonecas' => $lista,
            'totalSonecas' => array_sum($duracoes),
            'noite' => $noite,
            'despertares' => $listaDespertares,
            'observacoes' => $rotina->observacoes,
        ];
    }

    public static function semana(Challenge $challenge)
    {
        $nascimento = optional($challenge->client)->birthBaby;
        $dias = [];
        foreach ($challenge->rotinas()->orderBy('day')->get() as $rotina) {
            $dias[] = self::dia($rotina, $nascimento);
        }

        $sonecas = [];
        foreach ($dias as $d) {
            $sonecas = array_merge($sonecas, $d->sonecas);
        }

        $ateSinal = self::valores($sonecas, 'ateSinal');
        $sinalAoSono = self::valores($sonecas, 'sinalAoSono');
        $inicios = array_filter(array_map(function ($d) {
            return ReferenciaSono::paraMinutos($d->inicioDia);
        }, $dias), function ($v) {
            return $v !== null;
        });

        $ultimaData = count($dias) ? end($dias)->data : null;
        $faixa = ReferenciaSono::faixa($nascimento, $ultimaData);

        return (object) [
            'faixa' => $faixa,
            'dias' => $dias,
            'qtdSonecas' => count($sonecas),
            'qtdCurtas' => count(array_filter($sonecas, function ($s) {
                return $s->curta;
            })),
            'medianaAteSinal' => self::mediana($ateSinal),
            'medianaSinalAoSono' => self::mediana($sinalAoSono),
            'sinalAcima' => count(array_filter($sonecas, function ($s) {
                return $s->avalSinal === 'acima';
            })),
            'sinalAoSonoAcima' => count(array_filter($sonecas, function ($s) {
                return $s->avalSinalAoSono === 'acima';
            })),
            'diasAntesDas6' => count(array_filter($inicios, function ($m) {
                return $m < 6 * 60;
            })),
            'diasDepoisDas8' => count(array_filter($inicios, function ($m) {
                return $m > 8 * 60;
            })),
            'inicioDiaMin' => $inicios ? self::formatar(min($inicios)) : null,
            'inicioDiaMax' => $inicios ? self::formatar(max($inicios)) : null,
            'variacaoInicioDia' => $inicios ? max($inicios) - min($inicios) : null,
            // Quando começar a observar os sinais; sem idade válida não há sugestão numérica
            'observarAPartirDe' => $faixa ? $faixa->sinalMin : null,
        ];
    }

    private static function valores($sonecas, $campo)
    {
        return array_values(array_filter(array_map(function ($s) use ($campo) {
            return $s->$campo;
        }, $sonecas), function ($v) {
            return $v !== null;
        }));
    }

    public static function mediana(array $v)
    {
        if (!$v) {
            return null;
        }
        sort($v);
        $n = count($v);

        return $n % 2 ? $v[intdiv($n, 2)] : (int) round(($v[$n / 2 - 1] + $v[$n / 2]) / 2);
    }

    public static function formatar($minutos)
    {
        return sprintf('%02d:%02d', intdiv($minutos, 60) % 24, $minutos % 60);
    }

    // Código usado só para escolher as recomendações (nunca exibido aos pais)
    public static function codigo($faixa, $ateSinal, $sinalAoSono)
    {
        if (!$faixa || $ateSinal === null || $sinalAoSono === null) {
            return null;
        }

        $janelaMax = $faixa->sinalMax + $faixa->sinalAoSonoMax;
        $janela = $ateSinal + $sinalAoSono;
        $sinalOk = $ateSinal <= $faixa->sinalMax;
        $dormiuRapido = $sinalAoSono <= $faixa->sinalAoSonoMax;

        if ($sinalOk && $dormiuRapido) {
            return '1.1';
        }
        if ($sinalOk) {
            return $janela <= $janelaMax ? '1.2' : '1.3';
        }

        return $janela <= $janelaMax ? '1.4' : '1.5';
    }

    // Texto curto de uma avaliação, sem códigos internos
    public static function rotuloAval($aval)
    {
        return [
            'abaixo' => 'abaixo da referência',
            'dentro' => 'dentro da referência',
            'acima' => 'acima da referência',
        ][$aval] ?? 'sem referência (idade a confirmar)';
    }
}
