<?php

namespace App\Services;

use App\Support\ReferenciaSono;

/**
 * Página 16 do documento D7: uma linha por noite, alinhando o dia à noite seguinte.
 * Valores ausentes ficam ausentes (nunca preenchidos por semelhança); totais sempre visíveis.
 */
class PainelNoites
{
    const COBERTURA = [
        'completa' => 'completa', 'parcial' => 'parcial', 'desconhecida' => 'não sabe',
        'nao_acompanhei' => 'não acompanhou', 'nao_lembro' => 'não lembra',
    ];

    public static function montar($semana)
    {
        $linhas = [];
        $tot = (object) [
            'noites' => 0, 'despertares' => 0, 'minutos' => 0, 'comDuracao' => 0, 'semDuracao' => 0,
            'comAjuda' => 0, 'semAjuda' => 0, 'ajudaDesconhecida' => 0, 'atipicos' => 0, 'coberturaDesconhecida' => 0,
        ];

        foreach ($semana->dias as $dia) {
            $n = $dia->noite;
            $ind = $n ? $n->indicadores : null;
            $desp = $dia->despertares;
            $duracoes = array_values(array_filter(array_map(function ($d) {
                return $d->duracao;
            }, $desp), function ($v) {
                return $v !== null;
            }));
            $ajuda = ['com_ajuda' => 0, 'sem_ajuda' => 0, 'desconhecida' => 0];
            foreach ($desp as $d) {
                $ajuda[$d->ajuda]++;
            }
            $atipico = is_array($dia->atipico) && !empty($dia->atipico['atipico']);
            $cobertura = $dia->coberturaNoite;

            $linhas[] = (object) [
                'day' => (int) $dia->day,
                'data' => $dia->data ? $dia->data->format('d/m') : null,
                'atipico' => $atipico ? ($dia->atipico['motivo'] ?? 'motivo não informado') . (!empty($dia->atipico['detalhe']) ? ': ' . $dia->atipico['detalhe'] : '') : null,
                'inicioDia' => $dia->inicioDia,
                'sonecas' => array_map(function ($s) {
                    return ($s->sinal ? 'sinal ' . $s->sinal . ' · ' : 'sem sinal · ') . ($s->inicio ?: '?') . '–' . ($s->fim ?: '?');
                }, $dia->sonecas),
                'primeiroSinal' => $dia->sonecas ? $dia->sonecas[0]->sinal : null,
                'atividade' => $n && is_array($n->atividade)
                    ? (($n->atividade['medida'] ?? null) === 'nao_sei' ? 'não sabe' : (($n->atividade['minutos'] ?? null) !== null ? $n->atividade['minutos'] . ' min' : null))
                    : null,
                'atividadeMin' => $n && is_array($n->atividade) && isset($n->atividade['minutos']) && is_numeric($n->atividade['minutos']) ? (int) $n->atividade['minutos'] : null,
                'inicioRitual' => $n ? $n->inicioRitual : null,
                'sono' => $n ? $n->sono : null,
                // Ordenação do horário do sono atravessando a meia-noite (a partir das 12h)
                'sonoOrdem' => $n && $n->sono ? (ReferenciaSono::paraMinutos($n->sono) + 720) % 1440 : null,
                'ritual' => $ind ? self::ind($ind->ritual) : null,
                'ninando' => $ind ? self::ind($ind->ninando) : null,
                'trocas' => $ind ? self::ind($ind->trocas) : null,
                'tentativa' => $ind ? self::ind($ind->tentativa) : null,
                'qtd' => count($desp),
                'despertaresInfo' => $dia->despertaresInfo,
                'sequencia' => array_map(function ($d) {
                    return $d->duracao !== null ? (string) $d->duracao : '?';
                }, $desp),
                'minutos' => array_sum($duracoes),
                'comDuracao' => count($duracoes),
                'ajuda' => $ajuda,
                'cobertura' => $cobertura ? (self::COBERTURA[$cobertura] ?? $cobertura) : null,
                'coberturaDesconhecida' => !in_array($cobertura, ['completa', 'parcial'], true),
                'incompleta' => $n ? $n->incompleta : true,
                'episodios' => $desp,
            ];

            $tot->noites++;
            $tot->despertares += count($desp);
            $tot->minutos += array_sum($duracoes);
            $tot->comDuracao += count($duracoes);
            $tot->semDuracao += count($desp) - count($duracoes);
            $tot->comAjuda += $ajuda['com_ajuda'];
            $tot->semAjuda += $ajuda['sem_ajuda'];
            $tot->ajudaDesconhecida += $ajuda['desconhecida'];
            $tot->atipicos += $atipico ? 1 : 0;
            $tot->coberturaDesconhecida += in_array($cobertura, ['completa', 'parcial'], true) ? 0 : 1;
        }

        return (object) ['linhas' => $linhas, 'totais' => $tot];
    }

    // Indicador para a tabela: texto curto e valor numérico só quando é válido
    private static function ind($i)
    {
        $rotulos = [
            'zero_confirmado' => '0 (confirmado)',
            'nao_sei' => 'não sabe',
            'nao_perguntado' => 'não perguntado',
            'sem_resposta' => 'sem resposta',
            'nao_se_aplica' => 'sem ajuda',
            'nao_calculado' => 'não calculado',
            'parcial' => 'parcial',
            'revisar' => 'revisar',
        ];
        if ($i->status === 'calculado') {
            return (object) ['texto' => (string) $i->valor, 'valor' => $i->valor, 'alerta' => false];
        }
        if ($i->status === 'conferir') {
            return (object) ['texto' => $i->valor . ' (conferir)', 'valor' => null, 'alerta' => true];
        }

        return (object) [
            'texto' => $rotulos[$i->status] ?? $i->status,
            'valor' => $i->status === 'zero_confirmado' ? 0 : null,
            'alerta' => $i->status === 'revisar',
        ];
    }
}
