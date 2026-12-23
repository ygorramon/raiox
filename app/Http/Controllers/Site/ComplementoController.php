<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Services\Complementos;
use Illuminate\Http\Request;

// A família responde só os itens pedidos pelo revisor (página 8, T6, T7). O dono é conferido pelo middleware.
class ComplementoController extends Controller
{
    public function show($id)
    {
        $challenge = Challenge::findOrFail($id);
        $complemento = $challenge->complementoAberto;

        if (!$complemento) {
            return redirect()->route('desafio.show', $id)->with('sucesso', 'Não há perguntas pendentes neste desafio.');
        }

        return view('site.desafio.complemento', compact('challenge', 'complemento'));
    }

    public function salvar(Request $request, $id)
    {
        $challenge = Challenge::findOrFail($id);
        $complemento = $challenge->complementoAberto;

        if (!$complemento) {
            // Reenvio depois de concluir (conexão caiu na volta): nada é aplicado de novo
            $ultimo = $challenge->complementos()->get()->last();
            return redirect()->route('desafio.show', $id)
                ->with('sucesso', $ultimo && $ultimo->status === 'cancelado'
                    ? 'Este pedido de detalhes foi encerrado pela equipe.'
                    : 'Suas respostas já foram recebidas. Obrigado!')
                ->with('limpar_complemento', true);
        }

        $concluir = $request->input('acao') === 'concluir';
        $erros = Complementos::responder($complemento, (array) $request->input('r', []), $concluir);

        if ($erros) {
            return redirect()->route('desafio.complemento', $id)
                ->withErrors($erros)
                ->withInput()
                ->with('erro', $concluir ? 'Faltam algumas respostas. Confira os itens marcados.' : 'Algumas respostas precisam de ajuste; o restante foi salvo.');
        }

        if ($concluir) {
            return redirect()->route('desafio.show', $id)
                ->with('sucesso', 'Respostas enviadas. Obrigado! A equipe vai considerar estes detalhes na sua análise.')
                ->with('limpar_complemento', true);
        }

        return redirect()->route('desafio.complemento', $id)->with('sucesso', 'Respostas salvas. Você pode continuar depois.');
    }
}
