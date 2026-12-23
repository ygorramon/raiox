<?php

namespace App\Services;

use App\Models\Acompanhamento;
use App\Models\AcompanhamentoNoite;
use App\Models\AcompanhamentoRetorno;
use App\Models\AcompanhamentoVersao;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// Fase 4: regras da ficha breve (páginas 14, 15 e 17 do documento D7).
// Nada aqui decide pela revisora: os sinais só apontam o que conferir.
class FichaBreve
{
    const NOITES = 7;

    // Acima disso, "primeira ajuda → sono" é tratado como horário trocado e pede revisão (T19)
    const TENTATIVA_MAX = 240;

    const ESFORCO = ['menor' => 'menor que o habitual', 'igual' => 'igual ao habitual', 'maior' => 'maior que o habitual', 'nao_sei' => 'não sei'];

    const DESCANSO = ['melhor' => 'melhor', 'igual' => 'igual', 'pior' => 'pior', 'nao_sei' => 'não sei'];

    const CUIDADORES = ['mae' => 'mãe', 'pai' => 'pai', 'outra' => 'outra pessoa'];

    const ACOES = ['mamar' => 'mamar', 'colo' => 'colo ou embalo', 'chupeta' => 'chupeta', 'presenca' => 'presença ou toque', 'agua' => 'água', 'outra' => 'outra'];

    const AJUDA = ['com' => 'precisou de ajuda', 'sem' => 'voltou a dormir sem ajuda', 'nao_sei' => 'não sabemos'];

    // Página 14 (T23): as cinco decisões do revisor no retorno
    const DECISOES = [
        'ajudou_aliviou' => ['Ajudou e aliviou', 'Manter o que funcionou. Se a família atingiu o objetivo, encerrar o teste.'],
        'ajudou_cansou' => ['Ajudou, mas cansou', 'Se o esforço aumentou ou o descanso piorou, adaptar o cuidado.'],
        'igual' => ['Ficou igual', 'Identificar o momento da dificuldade e rever a primeira ida ao berço, se houver.'],
        'piorou' => ['Piorou', 'Interromper a mudança na hora e retomar o cuidado seguro que ajudava. Não esperar o retorno.'],
        'nao_testou' => ['Não deu para testar', 'Adaptar o plano à rotina. Contar a primeira noite a partir da primeira tentativa.'],
    ];

    // ---------------------------------------------------------------- D0

    // Retorna [d0 normalizado, erro]
    public static function normalizarD0(array $r)
    {
        $estado = $r['estado'] ?? null;
        if ($estado === 'minutos') {
            $m = self::inteiro($r['minutos'] ?? null, 0, 600);
            if ($m === null) {
                return [null, 'Informe os minutos (de 0 a 600) ou escolha outra opção.'];
            }
            return [['estado' => 'minutos', 'minutos' => $m], null];
        }
        if (in_array($estado, ['sem_ajuda', 'nao_sei', 'sem_resposta'], true)) {
            return [['estado' => $estado], null];
        }
        return [null, 'Escolha uma opção.'];
    }

    public static function salvarD0(Acompanhamento $a, array $d0, $autor = 'familia')
    {
        DB::transaction(function () use ($a, $d0, $autor) {
            $a = Acompanhamento::lockForUpdate()->find($a->id);
            $atual = $a->d0;
            if ($atual && self::mesmo($atual, $d0, ['estado', 'minutos'])) {
                return;
            }
            if ($atual) {
                self::versao($a, 'd0', null, $atual, $autor);
            }
            $d0['origem'] = $autor === 'familia' ? 'família' : 'painel';
            $d0['em'] = now()->format('Y-m-d H:i:s');
            $d0['versao'] = $a->plano_versao;
            // Página 15: relato retrospectivo tardio fica marcado à parte
            $d0['tardio'] = $a->noites()->exists();
            $a->d0 = $d0;
            $a->save();
        });
    }

    // Só um número confirmado (inclusive 0) serve de referência (T24)
    public static function d0Valor(Acompanhamento $a)
    {
        $d0 = $a->d0;
        return $d0 && ($d0['estado'] ?? null) === 'minutos' ? (int) $d0['minutos'] : null;
    }

