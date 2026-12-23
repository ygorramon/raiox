<?php

namespace App\Services;

use App\Models\Challenge;
use App\Models\Complemento;
use App\Models\RotinaVersao;
use App\Support\ReferenciaSono;
use Illuminate\Support\Facades\DB;

/**
 * Fluxo de complemento depois do envio (página 8 do documento D7, testes T6, T7 e T32).
 *
 * 1. lacunas(): o painel sugere só lacunas dos dados, agrupadas por evento; o revisor escolhe.
 * 2. A família responde só os itens escolhidos (salvar, retomar, concluir).
 * 3. aplicar(): grava a versão anterior do dia, altera só o campo pedido e marca a origem.
 *    Concluir de novo não reaplica nada.
 */
class Complementos
{
    const TIPOS = [
        'despertar_volta' => 'Horário em que voltou a dormir',
        'despertar_estado' => 'Como estava ao acordar (E1)',
        'despertar_temperatura' => 'Peito ou costas no primeiro contato (E4)',
        'atividade' => 'Movimento livre do dia (R1)',
        'tentativa_noite' => 'Início da ajuda para dormir à noite (S2)',
        'cobertura' => 'Quem acompanhou a noite (C2)',
        'livre' => 'Pergunta do revisor',
    ];

    const ESTADOS = ['Sonolenta', 'Alerta', 'Agitada', 'Querendo brincar', 'Aflita', 'Buscando presença', 'Com desconforto', 'Outra'];
    const ESTADOS_EXCLUSIVOS = ['Não sei', 'Não observei', 'Não lembro'];
    const TRONCO = ['frio' => 'Frio', 'confortavel' => 'Confortável', 'quente' => 'Quente', 'suado' => 'Suado', 'nao_conferi' => 'Não verifiquei'];
    const MEDIDA = ['contada' => 'Contada', 'estimada' => 'Estimada', 'nao_sei' => 'Não sei'];
    const HABITUAL = ['menos' => 'Menos', 'igual' => 'Igual', 'mais' => 'Mais', 'nao_sei' => 'Não sei'];
    const COBERTURA = ['completa' => 'Sim, a noite toda', 'parcial' => 'Só parte da noite', 'nao_acompanhei' => 'Não acompanhei', 'nao_lembro' => 'Não lembro'];
    const OBSERVADOR = ['mae' => 'Mãe', 'pai' => 'Pai', 'revezamento' => 'Revezamento', 'outra' => 'Outra pessoa'];

