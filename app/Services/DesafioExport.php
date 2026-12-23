<?php

namespace App\Services;

use App\Models\Challenge;
use App\Support\ReferenciaSono;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Gera um texto com tudo o que a mãe informou no desafio, para análise externa.
 */
class DesafioExport
{
    private $linhas = [];

    public function texto(Challenge $challenge)
    {
        $this->linhas = [];
        $client = $challenge->client;
        $referencia = $challenge->sended_at ? Carbon::parse($challenge->sended_at) : now();

        $this->add('DESAFIO DE 7 DIAS - DADOS INFORMADOS PELA MÃE');
        $this->add('Desafio nº ' . $challenge->id . ' | Tipo ' . ($challenge->tipo ?: '-') . ' | Status ' . $challenge->status);
        $this->add('Finalizado pela mãe em: ' . $this->dataHora($challenge->sended_at));
        $this->add('Arquivo gerado em: ' . now()->format('d/m/Y H:i'));

        $this->secao('MÃE');
        $this->campo('Nome', $client->name);
        $this->campo('E-mail', $client->email);
        $this->campo('Turma/produto', $client->class);

        $this->secao('BEBÊ');
        $this->campo('Nome', $client->nameBaby);
        $this->campo('Como a família chama o bebê', $client->nome_chamado ?: 'não confirmado (usar "seu bebê")');
        $this->campo('Sexo', $client->sexBaby);
        $this->campo('Data de nascimento', $this->data($client->birthBaby));
        $this->campo('Idade quando o desafio foi enviado', $this->idade($client->birthBaby, $referencia));

        if ($challenge->tipo == 2) {
            // Item 10: abre a análise com o pedido da família
            $this->secao('PRIORIDADES DA FAMÍLIA');
            $p = $challenge->prioridades ?: [];
            foreach (Challenge::PERGUNTAS_PRIORIDADE as $chave => $pergunta) {
                $this->campo($pergunta, $p[$chave] ?? null);
            }
            $this->estrategias($challenge);
        }

        $this->secao('INTRODUÇÃO');
        $this->campo('Consegue observar os sinais de sono', $this->simNao($challenge->percebe_sono));
        $this->campo('Tempo médio até COMEÇAR a sentir sono', $this->tempoSono($challenge, $client, $referencia));

        $this->secao('ROTINA DOS 7 DIAS');
        if ($challenge->tipo == 2) {
            $this->rotinasTipo2($challenge);
            $this->hipoteses($challenge);
            $this->complementos($challenge);
        } else {
            $this->rotinasTipo1($challenge);
        }
        $this->acompanhamentos($challenge);

        if ($formulario = $challenge->formulario()->first()) {
            $atributos = $formulario->getAttributes();
            $automaticos = array_filter($atributos, function ($chave) {
                return preg_match('/^ajustes?_|_ajuste$|^conclusao/', $chave) || $chave === 'comentarios';
            }, ARRAY_FILTER_USE_KEY);

            $this->secao('QUESTIONÁRIO - RESPOSTAS DA FAMÍLIA (PASSOS 2, 3 E 4)');
            $this->atributos(array_diff_key($atributos, $automaticos));

            $this->secao('QUESTIONÁRIO - TEXTOS AUTOMÁTICOS MOSTRADOS À FAMÍLIA');
            $this->atributos($automaticos);
        }

        if ($form = $challenge->form()->first()) {
            $this->secao('QUESTIONÁRIO (FORMULÁRIO ANTIGO)');
            $this->atributos($form->getAttributes());
        }

        return implode("\n", $this->linhas) . "\n";
    }

    private function rotinasTipo1(Challenge $challenge)
    {
        $analyzes = $challenge->analyzes()->with(['naps', 'rituals', 'wakes'])->get()
            ->sortBy(function ($analyze) {
                return (int) $analyze->day;
            });

        if ($analyzes->isEmpty()) {
            $this->add('Nenhum dia preenchido.');
        }

        foreach ($analyzes as $analyze) {
            $this->add('');
            $this->add('--- Dia ' . $analyze->day . ' (' . $this->data($analyze->date) . ') ---');
            $this->campo('Acordou às', $this->hora($analyze->timeWokeUp));
            $this->campo('Efeito vulcão', $this->simNao($analyze->volcanicEffect));
            $this->campo('Observações', $analyze->observacoes);

            $this->add('Sonecas:');
            foreach ($analyze->naps->sortBy('number') as $nap) {
                $this->add('  Soneca ' . $nap->number
                    . ': sinal de sono ' . $this->hora($nap->signalSlept)
                    . ' | dormiu ' . $this->hora($nap->timeSlept)
                    . ' | acordou ' . $this->hora($nap->timeWokeUp)
                    . ' | duração ' . $nap->duration . ' min'
                    . ' | tempo acordado antes ' . $nap->window . ' min'
                    . ' | do sinal de sono até dormir ' . $nap->windowSignalSlept . ' min'
                    . ($nap->onde_dormiu ? ' | onde dormiu: ' . $nap->onde_dormiu : '')
                    . ' | prolongada: ' . $this->simNao($nap->prolongada));
            }
            if ($analyze->naps->isEmpty()) {
                $this->add('  Nenhuma soneca registrada.');
            }

            foreach ($analyze->rituals as $ritual) {
                $this->add('Ritual noturno: sinal de sono ' . $this->hora($ritual->signalSlept)
                    . ' | início ' . $this->hora($ritual->start)
                    . ' | fim (dormiu) ' . $this->hora($ritual->end)
                    . ' | duração ' . $ritual->duration . ' min'
                    . ' | tempo acordado antes ' . $ritual->window . ' min'
                    . ' | do sinal de sono até o início ' . $ritual->windowSignalSlept . ' min');
            }

            $this->add('Despertares noturnos:');
            foreach ($analyze->wakes->sortBy('number') as $wake) {
                $this->add('  Despertar ' . $wake->number
                    . ': acordou ' . $this->hora($wake->timeWokeUp)
                    . ' | voltou a dormir ' . $this->hora($wake->timeSlept)
                    . ' | duração ' . $wake->duration . ' min'
                    . ' | como voltou a dormir: ' . $wake->sleepingMode);
            }
            if ($analyze->wakes->isEmpty()) {
                $this->add('  Nenhum despertar registrado.');
            }
        }
    }

