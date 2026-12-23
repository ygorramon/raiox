{{-- Fase 4: ficha breve depois da orientação (páginas 14, 15 e 17 do documento D7) --}}
@php
    $F = \App\Services\FichaBreve::class;
    $abertoAgora = $acompanhamentos->firstWhere('status', 'aberto');
    $tiposVersao = ['d0' => 'D0', 'noite' => 'Noite', 'descanso' => 'Descanso do dia', 'decisao' => 'Decisão do dia'];
@endphp
<div class="card" id="acompanhamento">
    <div class="card-body">
        <h5>Acompanhamento do plano (ficha breve)</h5>
        <p class="text-muted mb-2">
            Semana em que a família testa o plano. É separada do diário inicial: nada aqui altera os 7 dias enviados.
            Os sinais abaixo só apontam o que conferir; a decisão é do revisor.
        </p>

        @if ($errors->has('acompanhamento'))
            <div class="alert alert-danger">{{ $errors->first('acompanhamento') }}</div>
        @endif

        @foreach ($acompanhamentos->reverse() as $a)
            @php $noites = $a->noites->keyBy('noite'); @endphp
            <div class="border rounded p-2 mb-3">
                <div class="d-flex justify-content-between flex-wrap">
                    <div>
                        <strong>Rodada {{ $a->rodada }}</strong> · plano {{ $a->plano_versao }}
                        · aberta em {{ $a->created_at->format('d/m/Y H:i') }} por {{ $usuarios[$a->aberto_por] ?? '?' }}
                        · <span class="badge {{ $a->aberto() ? 'badge-success' : 'badge-secondary' }}">{{ $a->aberto() ? 'aberta para a família' : 'encerrada' }}</span>
                        @if ($a->encerrado_em) · encerrada em {{ $a->encerrado_em->format('d/m/Y H:i') }} por {{ $usuarios[$a->encerrado_por] ?? '?' }} @endif
                    </div>
                    @if ($a->aberto())
                        <form method="POST" action="{{ route('challenge.acompanhamento.encerrar', [$challenge->id, $a->id]) }}"
                              onsubmit="return confirm('Encerrar esta rodada? A família deixa de ver a ficha; os registros ficam guardados.')">
                            @csrf {{ method_field('PUT') }}
                            <button class="btn btn-sm btn-outline-danger">Encerrar rodada</button>
                        </form>
                    @endif
                </div>
                @if ($a->ajuste)<div class="mt-1"><span class="text-muted">Ajuste:</span> {{ $a->ajuste }}</div>@endif
                <div class="mt-1"><strong>D0:</strong> {{ $F::descreverD0($a->d0) }}</div>

                <div class="table-responsive mt-2">
                    <table class="table table-sm table-bordered mb-1" style="font-size: .85rem">
                        <thead class="thead-light">
                            <tr><th>Noite</th><th>Data</th><th>Tentativa</th><th>Ninando</th><th>Trocas</th><th>Esforço</th><th>Despertares</th><th>Detalhes</th></tr>
                        </thead>
                        <tbody>
                            @for ($n = 1; $n <= $F::NOITES; $n++)
                                @php
                                    $reg = $noites->get($n);
                                    $d = $reg ? $reg->dados : null;
                                    $t = $F::tentativa($d);
                                    $desp = $d ? $F::despertares($d) : null;
                                @endphp
                                @if (!$reg)
                                    <tr class="text-muted"><td>{{ $n }}</td><td colspan="7">não registrada</td></tr>
                                    @continue
                                @endif
                                <tr>
                                    <td>{{ $n }}{!! $F::situacaoNoite($d) === 'parcial' ? ' <span class="badge badge-warning">parcial</span>' : '' !!}</td>
                                    <td>{{ $reg->data->format('d/m/Y') }}</td>
                                    <td class="{{ $t['divergencia'] || $t['revisar'] ? 'table-warning' : '' }}">{{ $t['revisar'] ?: $t['texto'] }}</td>
                                    <td>{{ $F::descreverNinando($d['ninando'] ?? null) }}</td>
                                    <td>{{ $F::descreverTrocas($d['trocas'] ?? null) }}</td>
                                    <td class="{{ ($d['esforco'] ?? null) === 'maior' ? 'table-warning' : '' }}">{{ $F::descreverEsforco($d) }}</td>
                                    <td class="{{ $desp['divergencia'] ? 'table-warning' : '' }}">{{ $F::descreverDespertares($d) }}</td>
                                    <td>
                                        @php $det = $d['detalhes'] ?? []; @endphp
                                        @if ($det['ritualMinutos'] !== null) Ritual {{ $det['ritualMinutos'] }} min.<br>@endif
                                        @if ($det['movimentoDia']) Dia: {{ $det['movimentoDia'] }}<br>@endif
                                        @if ($det['primeiraIdaBerco']) 1ª ida ao berço: {{ $det['primeiraIdaBerco'] }}<br>@endif
                                        @if ($det['observacoes']) Obs.: {{ $det['observacoes'] }}<br>@endif
                                        @if ($desp['episodios'])
                                            <details><summary>{{ count($desp['episodios']) }} episódio(s)</summary>
                                                @foreach ($desp['episodios'] as $ep)<div>{{ $F::descreverEpisodio($ep) }}</div>@endforeach
                                            </details>
                                        @endif
                                        <span class="text-muted">salva {{ $reg->updated_at->format('d/m H:i') }}</span>
                                    </td>
                                </tr>
                            @endfor
                        </tbody>
                    </table>
                </div>

                @foreach ([4, 7] as $dia)
                    @php $ret = $a->retornos->firstWhere('dia', $dia); @endphp
                    @if ($ret || $F::retornoDisponivel($a, $dia))
                        <div class="bg-light rounded p-2 mb-2">
                            <strong>Retorno do dia {{ $dia }}</strong>
                            <ul class="mb-1">
                                @foreach ($F::comparar($a, $dia) as $linha)
                                    <li class="{{ \Illuminate\Support\Str::startsWith($linha, 'SINAL') ? 'text-danger font-weight-bold' : '' }}">{{ $linha }}</li>
                                @endforeach
                            </ul>
                            @if ($ret && $ret->decisao)
                                <div class="mb-1">
                                    <strong>Decisão:</strong> {{ $F::DECISOES[$ret->decisao][0] }}
                                    — <span class="text-muted">{{ $F::DECISOES[$ret->decisao][1] }}</span>
                                    · {{ $ret->decidido_em->format('d/m/Y H:i') }} por {{ $usuarios[$ret->decidido_por] ?? '?' }}
                                    @if ($ret->decisao_nota)<br><span class="text-muted">Nota:</span> {{ $ret->decisao_nota }}@endif
                                </div>
                            @endif
                            <form method="POST" action="{{ route('challenge.acompanhamento.decisao', [$challenge->id, $a->id, $dia]) }}">
                                @csrf {{ method_field('PUT') }}
                                @foreach ($F::DECISOES as $valor => $dec)
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="decisao" value="{{ $valor }}" id="dec-{{ $a->id }}-{{ $dia }}-{{ $valor }}" {{ $ret && $ret->decisao === $valor ? 'checked' : '' }} required>
                                        <label class="form-check-label" for="dec-{{ $a->id }}-{{ $dia }}-{{ $valor }}"><strong>{{ $dec[0] }}.</strong> <span class="text-muted">{{ $dec[1] }}</span></label>
                                    </div>
                                @endforeach
                                <textarea name="nota" maxlength="2000" rows="2" class="form-control form-control-sm mt-1" placeholder="Nota do revisor (opcional)">{{ $ret ? $ret->decisao_nota : '' }}</textarea>
                                <button class="btn btn-sm btn-primary mt-1">{{ $ret && $ret->decisao ? 'Corrigir decisão' : 'Registrar decisão' }} do dia {{ $dia }}</button>
                            </form>
                        </div>
                    @endif
                @endforeach

                @if ($a->versoes->isNotEmpty())
                    <details>
                        <summary>Valores anteriores guardados ({{ $a->versoes->count() }})</summary>
                        <ul class="mb-0">
                            @foreach ($a->versoes as $v)
                                <li>
                                    {{ $tiposVersao[$v->tipo] ?? $v->tipo }}{{ $v->ref ? ' ' . $v->ref : '' }}
                                    · substituído em {{ $v->created_at->format('d/m/Y H:i') }} por {{ $v->autor === 'familia' ? 'família' : ($usuarios[$v->autor] ?? 'usuário ' . $v->autor) }}
                                    · <a href="{{ route('challenge.acompanhamento.versao', [$challenge->id, $v->id]) }}" target="_blank">ver valor anterior</a>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </div>
        @endforeach

        @if (!$challenge->respostaLiberada())
            <p class="mb-0 text-muted">Disponível depois que a análise é liberada para a família.</p>
        @else
            <form method="POST" action="{{ route('challenge.acompanhamento.abrir', $challenge->id) }}"
                  @if ($abertoAgora) onsubmit="return confirm('Já há uma rodada aberta. Abrir outra encerra a rodada {{ $abertoAgora->rodada }}. Continuar?')" @endif>
                @csrf
                <strong>{{ $acompanhamentos->isEmpty() ? 'Abrir acompanhamento' : 'Abrir nova rodada (plano ajustado)' }}</strong>
                <div class="form-row mt-1">
                    <div class="col-md-4">
                        <input type="text" name="plano_versao" maxlength="120" required class="form-control form-control-sm"
                               placeholder="Versão do plano (ex.: v{{ $acompanhamentos->count() + 1 }} de {{ now()->format('d/m') }})" value="{{ old('plano_versao') }}">
                    </div>
                    <div class="col-md-8">
                        <input type="text" name="ajuste" maxlength="2000" class="form-control form-control-sm" placeholder="O que muda neste plano (opcional)" value="{{ old('ajuste') }}">
                    </div>
                </div>
                @if ($acompanhamentos->isNotEmpty() && $acompanhamentos->last()->d0)
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" name="reusar_d0" value="1" id="reusar-d0">
                        <label class="form-check-label" for="reusar-d0">Reusar o D0 da rodada {{ $acompanhamentos->last()->rodada }} ({{ $F::descreverD0($acompanhamentos->last()->d0) }}). Sem marcar, a família responde de novo.</label>
                    </div>
                @endif
                <button type="submit" class="btn btn-primary btn-sm mt-2">{{ $acompanhamentos->isEmpty() ? 'Abrir acompanhamento' : 'Abrir nova rodada' }}</button>
            </form>
        @endif
    </div>
</div>
