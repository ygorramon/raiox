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
            $tentativaEstado = $s['tentativaEstado'] ?? null;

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
                'id' => $s['id'] ?? null,
                'numero' => $i + 1,
                // S1 e S2 (Fase 2); ausentes nos registros anteriores
                'sinalInfo' => isset($s['sinal']) && is_array($s['sinal']) ? $s['sinal'] : null,
                'tentativaEstado' => $tentativaEstado,
                'tentativaAproximada' => !empty($s['tentativaAproximada']),
                'tentativaStatus' => self::statusTentativa(array_key_exists('tentativaEstado', $s), $tentativaEstado, $tentativa, $inicio, null),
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
                'id' => $ritual['id'] ?? null,
                'acordou' => $acordou,
                'inicioRitual' => $inicioRitual,
                'sono' => $sono,
                // R1, E2, S1, S2, R4 e A2 (Fase 2); null quando o registro é anterior à pergunta
                'atividade' => self::bloco($ritual, 'atividade'),
                'alimentacao' => self::bloco($ritual, 'alimentacao'),
                'sinalInfo' => self::bloco($ritual, 'sinal'),
                'inicioTentativa' => self::hora($ritual['inicioTentativa'] ?? null),
                'tentativaEstado' => $ritual['tentativaEstado'] ?? null,
                'ninando' => self::bloco($ritual, 'ninando'),
                'trocas' => self::bloco($ritual, 'trocas'),
                'indicadores' => self::indicadores($ritual, $inicioRitual, $sono),
                'janela' => ReferenciaSono::minutos($acordou, $sono),
                'duracaoRitual' => ReferenciaSono::minutos($inicioRitual, $sono),
                'local' => $ritual['localSono'] ?? null,
                'associacoes' => isset($ritual['associacoes']) && is_array($ritual['associacoes']) ? $ritual['associacoes'] : null,
                'complemento' => self::bloco($ritual, 'complemento'),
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
            $desfecho = $d['desfecho'] ?? null;
            $duracaoDesp = ReferenciaSono::minutos($a, $b);
            $listaDespertares[] = (object) [
                'id' => $d['id'] ?? null,
                'numero' => $i + 1,
                'acordou' => $a,
                'dormiu' => $b,
                'duracao' => $duracaoDesp,
                'fimDesconhecido' => !empty($d['fimDesconhecido']),
                'longo' => !empty($d['longo']),
                'formasVolta' => $d['formasVolta'] ?? [],
                'tentativas' => $d['tentativas'] ?? null,
                'desfecho' => $desfecho,
                'ajuda' => self::categoriaAjuda($desfecho ?? ($d['formasVolta'] ?? null)),
                // E1, A3 e E3–E5 (Fase 2)
                'estadoPerguntado' => array_key_exists('estado', $d),
                'estado' => isset($d['estado']) && is_array($d['estado']) ? $d['estado'] : null,
                'sozinha' => $d['sozinha'] ?? null,
                'fome' => $d['fome'] ?? null,
                'temperatura' => $d['temperatura'] ?? null,
                'ambiente' => $d['ambiente'] ?? null,
                'pedeEstado' => !empty($d['longo']) || !empty($d['fimDesconhecido']) || ($duracaoDesp !== null && $duracaoDesp >= 30),
                // Fase 3: horário de preenchimento (separado do horário do fato) e origem das correções
                'registradoEm' => $d['registradoEm'] ?? null,
                'editadoEm' => $d['editadoEm'] ?? null,
                'voltaNaoSabe' => !empty($d['voltaNaoSabe']),
                'complemento' => self::bloco($d, 'complemento'),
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
            // C2 (Fase 2): trecho acompanhado, quem acompanhou e a manhã seguinte
            'coberturaTrecho' => $resumo['noite']['trecho'] ?? null,
            'observador' => $resumo['noite']['observador'] ?? null,
            'acordouDeVez' => self::hora($resumo['noite']['acordouDeVez'] ?? null),
            'saiuDaCama' => self::hora($resumo['noite']['saiuDaCama'] ?? null),
            'complementoNoite' => isset($resumo['noite']) && is_array($resumo['noite']) ? self::bloco($resumo['noite'], 'complemento') : null,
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
            $fim = $fim ?: $d->acordouDeVez;
            $d->noite->fim = $fim;
            $d->noite->duracao = ReferenciaSono::minutos($d->noite->sono, $fim);
            if ($d->noite->duracao !== null) {
                $acordado = array_sum(array_filter(array_map(function ($x) {
                    return $x->duracao;
                }, $d->despertares)));
                $d->noite->sonoEfetivo = max(0, $d->noite->duracao - $acordado);
            }
            $d->noite->incompleta = $d->noite->duracao === null
                || in_array($d->coberturaNoite, ['parcial', 'desconhecida', 'nao_acompanhei', 'nao_lembro'], true);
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
        // T28: ajuda por episódio; T27/E1: volta sem horário e despertares longos sem o estado ao acordar
        $episodios = [];
        foreach ($dias as $d) {
            $episodios = array_merge($episodios, $d->despertares);
        }
        $despertares['comAjuda'] = count(array_filter($episodios, function ($x) { return $x->ajuda === 'com_ajuda'; }));
        $despertares['semAjuda'] = count(array_filter($episodios, function ($x) { return $x->ajuda === 'sem_ajuda'; }));
        $despertares['ajudaDesconhecida'] = count(array_filter($episodios, function ($x) { return $x->ajuda === 'desconhecida'; }));
        $despertares['comDesfecho'] = count(array_filter($episodios, function ($x) { return $x->desfecho !== null; }));
        $despertares['semFim'] = count(array_filter($episodios, function ($x) { return $x->fimDesconhecido; }));
        $despertares['pedemEstado'] = count(array_filter($episodios, function ($x) { return $x->pedeEstado; }));
        $despertares['longosSemEstado'] = count(array_filter($episodios, function ($x) { return $x->pedeEstado && !$x->estado; }));
        $despertares['comEstado'] = count(array_filter($episodios, function ($x) { return (bool) $x->estado; }));
        $despertares['querendoBrincar'] = count(array_filter($episodios, function ($x) {
            return $x->estado && in_array('Querendo brincar', $x->estado['opcoes'] ?? [], true);
        }));

        // R1: movimento do dia (um por dia, junto do ritual)
        $comAtividade = array_filter($dias, function ($d) { return $d->noite && $d->noite->atividade; });
        $atividade = [
            'diasComRegistro' => count(array_filter($comAtividade, function ($d) { return isset($d->noite->atividade['minutos']) && $d->noite->atividade['minutos'] !== null; })),
            'diasNaoSabe' => count(array_filter($comAtividade, function ($d) { return ($d->noite->atividade['medida'] ?? null) === 'nao_sei'; })),
            'diasSemRegistro' => count($dias) - count($comAtividade),
            'igualOuMais' => count(array_filter($comAtividade, function ($d) { return in_array($d->noite->atividade['habitual'] ?? null, ['igual', 'mais'], true); })),
            'menos' => count(array_filter($comAtividade, function ($d) { return ($d->noite->atividade['habitual'] ?? null) === 'menos'; })),
        ];

        // Quatro indicadores, um por noite, na ordem dos dias
        $indicadores = [];
        foreach ($dias as $d) {
            if ($d->noite) {
                $indicadores[] = (object) ['day' => $d->day, 'ind' => $d->noite->indicadores];
            }
        }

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
            'atividade' => (object) $atividade,
            'indicadores' => $indicadores,
            'registrosFormatoAntigo' => $formatoAntigo,
        ];
    }

    // Bloco novo do registro; null quando a pergunta ainda não existia
    private static function bloco($origem, $chave)
    {
        return isset($origem[$chave]) && is_array($origem[$chave]) ? $origem[$chave] : null;
    }

    // Episódio com ajuda, sem ajuda ou com ajuda desconhecida (T28)
    public static function categoriaAjuda($desfecho)
    {
        if (!is_array($desfecho) || !$desfecho) {
            return 'desconhecida';
        }
        if (in_array('Não sei', $desfecho, true)) {
            return 'desconhecida';
        }
        if (in_array('Sem ajuda', $desfecho, true) || in_array('Sozinho', $desfecho, true)) {
            return 'sem_ajuda';
        }

        return 'com_ajuda';
    }

    // Indicador 4 (tempo de tentativa): do início da primeira ajuda ao sono
    public static function statusTentativa($perguntado, $estado, $tentativa, $sono, $duracaoRitual)
    {
        if (!$perguntado) {
            return (object) ['status' => $tentativa ? 'calculado' : 'nao_perguntado', 'valor' => $tentativa ? ReferenciaSono::minutos($tentativa, $sono) : null];
        }
        if ($estado === 'sem_ajuda') {
            return (object) ['status' => 'nao_se_aplica', 'valor' => null];
        }
        if ($estado === 'nao_sei') {
            return (object) ['status' => 'nao_sei', 'valor' => null];
        }
        if (!$tentativa || !$sono) {
            return (object) ['status' => 'sem_resposta', 'valor' => null];
        }
        $min = ReferenciaSono::minutos($tentativa, $sono);
        // Ajuda antes do ritual ou depois do sono: pede revisão antes de calcular
        if ($min === null || ($duracaoRitual !== null && $min > $duracaoRitual) || ($duracaoRitual === null && $min > 240)) {
            return (object) ['status' => 'revisar', 'valor' => null, 'informado' => $min];
        }

        return (object) ['status' => 'calculado', 'valor' => $min];
    }

    // Quatro indicadores do início da noite (página 6). Ausência e zero confirmado ficam separados.
    public static function indicadores(array $ritual, $inicioRitual, $sono)
    {
        $duracao = ReferenciaSono::minutos($inicioRitual, $sono);
        $ritualInd = (object) [
            'status' => $duracao !== null ? 'calculado' : 'nao_calculado',
            'valor' => $duracao,
            'motivo' => $duracao !== null ? null : (!$inicioRitual ? 'falta o início do ritual' : 'falta o horário do sono'),
        ];

        $n = $ritual['ninando'] ?? null;
        if (!is_array($n)) {
            $ninando = (object) ['status' => 'nao_perguntado', 'valor' => null, 'fonte' => null];
        } elseif (($n['modo'] ?? null) === 'nao_ninou') {
            $ninando = (object) ['status' => 'zero_confirmado', 'valor' => 0, 'fonte' => 'família informou que não ninou'];
        } elseif (($n['modo'] ?? null) === 'nao_sei') {
            $ninando = (object) ['status' => 'nao_sei', 'valor' => null, 'fonte' => null];
        } else {
            $valor = isset($n['minutos']) && is_numeric($n['minutos']) ? (int) $n['minutos'] : null;
            $fonte = ($n['modo'] ?? null) === 'trechos' ? 'soma dos trechos' : 'total ' . (($n['medida'] ?? null) === 'estimado' ? 'estimado' : 'contado');
            $status = $valor === null ? 'sem_resposta' : 'calculado';
            if ($valor !== null && $duracao !== null && $valor > $duracao) {
                $status = 'conferir';
            }
            $ninando = (object) ['status' => $status, 'valor' => $valor, 'fonte' => $fonte];
        }

        $t = $ritual['trocas'] ?? null;
        if (!is_array($t)) {
            $trocas = (object) ['status' => 'nao_perguntado', 'valor' => null, 'coloBerco' => null, 'bercoColo' => null];
        } elseif (($t['estado'] ?? null) === 'nenhuma') {
            $trocas = (object) ['status' => 'zero_confirmado', 'valor' => 0, 'coloBerco' => 0, 'bercoColo' => 0];
        } elseif (($t['estado'] ?? null) === 'nao_sei') {
            $trocas = (object) ['status' => 'nao_sei', 'valor' => null, 'coloBerco' => null, 'bercoColo' => null];
        } else {
            $cb = isset($t['coloBerco']) && is_numeric($t['coloBerco']) ? (int) $t['coloBerco'] : null;
            $bc = isset($t['bercoColo']) && is_numeric($t['bercoColo']) ? (int) $t['bercoColo'] : null;
            $total = isset($t['total']) && is_numeric($t['total']) ? (int) $t['total'] : null;
            if ($cb !== null && $bc !== null) {
                $total = $cb + $bc;
            }
            $trocas = (object) [
                'status' => $total !== null ? 'calculado' : 'parcial',
                'valor' => $total,
                'coloBerco' => $cb,
                'bercoColo' => $bc,
                'soTotal' => $cb === null && $bc === null && $total !== null,
            ];
        }

        $tentativa = self::statusTentativa(
            array_key_exists('tentativaEstado', $ritual),
            $ritual['tentativaEstado'] ?? null,
            self::hora($ritual['inicioTentativa'] ?? null),
            $sono,
            $duracao
        );
        $tentativa->aproximado = !empty($ritual['tentativaAproximada']);

        return (object) ['ritual' => $ritualInd, 'ninando' => $ninando, 'trocas' => $trocas, 'tentativa' => $tentativa];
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
