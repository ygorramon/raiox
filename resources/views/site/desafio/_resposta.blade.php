@if ($challenge->sended_at && $challenge->usaAnaliseIa())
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
                        @php
                            $liberacao = $challenge->resposta_liberada_em ?: \App\Support\DiaUtil::proximo($challenge->sended_at);
                        @endphp
                        <p>Recebemos o seu desafio!</p>
                        @if ($liberacao->isFuture())
                            <p>Sua análise estará disponível aqui a partir de <b>{{ $liberacao->format('d/m/Y') }}</b>.</p>
                        @else
                            <p>Sua análise estará disponível aqui em breve.</p>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </div>
@endif
