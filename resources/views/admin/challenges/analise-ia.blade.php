@extends('adminlte::page')

@section('title', 'Análise por IA')

@section('content_header')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="#">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="{{ route('challenge.availables') }}">Desafios</a></li>
        <li class="breadcrumb-item active">Análise por IA - Desafio {{ $challenge->id }}</li>
    </ol>
@stop

@section('content')
    @if (session('sucesso'))
        <div class="alert alert-success">{{ session('sucesso') }}</div>
    @endif

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Desafio {{ $challenge->id }} - {{ $challenge->client->name }} ({{ $challenge->client->nameBaby }})</h3>
        </div>
        <div class="card-body">
            <p>
                <strong>Status:</strong> {{ $challenge->status }}<br>
                <strong>Finalizado pela mãe em:</strong>
                {{ $challenge->sended_at ? \Carbon\Carbon::parse($challenge->sended_at)->format('d/m/Y H:i') : 'ainda não finalizado' }}
            </p>

            <h5>1. Baixar os dados do desafio</h5>
            <p>Envie este arquivo ao ChatGPT para gerar a análise.</p>
            <a href="{{ route('challenge.analise-ia.exportar', $challenge->id) }}" class="btn btn-primary">
                <i class="fas fa-download"></i> Baixar dados (.txt)
            </a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <h5>2. Resposta para a mãe</h5>

            @if ($challenge->resposta_liberada_em)
                <div class="alert {{ $challenge->respostaLiberada() ? 'alert-success' : 'alert-info' }}">
                    @if ($challenge->respostaLiberada())
                        A mãe já pode ver a resposta (liberada em {{ $challenge->resposta_liberada_em->format('d/m/Y H:i') }}).
                    @else
                        A mãe verá a resposta a partir de {{ $challenge->resposta_liberada_em->format('d/m/Y') }}.
                    @endif
                </div>
            @else
                <div class="alert alert-secondary">
                    Ao salvar, a resposta ficará disponível para a mãe em
                    {{ $previsaoLiberacao->isFuture() ? $previsaoLiberacao->format('d/m/Y') : 'imediatamente' }}
                    (próximo dia útil após ela finalizar o desafio).
                </div>
            @endif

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
                    <label>Texto da resposta (cole aqui a resposta do ChatGPT, revisada):</label>
                    <textarea name="resposta_texto" class="form-control" rows="18">{{ old('resposta_texto', $challenge->resposta_texto) }}</textarea>
                </div>

                <div class="form-group">
                    <label>Arquivo da resposta (opcional - .txt, .pdf, .doc, .docx, até 10 MB):</label>
                    <input type="file" name="resposta_arquivo" class="form-control" accept=".txt,.pdf,.doc,.docx">
                    @if ($challenge->resposta_arquivo)
                        <p class="mt-2">
                            Arquivo atual:
                            <a href="{{ route('challenge.analise-ia.arquivo', $challenge->id) }}">{{ $challenge->resposta_arquivo_nome }}</a>
                            <label class="ml-3 font-weight-normal">
                                <input type="checkbox" name="remover_arquivo" value="1"> remover arquivo
                            </label>
                        </p>
                    @endif
                </div>

                <button type="submit" class="btn btn-success">Salvar resposta</button>
            </form>
        </div>
    </div>
@stop
