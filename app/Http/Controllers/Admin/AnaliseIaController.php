<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnaliseVersao;
use App\Models\Challenge;
use App\Models\Complemento;
use App\Models\RotinaVersao;
use App\Services\AnaliseRotina;
use App\Services\Complementos;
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

        // Fase 3: painel noite a noite, complementos e versões anteriores dos dias
        $semana = $challenge->tipo == 2 ? AnaliseRotina::semana($challenge) : null;
        $complementos = $challenge->complementos()->with('user')->get();
        $lacunas = $challenge->tipo == 2 && $challenge->sended_at ? Complementos::lacunas($challenge) : [];
        $versoesDias = $challenge->rotinaVersoes()->get();

        // Fase 4: rodadas da ficha breve
        $acompanhamentos = $challenge->acompanhamentos()->with('noites', 'retornos', 'versoes')->get();

        return view('admin.challenges.analise-ia', compact(
            'challenge', 'versoes', 'textoDesafio', 'usuarios', 'semana', 'complementos', 'lacunas', 'versoesDias', 'acompanhamentos'
        ));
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

    // Página 8: o revisor escolhe as lacunas (e perguntas livres) que a família vai responder
    public function complementoCriar(Request $request, $id)
    {
        $challenge = Challenge::findOrFail($id);

        $request->validate([
            'itens' => 'nullable|array',
            'itens.*' => 'string|max:200',
            'livres' => 'nullable|array|max:5',
            'livres.*.pergunta' => 'nullable|string|max:500',
            'livres.*.day' => 'nullable|integer|min:1|max:7',
        ]);

        if (!$challenge->sended_at || $challenge->tipo != 2) {
            return back()->withErrors(['complemento' => 'O complemento só pode ser pedido depois que a família envia o desafio.']);
        }
        if ($challenge->complementoAberto) {
            return back()->withErrors(['complemento' => 'Já existe um pedido aberto. Cancele-o antes de fazer outro.']);
        }

        $complemento = Complementos::criar($challenge, $request->input('itens', []), $request->input('livres', []), Auth::id());
        if (!$complemento) {
            return back()->withErrors(['complemento' => 'Escolha ao menos um item ou escreva uma pergunta.']);
        }

        return redirect()->route('challenge.analise-ia', $challenge->id)
            ->with('sucesso', 'Pedido de complemento criado com ' . count($complemento->itens) . ' item(ns). A família vê o aviso na página do desafio.');
    }

    public function complementoCancelar($id, $complementoId)
    {
        $complemento = Complemento::where('challenge_id', $id)->findOrFail($complementoId);
        if ($complemento->aberto()) {
            $complemento->status = 'cancelado';
            $complemento->save();
        }

        return redirect()->route('challenge.analise-ia', $id)->with('sucesso', 'Pedido de complemento cancelado.');
    }

    // T32: a versão anterior de um dia continua acessível
    public function versao($id, $versaoId)
    {
        $versao = RotinaVersao::where('challenge_id', $id)->findOrFail($versaoId);
        $dados = [];
        foreach ((array) $versao->dados as $campo => $valor) {
            $dados[$campo] = AnaliseRotina::decodificar($valor) ?? $valor;
        }

        return response(
            'Desafio ' . $id . ' | Dia ' . $versao->day . ' | versão anterior guardada em ' . $versao->created_at->format('d/m/Y H:i')
            . ' (motivo: ' . ($versao->origem === 'complemento' ? 'complemento nº ' . $versao->complemento_id : 'reenvio do dia pela família') . ")\n\n"
            . json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
            200,
            ['Content-Type' => 'text/plain; charset=UTF-8']
        );
    }
}