    public static function descreverD0($d0)
    {
        if (!$d0) {
            return 'ainda não respondido';
        }
        switch ($d0['estado'] ?? null) {
            case 'minutos':
                $t = $d0['minutos'] . ' min';
                break;
            case 'sem_ajuda':
                $t = 'sem ajuda para dormir (o intervalo não se aplica)';
                break;
            case 'nao_sei':
                $t = 'não sei';
                break;
            default:
                $t = 'sem resposta (a família pulou a pergunta)';
        }
        $extra = [];
        if (!empty($d0['origem'])) {
            $extra[] = 'origem: ' . $d0['origem'];
        }
        if (!empty($d0['em'])) {
            $extra[] = 'em ' . Carbon::parse($d0['em'])->format('d/m/Y H:i');
        }
        if (!empty($d0['versao'])) {
            $extra[] = 'plano ' . $d0['versao'];
        }
        if (!empty($d0['tardio'])) {
            $extra[] = 'RELATO TARDIO: respondido depois de a noite 1 já estar registrada';
        }
        return $t . ($extra ? ' (' . implode('; ', $extra) . ')' : '');
    }

    // ---------------------------------------------------------------- Noite

    // Retorna [dados normalizados, erros por campo]
    public static function normalizarNoite(array $r)
    {
        $erros = [];
        $d = [];

        // Tentativa: estimativa em minutos, "sem ajuda" ou "não sei"
        $t = $r['tentativa'] ?? [];
        $estado = $t['estado'] ?? null;
        if ($estado === 'minutos') {
            $m = self::inteiro($t['minutos'] ?? null, 0, 600);
            if ($m === null) {
                $erros['tentativa'] = 'Informe os minutos (de 0 a 600) ou escolha outra opção.';
            }
            $d['tentativa'] = ['estado' => 'minutos', 'minutos' => $m];
        } elseif (in_array($estado, ['sem_ajuda', 'nao_sei'], true)) {
            $d['tentativa'] = ['estado' => $estado];
        } else {
            $d['tentativa'] = null;
        }

        // Ninando: total já sem pausas e colo parado
        $n = $r['ninando'] ?? [];
        $estado = $n['estado'] ?? null;
        if ($estado === 'minutos') {
            $m = self::inteiro($n['minutos'] ?? null, 0, 600);
            if ($m === null) {
                $erros['ninando'] = 'Informe os minutos (de 0 a 600) ou escolha outra opção.';
            }
            $d['ninando'] = ['estado' => 'minutos', 'minutos' => $m];
        } elseif (in_array($estado, ['nao_embalou', 'nao_sei'], true)) {
            $d['ninando'] = ['estado' => $estado];
        } else {
            $d['ninando'] = null;
        }

        // Trocas: total inteiro ou as duas direções confirmadas (página 6)
        $tr = $r['trocas'] ?? [];
        $estado = $tr['estado'] ?? null;
        if ($estado === 'total') {
            $v = self::inteiro($tr['total'] ?? null, 0, 100);
            if ($v === null) {
                $erros['trocas'] = 'Informe o número de trocas (0 a 100).';
            }
            $d['trocas'] = ['estado' => 'total', 'total' => $v];
        } elseif ($estado === 'sentidos') {
            $b = self::inteiro($tr['paraBerco'] ?? null, 0, 100);
            $c = self::inteiro($tr['paraColo'] ?? null, 0, 100);
            if ($b === null || $c === null) {
                $erros['trocas'] = 'Informe as duas direções (colo → berço e berço → colo) ou só o total.';
            }
            $d['trocas'] = ['estado' => 'sentidos', 'paraBerco' => $b, 'paraColo' => $c];
        } elseif ($estado === 'nao_sei') {
            $d['trocas'] = ['estado' => 'nao_sei'];
        } else {
            $d['trocas'] = null;
        }

        $esforco = $r['esforco'] ?? null;
        $d['esforco'] = isset(self::ESFORCO[$esforco]) ? $esforco : null;
        $d['quemCuidou'] = array_values(array_intersect(array_keys(self::CUIDADORES), (array) ($r['quemCuidou'] ?? [])));
        $d['quemCuidouOutra'] = self::texto($r['quemCuidouOutra'] ?? null, 80);

        // Mais detalhes (opcionais)
        $x = $r['detalhes'] ?? [];
        $det = [];
        foreach (['primeiraAjuda', 'sono'] as $campo) {
            $hora = trim((string) ($x[$campo] ?? ''));
            if ($hora !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) {
                $erros[$campo] = 'Horário inválido.';
                $hora = '';
            }
            $det[$campo] = $hora !== '' ? $hora : null;
        }
        if (($d['tentativa']['estado'] ?? null) === 'sem_ajuda') {
            // Sem ajuda, o início não se aplica (T20)
            $det['primeiraAjuda'] = null;
        }

        $desp = $x['despertares'] ?? [];
        if (($desp['estado'] ?? null) === 'numero') {
            $v = self::inteiro($desp['total'] ?? null, 0, 30);
            if ($v === null) {
                $erros['despertares'] = 'Informe o total de despertares (0 confirma que não houve).';
            }
            $det['despertares'] = ['estado' => 'numero', 'total' => $v];
        } elseif (($desp['estado'] ?? null) === 'nao_sei') {
            $det['despertares'] = ['estado' => 'nao_sei'];
        } else {
            $det['despertares'] = null;
        }

        $ritual = trim((string) ($x['ritualMinutos'] ?? ''));
        $det['ritualMinutos'] = $ritual === '' ? null : self::inteiro($ritual, 0, 300);
        if ($ritual !== '' && $det['ritualMinutos'] === null) {
            $erros['ritualMinutos'] = 'Informe os minutos do ritual (0 a 300).';
        }
        $det['movimentoDia'] = self::texto($x['movimentoDia'] ?? null, 500);
        $det['primeiraIdaBerco'] = self::texto($x['primeiraIdaBerco'] ?? null, 500);
        $det['observacoes'] = self::texto($x['observacoes'] ?? null, 1000);

        $episodios = [];
        foreach (array_slice((array) ($x['episodios'] ?? []), 0, 15) as $i => $e) {
            $ep = [
                'inicio' => self::hora($e['inicio'] ?? null),
                'volta' => self::hora($e['volta'] ?? null),
                'ajuda' => isset(self::AJUDA[$e['ajuda'] ?? null]) ? $e['ajuda'] : null,
                'acoes' => array_values(array_intersect(array_keys(self::ACOES), (array) ($e['acoes'] ?? []))),
                'obs' => self::texto($e['obs'] ?? null, 300),
            ];
            if ($ep['inicio'] || $ep['volta'] || $ep['ajuda'] || $ep['acoes'] || $ep['obs']) {
                $episodios[] = $ep;
            }
        }
        $det['episodios'] = $episodios;
        $d['detalhes'] = $det;

        return [$d, $erros];
    }