    private function rotinasTipo2(Challenge $challenge)
    {
        $semana = AnaliseRotina::semana($challenge);

        if (!$semana->dias) {
            $this->add('Nenhum dia preenchido.');
            return;
        }

        $this->add('Indicadores calculados pela plataforma a partir dos horários (regra ' . ReferenciaSono::VERSAO . '):');
        if ($semana->faixa) {
            $this->add('  Referência para ' . $semana->faixa->idadeMeses . ' meses (' . $semana->faixa->descricao . '): do despertar ao primeiro sinal '
                . $semana->faixa->sinalMin . ' a ' . $semana->faixa->sinalMax . ' min; do sinal ao sono até ' . $semana->faixa->sinalAoSonoMax . ' min.');
        } else {
            $this->add('  Idade do bebê a confirmar: sem referência válida para comparação.');
        }
        $this->add('  Dias registrados: ' . count($semana->dias) . ' | sonecas: ' . $semana->qtdSonecas
            . ' | sonecas abaixo de ' . ReferenciaSono::SONECA_CURTA . ' min: ' . $semana->qtdCurtas);
        $this->add('  Mediana do despertar ao primeiro sinal: ' . $this->min($semana->medianaAteSinal)
            . ' | mediana do sinal ao sono: ' . $this->min($semana->medianaSinalAoSono));
        $this->add('  Sonecas com primeiro sinal acima da referência: ' . $semana->sinalAcima
            . ' | com sinal ao sono acima da referência: ' . $semana->sinalAoSonoAcima);
        $this->add('  Sonecas prolongadas (voltou a dormir depois de acordar): ' . $semana->qtdProlongadas);
        $this->add('  Passagens para o berço/cama tentadas: ' . $semana->passagensTentadas
            . ' | com resultado conhecido: ' . $semana->passagensComResultado
            . ' | continuou dormindo: ' . $semana->passagensDeramCerto
            . ($semana->taxaPassagem !== null ? ' (' . $semana->taxaPassagem . '%)' : ''));
        $r = $semana->resumo;
        $c = $r->cobertura;
        $this->add('  Cobertura das noites: ' . $c->completas . ' completas confirmadas | ' . $c->parciais . ' parciais | '
            . $c->semConfirmacao . ' sem confirmação (de ' . $c->noites . ' noites com ritual registrado)');
        $this->add('  Noites sem a manhã seguinte (duração da noite não calculada): ' . count(array_filter($semana->dias, function ($d) {
            return $d->noite && $d->noite->duracao === null;
        })));
        $this->add('  Primeiro sinal x faixa da idade: ' . $r->sinal->antes . ' antes | ' . $r->sinal->dentro . ' dentro | ' . $r->sinal->depois
            . ' depois (de ' . $r->sinal->validos . ' sonecas com registro válido; ' . $r->sinal->semRegistro . ' sem registro)');
        $this->add('  Do sinal ao sono: ' . $r->sinalAoSono->dentro . ' dentro do limite | ' . $r->sinalAoSono->acima . ' acima (de ' . $r->sinalAoSono->validos . ')');
        $this->add('  Duração do ritual: ' . $r->ritual->abaixo30 . ' abaixo de 30 min | ' . $r->ritual->igual30 . ' iguais a 30 | ' . $r->ritual->acima30
            . ' acima de 30 (de ' . $r->ritual->validos . ' noites com horário; ' . $r->ritual->semRegistro . ' sem registro)'
            . ($r->ritual->validos ? ' | de ' . $r->ritual->min . ' a ' . $r->ritual->max . ' min' : ''));
        $d = $r->despertares;
        $this->add('  Despertares: ' . $d->total . ' registros em ' . $d->noites . ' noites | por noite: '
            . implode(', ', array_map(function ($n) {
                return 'D' . $n->day . '=' . $n->qtd;
            }, $d->porNoite))
            . ' | minutos somados: ' . $d->minutosConhecidos . ' (' . $d->comDuracao . ' com duração; ' . $d->semDuracao . ' sem)'
            . ' | até 5 min: ' . $d->ate5 . ' | 30 min ou mais: ' . $d->longos
            . ($d->maiores ? ' | acima de 5 min: ' . implode(', ', $d->maiores) . ' min' : ''));
        $this->add('  Ajuda nos despertares: ' . $d->comAjuda . ' com ajuda | ' . $d->semAjuda . ' sem ajuda | ' . $d->ajudaDesconhecida . ' com ajuda desconhecida');
        $this->add('  Despertares sem horário de volta: ' . $d->semFim
            . ' | longos (30 min ou mais, marcados como longos ou sem fim) sem o estado ao acordar: ' . $d->longosSemEstado . ' de ' . $d->pedemEstado);
        $at = $r->atividade;
        $this->add('  Movimento do dia (R1): ' . $at->diasComRegistro . ' dias com minutos | ' . $at->diasNaoSabe . ' "não sei" | '
            . $at->diasSemRegistro . ' sem registro');
        $this->add('  Para o revisor - hipótese de pouca atividade (sem conclusão automática): dias com movimento igual ou maior que o habitual: '
            . $at->igualOuMais . ' | menor: ' . $at->menos . ' | despertares de 30 min ou mais: ' . $d->longos
            . ' | com "querendo brincar": ' . $d->querendoBrincar . ' | dias sem registro de movimento: ' . $at->diasSemRegistro);
        if ($r->indicadores) {
            $this->add('  Quatro indicadores do início da noite (ritual | ninando | trocas | tentativa):');
            foreach ($r->indicadores as $item) {
                $i = $item->ind;
                $this->add('    D' . $item->day . ': ' . $this->indRitual($i->ritual) . ' | ' . $this->indNinando($i->ninando)
                    . ' | ' . $this->indTrocas($i->trocas) . ' | ' . $this->indTentativa($i->tentativa));
            }
            $this->validosIndicadores($r->indicadores);
        }
        if ($r->registrosFormatoAntigo) {
            $this->add('  Registros no formato antigo (antes de 16/12/2026): ' . $r->registrosFormatoAntigo
                . '. Neles, lugar e ajuda vinham juntos e a passagem para o berço não era perguntada: não contam como zero passagens.');
        }
        if ($semana->diasAtipicos) {
            $this->add('  Dias fora do comum: ' . implode('; ', array_map(function ($d) {
                return 'Dia ' . $d->day . ' (' . ($d->atipico['motivo'] ?? 'motivo não informado')
                    . (!empty($d->atipico['detalhe']) ? ': ' . $d->atipico['detalhe'] : '') . ')';
            }, $semana->diasAtipicos)));
        }
        if ($semana->inicioDiaMin) {
            $this->add('  Início do dia entre ' . $semana->inicioDiaMin . ' e ' . $semana->inicioDiaMax
                . ' (variação de ' . $semana->variacaoInicioDia . ' min) | antes das 06h: ' . $semana->diasAntesDas6
                . ' | depois das 08h: ' . $semana->diasDepoisDas8);
        }
        $textos = TextosSemana::todos($semana);
        $this->add('');
        $this->add('Frases da prévia (mesma regra das telas):');
        foreach (['sinais', 'sinalAoSono', 'ritual', 'despertares', 'cobertura'] as $k) {
            if ($textos->$k) {
                $this->add('  - ' . $textos->$k);
            }
        }

        $rotinas = $challenge->rotinas()->get()->keyBy('day');
        $versoes = $challenge->rotinaVersoes()->get()->groupBy(function ($v) {
            return (string) $v->day;
        });

        foreach ($semana->dias as $dia) {
            $this->add('');
            $this->add('--- Dia ' . $dia->day . ' (' . $this->data($dia->data) . ') ---');
            $nv = $versoes->get((string) $dia->day);
            if ($nv) {
                $this->add('Versões anteriores deste dia guardadas: ' . $nv->count() . ' (' . implode('; ', $nv->map(function ($v) {
                    return $v->created_at->format('d/m H:i') . ', ' . ($v->origem === 'complemento' ? 'antes do complemento nº ' . $v->complemento_id : 'antes do reenvio pela família');
                })->all()) . '). Os valores abaixo são os atuais.');
            }
            $this->campo('Idade do bebê na data', $dia->faixa ? $dia->faixa->idadeMeses . ' meses' : 'a confirmar');
            $this->campo('Início do dia', $dia->inicioDia);
            $this->campo('Observações da família', $dia->observacoes);
            if ($dia->atipico !== null) {
                $this->campo('Dia fora do comum', !empty($dia->atipico['atipico'])
                    ? 'sim - ' . ($dia->atipico['motivo'] ?? 'motivo não informado') . (!empty($dia->atipico['detalhe']) ? ' (' . $dia->atipico['detalhe'] . ')' : '')
                    : 'não');
            }

            $this->add('Sonecas:');
            foreach ($dia->sonecas as $sn) {
                $this->add('  Soneca ' . $sn->numero . ': acordou ' . $this->ou($sn->acordou)
                    . ' | primeiro sinal ' . $this->ou($sn->sinal)
                    . ($sn->tentativa !== null ? ' | início da tentativa ' . $sn->tentativa : '')
                    . ' | dormiu ' . $this->ou($sn->inicio)
                    . ' | acordou da soneca ' . $this->ou($sn->fim));
                $this->add('    Do despertar ao primeiro sinal: ' . $this->min($sn->ateSinal) . $this->aval($sn->avalSinal));
                $this->add('    Do sinal ao sono: ' . $this->min($sn->sinalAoSono) . $this->aval($sn->avalSinalAoSono));
                if ($sn->sinalInfo !== null || $sn->tentativaEstado !== null) {
                    $this->add('    Identificador: ' . ($sn->id ?: 'D' . $dia->day . '-S' . $sn->numero . ' (posição)'));
                    $this->add('    Primeiro sinal (S1): ' . $this->sinal($sn->sinalInfo));
                    $this->add('    Início da ajuda (S2): ' . $this->inicioAjuda($sn->tentativaStatus, $sn->tentativaEstado, $sn->tentativa, $sn->tentativaAproximada)
                        . ' | tempo de tentativa: ' . $this->indTentativa($sn->tentativaStatus));
                } else {
                    $this->add('    [D' . $dia->day . '-S' . $sn->numero . ': registro anterior às perguntas do tipo de sinal e do início da ajuda (S1, S2): não perguntadas]');
                }
                $this->add('    Janela até adormecer: ' . $this->min($sn->janela));
                $this->add('    Duração (sono efetivo): ' . $this->min($sn->duracao) . ($sn->curta ? ' (abaixo de ' . ReferenciaSono::SONECA_CURTA . ' min)' : ''));
                if ($sn->prolongada) {
                    $this->add('    Soneca prolongada: primeiro sono ' . $this->min($sn->primeiroSono) . ', acordou ' . $sn->primeiroDespertar
                        . ', ficou ' . $this->min($sn->pausa) . ' acordado, voltou a dormir ' . $this->ou($sn->acordar['retomada'] ?? null)
                        . ' e acordou de vez ' . $this->ou($sn->fim));
                }
                if ($sn->desfecho !== null) {
                    $this->adormecer($sn->tentativas, $sn->desfecho, $sn->sucao, '    ');
                    $this->local($sn, '    ');
                    $this->acordar($sn->acordar, '    ');
                    $this->extras($sn->extras, '    ');
                } else {
                    $this->add('    [Formato antigo: lugar e ajuda na mesma lista; passagem para o berço não perguntada]');
                    $this->add('    Como adormeceu (família): ' . $this->lista($sn->comoAdormeceu));
                    $this->add('    Onde continuou dormindo (família): ' . $this->lista($sn->depoisAdormecer));
                }
            }
            if (!$dia->sonecas) {
                $this->add('  Nenhuma soneca registrada.');
            } else {
                $this->add('  Total de sono nas sonecas: ' . $dia->totalSonecas . ' min');
            }

            // Respostas dadas durante o registro de cada soneca, como a família informou
            $brutas = AnaliseRotina::decodificar(optional($rotinas->get($dia->day))->historicoSonecas) ?: [];
            foreach (array_values((array) $brutas) as $i => $bruta) {
                if (!empty($bruta['respostas'])) {
                    $this->add('  Respostas da família na soneca ' . ($i + 1) . ':');
                    $this->estrutura($bruta['respostas'], 2);
                }
            }

            $fase2 = false;
            if ($dia->noite) {
                $n = $dia->noite;
                $this->add('Noite: início do ritual ' . $this->ou($n->inicioRitual) . ' | dormiu ' . $this->ou($n->sono)
                    . ' | duração do ritual ' . $this->min($n->duracaoRitual)
                    . ' | acordado desde a última soneca ' . $this->min($n->janela)
                    . ' | local: ' . $this->ou($n->local ? str_replace('-', ' ', $n->local) : null));
                $fase2 = $n->atividade !== null || $n->sinalInfo !== null || $n->ninando !== null || $n->trocas !== null || $n->tentativaEstado !== null;
                if (!$fase2) {
                    $this->add('  [D' . $dia->day . '-N: registro anterior às perguntas de movimento do dia, sinal, início da ajuda, ninando e trocas (R1, S1, S2, R4, A2): não perguntadas]');
                }
            }
            if ($dia->noite && $fase2) {
                $n = $dia->noite;
                $this->add('  Identificador da noite: ' . ($n->id ?: 'D' . $dia->day . '-N (posição)'));
                $this->origem($n->complemento, '  ');
                $this->add('  Movimento do dia (R1): ' . $this->atividade($n->atividade));
                if ($n->alimentacao) {
                    $aceit = ['menos' => 'menos que o costume', 'igual' => 'como de costume', 'mais' => 'mais que o costume', 'nao_sei' => 'não sabe'];
                    $this->add('  Alimentação do dia (E2): ' . ($aceit[$n->alimentacao['aceitacao'] ?? ''] ?? 'sem resposta')
                        . ' | última refeição ou mamada: ' . $this->ou($n->alimentacao['ultimaRefeicao'] ?? null));
                }
                $this->add('  Primeiro sinal antes do ritual (S1): ' . $this->sinal($n->sinalInfo));
                $i = $n->indicadores;
                $this->add('  Indicadores: ritual ' . $this->indRitual($i->ritual) . ' | ninando ' . $this->indNinando($i->ninando)
                    . ' | trocas ' . $this->indTrocas($i->trocas) . ' | tentativa ' . $this->indTentativa($i->tentativa)
                    . ' (início da ajuda: ' . $this->inicioAjuda($i->tentativa, $n->tentativaEstado, $n->inicioTentativa, $i->tentativa->aproximado ?? false) . ')');
                if ($n->ninando) {
                    if (!empty($n->ninando['trechos'])) {
                        $this->add('    Trechos ninando: ' . implode('; ', array_map(function ($t) {
                            return ($t['inicio'] ?? '?') . '-' . ($t['fim'] ?? '?') . ' (' . $this->min($t['minutos'] ?? null) . ')';
                        }, $n->ninando['trechos'])));
                    }
                    if (!empty($n->ninando['acalmou'])) {
                        $this->add('    O que acalmou ou agitou (família): ' . $n->ninando['acalmou']);
                    }
                }
            }
            if ($dia->noite) {
                $n = $dia->noite;
                if ($n->associacoes && isset($n->associacoes['desfecho'])) {
                    $a = $n->associacoes;
                    $this->adormecer($a['tentativas'] ?? [], $a['desfecho'], $a['sucao'] ?? null, '  ');
                    $this->local((object) $a, '  ');
                }
                $this->add('  Fim da noite (manhã seguinte): ' . $this->ou($n->fim)
                    . ' | duração da noite: ' . $this->min($n->duracao)
                    . ' | sono efetivo (sem os despertares): ' . $this->min($n->sonoEfetivo));
                $cobertura = [
                    'completa' => 'acompanhada a noite toda', 'parcial' => 'acompanhada só em parte', 'desconhecida' => 'não sabe',
                    'nao_acompanhei' => 'não acompanhou', 'nao_lembro' => 'não lembra',
                ];
                $quem = ['mae' => 'mãe', 'pai' => 'pai', 'revezamento' => 'revezamento', 'outra' => 'outra pessoa'];
                $trecho = $dia->coberturaTrecho;
                $this->add('  Cobertura da noite: ' . ($cobertura[$dia->coberturaNoite] ?? 'não informada')
                    . (is_array($trecho) ? ' (trecho: ' . $this->ou($trecho['de'] ?? null) . ' a ' . $this->ou($trecho['ate'] ?? null) . ')' : '')
                    . ($dia->observador ? ' | quem acompanhou: ' . ($quem[$dia->observador] ?? $dia->observador) : '')
                    . ($n->incompleta ? ' | NOITE INCOMPLETA' : ''));
                $this->origem($dia->complementoNoite, '  ');
                if ($dia->acordouDeVez || $dia->saiuDaCama) {
                    $this->add('  Manhã seguinte (família): acordou de vez ' . $this->ou($dia->acordouDeVez) . ' | saiu da cama ' . $this->ou($dia->saiuDaCama));
                }
            }

            $this->add('Despertares noturnos:');
            $ativDia = $dia->noite ? $this->atividade($dia->noite->atividade) : 'sem registro do ritual';
            foreach ($dia->despertares as $d) {
                $this->add('  Despertar ' . $d->numero . ' [' . ($d->id ?: 'D' . $dia->day . '-E' . $d->numero . ', posição') . ', noite do Dia ' . $dia->day . ']: acordou ' . $this->ou($d->acordou)
                    . ' | voltou a dormir ' . ($d->fimDesconhecido ? ($d->voltaNaoSabe ? 'a família não sabe o horário' : 'horário ainda não informado') : $this->ou($d->dormiu))
                    . ' | ' . ($d->duracao === null ? 'duração não calculada' : $this->min($d->duracao))
                    . ($d->longo ? ' | marcado como longo' : '')
                    . ' | como voltou a dormir: ' . $this->lista($d->desfecho ?? $d->formasVolta));
                $ajuda = ['com_ajuda' => 'com ajuda', 'sem_ajuda' => 'sem ajuda', 'desconhecida' => 'ajuda desconhecida'];
                $soz = ['ausencia' => 'ninguém chegou perto', 'presenca' => 'alguém ao lado, sem contato', 'voz' => 'só a voz', 'toque' => 'alguém tocou', 'nao_sei' => 'não sabe se havia alguém'];
                if ($d->estadoPerguntado) {
                    $this->add('    Estado ao acordar (E1): ' . $this->estado($d));
                }
                $this->add('    Ajuda: ' . $ajuda[$d->ajuda] . ($d->sozinha ? ' (' . ($soz[$d->sozinha] ?? $d->sozinha) . ')' : '')
                    . ($d->estadoPerguntado ? '' : ' | estado ao acordar (E1): não perguntado (registro anterior)'));
                if ($d->tentativas) {
                    $this->add('    O que tentaram, em ordem: ' . implode(' → ', $d->tentativas));
                }
                if ($dia->noite && $dia->noite->atividade) {
                    $this->add('    Movimento do dia de origem (R1, Dia ' . $dia->day . '): ' . $ativDia);
                }
                $this->detalhesDespertar($d);
                if ($d->registradoEm || $d->editadoEm) {
                    $this->add('    Preenchido em: ' . $this->dataHora($d->registradoEm) . ($d->editadoEm ? ' | editado em: ' . $this->dataHora($d->editadoEm) : '')
                        . ' (horário do preenchimento, não do despertar)');
                }
                $this->origem($d->complemento, '    ');
            }
            if (!$dia->despertares) {
                $sem = [
                    'nenhum_observado' => 'Nenhum despertar observado (a família confirmou).',
                    'nao_registrados' => 'Houve despertares, mas a família não registrou.',
                    'nao_sei' => 'A família não sabe se houve despertares.',
                ];
                $this->add('  ' . ($sem[$dia->despertaresInfo] ?? 'Nenhum despertar registrado (sem resposta).'));
            }
        }
    }

