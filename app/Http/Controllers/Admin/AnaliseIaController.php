<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Services\DesafioExport;
use App\Support\DiaUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class AnaliseIaController extends Controller
{
    public function show($id)
    {
        $challenge = Challenge::with('client')->findOrFail($id);
        $previsaoLiberacao = $challenge->resposta_liberada_em
            ?: DiaUtil::proximo($challenge->sended_at ?: now());

        return view('admin.challenges.analise-ia', compact('challenge', 'previsaoLiberacao'));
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
            'resposta_texto' => 'nullable|string',
            'resposta_arquivo' => 'nullable|file|mimes:txt,pdf,doc,docx|max:10240',
        ]);

        if ($request->has('remover_arquivo') || $request->hasFile('resposta_arquivo')) {
            $this->apagarArquivo($challenge);
        }

        if ($request->hasFile('resposta_arquivo')) {
            $arquivo = $request->file('resposta_arquivo');
            $challenge->resposta_arquivo = $arquivo->store('respostas');
            $challenge->resposta_arquivo_nome = $arquivo->getClientOriginalName();
        }

        $challenge->resposta_texto = $request->resposta_texto;

        if (!$challenge->temResposta()) {
            return back()->withInput()->withErrors(['resposta_texto' => 'Cole o texto da resposta ou envie um arquivo.']);
        }

        // A liberação é fixada no primeiro envio: próximo dia útil após a mãe finalizar,
        // ou imediatamente se essa data já passou.
        if (!$challenge->resposta_liberada_em) {
            $proximo = DiaUtil::proximo($challenge->sended_at ?: now());
            $challenge->resposta_liberada_em = $proximo->isFuture() ? $proximo : now();
        }

        $challenge->user_id = $challenge->user_id ?: Auth::id();
        $challenge->answered_at = $challenge->answered_at ?: now();
        $challenge->save();

        return redirect()->route('challenge.analise-ia', $challenge->id)->with('sucesso', 'Resposta salva.');
    }

    public function arquivo($id)
    {
        $challenge = Challenge::findOrFail($id);

        if (!$challenge->resposta_arquivo || !Storage::exists($challenge->resposta_arquivo)) {
            abort(404);
        }

        return Storage::download($challenge->resposta_arquivo, $challenge->resposta_arquivo_nome);
    }

    private function apagarArquivo(Challenge $challenge)
    {
        if ($challenge->resposta_arquivo) {
            Storage::delete($challenge->resposta_arquivo);
        }
        $challenge->resposta_arquivo = null;
        $challenge->resposta_arquivo_nome = null;
    }
}