    public static function salvarNoite(Acompanhamento $a, $noite, $data, array $dados, $autor = 'familia')
    {
        return DB::transaction(function () use ($a, $noite, $data, $dados, $autor) {
            Acompanhamento::lockForUpdate()->find($a->id);
            $reg = AcompanhamentoNoite::where('acompanhamento_id', $a->id)->where('noite', $noite)->first();
            if ($reg) {
                $mudou = $reg->data->format('Y-m-d') !== $data || self::json($reg->dados) !== self::json($dados);
                if (!$mudou) {
                    return $reg;
                }
                // T25: o registro anterior continua acessível
                self::versao($a, 'noite', $noite, ['data' => $reg->data->format('Y-m-d'), 'dados' => $reg->dados, 'salvo_em' => (string) $reg->updated_at], $autor);
                $reg->data = $data;
                $reg->dados = $dados;
                $reg->save();
                return $reg;
            }
            return AcompanhamentoNoite::create(['acompanhamento_id' => $a->id, 'noite' => $noite, 'data' => $data, 'dados' => $dados]);
        });
    }

    // Os quatro campos em primeiro plano
    public static function situacaoNoite($dados)
    {
        if (!$dados) {
            return 'vazia';
        }
        $n = 0;
        foreach (['tentativa', 'ninando', 'trocas', 'esforco'] as $c) {
            if (!empty($dados[$c])) {
                $n++;
            }
        }
        return $n === 4 ? 'completa' : 'parcial';
    }