    // Proveniência: campos que vieram de um complemento, com o número do pedido
    private function origem($marcas, $ind)
    {
        if (!$marcas) {
            return;
        }
        $nomes = [
            'atividade' => 'movimento do dia (R1)', 'inicioTentativa' => 'início da ajuda (S2)', 'cobertura' => 'cobertura da noite (C2)',
            'volta' => 'horário de volta ao sono', 'estado' => 'estado ao acordar (E1)', 'temperatura' => 'peito ou costas (E4)',
        ];
        foreach ($marcas as $campo => $m) {
            $this->add($ind . '[Origem: ' . ($nomes[$campo] ?? $campo) . ' respondido pela família no complemento nº ' . ($m['complemento'] ?? '?')
                . ' em ' . $this->dataHora($m['em'] ?? null) . '; a versão anterior está guardada]');
        }
    }

    // Total válido e itens não calculados de cada indicador (página 8: proveniência)
    private function validosIndicadores(array $indicadores)
    {
        $nomes = ['ritual' => 'Ritual', 'ninando' => 'Ninando', 'trocas' => 'Trocas', 'tentativa' => 'Tentativa'];
        $motivos = [
            'nao_calculado' => 'faltam horários', 'nao_sei' => 'não sabe', 'nao_perguntado' => 'não perguntado',
            'sem_resposta' => 'sem resposta', 'nao_se_aplica' => 'sem ajuda', 'conferir' => 'conferir', 'revisar' => 'revisar', 'parcial' => 'só um sentido',
        ];
        $this->add('  Total válido de cada indicador (zero confirmado conta como válido; os demais não entram em comparações):');
        foreach ($nomes as $k => $nome) {
            $validos = [];
            $fora = [];
            foreach ($indicadores as $item) {
                $i = $item->ind->$k;
                if (in_array($i->status, ['calculado', 'zero_confirmado'], true) && $i->valor !== null) {
                    $validos[] = $i->valor;
                } else {
                    $fora[] = 'D' . $item->day . ' ' . ($motivos[$i->status] ?? $i->status);
                }
            }
            $this->add('    ' . $nome . ': ' . count($validos) . ' de ' . count($indicadores) . ' noites válidas'
                . ($validos ? ' (de ' . min($validos) . ' a ' . max($validos) . ')' : '')
                . ($fora ? ' | não calculados: ' . implode(', ', $fora) : ''));
        }
    }

