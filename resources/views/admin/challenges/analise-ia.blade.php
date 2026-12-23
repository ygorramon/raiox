@extends('adminlte::page')

@section('title', 'Análise pessoal')

@section('content_header')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('challenge.analise-ia.fila') }}">Fila de análises</a></li>
        <li class="breadcrumb-item active">Desafio {{ $challenge->id }}</li>
    </ol>
@stop

@section('content')
    @if (session('sucesso'))
        <div class="alert alert-success">{{ session('sucesso') }}</div>
    @endif

    @php
        $prazo = $challenge->prazoAnalise();
        $textoRascunho = old('rascunho_texto', $challenge->rascunho_texto ?? $challenge->resposta_texto);
    @endphp

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Desafio {{ $challenge->id }} - {{ $challenge->client->name }} ({{ $challenge->client->nameBaby }})</h3>
        </div>
        <div class="card-body">
            <p>
                <strong>Situação:</strong> {{ $challenge->etapa()->rotulo }}<br>
                <strong>Enviado pela mãe em:</strong>
                {{ $challenge->sended_at ? \Carbon\Carbon::parse($challenge->sended_at)->format('d/m/Y H:i') : 'ainda não enviado' }}<br>
                @if ($prazo)
                    <strong>Prazo (próximo dia útil):</strong> {{ $prazo->format('d/m/Y') }}
                @endif
            </p>

            @if ($challenge->respostaLiberada())
                <div class="alert alert-success mb-2">
                    A mãe vê a versão aprovada em {{ $challenge->resposta_liberada_em->format('d/m/Y H:i') }}@if (isset($usuarios[$challenge->resposta_aprovada_por])) por {{ $usuarios[$challenge->resposta_aprovada_por] }}@endif.
                    @if ($challenge->rascunhoPendente())
                        Há uma nova versão em rascunho: a mãe continua vendo a versão aprovada até você aprovar a nova.
                    @endif
                </div>
            @endif
            @if ($challenge->dadosAlteradosAposAprovacao())
                <div class="alert alert-warning mb-2">Os registros da mãe foram alterados depois da aprovação. Revise a análise.</div>
            @endif

            <h5>1. Dados do desafio</h5>
            <p>Envie este arquivo ao ChatGPT para gerar a análise, ou consulte os dados abaixo.</p>
            @if ($challenge->pedePrioridades())
                <div class="alert {{ $challenge->prioridadesRespondidas() ? 'alert-info' : 'alert-secondary' }}">
                    @if ($challenge->prioridadesRespondidas())
                        <strong>Pedido da família:</strong> {{ $challenge->prioridades['prioridade'] }}<br>
                        <strong>Querem manter:</strong> {{ $challenge->prioridades['manter'] }}
                        <br><small>Comece a análise por aqui; as demais respostas estão no arquivo.</small>
                    @else
                        A família ainda não respondeu as prioridades.
                    @endif
                </div>
            @endif
            <a href="{{ route('challenge.analise-ia.exportar', $challenge->id) }}" class="btn btn-primary mb-2">
                <i class="fas fa-download"></i> Baixar dados (.txt)
            </a>
            <details>
                <summary>Ver dados de origem</summary>
                <pre style="white-space: pre-wrap; max-height: 500px; overflow: auto; background: #f8f9fa; padding: 12px;">{{ $textoDesafio }}</pre>
            </details>
        </div>
    </div>

    @if ($semana)
        @include('admin.challenges._painel_noites')
    @endif
    @if ($challenge->tipo == 2)
        @include('admin.challenges._complemento')
    @endif
    @include('admin.challenges._acompanhamento')

    <div class="card">
        <div class="card-body">
            <h5>2. Análise pessoal</h5>

            @if ($errors->any())
                <div class="alert alert-danger">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <form action="{{ route('challenge.analise-ia.salvar', $challenge->id) }}" method="POST" enctype="multipart/form-data">
                {{ method_field('PUT') }}
                @csrf

                <div class="form-group">
                    <label>Texto da análise (cole a resposta do ChatGPT e revise):</label>
                    <textarea name="rascunho_texto" id="rascunho_texto" class="form-control" rows="18">{{ $textoRascunho }}</textarea>
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-1" id="inserir-modelo"
                            title="Acrescenta ao fim do texto os três blocos de cada passo (página 8 do documento D7)">
                        Inserir modelo de três blocos por passo
                    </button>
                </div>

                <div class="form-group">
                    <label>Arquivo da análise (opcional - .txt, .pdf, .doc, .docx, até 10 MB):</label>
                    <input type="file" name="rascunho_arquivo" class="form-control" accept=".txt,.pdf,.doc,.docx">
                    @if ($challenge->rascunho_arquivo)
                        <p class="mt-2">
                            Arquivo do rascunho:
                            <a href="{{ route('challenge.analise-ia.arquivo', [$challenge->id, 'de' => 'rascunho']) }}">{{ $challenge->rascunho_arquivo_nome }}</a>
                            <label class="ml-3 font-weight-normal">
                                <input type="checkbox" name="remover_arquivo" value="1"> remover arquivo
                            </label>
                        </p>
                    @endif
                </div>

                <details class="mb-3">
                    <summary>Ver como a mãe verá</summary>
                    <div class="border rounded p-3 mt-2" style="max-width: 720px;">
                        <h4>Sua Análise</h4>
                        <div id="previa-mae" style="white-space: pre-line; line-height: 1.6;"></div>
                    </div>
                </details>

                <button type="submit" name="acao" value="rascunho" class="btn btn-secondary">Salvar rascunho</button>
                <button type="submit" name="acao" value="aprovar" class="btn btn-success"
                        {{ $challenge->sended_at ? '' : 'disabled' }}
                        onclick="return confirm('Aprovar e liberar esta versão? A mãe passa a ver a análise imediatamente.')">
                    Aprovar e liberar para a mãe
                </button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <h5>Histórico</h5>
            @if ($versoes->isEmpty())
                <p class="mb-0">Nenhuma versão salva.</p>
            @else
                <table class="table table-sm mb-0">
                    <thead><tr><th>Quando</th><th>Quem</th><th>Ação</th><th>Conteúdo</th></tr></thead>
                    <tbody>
                        @foreach ($versoes as $v)
                            <tr>
                                <td>{{ $v->created_at->format('d/m/Y H:i') }}</td>
                                <td>{{ optional($v->user)->name ?? '?' }}</td>
                                <td>{{ $v->acao === 'aprovada' ? 'Aprovada e liberada' : 'Rascunho salvo' }}</td>
                                <td>
                                    <details>
                                        <summary>{{ \Illuminate\Support\Str::limit($v->texto, 80) ?: '(sem texto)' }}</summary>
                                        <div style="white-space: pre-line;">{{ $v->texto }}</div>
                                    </details>
                                    @if ($v->arquivo)
                                        <a href="{{ route('challenge.analise-ia.arquivo', [$challenge->id, 'versao' => $v->id]) }}">{{ $v->arquivo_nome }}</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@stop

@section('js')
    <script>
        (function () {
            var campo = document.getElementById('rascunho_texto');
            var previa = document.getElementById('previa-mae');
            function atualizar() { previa.textContent = campo.value; }
            campo.addEventListener('input', atualizar);
            atualizar();

            // Cada passo fecha com os mesmos três blocos; o revisor escreve o conteúdo
            document.getElementById('inserir-modelo').addEventListener('click', function () {
                if (campo.value.indexOf('O que identifiquei') !== -1
                    && !confirm('O texto já tem o modelo. Inserir de novo no fim?')) {
                    return;
                }
                var blocos = '';
                for (var p = 1; p <= 4; p++) {
                    blocos += 'PASSO ' + p + '\n\n'
                        + 'O que identifiquei:\n\n\n'
                        + 'O que isso significa para o sono do seu bebê:\n\n\n'
                        + 'O que você deve fazer a partir de agora:\n\n\n';
                }
                campo.value = (campo.value.replace(/\s+$/, '') + (campo.value.trim() ? '\n\n' : '') + blocos).replace(/\s+$/, '') + '\n';
                atualizar();
                campo.focus();
            });
        })();
    </script>
@stop