    // Tempo de tentativa da noite: uma só fonte (T19, T20, T26)
    public static function tentativa($dados)
    {
        $t = $dados['tentativa'] ?? null;
        $det = $dados['detalhes'] ?? [];
        $estimativa = ($t['estado'] ?? null) === 'minutos' ? $t['minutos'] : null;
        $r = ['valor' => null, 'fonte' => null, 'texto' => null, 'estimativa' => $estimativa, 'calculado' => null, 'divergencia' => false, 'revisar' => null];

        if (($t['estado'] ?? null) === 'sem_ajuda') {
            $r['texto'] = 'não se aplica (adormeceu sem ajuda)';
            return $r;
        }

        $ajuda = $det['primeiraAjuda'] ?? null;
        $sono = $det['sono'] ?? null;
        if ($ajuda && $sono) {
            $min = self::minutos($sono) - self::minutos($ajuda);
            if ($min < 0) {
                // Passou da meia-noite: 23h50 → 0h20 = 30 min
                $min += 1440;
            }
            if ($min > self::TENTATIVA_MAX) {
                $r['revisar'] = 'Horários a conferir: primeira ajuda às ' . $ajuda . ' e sono às ' . $sono . ' (o sono parece anterior à ajuda). Não calculado.';
            } else {
                $r['calculado'] = $min;
            }
        }

        if ($r['calculado'] !== null) {
            $r['valor'] = $r['calculado'];
            $r['fonte'] = 'horários';
            $r['texto'] = $r['calculado'] . ' min (calculado pelos horários ' . $ajuda . ' → ' . $sono . ')';
            if ($estimativa !== null && $estimativa !== $r['calculado']) {
                // Sinalizar, sem somar as duas fontes
                $r['divergencia'] = true;
                $r['texto'] .= '; a família estimou ' . $estimativa . ' min: diferença para revisão';
            }
            return $r;
        }
        if ($estimativa !== null) {
            $r['valor'] = $estimativa;
            $r['fonte'] = 'estimativa';
            $r['texto'] = $estimativa . ' min (estimativa da família)';
            return $r;
        }
        $r['texto'] = ($t['estado'] ?? null) === 'nao_sei' ? 'não sei' : 'sem resposta';
        return $r;
    }

    public static function descreverNinando($n)
    {
        switch ($n['estado'] ?? null) {
            case 'minutos': return $n['minutos'] . ' min';
            case 'nao_embalou': return 'não embalou';
            case 'nao_sei': return 'não sei';
        }
        return 'sem resposta';
    }

    public static function trocasTotal($tr)
    {
        if (($tr['estado'] ?? null) === 'total') {
            return $tr['total'];
        }
        if (($tr['estado'] ?? null) === 'sentidos') {
            return $tr['paraBerco'] + $tr['paraColo'];
        }
        return null;
    }

    public static function descreverTrocas($tr)
    {
        switch ($tr['estado'] ?? null) {
            case 'total': return $tr['total'] . ' (total informado)';
            case 'sentidos': return ($tr['paraBerco'] + $tr['paraColo']) . ' (' . $tr['paraBerco'] . ' colo → berço + ' . $tr['paraColo'] . ' berço → colo)';
            case 'nao_sei': return 'não sei';
        }
        return 'sem resposta';
    }

    public static function descreverEsforco($dados)
    {
        $e = $dados['esforco'] ?? null;
        $t = $e ? self::ESFORCO[$e] : 'sem resposta';
        $quem = array_map(function ($c) { return self::CUIDADORES[$c]; }, $dados['quemCuidou'] ?? []);
        if (!empty($dados['quemCuidouOutra'])) {
            $quem[] = $dados['quemCuidouOutra'];
        }
        return $t . ($quem ? ' · cuidou: ' . implode(', ', $quem) : '');
    }

    // Frequência declarada × episódios detalhados, sem somar (T27); ajuda por categoria (T28)
    public static function despertares($dados)
    {
        $det = $dados['detalhes'] ?? [];
        $eps = $det['episodios'] ?? [];
        $decl = $det['despertares'] ?? null;
        $r = [
            'declarado' => ($decl['estado'] ?? null) === 'numero' ? $decl['total'] : null,
            'declaradoNaoSei' => ($decl['estado'] ?? null) === 'nao_sei',
            'detalhados' => count($eps),
            'com' => 0, 'sem' => 0, 'nao_sei' => 0,
            'minutos' => 0, 'comDuracao' => 0,
            'divergencia' => false,
            'episodios' => [],
        ];
        foreach ($eps as $i => $e) {
            $dur = null;
            if ($e['inicio'] && $e['volta']) {
                $dur = self::minutos($e['volta']) - self::minutos($e['inicio']);
                if ($dur < 0) {
                    $dur += 1440;
                }
                $r['minutos'] += $dur;
                $r['comDuracao']++;
            }
            $r[$e['ajuda'] ?: 'nao_sei']++;
            $r['episodios'][] = $e + ['ordem' => $i + 1, 'duracao' => $dur];
        }
        if ($r['declarado'] !== null && $r['detalhados'] > 0 && $r['declarado'] !== $r['detalhados']) {
            $r['divergencia'] = true;
        }
        return $r;
    }