    // Página 7: dados disponíveis para cada hipótese, sem conclusão automática
    private function hipoteses(Challenge $challenge)
    {
        $semana = AnaliseRotina::semana($challenge);
        if (!$semana->dias) {
            return;
        }
        $f = $challenge->formulario()->first();
        $q = function ($campo) use ($f) {
            $v = $f ? $f->$campo : null;
            return $v === null || $v === '' ? 'sem resposta' : $this->resposta($v);
        };
        $eps = [];
        foreach ($semana->dias as $dia) {
            foreach ($dia->despertares as $d) {
                $eps[] = $d;
            }
        }
        $conta = function ($campo, $chave) use ($eps) {
            $out = [];
            foreach ($eps as $d) {
                $bloco = $d->{$campo};
                $v = is_array($bloco) ? ($bloco[$chave] ?? null) : null;
                // Registros anteriores à Fase 2 não tinham a pergunta
                $k = $v !== null ? $v : ($d->estadoPerguntado ? 'sem resposta' : 'não perguntado');
                $out[$k] = ($out[$k] ?? 0) + 1;
            }
            return $out;
        };
        $fmt = function (array $c, array $nomes, $vazio = 'nenhum despertar') {
            $p = [];
            foreach ($c as $k => $n) {
                $p[] = ($nomes[$k] ?? $k) . ' ' . $n;
            }
            return $p ? implode(', ', $p) : $vazio;
        };
        $estados = [];
        foreach ($eps as $d) {
            foreach ((array) ($d->estado['opcoes'] ?? []) as $o) {
                $estados[$o] = ($estados[$o] ?? 0) + 1;
            }
        }
        $longos = array_filter($eps, function ($d) {
            return $d->pedeEstado;
        });
        $aceit = [];
        foreach ($semana->dias as $dia) {
            if ($dia->noite && is_array($dia->noite->alimentacao)) {
                $k = $dia->noite->alimentacao['aceitacao'] ?? 'sem resposta';
                $aceit[$k] = ($aceit[$k] ?? 0) + 1;
            }
        }
        $amb = ['antes' => [], 'depois' => [], 'incerto' => []];
        $nadaMudou = 0;
        foreach ($eps as $d) {
            if (!is_array($d->ambiente)) {
                continue;
            }
            $nadaMudou += !empty($d->ambiente['nadaMudou']) ? 1 : 0;
            foreach ((array) ($d->ambiente['mudancas'] ?? []) as $k => $v) {
                if (isset($amb[$v])) {
                    $amb[$v][$k] = ($amb[$v][$k] ?? 0) + 1;
                }
            }
        }
        $r = $semana->resumo;
        $d = $r->despertares;

        $this->secao('HIPÓTESES PARA O REVISOR (DADOS PARA CONFERIR, SEM CONCLUSÃO AUTOMÁTICA)');
        $this->add('Episódios na semana: ' . count($eps) . ' (' . count($longos) . ' longos ou sem horário de volta). "Sem resposta" não é "não".');
        $this->add('');
        $this->add('Fome (E2, E3): aceitação alimentar por dia: ' . $fmt($aceit, ['menos' => 'menos que o costume', 'igual' => 'como de costume', 'mais' => 'mais', 'nao_sei' => 'não sabe'], 'sem registro (não perguntado ou sem resposta)')
            . ' | fome no despertar: ' . $fmt($conta('fome', 'estado'), ['houve' => 'houve', 'nao_houve' => 'não houve', 'nao_observei' => 'não observou'])
            . ' | questionário: pediatra avaliou ' . $q('fome_pediatra') . ', peso adequado ' . $q('fome_peso_adequado') . ', ganho de peso ' . $q('fome_ganho_peso') . '.');
        $this->add('Dor ou mal-estar (E1; D3 ainda não coletado no diário): "com desconforto" em ' . ($estados['Com desconforto'] ?? 0) . ' despertares'
            . ' | questionário: dor ' . $q('dor') . ($f && $f->dor_tipos ? ' (' . $f->dor_tipos . ')' : '') . '.');
        $this->add('Telas (D4 ainda não coletado no diário): questionário: ' . $q('telas') . '.');
        $this->add('Frio ou calor (E4): peito ou costas no primeiro contato: ' . $fmt($conta('temperatura', 'tronco'), ['frio' => 'frio', 'confortavel' => 'confortável', 'quente' => 'quente', 'suado' => 'suado', 'nao_conferi' => 'não verificou'])
            . ' | questionário: temperatura do quarto ' . $q('ambiente_temperatura') . '. A temperatura do quarto, sozinha, não informa se a criança sentiu frio ou calor.');
        $nomesAmb = ['luz' => 'claridade', 'barulho' => 'barulho', 'musica' => 'música', 'ruido_branco' => 'ruído branco', 'ventilacao' => 'ventilação'];
        $this->add('Luz ou ruído (E5): mudanças antes do chamado: ' . ($amb['antes'] ? $fmt($amb['antes'], $nomesAmb) : 'nenhuma')
            . ' | só depois do chamado (ex.: luz acesa para atender; não é causa): ' . ($amb['depois'] ? $fmt($amb['depois'], $nomesAmb) : 'nenhuma')
            . ' | momento incerto: ' . ($amb['incerto'] ? $fmt($amb['incerto'], $nomesAmb) : 'nenhuma') . ' | "nada mudou": ' . $nadaMudou . '.');
        $this->add('Salto ou nova habilidade (D1 ainda não coletado no diário): questionário: ' . $q('salto') . ($f && $f->salto_marcos ? ' (' . $f->salto_marcos . ')' : '') . '.');
        $soz = [];
        foreach ($eps as $ep) {
            if ($ep->ajuda === 'sem_ajuda') {
                $k = $ep->sozinha ?: 'sem resposta';
                $soz[$k] = ($soz[$k] ?? 0) + 1;
            }
        }
        $this->add('Separação (A3; D2 ainda não coletado no diário): voltas sem ajuda: '
            . ($soz ? $fmt($soz, ['ausencia' => 'ninguém perto', 'presenca' => 'alguém ao lado sem contato', 'voz' => 'só a voz', 'toque' => 'toque', 'nao_sei' => 'não sabe']) : 'nenhuma')
            . ' | questionário: angústia de separação ' . $q('angustia') . '.');
        $at = $r->atividade;
        $this->add('Pouca atividade (R1, E1): dias com movimento registrado ' . $at->diasComRegistro . ', "não sei" ' . $at->diasNaoSabe . ', sem registro ' . $at->diasSemRegistro
            . ' | igual ou maior que o habitual ' . $at->igualOuMais . ', menor ' . $at->menos
            . ' | estado nos despertares: ' . ($estados ? $fmt($estados, []) : 'sem registro') . '. Distinguir agitação, sonolência e vontade de brincar.');
        $this->add('Exaustão ou horário (S1, S2, R1, R4): primeiro sinal antes/dentro/depois da faixa: ' . $r->sinal->antes . '/' . $r->sinal->dentro . '/' . $r->sinal->depois
            . ' (' . $r->sinal->semRegistro . ' sem registro) | sinal ao sono acima do limite: ' . $r->sinalAoSono->acima
            . ' | dias atípicos: ' . count($semana->diasAtipicos) . ' | ritual ' . ($r->ritual->validos ? 'de ' . $r->ritual->min . ' a ' . $r->ritual->max . ' min' : 'sem horário') . '.');
        $this->add('Associação (C4, S2, R4, A1 a A4): usa ajuda? ' . $d->comAjuda . ' de ' . $d->total . ' despertares com ajuda (' . $d->semAjuda . ' sem, ' . $d->ajudaDesconhecida . ' desconhecida)'
            . ' | precisa em todas as voltas? ' . ($d->total ? ($d->comAjuda === $d->total ? 'sim, em todas as registradas' : 'não em todas') : 'sem despertares')
            . ' | incomoda a família? questionário: ' . $q('associacao_incomoda')
            . ' | C4: ' . ($challenge->historico_estrategias ? count($challenge->historico_estrategias['estrategias'] ?? []) . ' estratégia(s) já tentada(s), ver acima' : 'sem resposta') . '.');
        $this->add('Se a família citou outra hipótese no texto livre ou no estado ao acordar ("Outra"), registre relato, episódio, indícios e decisão do revisor.');
    }

