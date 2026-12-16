<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnaliseVersao;
use App\Models\Challenge;
use App\Services\DesafioExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class AnaliseIaController extends Controller
{
    // Fila de desafios enviados no fluxo de análise pessoal
    public function fila(Request $request)
    {
        $inicio = config('services.analise_ia.inicio');

        $query = Challenge::with('client')
            ->whereNotNull('sended_at')
            ->where(function ($q) use ($inicio) {
                $q->whereNotNull('rascunho_em')->orWhereNotNull('resposta_liberada_em');
                if ($inicio) {
                    $q->orWhere('sended_at', '>=', $inicio);
                }
            })
            ->orderBy('sended_at');

        $todas = $request->get('ver') === 'todas';
        $challenges = $query->get();

        if (!$todas) {
            $challenges = $challenges->filter(function ($c) {
                return !$c->respostaLiberada() || $c->rascunhoPendente() || $c->dadosAlteradosAposAprovacao();
            });
        }

        $usuarios = \App\User::pluck('name', 'id');

        return view('admin.challenges.analise-fila', compact('challenges', 'todas', 'usuarios'));
    }

    public function show($id, DesafioExport $export)
    {
        $challenge = Challenge::with('client')->findOrFail($id);
        $versoes = $challenge->versoesAnalise()->with('user')->get();
        $textoDesafio = $export->texto($challenge);
        $usuarios = \App\User::pluck('name', 'id');

        return view('admin.challenges.analise-ia', compact('challenge', 'versoes', 'textoDesafio', 'usuarios'));
    }

    public function exportar($id, DesafioExport $export)
    {
        $challenge = Challenge::with('client')->findOrFail($id);

        return response($export->texto($challenge), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="desafio-' . $challenge->id . '.txt"',
        ]);
    }

    public function salvar(Request $request, $id)
    {
        $challenge = Challenge::findOrFail($id);

        $request->validate([
            'rascunho_texto' => 'nullable|string',
            'rascunho_arquivo' => 'nullable|file|mimes:txt,pdf,doc,docx|max:10240',
            'acao' => 'required|in:rascunho,aprovar',
        ]);

        // Arquivos antigos ficam guardados: o histórico aponta para eles
        if ($request->has('remover_arquivo')) {
            $challenge->rascunho_arquivo = null;
            $challenge->rascunho_arquivo_nome = null;
        }
        if ($request->hasFile('rascunho_arquivo')) {
            $arquivo = $request->file('rascunho_arquivo');
            $challenge->rascunho_arquivo = $arquivo->store('respostas');
            $challenge->rascunho_arquivo_nome = $arquivo->getClientOriginalName();
        }

        $challenge->rascunho_texto = $request->rascunho_texto;

        if (!$challenge->temRascunho()) {
            return back()->withInput()->withErrors(['rascunho_texto' => 'Cole o texto da análise ou envie um arquivo.']);
        }

        $aprovar = $request->acao === 'aprovar';
        if ($aprovar && !$challenge->sended_at) {
            return back()->withInput()->withErrors(['acao' => 'O desafio ainda não foi enviado pela mãe.']);
        }

        $challenge->rascunho_por = Auth::id();
        $challenge->rascunho_em = now();
        $challenge->user_id = $challenge->user_id ?: Auth::id();
        $this->registrar($challenge, 'rascunho');

        if ($aprovar) {
            // A mãe passa a ver esta versão imediatamente
            $challenge->resposta_texto = $challenge->rascunho_texto;
            $challenge->resposta_arquivo = $challenge->rascunho_arquivo;
            $challenge->resposta_arquivo_nome = $challenge->rascunho_arquivo_nome;
            $challenge->resposta_liberada_em = now();
            $challenge->resposta_aprovada_por = Auth::id();
            $challenge->answered_at = $challenge->answered_at ?: now();
            $this->registrar($challenge, 'aprovada');
        }

        $challenge->save();

        return redirect()->route('challenge.analise-ia', $challenge->id)
            ->with('sucesso', $aprovar ? 'Análise aprovada e liberada para a mãe.' : 'Rascunho salvo. A mãe ainda não vê esta versão.');
    }

    public function arquivo(Request $request, $id)
    {
        $challenge = Challenge::findOrFail($id);

        if ($versao = $request->get('versao')) {
            $v = AnaliseVersao::where('challenge_id', $challenge->id)->findOrFail($versao);
            $caminho = $v->arquivo;
            $nome = $v->arquivo_nome;
        } elseif ($request->get('de') === 'rascunho') {
            $caminho = $challenge->rascunho_arquivo;
            $nome = $challenge->rascunho_arquivo_nome;
        } else {
            $caminho = $challenge->resposta_arquivo;
            $nome = $challenge->resposta_arquivo_nome;
        }

        if (!$caminho || !Storage::exists($caminho)) {
            abort(404);
        }

        return Storage::download($caminho, $nome);
    }

    private function registrar(Challenge $challenge, $acao)
    {
        AnaliseVersao::create([
            'challenge_id' => $challenge->id,
            'user_id' => Auth::id(),
            'acao' => $acao,
            'texto' => $challenge->rascunho_texto,
            'arquivo' => $challenge->rascunho_arquivo,
            'arquivo_nome' => $challenge->rascunho_arquivo_nome,
        ]);
    }
}
