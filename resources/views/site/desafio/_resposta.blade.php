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
                    @if ($challenge->pedePrioridades())
                        <div class="card-panel {{ $challenge->prioridadesRespondidas() ? 'grey lighten-4' : 'amber lighten-4' }}" style="margin-top: 15px;">
                            @if ($challenge->prioridadesRespondidas())
                                <b>Prioridade de vocês:</b> {{ $challenge->prioridades['prioridade'] }}<br>
                                <b>Querem manter:</b> {{ $challenge->prioridades['manter'] }}<br>
                                <a href="{{ route('desafio.prioridades', $challenge->id) }}">Editar respostas</a>
                            @else
                                <b>Conte o que é prioridade para vocês.</b> Leva poucos minutos e abre a análise do Dr. Odilo.<br>
                                <a class="btn-small amber darken-3" style="margin-top: 8px;" href="{{ route('desafio.prioridades', $challenge->id) }}">Responder agora</a>
                            @endif
                        </div>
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
                        @if ($challenge->prioridadesRespondidas())
                            <div class="card-panel grey lighten-4">
                                <b>O que vocês pediram:</b> {{ $challenge->prioridades['prioridade'] }}<br>
                                <b>O que querem manter:</b> {{ $challenge->prioridades['manter'] }}
                            </div>
                        @endif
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