    public static function descreverDespertares($dados)
    {
        $d = self::despertares($dados);
        if ($d['declarado'] === null && !$d['detalhados']) {
            return $d['declaradoNaoSei'] ? 'não sei' : 'sem resposta';
        }
        $p = [];
        if ($d['declarado'] !== null) {
            $p[] = $d['declarado'] === 0 ? 'nenhum (zero confirmado)' : $d['declarado'] . ' informados';
        } elseif ($d['declaradoNaoSei']) {
            $p[] = 'total: não sei';
        }
        if ($d['detalhados']) {
            $p[] = $d['detalhados'] . ' detalhados (' . $d['com'] . ' com ajuda, ' . $d['sem'] . ' sem ajuda, ' . $d['nao_sei'] . ' sem informação)';
            $p[] = $d['minutos'] . ' min conhecidos em ' . $d['comDuracao'] . ' de ' . $d['detalhados'] . ' com duração'
                . ($d['comDuracao'] < $d['detalhados'] ? ' (soma parcial)' : '');
        }
        if ($d['divergencia']) {
            $p[] = 'DIVERGÊNCIA: total informado diferente dos episódios detalhados; os dois relatos ficam guardados, pedir confirmação';
        }
        return implode('; ', $p);
    }

    public static function descreverEpisodio($e)
    {
        $acoes = array_map(function ($a) { return self::ACOES[$a]; }, $e['acoes']);
        return '#' . $e['ordem'] . ' ' . ($e['inicio'] ?: '?') . ' → ' . ($e['volta'] ?: '?')
            . ' | ' . ($e['duracao'] !== null ? $e['duracao'] . ' min' : 'duração incompleta')
            . ' | ' . ($e['ajuda'] ? self::AJUDA[$e['ajuda']] : 'ajuda: sem informação')
            . ($acoes ? ' | ações: ' . implode(' + ', $acoes) : '')
            . ($e['obs'] ? ' | ' . $e['obs'] : '');
    }

    // Data padrão da próxima noite: dia seguinte à anterior; a primeira é a de ontem, até as 18h
    public static function dataSugerida(Acompanhamento $a, $noite)
    {
        $anterior = $a->noites->firstWhere('noite', $noite - 1);
        if ($anterior) {
            $d = $anterior->data->copy()->addDay();
            return $d->gt(today()) ? today()->format('Y-m-d') : $d->format('Y-m-d');
        }
        return (now()->hour >= 18 ? today() : today()->subDay())->format('Y-m-d');
    }

    // ---------------------------------------------------------------- Retornos

    public static function retornoDisponivel(Acompanhamento $a, $dia)
    {
        $ultima = (int) $a->noites->max('noite');
        return $dia == 4 ? $ultima >= 3 : $ultima >= 6;
    }

    public static function normalizarDescanso(array $r)
    {
        $geral = $r['geral'] ?? null;
        if (!isset(self::DESCANSO[$geral])) {
            return [null, 'Escolha melhor, igual, pior ou não sei.'];
        }
        $cuidadores = [];
        foreach (array_slice((array) ($r['cuidadores'] ?? []), 0, 3) as $c) {
            $quem = self::texto($c['quem'] ?? null, 60);
            $resp = $c['resposta'] ?? null;
            if ($quem && isset(self::DESCANSO[$resp])) {
                $cuidadores[] = ['quem' => $quem, 'resposta' => $resp];
            }
        }
        return [[
            'geral' => $geral,
            'cuidadores' => $cuidadores,
            'comentario' => self::texto($r['comentario'] ?? null, 1000),
        ], null];
    }

