<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Rotina;
use App\Models\RotinaVersao;
use Illuminate\Http\Request;

class RotinaController extends Controller
{
   public function store(Request $request, $id, $day)
{
    $data = $request->all();

    // Ajusta formato da data (se vier dd/mm/yyyy)
        if (isset($data['data']) && !empty($data['data'])) {
            try {
                $data['data'] = \Carbon\Carbon::createFromFormat('d/m/Y', $data['data'])->format('Y-m-d');
            } catch (\Exception $e) {
                // Se houver erro na conversão, usa data atual
                $data['data'] = now()->format('Y-m-d');
            }
        } else {
            $data['data'] = now()->format('Y-m-d');
        }

        // Reenvio do mesmo dia atualiza o registro existente (o mais recente), sem duplicar
        $rotina = Rotina::where('challenge_id', $id)->where('day', $day)->orderByDesc('id')->first() ?: new Rotina();
        $rotina->fill([
            'day' => $day,
            'challenge_id' => $id,
            'data' => $data['data'],
            'inicioDia' => $request->input('inicioDia'),
            'historicoSonecas' => $request->input('historicoSonecas'),
            'ritualNoturno' => $request->input('ritualNoturno'),
            'historicoDespertares' => $request->input('historicoDespertares'),
            'resumo' => $request->input('resumo'),
            'idadeBebe' => $request->input('idadeBebe'),
            'tempoAcordadoEsperado' => $request->input('tempoAcordadoEsperado'),
            'observacoes' => $request->input('observacoes'),
        ]);

        // T32: a versão anterior continua acessível; reenvio idêntico não gera versão
        \Illuminate\Support\Facades\DB::transaction(function () use ($rotina) {
            if ($rotina->exists && RotinaVersao::mudou($rotina)) {
                RotinaVersao::guardar($rotina, 'diario');
            }
            $rotina->save();
        });

        return redirect()->route('desafio.show', $id)
            ->with('success', 'Rotina salva com sucesso!')
            ->with('limpar_rascunho', 'd7:' . $id . ':' . $day . ':');
        ;
}

    public function show($id, $day)
    {
        $rotina = Rotina::with('challenge')
            ->where('challenge_id', $id)
            ->where('day', $day)
            ->orderByDesc('id')
            ->first();

        if (!$rotina) {
            return view('site.desafio.view6', ['rotina' => null]);
        }

        return view('site.desafio.view6', compact('rotina'));
    }
}