    // Lacunas encontradas nos dados, uma por evento e campo
    public static function lacunas(Challenge $challenge)
    {
        $semana = AnaliseRotina::semana($challenge);
        $itens = [];

        foreach ($semana->dias as $dia) {
            $n = $dia->noite;
            if ($n) {
                $rotulo = 'Dia ' . $dia->day . ' · noite';
                if (!$n->atividade || (($n->atividade['medida'] ?? null) !== 'nao_sei' && ($n->atividade['minutos'] ?? null) === null)) {
                    $itens[] = self::item('atividade', $dia->day, null, null, 'Dia ' . $dia->day . ' · dia',
                        'Nesse dia, por quantos minutos a criança se movimentou livremente (engatinhar, andar, correr, dançar)? Pode ser uma estimativa.',
                        'Movimento do dia sem registro.');
                }
                if ($n->tentativaEstado === null || ($n->tentativaEstado === 'hora' && !$n->inicioTentativa)) {
                    $itens[] = self::item('tentativa_noite', $dia->day, null, null, $rotulo,
                        'Nessa noite, a que horas vocês começaram a ajudar a criança a adormecer (colo, embalo, mamada, presença)?',
                        'Início da ajuda à noite não registrado: o tempo de tentativa não foi calculado.');
                }
                if (in_array($dia->coberturaNoite, [null, 'desconhecida'], true)
                    || (in_array($dia->coberturaNoite, ['completa', 'parcial'], true) && !$dia->observador)) {
                    $itens[] = self::item('cobertura', $dia->day, null, null, $rotulo,
                        'Nessa noite, alguém acompanhou a criança a noite toda? Quem?',
                        'Cobertura da noite ou observador não informado.');
                }
            }

            foreach ($dia->despertares as $d) {
                $rotulo = 'Dia ' . $dia->day . ' · despertar ' . $d->numero . ' (acordou ' . ($d->acordou ?: '?') . ')';
                if (!$d->voltaNaoSabe && ($d->fimDesconhecido || ($d->acordou && !$d->dormiu))) {
                    $itens[] = self::item('despertar_volta', $dia->day, $d->id, $d->numero, $rotulo,
                        'A que horas a criança voltou a dormir depois desse despertar?',
                        'Despertar sem horário de volta: duração não calculada.');
                }
                if ($d->pedeEstado && !$d->estado) {
                    $itens[] = self::item('despertar_estado', $dia->day, $d->id, $d->numero, $rotulo,
                        'Assim que acordou, antes de receber ajuda, como a criança estava?',
                        'Despertar longo sem o estado ao acordar.');
                }
                $tronco = is_array($d->temperatura) ? ($d->temperatura['tronco'] ?? null) : null;
                if ($d->pedeEstado && !$tronco) {
                    $itens[] = self::item('despertar_temperatura', $dia->day, $d->id, $d->numero, $rotulo,
                        'No primeiro contato, como estavam o peito ou as costas da criança?',
                        'Detalhe térmico ausente num despertar longo (T6). Peça só se dor e telas já foram descartadas e a temperatura ficou em aberto.');
                }
            }
        }

        return $itens;
    }

    private static function item($tipo, $day, $alvoId, $numero, $rotulo, $pergunta, $motivo)
    {
        $chave = $tipo . '|' . $day . '|' . ($alvoId ?: $numero ?: '-');

        return [
            'chave' => $chave,
            'tipo' => $tipo,
            'day' => $day !== null ? (string) $day : null,
            'alvoId' => $alvoId,
            'numero' => $numero,
            'rotulo' => $rotulo,
            'pergunta' => $pergunta,
            'motivo' => $motivo,
        ];
    }

    // Monta o pedido a partir das chaves escolhidas e das perguntas livres
    public static function criar(Challenge $challenge, array $chaves, array $livres, $userId)
    {
        $disponiveis = collect(self::lacunas($challenge))->keyBy('chave');
        $itens = [];
        foreach ($chaves as $chave) {
            if ($item = $disponiveis->get($chave)) {
                $itens[] = $item;
            }
        }
        foreach ($livres as $livre) {
            $texto = trim($livre['pergunta'] ?? '');
            if ($texto === '') {
                continue;
            }
            $day = isset($livre['day']) && $livre['day'] !== '' ? (string) (int) $livre['day'] : null;
            $itens[] = self::item('livre', $day, null, null, $day ? 'Dia ' . $day : 'Semana', mb_substr($texto, 0, 500), 'Pergunta do revisor.');
        }
        foreach ($itens as $i => &$item) {
            $item['id'] = 'i' . ($i + 1);
        }
        unset($item);

        if (!$itens) {
            return null;
        }

        return Complemento::create([
            'challenge_id' => $challenge->id,
            'user_id' => $userId,
            'itens' => $itens,
            'respostas' => [],
            'status' => 'aberto',
        ]);
    }

