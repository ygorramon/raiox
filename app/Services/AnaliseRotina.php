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

            // Item 15: com retomada, conta só o sono (a pausa acordado fica de fora)
            $acordar = isset($s['acordar']) && is_array($s['acordar']) ? $s['acordar'] : null;
            $primeiro = self::hora($s['primeiroDespertar'] ?? null);
            $retomada = $acordar ? self::hora($acordar['retomada'] ?? null) : null;
            $prolongada = $acordar && !empty($acordar['prolongada']) && $primeiro && $retomada;
            $primeiroSono = $prolongada ? ReferenciaSono::minutos($inicio, $primeiro) : $duracao;
            $pausa = $prolongada ? ReferenciaSono::minutos($primeiro, $retomada) : null;
            if ($prolongada) {
                $segundo = ReferenciaSono::minutos($retomada, $fim);
                $duracao = $primeiroSono !== null && $segundo !== null ? $primeiroSono + $segundo : null;
            }
            $assoc = isset($s['associacoes']) && is_array($s['associacoes']) ? $s['associacoes'] : [];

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
                'comoAdormeceu' => $assoc['comoAdormeceu'] ?? [],
                'depoisAdormecer' => $assoc['depoisAdormecer'] ?? [],
                // Perguntas novas (itens 13 a 17); ausentes nos registros antigos
                'tentativas' => $assoc['tentativas'] ?? null,
                'desfecho' => $assoc['desfecho'] ?? null,
                'sucao' => $assoc['sucao'] ?? null,
                'quarto' => $assoc['quarto'] ?? null,
                'adormeceuEm' => $assoc['adormeceuEm'] ?? null,
                'continuouEm' => $assoc['continuouEm'] ?? null,
                'transferencia' => $assoc['transferencia'] ?? null,
                'acordar' => $acordar,
                'primeiroDespertar' => $prolongada ? $primeiro : null,
                'primeiroSono' => $primeiroSono,
                'pausa' => $pausa,
                'prolongada' => (bool) $prolongada,
                'extras' => isset($s['extras']) && is_array($s['extras']) ? $s['extras'] : [],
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
                'associacoes' => isset($ritual['associacoes']) && is_array($ritual['associacoes']) ? $ritual['associacoes'] : null,
                // Preenchidos em semana(), com a manhã seguinte
                'fim' => null,
                'duracao' => null,
                'sonoEfetivo' => null,
                'incompleta' => true,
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
                'tentativas' => $d['tentativas'] ?? null,
                'desfecho' => $d['desfecho'] ?? null,
            ];
        }

        $duracoes = array_filter(array_map(function ($s) {
            return $s->duracao;
        }, $lista), function ($v) {
            return $v !== null;
        });

        $resumo = self::decodificar($rotina->resumo) ?: [];
        $resumo = is_array($resumo) ? $resumo : [];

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
            // Item 16: "completa", "parcial", "desconhecida" ou null (registro antigo)
            'coberturaNoite' => $resumo['noite']['cobertura'] ?? null,
            // "registrados", "nenhum_observado", "nao_registrados", "nao_sei" ou null (sem resposta)
            'despertaresInfo' => $resumo['noite']['despertares'] ?? ($listaDespertares ? 'registrados' : null),
            // Item 17: dia fora do comum
            'atipico' => isset($resumo['atipico']) && is_array($resumo['atipico']) ? $resumo['atipico'] : null,
        ];
    }

    public static function semana(Challenge $challenge)
    {
        $nascimento = optional($challenge->client)->birthBaby;
        $dias = [];
        // Um dia reenviado pode ter mais de uma linha: vale a mais recente
        $rotinas = $challenge->rotinas()->orderBy('day')->orderBy('id')->get()->keyBy('day');
        foreach ($rotinas as $rotina) {
            $dias[] = self::dia($rotina, $nascimento);
        }

        // Item 16: a noite de cada dia fecha com o início do dia seguinte;
        // a do último dia, com a manhã informada no envio
        foreach ($dias as $i => $d) {
            if (!$d->noite) {
                continue;
            }
            $proximo = $dias[$i + 1] ?? null;
            $fim = null;
            if ($proximo && $proximo->day == $d->day + 1) {
                $fim = $proximo->inicioDia;
            } elseif (!$proximo && $d->day == 7) {
                $fim = self::hora($challenge->manha_final);
            }
            $d->noite->fim = $fim;
            $d->noite->duracao = ReferenciaSono::minutos($d->noite->sono, $fim);
            if ($d->noite->duracao !== null) {
                $acordado = array_sum(array_filter(array_map(function ($x) {
                    return $x->duracao;
                }, $d->despertares)));
                $d->noite->sonoEfetivo = max(0, $d->noite->duracao - $acordado);
            }
            $d->noite->incompleta = $d->noite->duracao === null
                || in_array($d->coberturaNoite, ['parcial', 'desconhecida'], true);
        }

        $sonecas = [];
        foreach ($dias as $d) {
            $sonecas = array_merge($sonecas, $d->sonecas);
        }

        // Item 14: só conta tentativa de passagem com resultado conhecido
        $passagens = [];
        foreach ($dias as $d) {
            $locais = array_map(function ($s) {
                return $s->transferencia;
            }, $d->sonecas);
            if ($d->noite && $d->noite->associacoes) {
                $locais[] = $d->noite->associacoes['transferencia'] ?? null;
            }
            foreach ($locais as $t) {
                if (is_array($t) && ($t['tentou'] ?? null) === 'sim') {
                    $passagens[] = $t['resultado'] ?? null;
                }
            }
        }
        $conhecidas = array_values(array_filter($passagens, function ($r) {
            return $r && $r !== 'Não sei';
        }));
        $deuCerto = count(array_filter($conhecidas, function ($r) {
            return $r === 'Continuou dormindo';
        }));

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
            'qtdProlongadas' => count(array_filter($sonecas, function ($s) {
                return $s->prolongada;
            })),
            'passagensTentadas' => count($passagens),
            'passagensComResultado' => count($conhecidas),
            'passagensDeramCerto' => $deuCerto,
            'taxaPassagem' => $conhecidas ? (int) round(100 * $deuCerto / count($conhecidas)) : null,
            'noitesIncompletas' => count(array_filter($dias, function ($d) {
                return $d->noite && $d->noite->incompleta;
            })),
            'diasAtipicos' => array_values(array_filter($dias, function ($d) {
                return !empty($d->atipico['atipico']);
            })),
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
            'resumo' => self::resumo($dias, $sonecas),
        ];
    }

    // Contagens únicas da semana, usadas pelo Passo 3, pela prévia e pelo TXT
    public static function resumo(array $dias, array $sonecas)
    {
        $sinal = ['antes' => 0, 'dentro' => 0, 'depois' => 0, 'validos' => 0, 'semRegistro' => 0, 'semReferencia' => 0];
        $sinalAoSono = ['dentro' => 0, 'acima' => 0, 'validos' => 0, 'max' => null];
        foreach ($sonecas as $s) {
            if ($s->ateSinal === null) {
                $sinal['semRegistro']++;
            } elseif ($s->avalSinal === null) {
                $sinal['semReferencia']++;
            } else {
                $sinal['validos']++;
                $sinal[['abaixo' => 'antes', 'dentro' => 'dentro', 'acima' => 'depois'][$s->avalSinal]]++;
            }
            if ($s->sinalAoSono !== null && $s->avalSinalAoSono !== null) {
                $sinalAoSono['validos']++;
                $sinalAoSono[$s->avalSinalAoSono === 'acima' ? 'acima' : 'dentro']++;
            }
        }
        foreach ($dias as $d) {
            if ($d->faixa) {
                $sinalAoSono['max'] = $d->faixa->sinalAoSonoMax;
            }
        }

        // Ritual: só a duração registrada, sem julgar por ela
        $rituais = [];
        foreach ($dias as $d) {
            if ($d->noite && $d->noite->duracaoRitual !== null) {
                $rituais[] = $d->noite->duracaoRitual;
            }
        }
        $ritual = [
            'validos' => count($rituais),
            'abaixo30' => count(array_filter($rituais, function ($v) { return $v < 30; })),
            'igual30' => count(array_filter($rituais, function ($v) { return $v == 30; })),
            'acima30' => count(array_filter($rituais, function ($v) { return $v > 30; })),
            'min' => $rituais ? min($rituais) : null,
            'max' => $rituais ? max($rituais) : null,
            'semRegistro' => count(array_filter($dias, function ($d) { return !$d->noite || $d->noite->duracaoRitual === null; })),
        ];

        // Despertares: todos os episódios, por noite de origem
        $porNoite = [];
        $duracoes = [];
        $semDuracao = 0;
        foreach ($dias as $d) {
            $porNoite[] = (object) [
                'day' => $d->day,
                'qtd' => count($d->despertares),
                'duracoes' => array_map(function ($x) { return $x->duracao; }, $d->despertares),
                'info' => $d->despertaresInfo,
            ];
            foreach ($d->despertares as $x) {
                if ($x->duracao === null) {
                    $semDuracao++;
                } else {
                    $duracoes[] = $x->duracao;
                }
            }
        }
        $total = array_sum(array_map(function ($n) { return $n->qtd; }, $porNoite));
        $ate5 = array_values(array_filter($duracoes, function ($v) { return $v <= 5; }));
        $maiores = [];
        foreach ($porNoite as $n) {
            foreach ($n->duracoes as $v) {
                if ($v !== null && $v > 5) {
                    $maiores[] = $v;
                }
            }
        }
        $comEpisodio = array_filter($porNoite, function ($n) { return $n->qtd > 0; });
        $qtds = array_map(function ($n) { return $n->qtd; }, $comEpisodio);
        $despertares = [
            'total' => $total,
            'noites' => count($porNoite),
            'porNoite' => $porNoite,
            'minutosConhecidos' => array_sum($duracoes),
            'comDuracao' => count($duracoes),
            'semDuracao' => $semDuracao,
            'ate5' => count($ate5),
            'maiores' => $maiores,
            'minPorNoite' => $qtds ? min($qtds) : null,
            'maxPorNoite' => $qtds ? max($qtds) : null,
            'longos' => count(array_filter($duracoes, function ($v) { return $v >= 30; })),
            'noitesSemRegistro' => count(array_filter($porNoite, function ($n) { return $n->qtd === 0; })),
        ];

        // Cobertura: sem resposta conta como "sem confirmação", nunca como completa
        $noites = array_filter($dias, function ($d) { return (bool) $d->noite; });
        $cobertura = ['completas' => 0, 'parciais' => 0, 'semConfirmacao' => 0, 'noites' => count($noites)];
        foreach ($noites as $d) {
            if ($d->coberturaNoite === 'completa') {
                $cobertura['completas']++;
            } elseif ($d->coberturaNoite === 'parcial') {
                $cobertura['parciais']++;
            } else {
                $cobertura['semConfirmacao']++;
            }
        }

        // Registros anteriores às perguntas novas (16/12/2026): lugar e ajuda misturados, passagem não perguntada
        $formatoAntigo = count(array_filter($sonecas, function ($s) { return $s->desfecho === null; }))
            + count(array_filter($noites, function ($d) { return !isset($d->noite->associacoes['desfecho']); }));

        return (object) [
            'sinal' => (object) $sinal,
            'sinalAoSono' => (object) $sinalAoSono,
            'ritual' => (object) $ritual,
            'despertares' => (object) $despertares,
            'cobertura' => (object) $cobertura,
            'registrosFormatoAntigo' => $formatoAntigo,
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
