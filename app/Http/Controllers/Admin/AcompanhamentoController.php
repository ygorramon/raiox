<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Acompanhamento;
use App\Models\AcompanhamentoVersao;
use App\Models\Challenge;
use App\Services\FichaBreve;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

// Fase 4: a revisora abre a rodada, registra as decisões dos dias 4 e 7 e encerra
class AcompanhamentoController extends Controller
{
    public function abrir(Request $request, $id)
    {
        $challenge = Challenge::findOrFail($id);
        $request->validate([
            'plano_versao' => 'required|string|max:120',
            'ajuste' => 'nullable|string|max:2000',
            'reusar_d0' => 'nullable|boolean',
        ]);

        if (!$challenge->respostaLiberada()) {
            return back()->withErrors(['acompanhamento' => 'O acompanhamento só abre depois que a análise é liberada para a família.']);
        }

        $novo = DB::transaction(function () use ($challenge, $request) {
            // Uma rodada aberta por vez: abrir outra encerra a anterior, que fica guardada
            $anterior = $challenge->acompanhamentos()->lockForUpdate()->get()->last();
            if ($anterior && $anterior->aberto()) {
                $anterior->update(['status' => 'encerrado', 'encerrado_por' => Auth::id(), 'encerrado_em' => now()]);
            }

            $d0 = null;
            if ($request->boolean('reusar_d0') && $anterior && $anterior->d0) {
                $d0 = $anterior->d0;
                $d0['origem'] = 'rodada ' . $anterior->rodada . ' (plano ' . $anterior->plano_versao . '), por escolha da revisora';
            }

            return Acompanhamento::create([
                'challenge_id' => $challenge->id,
                'rodada' => $anterior ? $anterior->rodada + 1 : 1,
                'plano_versao' => $request->plano_versao,
                'ajuste' => $request->ajuste,
                'd0' => $d0,
                'status' => 'aberto',
                'aberto_por' => Auth::id(),
            ]);
        });

        return redirect()->to(route('challenge.analise-ia', $challenge->id) . '#acompanhamento')
            ->with('sucesso', 'Rodada ' . $novo->rodada . ' aberta. A família vê o aviso na página do desafio.');
    }

    public function encerrar($id, $acompanhamentoId)
    {
        $a = Acompanhamento::where('challenge_id', $id)->findOrFail($acompanhamentoId);
        if ($a->aberto()) {
            $a->update(['status' => 'encerrado', 'encerrado_por' => Auth::id(), 'encerrado_em' => now()]);
        }

        return redirect()->to(route('challenge.analise-ia', $id) . '#acompanhamento')
            ->with('sucesso', 'Rodada ' . $a->rodada . ' encerrada. Os registros continuam guardados.');
    }

    public function decisao(Request $request, $id, $acompanhamentoId, $dia)
    {
        $a = Acompanhamento::where('challenge_id', $id)->findOrFail($acompanhamentoId);
        $dia = (int) $dia;
        if (!in_array($dia, [4, 7], true)) {
            abort(404);
        }
        $request->validate([
            'decisao' => 'required|in:' . implode(',', array_keys(FichaBreve::DECISOES)),
            'nota' => 'nullable|string|max:2000',
        ]);

        FichaBreve::salvarDecisao($a, $dia, $request->decisao, $request->nota, Auth::id());

        return redirect()->to(route('challenge.analise-ia', $id) . '#acompanhamento')
            ->with('sucesso', 'Decisão do dia ' . $dia . ' registrada.');
    }

    // Valor anterior guardado de uma correção (texto simples)
    public function versao($id, $versaoId)
    {
        $v = AcompanhamentoVersao::whereHas('acompanhamento', function ($q) use ($id) {
            $q->where('challenge_id', $id);
        })->findOrFail($versaoId);

        $tipos = ['d0' => 'D0', 'noite' => 'noite ' . $v->ref, 'descanso' => 'descanso do dia ' . $v->ref, 'decisao' => 'decisão do dia ' . $v->ref];

        return response(
            'Desafio ' . $id . ' | Rodada ' . $v->acompanhamento->rodada . ' | ' . ($tipos[$v->tipo] ?? $v->tipo)
            . ' | valor anterior guardado em ' . $v->created_at->format('d/m/Y H:i')
            . ' (alterado por: ' . ($v->autor === 'familia' ? 'família' : 'usuário ' . $v->autor) . ")\n\n"
            . json_encode($v->dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
            200,
            ['Content-Type' => 'text/plain; charset=UTF-8']
        );
    }
}