    public static function salvarDescanso(Acompanhamento $a, $dia, array $descanso)
    {
        DB::transaction(function () use ($a, $dia, $descanso) {
            Acompanhamento::lockForUpdate()->find($a->id);
            $ret = AcompanhamentoRetorno::firstOrNew(['acompanhamento_id' => $a->id, 'dia' => $dia]);
            if ($ret->descanso && self::json($ret->descanso) === self::json($descanso)) {
                return;
            }
            if ($ret->descanso) {
                self::versao($a, 'descanso', $dia, ['descanso' => $ret->descanso, 'respondido_em' => (string) $ret->respondido_em], 'familia');
            }
            $ret->descanso = $descanso;
            $ret->respondido_em = now();
            $ret->save();
        });
    }

    public static function salvarDecisao(Acompanhamento $a, $dia, $decisao, $nota, $userId)
    {
        DB::transaction(function () use ($a, $dia, $decisao, $nota, $userId) {
            Acompanhamento::lockForUpdate()->find($a->id);
            $ret = AcompanhamentoRetorno::firstOrNew(['acompanhamento_id' => $a->id, 'dia' => $dia]);
            if ($ret->decisao === $decisao && (string) $ret->decisao_nota === (string) $nota) {
                return;
            }
            if ($ret->decisao) {
                self::versao($a, 'decisao', $dia, [
                    'decisao' => $ret->decisao, 'nota' => $ret->decisao_nota,
                    'por' => $ret->decidido_por, 'em' => (string) $ret->decidido_em,
                ], (string) $userId);
            }
            $ret->decisao = $decisao;
            $ret->decisao_nota = $nota;
            $ret->decidido_por = $userId;
            $ret->decidido_em = now();
            $ret->save();
        });
    }

    public static function descreverDescanso($descanso)
    {
        if (!$descanso) {
            return 'sem resposta';
        }
        $t = self::DESCANSO[$descanso['geral']];
        foreach ($descanso['cuidadores'] ?? [] as $c) {
            $t .= ' · ' . $c['quem'] . ': ' . self::DESCANSO[$c['resposta']];
        }
        if (!empty($descanso['comentario'])) {
            $t .= ' · comentário: ' . $descanso['comentario'];
        }
        return $t;
    }

    // ---------------------------------------------------------------- Comparação (T29, T30)

    // Retorna as linhas de texto da comparação do retorno (dia 4 ou 7)
    public static function comparar(Acompanhamento $a, $dia)
    {
        $noites = $a->noites->keyBy('noite');
        $ret = $a->retornos->firstWhere('dia', $dia);
        $d0 = self::d0Valor($a);
        $blocoA = self::bloco($noites, [1, 2, 3]);
        $linhas = [];

        if ($d0 !== null) {
            $linhas[] = 'Referência D0: ' . $d0 . ' min' . (!empty($a->d0['tardio']) ? ' (relato tardio)' : '') . '.';
        } elseif (($a->d0['estado'] ?? null) === 'sem_ajuda') {
            $linhas[] = 'D0: a família relatou que não precisava de ajuda; o tempo de tentativa não tem referência anterior.';
        } else {
            $linhas[] = 'Sem D0 numérico: descrever só a evolução durante o teste, sem afirmar efeito antes e depois.';
        }

        $linhas[] = 'Noites 1 a 3: ' . $blocoA['texto'];
        $alvo = $blocoA;
        if ($dia == 7) {
            $blocoB = self::bloco($noites, [4, 5, 6]);
            $linhas[] = 'Noites 4 a 6: ' . $blocoB['texto'];
            if ($blocoA['media'] !== null && $blocoB['media'] !== null) {
                $linhas[] = 'Noites 4 a 6 × 1 a 3: ' . self::diferenca($blocoB['media'], $blocoA['media']) . '.';
            }
            $alvo = $blocoB;
        }
        if ($d0 !== null && $alvo['media'] !== null) {
            $linhas[] = 'Comparado ao D0: ' . self::diferenca($alvo['media'], $d0) . '.';
        }

        $linhas[] = 'Esforço nas noites: ' . $alvo['esforcoTexto'] . '.';
        $linhas[] = 'Descanso relatado no retorno do dia ' . $dia . ': ' . self::descreverDescanso($ret ? $ret->descanso : null) . '.';

        // Sinais para a revisora; nenhum encerra o teste sozinho (T29)
        $descansos = $ret && $ret->descanso ? array_merge([$ret->descanso['geral']], array_column($ret->descanso['cuidadores'] ?? [], 'resposta')) : [];
        $pior = in_array('pior', $descansos, true);
        $maisEsforco = $alvo['esforco']['maior'] > 0;
        $diminuiu = $d0 !== null && $alvo['media'] !== null && $alvo['media'] < $d0;
        $aumentou = $d0 !== null && $alvo['media'] !== null && $alvo['media'] > $d0;

        if ($diminuiu && ($maisEsforco || $pior)) {
            $linhas[] = 'SINAL: ganho parcial para revisão. O tempo de tentativa diminuiu, mas houve '
                . ($maisEsforco && $pior ? 'mais esforço e pior descanso' : ($maisEsforco ? 'mais esforço' : 'pior descanso'))
                . '. Não encerrar por melhora numérica.';
        }
        if ($pior && !$diminuiu) {
            $linhas[] = 'SINAL: descanso pior. Na piora, a orientação é parar a mudança e acolher a família na hora.';
        }
        if ($aumentou) {
            $linhas[] = 'SINAL: o tempo de tentativa aumentou em relação ao D0.';
        }
        $linhas[] = 'Ritual, embalo e trocas ajudam a explicar; nenhum desses contrastes demonstra causa. A decisão cabe ao revisor.';

        return $linhas;
    }