    // Página 8: pedidos de complemento, respostas e versões anteriores
    // Fase 4: semana em que a família testou o plano, separada do diário inicial
    private function acompanhamentos(Challenge $challenge)
    {
        $lista = $challenge->acompanhamentos()->with('noites', 'retornos', 'versoes')->get();
        if ($lista->isEmpty()) {
            return;
        }
        $usuarios = \App\User::pluck('name', 'id');
        $this->secao('ACOMPANHAMENTO DO PLANO (FICHA BREVE) - SEMANA DE TESTE, SEPARADA DO DIÁRIO INICIAL');
        $this->add('Os 7 dias acima são o diário inicial. Abaixo estão as noites em que a família testou o plano; nenhum horário é herdado de um período para o outro.');
        foreach ($lista as $a) {
            $this->add('');
            $this->add('-- Rodada ' . $a->rodada . ' | plano ' . $a->plano_versao . ' | aberta em ' . $a->created_at->format('d/m/Y H:i')
                . ' por ' . ($usuarios[$a->aberto_por] ?? '?') . ' | '
                . ($a->aberto() ? 'aberta' : 'encerrada' . ($a->encerrado_em ? ' em ' . $a->encerrado_em->format('d/m/Y H:i') : '')));
            if ($a->ajuste) {
                $this->add('Ajuste do plano: ' . $a->ajuste);
            }
            $this->add('D0 (antes da primeira mudança): ' . FichaBreve::descreverD0($a->d0));
            $noites = $a->noites->keyBy('noite');
            for ($n = 1; $n <= FichaBreve::NOITES; $n++) {
                $reg = $noites->get($n);
                if (!$reg) {
                    $this->add('Noite ' . $n . ': não registrada');
                    continue;
                }
                $d = $reg->dados;
                $t = FichaBreve::tentativa($d);
                $this->add('Noite ' . $n . ' (' . $reg->data->format('d/m/Y') . ', ' . FichaBreve::situacaoNoite($d) . ')');
                $this->add('  Tentativa (primeira ajuda até dormir): ' . ($t['revisar'] ?: $t['texto']));
                $this->add('  Ninando: ' . FichaBreve::descreverNinando($d['ninando'] ?? null));
                $this->add('  Trocas colo/berço: ' . FichaBreve::descreverTrocas($d['trocas'] ?? null));
                $this->add('  Esforço: ' . FichaBreve::descreverEsforco($d));
                $this->add('  Despertares: ' . FichaBreve::descreverDespertares($d));
                $desp = FichaBreve::despertares($d);
                foreach ($desp['episodios'] as $ep) {
                    $this->add('    ' . FichaBreve::descreverEpisodio($ep));
                }
                $det = $d['detalhes'] ?? [];
                foreach (['ritualMinutos' => 'Ritual (min)', 'movimentoDia' => 'Movimento do dia', 'primeiraIdaBerco' => 'Primeira ida ao berço', 'observacoes' => 'Observações'] as $c => $rot) {
                    if (isset($det[$c]) && $det[$c] !== null && $det[$c] !== '') {
                        $this->add('  ' . $rot . ': ' . $det[$c]);
                    }
                }
            }
            foreach ([4, 7] as $dia) {
                $ret = $a->retornos->firstWhere('dia', $dia);
                if (!$ret && !FichaBreve::retornoDisponivel($a, $dia)) {
                    continue;
                }
                $this->add('Retorno do dia ' . $dia . ':');
                foreach (FichaBreve::comparar($a, $dia) as $linha) {
                    $this->add('  ' . $linha);
                }
                $this->add('  Decisão do revisor: ' . ($ret && $ret->decisao
                    ? FichaBreve::DECISOES[$ret->decisao][0] . ' (' . FichaBreve::DECISOES[$ret->decisao][1] . ') em '
                        . $ret->decidido_em->format('d/m/Y H:i') . ' por ' . ($usuarios[$ret->decidido_por] ?? '?')
                        . ($ret->decisao_nota ? ' | nota: ' . $ret->decisao_nota : '')
                    : 'ainda não registrada'));
            }
            if ($a->versoes->isNotEmpty()) {
                $this->add('Correções com valor anterior guardado: ' . $a->versoes->count());
                foreach ($a->versoes as $v) {
                    $this->add('  ' . $v->tipo . ($v->ref ? ' ' . $v->ref : '') . ' substituído em ' . $v->created_at->format('d/m/Y H:i')
                        . ' por ' . ($v->autor === 'familia' ? 'família' : ($usuarios[$v->autor] ?? 'usuário ' . $v->autor)));
                }
            }
        }
    }

