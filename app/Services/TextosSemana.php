<?php

namespace App\Services;

// Frases da semana geradas a partir de AnaliseRotina::resumo().
// Descrevem o que foi registrado; não atribuem causa nem elogiam por duração.
// A mesma frase aparece no Passo 3, na prévia e no TXT.
class TextosSemana
{
    public static function todos($semana)
    {
        $r = $semana->resumo;

        return (object) [
            'sinais' => self::sinais($r, $semana->faixa),
            'sinalAoSono' => self::sinalAoSono($r),
            'ritual' => self::ritual($r),
            'despertares' => self::despertares($r),
            'cobertura' => self::cobertura($r),
        ];
    }

    public static function sinais($r, $faixa)
    {
        $s = $r->sinal;
        if (!$faixa) {
            return 'Ainda não dá para comparar o primeiro sinal de sono com a faixa da idade: precisamos confirmar a data de nascimento.';
        }
        if (!$s->validos) {
            return 'O primeiro sinal de sono não foi registrado nas sonecas, por isso não dá para compará-lo com a faixa da idade.';
        }

        $ref = ' para a idade (' . $faixa->sinalMin . ' a ' . $faixa->sinalMax . ' minutos acordado).';
        $onde = ['dentro' => 'na faixa esperada', 'antes' => 'antes da faixa esperada', 'depois' => 'depois da faixa esperada'];
        $unico = null;
        foreach ($onde as $k => $frase) {
            if ($s->$k == $s->validos) {
                $unico = $frase;
            }
        }

        if ($unico) {
            // Todas as sonecas com sinal caíram no mesmo lugar (inclui o caso de uma só)
            if ($s->semRegistro) {
                $quem = $s->validos == 1 ? 'Na única soneca com sinal registrado' : 'Nas ' . $s->validos . ' sonecas com sinal registrado';
            } else {
                $quem = $s->validos == 1 ? 'Na soneca registrada' : 'Nas ' . $s->validos . ' sonecas';
            }
            $texto = $quem . ', o primeiro sinal veio ' . $unico . $ref;
        } else {
            $texto = ($s->dentro ? 'Em ' . $s->dentro . ' das ' : 'Em nenhuma das ') . $s->validos . ' sonecas'
                . ', o primeiro sinal veio na faixa esperada' . $ref;
            if ($s->antes && $s->depois) {
                $texto .= ' Em ' . $s->antes . ' veio antes e em ' . $s->depois . ', depois.';
            } elseif ($s->antes) {
                $texto .= ' Nas outras ' . $s->antes . ', veio antes.';
            } elseif ($s->depois) {
                $texto .= ' Nas outras ' . $s->depois . ', veio depois.';
            }
        }
        if ($s->semRegistro) {
            $texto .= ' Em ' . $s->semRegistro . ' ' . self::plural($s->semRegistro, 'soneca', 'sonecas') . ', o sinal não foi registrado.';
        }

        return $texto;
    }

    public static function sinalAoSono($r)
    {
        $s = $r->sinalAoSono;
        if (!$s->validos || $s->max === null) {
            return null;
        }
        $limite = $s->max == 60 ? 'uma hora' : $s->max . ' minutos';
        if (!$s->acima) {
            return ($s->validos == 1 ? 'Na soneca registrada' : 'Nas ' . $s->validos . ' sonecas')
                . ', a criança dormiu em até ' . $limite . ' após o sinal.';
        }

        if (!$s->dentro) {
            return ($s->validos == 1 ? 'Na soneca registrada' : 'Nas ' . $s->validos . ' sonecas')
                . ', a criança levou mais de ' . $limite . ' para dormir após o sinal.';
        }

        return 'Em ' . $s->dentro . ' das ' . $s->validos . ' sonecas'
            . ', a criança dormiu em até ' . $limite . ' após o sinal. Em ' . $s->acima . ', levou mais tempo.';
    }

    public static function ritual($r)
    {
        $x = $r->ritual;
        if (!$x->validos) {
            return 'O ritual da noite não foi registrado com início e horário em que dormiu.';
        }

        if ($x->validos == 1) {
            $texto = 'O ritual registrado durou ' . $x->min . ' minutos.';
        } else {
            $faixa = $x->min == $x->max ? $x->min . ' minutos' : 'de ' . $x->min . ' a ' . $x->max . ' minutos';
            $partes = [];
            if ($x->abaixo30) {
                $partes[] = $x->abaixo30 . ' com menos de 30';
            }
            if ($x->igual30) {
                $partes[] = $x->igual30 . ' com exatamente 30';
            }
            if ($x->acima30) {
                $partes[] = $x->acima30 . ' com mais de 30';
            }
            $texto = 'Os ' . $x->validos . ' rituais registrados duraram ' . $faixa . ': ' . self::juntar($partes) . '.';
        }

        return $texto . ' A duração do ritual, sozinha, não mostra quanto tempo vocês passaram ninando ou tentando fazer a criança dormir. Isso será olhado na análise.';
    }