    private static function bloco($noites, array $numeros)
    {
        $valores = [];
        $posicoes = [];
        $esforco = ['menor' => 0, 'igual' => 0, 'maior' => 0, 'nao_sei' => 0, 'sem' => 0];
        foreach ($numeros as $n) {
            $reg = $noites->get($n);
            $dados = $reg ? $reg->dados : null;
            $t = self::tentativa($dados);
            // A posição das lacunas é mantida: noite sem número aparece como "—"
            $posicoes[] = 'N' . $n . ' ' . ($t['valor'] !== null ? $t['valor'] . ' min' : '— (' . ($reg ? $t['texto'] : 'não registrada') . ')');
            if ($t['valor'] !== null) {
                $valores[] = $t['valor'];
            }
            $e = $dados['esforco'] ?? null;
            $esforco[$e ?: 'sem']++;
        }
        $media = $valores ? (int) round(array_sum($valores) / count($valores)) : null;

        return [
            'media' => $media,
            'texto' => implode(' · ', $posicoes) . ' → '
                . ($media !== null ? 'média ' . $media . ' min (' . count($valores) . ' de ' . count($numeros) . ' noites com número válido)' : 'nenhuma noite com número válido'),
            'esforco' => $esforco,
            'esforcoTexto' => 'menor ' . $esforco['menor'] . ', igual ' . $esforco['igual'] . ', maior ' . $esforco['maior']
                . ', não sei ' . $esforco['nao_sei'] . ', sem resposta ' . $esforco['sem'],
        ];
    }

    private static function diferenca($valor, $base)
    {
        $d = $valor - $base;
        if ($d === 0) {
            return 'mesma média (' . $valor . ' min)';
        }
        return $valor . ' min contra ' . $base . ' min (' . abs($d) . ' min a ' . ($d < 0 ? 'menos' : 'mais') . ')';
    }

    // ---------------------------------------------------------------- Apoio

    private static function versao(Acompanhamento $a, $tipo, $ref, $dados, $autor)
    {
        AcompanhamentoVersao::create([
            'acompanhamento_id' => $a->id, 'tipo' => $tipo, 'ref' => $ref, 'dados' => $dados, 'autor' => (string) $autor,
        ]);
    }

    private static function mesmo($a, $b, array $campos)
    {
        foreach ($campos as $c) {
            if (($a[$c] ?? null) !== ($b[$c] ?? null)) {
                return false;
            }
        }
        return true;
    }

    private static function json($v)
    {
        return json_encode($v, JSON_UNESCAPED_UNICODE);
    }

    private static function inteiro($v, $min, $max)
    {
        $v = trim((string) $v);
        if ($v === '' || !ctype_digit($v)) {
            return null;
        }
        $v = (int) $v;
        return $v >= $min && $v <= $max ? $v : null;
    }

    private static function hora($v)
    {
        $v = trim((string) $v);
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : null;
    }

    private static function texto($v, $max)
    {
        $v = trim((string) $v);
        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    private static function minutos($hora)
    {
        list($h, $m) = explode(':', $hora);
        return (int) $h * 60 + (int) $m;
    }
}