    // Normaliza a resposta de um item; devolve [resposta, erro]. Resposta null = sem resposta.
    public static function normalizar(array $item, $bruta)
    {
        $bruta = is_array($bruta) ? $bruta : [];
        $txt = function ($k, $max = 300) use ($bruta) {
            $v = trim((string) ($bruta[$k] ?? ''));
            return $v === '' ? null : mb_substr($v, 0, $max);
        };
        $hora = function ($k) use ($bruta) {
            return AnaliseRotina::hora($bruta[$k] ?? null);
        };

        switch ($item['tipo']) {
            case 'despertar_volta':
                $estado = $bruta['estado'] ?? null;
                if ($estado === 'nao_sei') {
                    return [['estado' => 'nao_sei'], null];
                }
                if ($estado === 'hora') {
                    return $hora('hora') ? [['estado' => 'hora', 'hora' => $hora('hora')], null] : [null, 'Informe o horário em que voltou a dormir.'];
                }
                return [null, null];

            case 'despertar_estado':
                $opcoes = array_values(array_intersect((array) ($bruta['opcoes'] ?? []), array_merge(self::ESTADOS, self::ESTADOS_EXCLUSIVOS)));
                if (!$opcoes) {
                    return [null, null];
                }
                if (array_intersect($opcoes, self::ESTADOS_EXCLUSIVOS) && count($opcoes) > 1) {
                    return [null, '"Não sei", "Não observei" e "Não lembro" não combinam com outras opções.'];
                }
                return [['opcoes' => $opcoes, 'outro' => in_array('Outra', $opcoes, true) ? $txt('outro', 80) : null], null];

            case 'despertar_temperatura':
                $tronco = $bruta['tronco'] ?? null;
                if (!isset(self::TRONCO[$tronco])) {
                    return [null, null];
                }
                return [['tronco' => $tronco, 'ajuste' => $txt('ajuste')], null];

            case 'atividade':
                $medida = $bruta['medida'] ?? null;
                if (!isset(self::MEDIDA[$medida])) {
                    return [null, null];
                }
                $habitual = $bruta['habitual'] ?? null;
                $minutos = null;
                if ($medida !== 'nao_sei') {
                    $m = $bruta['minutos'] ?? '';
                    if (!preg_match('/^\d{1,4}$/', (string) $m) || (int) $m > 1440) {
                        return [null, 'Informe os minutos de movimento em número inteiro (0 só se não houve movimento livre).'];
                    }
                    $minutos = (int) $m;
                }
                if (!isset(self::HABITUAL[$habitual])) {
                    return [null, 'Conte se o movimento foi menos, igual ou mais que o habitual (ou "Não sei").'];
                }
                return [['minutos' => $minutos, 'medida' => $medida, 'motivo' => $medida === 'nao_sei' ? $txt('motivo') : null, 'habitual' => $habitual], null];

            case 'tentativa_noite':
                $estado = $bruta['estado'] ?? null;
                if (in_array($estado, ['sem_ajuda', 'nao_sei'], true)) {
                    return [['estado' => $estado], null];
                }
                if ($estado === 'hora') {
                    return $hora('hora')
                        ? [['estado' => 'hora', 'hora' => $hora('hora'), 'aproximado' => !empty($bruta['aproximado'])], null]
                        : [null, 'Informe o horário em que começaram a ajudar.'];
                }
                return [null, null];

            case 'cobertura':
                $c = $bruta['cobertura'] ?? null;
                if (!isset(self::COBERTURA[$c])) {
                    return [null, null];
                }
                $obs = $bruta['observador'] ?? null;
                if (in_array($c, ['completa', 'parcial'], true) && !isset(self::OBSERVADOR[$obs])) {
                    return [null, 'Conte quem acompanhou a noite.'];
                }
                $trecho = $c === 'parcial' && ($hora('de') || $hora('ate')) ? ['de' => $hora('de'), 'ate' => $hora('ate')] : null;
                return [['cobertura' => $c, 'observador' => in_array($c, ['completa', 'parcial'], true) ? $obs : null, 'trecho' => $trecho], null];

            case 'livre':
                return $txt('texto', 2000) !== null ? [['texto' => $txt('texto', 2000)], null] : [null, null];
        }

        return [null, null];
    }

