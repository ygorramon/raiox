@php $etapa = $challenge->etapa(); @endphp

@if (!$challenge->sended_at && $etapa->codigo !== 'abortado')
    <div class="row">
        <div class="col s12">
            <div class="card card-default">
                <div class="card-content">
                    <h4 class="card-title">{{ $etapa->rotulo }}</h4>
                    <p>Próximo passo: {{ $etapa->acao }}</p>
                    @if ($etapa->codigo === 'pronto')
                        <p>A prévia automática já está disponível. Quando quiser, envie o desafio para a análise pessoal no fim da tabela abaixo.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@elseif ($challenge->sended_at && $challenge->usaAnaliseIa())
    <div class="row">
        <div class="col s12">
            <div class="card card-default">
                <div class="card-content">
                    <h4 class="card-title">Sua Análise</h4>

                    @if ($challenge->respostaLiberada())
                        @if ($challenge->resposta_texto)
                            <div style="white-space: pre-line; line-height: 1.6;">{{ $challenge->resposta_texto }}</div>
                        @endif

                        @if ($challenge->resposta_arquivo)
                            <p style="margin-top: 20px;">
                                <a class="btn red" href="{{ route('desafio.resposta.arquivo', $challenge->id) }}">
                                    Baixar análise ({{ $challenge->resposta_arquivo_nome }})
                                </a>
                            </p>
                        @endif
                    @else
                        <p><b>{{ $etapa->rotulo }}</b></p>
                        <p>Recebemos o seu desafio em {{ \Carbon\Carbon::parse($challenge->sended_at)->format('d/m/Y \à\s H:i') }}.</p>
                        <p>A análise pessoal do Dr. Odilo está prevista até <b>{{ $challenge->prazoAnalise()->format('d/m/Y') }}</b> (próximo dia útil) e aparecerá aqui, nesta página.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endif