    public static function despertares($r)
    {
        $d = $r->despertares;
        if (!$d->total) {
            $infos = array_map(function ($n) {
                return $n->info;
            }, $d->porNoite);
            $todasSem = $infos && count(array_filter($infos, function ($i) {
                return $i === 'nenhum_observado';
            })) === count($infos);

            return $todasSem
                ? 'Vocês não observaram despertares nas noites registradas.'
                : 'Nenhum despertar foi registrado na semana. Isso não confirma que a criança não acordou.';
        }

        $porNoite = $d->minPorNoite == $d->maxPorNoite
            ? $d->minPorNoite . ' por noite'
            : 'de ' . $d->minPorNoite . ' a ' . $d->maxPorNoite . ' por noite';
        $texto = 'Vocês registraram ' . $d->total . ' ' . self::plural($d->total, 'despertar', 'despertares') . ' na semana, ' . $porNoite . '.';
        if ($d->noitesSemRegistro) {
            $texto .= ' Em ' . $d->noitesSemRegistro . ' ' . self::plural($d->noitesSemRegistro, 'noite', 'noites') . ', nenhum despertar foi registrado.';
        }
        if ($d->ate5) {
            $texto .= ' Em ' . $d->ate5 . ', o sono voltou em até cinco minutos.';
            if ($d->maiores) {
                $texto .= count($d->maiores) == 1
                    ? ' O outro durou ' . $d->maiores[0] . ' minutos.'
                    : ' Os outros duraram ' . self::juntar($d->maiores) . ' minutos.';
            }
        } elseif ($d->maiores) {
            $texto .= ' Os despertares duraram ' . self::juntar($d->maiores) . ' minutos.';
        }
        if ($d->semDuracao) {
            $texto .= ' Em ' . $d->semDuracao . ', a duração não foi registrada.';
        }

        // Ajuda por episódio, quando registrada (sem atribuir causa)
        if ($d->comDesfecho) {
            $partes = [];
            if ($d->comAjuda) {
                $partes[] = 'em ' . $d->comAjuda . ' vocês ajudaram';
            }
            if ($d->semAjuda) {
                $partes[] = 'em ' . $d->semAjuda . ' voltou a dormir sem ajuda';
            }
            if ($d->ajudaDesconhecida) {
                $partes[] = 'em ' . $d->ajudaDesconhecida . ' não se sabe';
            }
            $texto .= ' Sobre a ajuda: ' . self::juntar($partes) . '.';
        } else {
            $texto .= ' Vamos observar também quantas vezes vocês precisaram ajudar.';
        }

        // Lacunas de R1 (movimento do dia) e E1 (como acordou nos despertares longos)
        $a = $r->atividade;
        $faltas = [];
        if ($a->diasSemRegistro) {
            $faltas[] = $a->diasComRegistro || $a->diasNaoSabe
                ? 'quanto a criança se movimentou em ' . $a->diasSemRegistro . ' ' . self::plural($a->diasSemRegistro, 'dia', 'dias')
                : 'quanto a criança se movimentou durante o dia';
        }
        if ($d->longosSemEstado) {
            $faltas[] = $d->comEstado ? 'como acordou em ' . $d->longosSemEstado . ' ' . self::plural($d->longosSemEstado, 'despertar longo', 'despertares longos')
                : 'como acordou em cada despertar';
        }
        if ($faltas) {
            $texto .= ' Faltou saber ' . self::juntar($faltas) . '.';
        }

        return $texto;
    }

    public static function cobertura($r)
    {
        $c = $r->cobertura;
        if (!$c->noites) {
            return null;
        }
        $texto = 'Acompanhamento das noites: ' . $c->completas . ' ' . self::plural($c->completas, 'acompanhada', 'acompanhadas') . ' por inteiro, '
            . $c->parciais . ' em parte e ' . $c->semConfirmacao . ' sem confirmação.';
        if (!$c->completas) {
            $texto .= ' Os totais da noite mostram só o que foi registrado.';
        }

        return $texto;
    }

    private static function plural($n, $um, $varios)
    {
        return $n == 1 ? $um : $varios;
    }

    private static function juntar(array $itens)
    {
        $itens = array_values($itens);
        if (count($itens) <= 1) {
            return implode('', $itens);
        }
        $ultimo = array_pop($itens);

        return implode(', ', $itens) . ' e ' . $ultimo;
    }
}
