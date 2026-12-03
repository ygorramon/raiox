<?php

namespace App\Services;

use App\Models\Challenge;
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
            $this->secao('QUESTIONÁRIO (PASSOS 2, 3 E 4)');
            $this->atributos($formulario->getAttributes());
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
        $rotinas = $challenge->rotinas()->get()->sortBy(function ($rotina) {
            return (int) $rotina->day;
        });

        if ($rotinas->isEmpty()) {
            $this->add('Nenhum dia preenchido.');
        }

        foreach ($rotinas as $rotina) {
            $this->add('');
            $this->add('--- Dia ' . $rotina->day . ' (' . $this->data($rotina->data) . ') ---');
            $this->campo('Início do dia', $this->hora($rotina->inicioDia));
            $this->campo('Idade do bebê (dias)', $rotina->idadeBebe);
            $this->campo('Tempo acordado esperado (min)', $rotina->tempoAcordadoEsperado);
            $this->campo('Observações', $rotina->observacoes);

            foreach (['historicoSonecas' => 'Sonecas', 'ritualNoturno' => 'Ritual noturno',
                         'historicoDespertares' => 'Despertares noturnos', 'resumo' => 'Resumo do dia'] as $atributo => $titulo) {
                $valor = $this->json($rotina->$atributo);
                if ($valor === null || $valor === [] || $valor === '') {
                    continue;
                }
                $this->add($titulo . ':');
                $this->estrutura($valor, 1);
            }
        }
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
            $this->add($this->rotulo($chave) . ': ' . $this->valor($valor));
        }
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