    private function complementos(Challenge $challenge)
    {
        $lista = $challenge->complementos()->with('user')->get();
        $versoes = $challenge->rotinaVersoes()->count();
        if ($lista->isEmpty() && !$versoes) {
            return;
        }
        $this->secao('COMPLEMENTOS E CORREÇÕES DEPOIS DO ENVIO');
        $status = ['aberto' => 'aguardando a família', 'respondido' => 'respondido', 'cancelado' => 'cancelado'];
        foreach ($lista as $c) {
            $this->add('Complemento nº ' . $c->id . ' | pedido em ' . $c->created_at->format('d/m/Y H:i') . ' por ' . (optional($c->user)->name ?? '?')
                . ' | ' . ($status[$c->status] ?? $c->status) . ($c->respondido_em ? ' em ' . $c->respondido_em->format('d/m/Y H:i') : ''));
            foreach ($c->itens as $item) {
                $resp = ($c->respostas ?: [])[$item['id']] ?? null;
                $this->add('  ' . $item['rotulo'] . ' | ' . $item['pergunta']);
                $this->add('    Resposta da família: ' . Complementos::descrever($item, $resp)
                    . ($c->status === 'aberto' && $resp ? ' (salva, ainda não enviada: não aplicada aos dados)' : ''));
            }
        }
        $this->add('Versões anteriores de dias guardadas: ' . $versoes . ' (o painel mostra cada uma).');
    }

    // C4: uma vez por desafio, com a quantidade de versões anteriores
    private function estrategias(Challenge $challenge)
    {
        $h = $challenge->historico_estrategias;
        $this->add('');
        $this->add('O que a família já faz ou já tentou para ajudar a criança a adormecer (C4):');
        if (!$h) {
            $this->add('  Sem resposta (a pergunta fica disponível em todos os dias do diário; em branco não indica que nada foi tentado).');
            return;
        }
        $this->add('  Rotina atual: ' . $this->ou($h['atual'] ?? null));
        if (($h['mudou'] ?? null) === 'ainda_nao') {
            $this->add('  Ainda não tentaram mudar.');
        }
        foreach ($h['estrategias'] ?? [] as $i => $e) {
            $this->add('  ' . ($i + 1) . '. ' . ($e['qual'] ?? '?')
                . ' | quando: ' . $this->ou($e['quando'] ?? null)
                . ' | frequência: ' . (Challenge::C4_FREQUENCIA[$e['frequencia'] ?? ''] ?? 'sem resposta')
                . ' | resultado: ' . (Challenge::C4_RESULTADO[$e['resultado'] ?? ''] ?? 'sem resposta')
                . ' | esforço: ' . (Challenge::C4_ESFORCO[$e['esforco'] ?? ''] ?? 'sem resposta'));
        }
        $versoes = count($h['versoes'] ?? []);
        $this->add('  Última edição: ' . $this->dataHora($h['atualizadoEm'] ?? null) . ($versoes ? ' | versões anteriores guardadas: ' . $versoes : ''));
    }

    // S1: sinal percebido, "não percebi", "não observei" ou pergunta inexistente no registro
    private function sinal($s)
    {
        if (!is_array($s)) {
            return 'não perguntado (registro anterior a esta pergunta)';
        }
        if (($s['estado'] ?? null) === 'nao_percebi') {
            return 'não percebeu sinal';
        }
        if (($s['estado'] ?? null) === 'nao_observei') {
            return 'não observou (não estava junto)';
        }
        $tipos = array_map(function ($t) use ($s) {
            return $t === 'Outro' && !empty($s['outro']) ? 'outro: ' . $s['outro'] : $t;
        }, $s['tipos'] ?? []);

        return ($tipos ? implode(', ', $tipos) : 'sem resposta') . ' | horário ' . $this->ou($s['hora'] ?? null) . (!empty($s['aproximado']) ? ' (aproximado)' : '');
    }