    /**
     * Grava as respostas. Ao concluir, todos os itens precisam de resposta e os dados do diário
     * são atualizados uma única vez. Devolve a lista de erros por item.
     */
    public static function responder(Complemento $complemento, array $brutas, $concluir)
    {
        return DB::transaction(function () use ($complemento, $brutas, $concluir) {
            $c = Complemento::lockForUpdate()->find($complemento->id);
            if (!$c || !$c->aberto()) {
                return ['_' => 'Este pedido já foi respondido.'];
            }

            $respostas = $c->respostas ?: [];
            $erros = [];
            foreach ($c->itens as $item) {
                if (!array_key_exists($item['id'], $brutas)) {
                    continue;
                }
                list($resposta, $erro) = self::normalizar($item, $brutas[$item['id']]);
                if ($erro) {
                    $erros[$item['id']] = $erro;
                }
                if ($resposta !== null) {
                    $respostas[$item['id']] = $resposta;
                } elseif (!$erro) {
                    unset($respostas[$item['id']]);
                }
            }

            if ($concluir) {
                foreach ($c->itens as $item) {
                    if (!isset($respostas[$item['id']]) && !isset($erros[$item['id']])) {
                        $erros[$item['id']] = 'Responda este item (há sempre uma opção "Não sei").';
                    }
                }
            }

            $c->respostas = $respostas;
            if ($concluir && !$erros) {
                self::aplicar($c);
                $c->status = 'respondido';
                $c->respondido_em = now();
            }
            $c->save();

            return $erros;
        });
    }

    // Leva as respostas para o diário: uma versão por dia alterado, só o campo pedido muda
    private static function aplicar(Complemento $c)
    {
        $porDia = [];
        foreach ($c->itens as $item) {
            if ($item['tipo'] !== 'livre' && $item['day'] !== null) {
                $porDia[$item['day']][] = $item;
            }
        }

        $marca = ['complemento' => $c->id, 'em' => now()->format('Y-m-d H:i')];

        foreach ($porDia as $day => $itens) {
            $rotina = $c->challenge->rotinas()->where('rotinas.day', $day)->first();
            if (!$rotina) {
                continue;
            }

            $ritual = self::ler($rotina, 'ritualNoturno');
            $despertares = self::ler($rotina, 'historicoDespertares');
            $resumo = self::ler($rotina, 'resumo');
            $ritual = is_array($ritual) ? $ritual : [];
            $despertares = is_array($despertares) ? array_values($despertares) : [];
            $resumo = is_array($resumo) ? $resumo : [];

            foreach ($itens as $item) {
                $r = $c->respostas[$item['id']] ?? null;
                if ($r === null) {
                    continue;
                }
                switch ($item['tipo']) {
                    case 'atividade':
                        $ritual['atividade'] = $r;
                        $ritual['complemento']['atividade'] = $marca;
                        break;
                    case 'tentativa_noite':
                        $ritual['tentativaEstado'] = $r['estado'];
                        $ritual['inicioTentativa'] = $r['estado'] === 'hora' ? $r['hora'] : null;
                        $ritual['tentativaAproximada'] = !empty($r['aproximado']);
                        $ritual['complemento']['inicioTentativa'] = $marca;
                        break;
                    case 'cobertura':
                        $noite = isset($resumo['noite']) && is_array($resumo['noite']) ? $resumo['noite'] : [];
                        $noite['cobertura'] = $r['cobertura'];
                        $noite['observador'] = $r['observador'];
                        $noite['trecho'] = $r['trecho'];
                        $noite['complemento']['cobertura'] = $marca;
                        $resumo['noite'] = $noite;
                        break;
                    default:
                        $i = self::achar($despertares, $item);
                        if ($i === null) {
                            break;
                        }
                        $d = $despertares[$i];
                        if ($item['tipo'] === 'despertar_volta') {
                            if ($r['estado'] === 'hora') {
                                $d['horaDormiu'] = $r['hora'];
                                $d['fimDesconhecido'] = false;
                                $d['duracao'] = ReferenciaSono::minutos(AnaliseRotina::hora($d['horaAcordou'] ?? null), $r['hora']);
                            } else {
                                $d['voltaNaoSabe'] = true;
                            }
                            $d['complemento']['volta'] = $marca;
                        } elseif ($item['tipo'] === 'despertar_estado') {
                            $d['estado'] = $r;
                            $d['complemento']['estado'] = $marca;
                        } elseif ($item['tipo'] === 'despertar_temperatura') {
                            $d['temperatura'] = array_merge(is_array($d['temperatura'] ?? null) ? $d['temperatura'] : [], $r);
                            $d['complemento']['temperatura'] = $marca;
                        }
                        $despertares[$i] = $d;
                }
            }

            RotinaVersao::guardar($rotina, 'complemento', $c->id);
            self::escrever($rotina, 'ritualNoturno', $ritual ?: null);
            self::escrever($rotina, 'historicoDespertares', $despertares);
            self::escrever($rotina, 'resumo', $resumo ?: null);
            $rotina->save();
        }
    }

