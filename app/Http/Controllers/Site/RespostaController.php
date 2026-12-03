<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class RespostaController extends Controller
{
    // Arquivo da análise, só para a dona do desafio e após a liberação
    public function arquivo($id)
    {
        $challenge = Challenge::findOrFail($id);

        if ($challenge->client_id != Auth::guard('clients')->id()
            || !$challenge->respostaLiberada()
            || !$challenge->resposta_arquivo
            || !Storage::exists($challenge->resposta_arquivo)) {
            abort(404);
        }

        return Storage::download($challenge->resposta_arquivo, $challenge->resposta_arquivo_nome);
    }
}