    private function inicioAjuda($status, $estado, $hora, $aproximado)
    {
        $st = is_object($status) ? $status->status : null;
        if ($st === 'nao_perguntado') {
            return 'não perguntado (registro anterior a esta pergunta)';
        }
        if ($estado === 'sem_ajuda') {
            return 'não precisou de ajuda';
        }
        if ($estado === 'nao_sei') {
            return 'não sabe';
        }

        return $hora ? $hora . ($aproximado ? ' (aproximado)' : '') : 'sem resposta';
    }

    private function atividade($a)
    {
        if (!is_array($a)) {
            return 'não perguntado (registro anterior a esta pergunta)';
        }
        $hab = ['menos' => 'menos que o habitual', 'igual' => 'igual ao habitual', 'mais' => 'mais que o habitual', 'nao_sei' => 'não sabe comparar com o habitual'];
        $medida = ($a['medida'] ?? null) === 'nao_sei'
            ? 'não sabe os minutos' . (!empty($a['motivo']) ? ' (' . $a['motivo'] . ')' : '')
            : (isset($a['minutos']) && $a['minutos'] !== null ? $a['minutos'] . ' min ' . (($a['medida'] ?? null) === 'contada' ? 'contados' : 'estimados') : 'sem resposta');

        return $medida . ' | ' . ($hab[$a['habitual'] ?? ''] ?? 'comparação sem resposta');
    }

    private function indRitual($i)
    {
        return $i->status === 'calculado' ? $i->valor . ' min' : 'não calculado (' . $i->motivo . ')';
    }

    private function indNinando($i)
    {
        $t = [
            'calculado' => $i->valor . ' min (' . $i->fonte . ')',
            'zero_confirmado' => '0 min (confirmado: não ninou)',
            'nao_sei' => 'não sabe',
            'nao_perguntado' => 'não perguntado',
            'sem_resposta' => 'sem resposta',
            'conferir' => $i->valor . ' min informados, maior que o ritual: CONFERIR',
        ];

        return $t[$i->status] ?? $i->status;
    }

    private function indTrocas($i)
    {
        if ($i->status === 'calculado') {
            return $i->valor . (!empty($i->soTotal) ? ' (só o total informado)' : ' (colo→berço ' . $i->coloBerco . ', berço→colo ' . $i->bercoColo . ')');
        }
        $t = [
            'zero_confirmado' => '0 (confirmado: nenhuma troca)',
            'nao_sei' => 'não sabe',
            'nao_perguntado' => 'não perguntado',
            'parcial' => 'total não calculado (colo→berço ' . $this->ou($i->coloBerco) . ', berço→colo ' . $this->ou($i->bercoColo) . ')',
        ];

        return $t[$i->status] ?? $i->status;
    }

    private function indTentativa($i)
    {
        if (!is_object($i)) {
            return 'não perguntado';
        }
        $t = [
            'calculado' => $i->valor . ' min' . (!empty($i->aproximado) ? ' (início aproximado)' : ''),
            'nao_se_aplica' => 'não se aplica (sem ajuda)',
            'nao_sei' => 'não sabe o início da ajuda',
            'nao_perguntado' => 'não perguntado (registro anterior a esta pergunta)',
            'sem_resposta' => 'sem resposta',
            'revisar' => 'não calculado: primeira ajuda fora do intervalo entre o início do ritual e o sono (' . ($i->informado ?? '?') . ' min): REVISAR',
        ];

        return $t[$i->status] ?? $i->status;
    }

    // E1: estado ao acordar; distingue "não perguntado", "não detalhado" e as respostas de não saber
    private function estado($d)
    {
        if (!$d->estadoPerguntado) {
            return 'não perguntado (registro anterior a esta pergunta)';
        }
        if (!$d->estado) {
            return $d->pedeEstado ? 'sem resposta' : 'não detalhado (episódio breve; detalhar era opcional)';
        }
        $op = array_map(function ($o) use ($d) {
            return $o === 'Outra' && !empty($d->estado['outro']) ? 'outra: ' . $d->estado['outro'] : $o;
        }, $d->estado['opcoes'] ?? []);

        return implode(', ', $op);
    }

    private function detalhesDespertar($d)
    {
        $f = is_array($d->fome) ? $d->fome : null;
        if ($f) {
            $est = ['nao_houve' => 'não houve', 'houve' => 'houve', 'nao_observei' => 'não observou'];
            $this->add('    Fome (E3): ' . ($est[$f['estado'] ?? ''] ?? 'sem resposta')
                . (!empty($f['sinais']) ? ' (' . $f['sinais'] . ')' : '')
                . (!empty($f['aceitou']) ? ' | ofereceram: ' . $f['aceitou'] : ''));
        }
        $t = is_array($d->temperatura) ? $d->temperatura : null;
        if ($t) {
            $tr = ['frio' => 'frio', 'confortavel' => 'confortável', 'quente' => 'quente', 'suado' => 'suado', 'nao_conferi' => 'não conferiu'];
            $this->add('    Peito ou costas no primeiro contato (E4): ' . ($tr[$t['tronco'] ?? ''] ?? 'sem resposta')
                . (!empty($t['ajuste']) ? ' | ajuste e efeito: ' . $t['ajuste'] : ''));
        }
        $a = is_array($d->ambiente) ? $d->ambiente : null;
        if ($a) {
            $nomes = ['luz' => 'claridade', 'barulho' => 'barulho', 'musica' => 'música', 'ruido_branco' => 'ruído branco', 'ventilacao' => 'ventilação'];
            $quando = ['antes' => 'antes do chamado', 'depois' => 'só depois', 'incerto' => 'momento incerto', 'nao_observado' => 'não observado'];
            $mud = [];
            foreach ((array) ($a['mudancas'] ?? []) as $k => $v) {
                $mud[] = ($nomes[$k] ?? $k) . ': ' . ($quando[$v] ?? $v);
            }
            $this->add('    Luz e som (E5): ' . (!empty($a['nadaMudou']) ? 'nada mudou' : ($mud ? implode('; ', $mud) : 'sem resposta')));
        }
    }

    private function adormecer($tentativas, $desfecho, $sucao, $ind)
    {
        $this->add($ind . 'O que tentaram, em ordem: ' . ($tentativas ? implode(' → ', $tentativas) : 'nada informado'));
        $this->add($ind . 'O que acontecia quando dormiu: ' . $this->lista($desfecho));
        if ($sucao) {
            $this->add($ind . 'Ficou sugando o peito sem mamar: ' . $sucao);
        }
    }

    private function local($x, $ind)
    {
        $tentou = [
            'sim' => 'tentou passar para o berço/cama',
            'nao_escolha' => 'não tentou passar (escolha da família)',
            'nao_acorda' => 'não tentou passar (costuma acordar)',
        ];
        $nova = ['ficou' => 'tentou de novo e ficou', 'nao_ficou' => 'tentou de novo e não ficou', 'nao' => 'não tentou de novo'];
        $linha = 'Quarto: ' . $this->ou($x->quarto ?? null) . ' | adormeceu em: ' . $this->ou($x->adormeceuEm ?? null)
            . ' | continuou em: ' . $this->ou($x->continuouEm ?? null);
        $t = $x->transferencia ?? null;
        if (is_array($t)) {
            $linha .= ' | ' . ($tentou[$t['tentou'] ?? ''] ?? 'passagem não informada');
            if (!empty($t['resultado'])) {
                $linha .= ': ' . mb_strtolower($t['resultado'], 'UTF-8');
                if ($t['resultado'] === 'Acordou depois') {
                    $linha .= ' (' . (!empty($t['tempoDesconhecido']) ? 'tempo desconhecido' : $this->min($t['tempoMin'] ?? null)) . ')';
                }
            }
            if (!empty($t['novaTentativa'])) {
                $linha .= '; ' . ($nova[$t['novaTentativa']] ?? $t['novaTentativa']);
            }
        }
        $this->add($ind . $linha);
    }

