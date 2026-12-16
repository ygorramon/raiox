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
        $this->campo('Sexo', $client->sexBaby);
        $this->campo('Data de nascimento', $this->data($client->birthBaby));
        $this->campo('Idade quando o desafio foi enviado', $this->idade($client->birthBaby, $referencia));

        $this->secao('INTRODUÇÃO');
        $this->campo('Consegue observar os sinais de sono', $this->simNao($challenge->percebe_sono));
        $this->campo('Tempo médio até COMEÇAR a sentir sono', $challenge->tempo_sono);

        $this->secao('ROTINA DOS 7 DIAS');
        if ($challenge->tipo == 2) {
            $this->rotinasTipo2($challenge);
        } else {
            $this->rotinasTipo1($challenge);
        }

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
        if ($semana->inicioDiaMin) {
            $this->add('  Início do dia entre ' . $semana->inicioDiaMin . ' e ' . $semana->inicioDiaMax
                . ' (variação de ' . $semana->variacaoInicioDia . ' min) | antes das 06h: ' . $semana->diasAntesDas6
                . ' | depois das 08h: ' . $semana->diasDepoisDas8);
        }

        $rotinas = $challenge->rotinas()->get()->keyBy('day');

        foreach ($semana->dias as $dia) {
            $this->add('');
            $this->add('--- Dia ' . $dia->day . ' (' . $this->data($dia->data) . ') ---');
            $this->campo('Idade do bebê na data', $dia->faixa ? $dia->faixa->idadeMeses . ' meses' : 'a confirmar');
            $this->campo('Início do dia', $dia->inicioDia);
            $this->campo('Observações da família', $dia->observacoes);

            $this->add('Sonecas:');
            foreach ($dia->sonecas as $sn) {
                $this->add('  Soneca ' . $sn->numero . ': acordou ' . $this->ou($sn->acordou)
                    . ' | primeiro sinal ' . $this->ou($sn->sinal)
                    . ' | início da tentativa ' . $this->ou($sn->tentativa)
                    . ' | dormiu ' . $this->ou($sn->inicio)
                    . ' | acordou da soneca ' . $this->ou($sn->fim));
                $this->add('    Do despertar ao primeiro sinal: ' . $this->min($sn->ateSinal) . $this->aval($sn->avalSinal));
                $this->add('    Do sinal ao sono: ' . $this->min($sn->sinalAoSono) . $this->aval($sn->avalSinalAoSono));
                $this->add('    Tempo de tentativa: ' . $this->min($sn->tempoTentativa));
                $this->add('    Janela até adormecer: ' . $this->min($sn->janela));
                $this->add('    Duração: ' . $this->min($sn->duracao) . ($sn->curta ? ' (abaixo de ' . ReferenciaSono::SONECA_CURTA . ' min)' : ''));
                $this->add('    Como adormeceu (família): ' . $this->lista($sn->comoAdormeceu));
                $this->add('    Onde continuou dormindo (família): ' . $this->lista($sn->depoisAdormecer));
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

            if ($dia->noite) {
                $n = $dia->noite;
                $this->add('Noite: início do ritual ' . $this->ou($n->inicioRitual) . ' | dormiu ' . $this->ou($n->sono)
                    . ' | duração do ritual ' . $this->min($n->duracaoRitual)
                    . ' | acordado desde a última soneca ' . $this->min($n->janela)
                    . ' | local: ' . $this->ou($n->local ? str_replace('-', ' ', $n->local) : null));
            }

            $this->add('Despertares noturnos:');
            foreach ($dia->despertares as $d) {
                $this->add('  Despertar ' . $d->numero . ': acordou ' . $this->ou($d->acordou) . ' | voltou a dormir ' . $this->ou($d->dormiu)
                    . ' | ' . $this->min($d->duracao) . ' | como voltou a dormir: ' . $this->lista($d->formasVolta));
            }
            if (!$dia->despertares) {
                $this->add('  Nenhum despertar registrado.');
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
            $this->add($this->rotulo($chave) . ': ' . $this->resposta($valor));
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
            'quarto' => 'Assim que entra no quarto', 'meio' => 'No meio do ritual',
            'apos_dormir' => 'Poucos minutos após dormir', 'berco' => 'Ao colocar no berço',
        ];

        return $mapa[$valor] ?? $this->valor($valor);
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