    private static function achar(array $despertares, array $item)
    {
        if ($item['alvoId']) {
            foreach ($despertares as $i => $d) {
                if (($d['id'] ?? null) === $item['alvoId']) {
                    return $i;
                }
            }
            return null;
        }
        $i = (int) $item['numero'] - 1;

        return isset($despertares[$i]) ? $i : null;
    }

    // Os campos JSON do diário chegam codificados duas vezes: mantém o mesmo formato ao gravar
    private static function ler($rotina, $campo)
    {
        return AnaliseRotina::decodificar($rotina->getAttributes()[$campo] ?? null);
    }

    private static function escrever($rotina, $campo, $valor)
    {
        if ($valor === null && ($rotina->getAttributes()[$campo] ?? null) === null) {
            return;
        }
        $rotina->$campo = $valor === null ? null : json_encode($valor, JSON_UNESCAPED_UNICODE);
    }

    // Texto curto de uma resposta, para o painel e o TXT
    public static function descrever(array $item, $r)
    {
        if ($r === null) {
            return 'sem resposta';
        }
        switch ($item['tipo']) {
            case 'despertar_volta':
                return $r['estado'] === 'hora' ? 'voltou a dormir às ' . $r['hora'] : 'não sabe';
            case 'despertar_estado':
                return implode(', ', array_map(function ($o) use ($r) {
                    return $o === 'Outra' && !empty($r['outro']) ? 'outra: ' . $r['outro'] : $o;
                }, $r['opcoes']));
            case 'despertar_temperatura':
                return self::TRONCO[$r['tronco']] . (!empty($r['ajuste']) ? ' | ajuste e efeito: ' . $r['ajuste'] : '');
            case 'atividade':
                return ($r['medida'] === 'nao_sei' ? 'não sabe' . (!empty($r['motivo']) ? ' (' . $r['motivo'] . ')' : '') : $r['minutos'] . ' min (' . mb_strtolower(self::MEDIDA[$r['medida']]) . ')')
                    . ' | em relação ao habitual: ' . mb_strtolower(self::HABITUAL[$r['habitual']]);
            case 'tentativa_noite':
                return $r['estado'] === 'hora' ? 'começaram às ' . $r['hora'] . (!empty($r['aproximado']) ? ' (aproximado)' : '')
                    : ($r['estado'] === 'sem_ajuda' ? 'adormeceu sem ajuda' : 'não sabe');
            case 'cobertura':
                return self::COBERTURA[$r['cobertura']]
                    . ($r['observador'] ? ' | quem: ' . self::OBSERVADOR[$r['observador']] : '')
                    . (!empty($r['trecho']) ? ' | trecho: ' . ($r['trecho']['de'] ?: '?') . ' a ' . ($r['trecho']['ate'] ?: '?') : '');
            case 'livre':
                return $r['texto'];
        }

        return json_encode($r, JSON_UNESCAPED_UNICODE);
    }
}