    private function acordar($a, $ind)
    {
        if (!$a) {
            return;
        }
        $como = ['natural' => 'acordou sozinho', 'externo' => 'algo acordou', 'acordamos' => 'a família acordou', 'nao_sei' => 'não sabe'];
        $acao = ['levantou' => 'levantou', 'tentou_sem_sucesso' => 'tentaram fazer voltar a dormir, sem sucesso', 'voltou' => 'voltou a dormir'];
        $this->add($ind . 'Como acordou: ' . ($como[$a['comoAcordou'] ?? ''] ?? 'não informado')
            . ' | ainda parecia cansado: ' . $this->ou($a['pareciaCansado'] ?? null)
            . ' | depois: ' . ($acao[$a['acao'] ?? ''] ?? 'não informado'));
    }

    private function extras($extras, $ind)
    {
        foreach ((array) $extras as $ajuda => $e) {
            $partes = array_filter([$e['incomoda'] ?? null, $e['repete'] ?? null, $e['mudar'] ?? null]);
            if ($partes) {
                $this->add($ind . 'Sobre "' . $ajuda . '": ' . mb_strtolower(implode('; ', $partes), 'UTF-8'));
            }
        }
    }

    private function min($v)
    {
        return $v === null ? 'não informado' : $v . ' min';
    }

    private function ou($v)
    {
        return $v === null || $v === '' ? 'não informado' : $v;
    }

    private function aval($aval)
    {
        return $aval ? ' (' . AnaliseRotina::rotuloAval($aval) . ')' : '';
    }

    private function lista($v)
    {
        $v = array_filter((array) $v, function ($x) {
            return !is_array($x) && $x !== '' && $x !== null;
        });

        return $v ? implode(', ', $v) : 'não informado';
    }

    // Os campos JSON das rotinas às vezes estão gravados como texto JSON dentro do JSON
    private function json($valor)
    {
        while (is_string($valor)) {
            $decodificado = json_decode($valor, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                break;
            }
            $valor = $decodificado;
        }

        return $valor;
    }

    private function estrutura($valor, $nivel)
    {
        $recuo = str_repeat('  ', $nivel);

        foreach ((array) $valor as $chave => $item) {
            $rotulo = is_int($chave) ? '- ' . ($chave + 1) : $this->rotulo($chave);

            if (is_array($item)) {
                $this->add($recuo . $rotulo . ':');
                $this->estrutura($item, $nivel + 1);
            } else {
                $this->add($recuo . $rotulo . ': ' . $this->valor($item));
            }
        }
    }

    private function atributos(array $atributos)
    {
        $ignorar = ['id', 'challenge_id', 'created_at', 'updated_at'];

        foreach ($atributos as $chave => $valor) {
            // passo2, passo3_*, passo4 e conclusao guardam só o andamento ("FEITO")
            if (in_array($chave, $ignorar) || $valor === null || $valor === '' || $valor === 'FEITO') {
                continue;
            }
            $this->add($this->rotuloCampo($chave) . ': ' . $this->resposta($valor));
        }
    }

    // Códigos gravados pelo formulário em texto legível
    private function resposta($valor)
    {
        $mapa = [
            'S' => 'Sim', 'N' => 'Não',
            'escuro' => 'Escuro', 'claro' => 'Claro ou parcialmente escuro',
            'silencio' => 'Silêncio', 'ruido_branco' => 'Ruído branco ou música de ninar', 'barulho' => 'Algumas com barulho',
            'agradavel' => 'Agradável', 'frio' => 'Frio', 'calor' => 'Calor', 'nao_sei' => 'Não sei / varia',
            'NS' => 'Não sei',
            'quarto' => 'Assim que entra no quarto', 'meio' => 'No meio do ritual',
            'apos_dormir' => 'Poucos minutos após dormir', 'berco' => 'Ao colocar no berço',
        ];

        return $mapa[$valor] ?? $this->valor($valor);
    }

    // Campos cujo nome interno não corresponde à pergunta feita à família
    private function rotuloCampo($chave)
    {
        $rotulos = [
            'ritual_bom_dia_outros' => 'Comentário da família sobre o despertar da manhã (pergunta: "Você deseja comentar sobre o Despertar do seu bebê?")',
            'ritual_bom_dia' => 'Faz o ritual do bom dia',
        ];

        return $rotulos[$chave] ?? $this->rotulo($chave);
    }

    // Introdução: minutos desde o despertar até começar a sentir sono, com aviso se fugir da faixa da idade
    private function tempoSono(Challenge $challenge, $client, Carbon $referencia)
    {
        $v = $challenge->tempo_sono;
        if ($v === null || $v === '') {
            return null;
        }
        $texto = $v . ' min (informado pela família na introdução; contado do despertar até começar a sentir sono)';
        $faixa = ReferenciaSono::faixa($client->birthBaby, $referencia->format('Y-m-d'));
        if ($faixa && is_numeric($v) && ($v < $faixa->sinalMin || $v > $faixa->sinalMax)) {
            $texto .= ' | ATENÇÃO: fora da faixa da idade (' . $faixa->sinalMin . ' a ' . $faixa->sinalMax
                . ' min); conferir se a família entendeu como o tempo do sinal até dormir';
        }

        return $texto;
    }

    private function secao($titulo)
    {
        $this->add('');
        $this->add('==== ' . $titulo . ' ====');
    }

    private function campo($rotulo, $valor)
    {
        $this->add($rotulo . ': ' . $this->valor($valor));
    }

    private function add($linha)
    {
        $this->linhas[] = $linha;
    }

    private function rotulo($chave)
    {
        return Str::ucfirst(str_replace('_', ' ', Str::snake($chave)));
    }

    private function valor($valor)
    {
        if ($valor === null || $valor === '') {
            return '(não informado)';
        }
        if (is_bool($valor)) {
            return $valor ? 'Sim' : 'Não';
        }

        return trim(preg_replace('/\s+/', ' ', strip_tags((string) $valor)));
    }

    private function simNao($valor)
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return in_array(strtoupper((string) $valor), ['1', 'S', 'SIM', 'TRUE']) ? 'Sim' : 'Não';
    }

    private function data($valor)
    {
        return $this->formatar($valor, 'd/m/Y');
    }

    private function dataHora($valor)
    {
        return $this->formatar($valor, 'd/m/Y H:i');
    }

    private function hora($valor)
    {
        return $this->formatar($valor, 'H:i');
    }

    // Valor fora do padrão sai como foi gravado, sem interromper a exportação
    private function formatar($valor, $formato)
    {
        if (!$valor) {
            return null;
        }

        try {
            return Carbon::parse($valor)->format($formato);
        } catch (\Exception $e) {
            return (string) $valor;
        }
    }

    private function idade($nascimento, Carbon $referencia)
    {
        if (!$nascimento) {
            return null;
        }

        $nascimento = Carbon::parse($nascimento);
        $diff = $nascimento->diff($referencia);

        return ($diff->y * 12 + $diff->m) . ' meses e ' . $diff->d . ' dias (' . $nascimento->diffInDays($referencia) . ' dias)';
    }
}
