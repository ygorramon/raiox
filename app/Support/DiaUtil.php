<?php

namespace App\Support;

use Carbon\Carbon;

class DiaUtil
{
    /**
     * Início (00:00) do primeiro dia útil depois de $data.
     */
    public static function proximo($data)
    {
        $dia = Carbon::parse($data)->startOfDay()->addDay();

        while (!self::ehDiaUtil($dia)) {
            $dia->addDay();
        }

        return $dia;
    }

    public static function ehDiaUtil(Carbon $dia)
    {
        return !$dia->isWeekend() && !in_array($dia->format('Y-m-d'), self::feriados($dia->year));
    }

    /**
     * Feriados nacionais, mais Carnaval e Corpus Christi (pontos facultativos).
     */
    public static function feriados($ano)
    {
        $fixos = ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25'];
        $feriados = array_map(function ($mesDia) use ($ano) {
            return "$ano-$mesDia";
        }, $fixos);

        $pascoa = self::pascoa($ano);
        $feriados[] = $pascoa->copy()->subDays(48)->format('Y-m-d'); // Carnaval (segunda)
        $feriados[] = $pascoa->copy()->subDays(47)->format('Y-m-d'); // Carnaval (terça)
        $feriados[] = $pascoa->copy()->subDays(2)->format('Y-m-d');  // Sexta-feira Santa
        $feriados[] = $pascoa->copy()->addDays(60)->format('Y-m-d'); // Corpus Christi

        return $feriados;
    }

    // Domingo de Páscoa (algoritmo de Meeus/Jones/Butcher)
    private static function pascoa($ano)
    {
        $a = $ano % 19;
        $b = intdiv($ano, 100);
        $c = $ano % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mes = intdiv($h + $l - 7 * $m + 114, 31);
        $dia = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($ano, $mes, $dia)->startOfDay();
    }
}
