<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Services\FichaBreve;
use Carbon\Carbon;
use Illuminate\Http\Request;

// Fase 4: ficha breve preenchida pela família depois da orientação (página 15).
// O dono do desafio é conferido pelo middleware client.challenge.
class AcompanhamentoController extends Controller
{
    public function show($id)
    {
        $challenge = Challenge::findOrFail($id);
        $a = $this->aberto($challenge);
        if (!$a) {
            return redirect()->route('desafio.show', $id)->with('sucesso', 'Não há acompanhamento aberto neste desafio.');
        }

        return view('site.desafio.acompanhamento', compact('challenge', 'a'));
    }

    public function d0(Request $request, $id)
    {
        $challenge = Challenge::findOrFail($id);
        $a = $this->aberto($challenge);
        if (!$a) {
            return redirect()->route('desafio.show', $id)->with('sucesso', 'Este acompanhamento foi encerrado pela equipe.');
        }

        list($d0, $erro) = FichaBreve::normalizarD0((array) $request->input('d0', []));
        if ($erro) {
            return redirect()->route('desafio.acompanhamento', $id)->withErrors(['d0' => $erro])->withInput();
        }
        FichaBreve::salvarD0($a, $d0);

        return redirect()->route('desafio.acompanhamento', $id)->with('sucesso', 'Resposta salva.');
    }

    public function noite($id, $noite)
    {
        $challenge = Challenge::findOrFail($id);
        $a = $this->aberto($challenge);
        $noite = (int) $noite;
        if (!$a || $noite < 1 || $noite > FichaBreve::NOITES) {
            return redirect()->route('desafio.acompanhamento', $id);
        }
        $registro = $a->noites->firstWhere('noite', $noite);

        return view('site.desafio.acompanhamento_noite', compact('challenge', 'a', 'noite', 'registro'));
    }

    public function salvarNoite(Request $request, $id, $noite)
    {
        $challenge = Challenge::findOrFail($id);
        $a = $this->aberto($challenge);
        $noite = (int) $noite;
        if (!$a) {
            return redirect()->route('desafio.show', $id)->with('sucesso', 'Este acompanhamento foi encerrado pela equipe. Nada foi alterado.');
        }
        if ($noite < 1 || $noite > FichaBreve::NOITES) {
            abort(404);
        }

        list($dados, $erros) = FichaBreve::normalizarNoite((array) $request->input('f', []));

        // Data da noite: obrigatória, não futura e sem repetir outra noite da mesma rodada
        $data = (string) $request->input('data');
        try {
            $dia = Carbon::createFromFormat('Y-m-d', $data)->startOfDay();
        } catch (\Exception $e) {
            $dia = null;
        }
        if (!$dia || $dia->format('Y-m-d') !== $data) {
            $erros['data'] = 'Informe a data da noite.';
        } elseif ($dia->gt(today())) {
            $erros['data'] = 'A data não pode ser no futuro.';
        } elseif ($dia->lt($a->created_at->copy()->startOfDay()->subDays(7))) {
            // A família pode ter começado o plano alguns dias antes de a rodada ser aberta; antes disso é outro período (T33)
            $erros['data'] = 'A data é muito anterior ao início deste acompanhamento (' . $a->created_at->format('d/m/Y') . ').';
        } elseif ($a->noites->where('noite', '!=', $noite)->first(function ($n) use ($data) { return $n->data->format('Y-m-d') === $data; })) {
            $erros['data'] = 'Outra noite deste acompanhamento já usa esta data.';
        }

        if ($erros) {
            return redirect()->route('desafio.acompanhamento.noite', [$id, $noite])
                ->withErrors($erros)->withInput()
                ->with('erro', 'Confira os campos marcados. Nada desta noite foi alterado ainda.');
        }

        FichaBreve::salvarNoite($a, $noite, $data, $dados);

        $situacao = FichaBreve::situacaoNoite($dados);
        return redirect()->route('desafio.acompanhamento', $id)->with('sucesso', 'Noite ' . $noite . ' salva'
            . ($situacao === 'completa' ? '.' : '. Você pode completar depois; isso não impede registrar a próxima noite.'));
    }

    public function retorno($id, $dia)
    {
        $challenge = Challenge::findOrFail($id);
        $a = $this->aberto($challenge);
        $dia = (int) $dia;
        if (!$a || !in_array($dia, [4, 7], true) || !FichaBreve::retornoDisponivel($a, $dia)) {
            return redirect()->route('desafio.acompanhamento', $id);
        }
        $retorno = $a->retornos->firstWhere('dia', $dia);

        return view('site.desafio.acompanhamento_retorno', compact('challenge', 'a', 'dia', 'retorno'));
    }

    public function salvarRetorno(Request $request, $id, $dia)
    {
        $challenge = Challenge::findOrFail($id);
        $a = $this->aberto($challenge);
        $dia = (int) $dia;
        if (!$a) {
            return redirect()->route('desafio.show', $id)->with('sucesso', 'Este acompanhamento foi encerrado pela equipe. Nada foi alterado.');
        }
        if (!in_array($dia, [4, 7], true) || !FichaBreve::retornoDisponivel($a, $dia)) {
            abort(404);
        }

        list($descanso, $erro) = FichaBreve::normalizarDescanso((array) $request->input('descanso', []));
        if ($erro) {
            return redirect()->route('desafio.acompanhamento.retorno', [$id, $dia])->withErrors(['geral' => $erro])->withInput();
        }
        FichaBreve::salvarDescanso($a, $dia, $descanso);

        return redirect()->route('desafio.acompanhamento', $id)->with('sucesso', 'Obrigado! A equipe vai ver como vocês descansaram.');
    }

    private function aberto(Challenge $challenge)
    {
        $a = $challenge->acompanhamentoAberto;
        if ($a) {
            $a->load('noites', 'retornos');
        }
        return $a;
    }
}
