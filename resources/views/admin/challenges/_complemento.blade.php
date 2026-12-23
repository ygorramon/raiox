{{-- Página 8 do documento D7: pedir à família só as lacunas, receber e guardar a versão anterior --}}
@php
    $C = \App\Services\Complementos::class;
    $aberto = $complementos->firstWhere('status', 'aberto');
    $statusTxt = ['aberto' => 'aguardando a família', 'respondido' => 'respondido', 'cancelado' => 'cancelado'];
@endphp
<div class="card" id="complemento">
    <div class="card-body">
        <h5>Complemento da família</h5>

        @if ($errors->has('complemento'))
            <div class="alert alert-danger">{{ $errors->first('complemento') }}</div>
        @endif

        @foreach ($complementos as $c)
            <div class="border rounded p-2 mb-2">
                <strong>Pedido nº {{ $c->id }}</strong> · {{ $c->created_at->format('d/m/Y H:i') }} por {{ optional($c->user)->name ?? '?' }}
                · <span class="badge {{ $c->status === 'respondido' ? 'badge-success' : ($c->status === 'aberto' ? 'badge-warning' : 'badge-secondary') }}">{{ $statusTxt[$c->status] ?? $c->status }}</span>
                @if ($c->respondido_em) · respondido em {{ $c->respondido_em->format('d/m/Y H:i') }} @endif
                <ul class="mb-1 mt-1">
                    @foreach ($c->itens as $item)
                        @php $r = ($c->respostas ?: [])[$item['id']] ?? null; @endphp
                        <li>
                            <span class="text-muted">{{ $item['rotulo'] }} ·</span> {{ $item['pergunta'] }}
                            <br><strong>Resposta:</strong> {{ $C::descrever($item, $r) }}{{ $c->status === 'aberto' && $r ? ' (salva, ainda não enviada)' : '' }}
                        </li>
                    @endforeach
                </ul>
                @if ($c->status === 'aberto')
                    <form method="POST" action="{{ route('challenge.complemento.cancelar', [$challenge->id, $c->id]) }}" class="d-inline"
                          onsubmit="return confirm('Cancelar este pedido? A família deixa de ver o aviso.')">
                        @csrf {{ method_field('PUT') }}
                        <button class="btn btn-sm btn-outline-danger">Cancelar pedido</button>
                    </form>
                @endif
            </div>
        @endforeach

        @if (!$challenge->sended_at)
            <p class="mb-0 text-muted">Disponível depois que a família envia o desafio.</p>
        @elseif ($aberto)
            <p class="mb-0 text-muted">Há um pedido aberto. A família vê o aviso na página do desafio e responde só esses itens.</p>
        @else
            <form method="POST" action="{{ route('challenge.complemento.criar', $challenge->id) }}">
                @csrf
                <p class="mb-1">
                    Marque só o que o texto livre da família não explicou. As lacunas abaixo foram encontradas nos dados, agrupadas por evento.
                    Ao responder, a família não refaz os dias; a versão anterior de cada dia fica guardada.
                </p>
                @forelse (collect($lacunas)->groupBy('rotulo') as $rotulo => $itens)
                    <div class="mb-1"><strong>{{ $rotulo }}</strong></div>
                    @foreach ($itens as $item)
                        <div class="form-check ml-3">
                            <input class="form-check-input" type="checkbox" name="itens[]" value="{{ $item['chave'] }}" id="lac-{{ md5($item['chave']) }}">
                            <label class="form-check-label" for="lac-{{ md5($item['chave']) }}">
                                {{ $C::TIPOS[$item['tipo']] }} <span class="text-muted">— {{ $item['motivo'] }}</span>
                            </label>
                        </div>
                    @endforeach
                @empty
                    <p class="text-muted">Nenhuma lacuna encontrada nos campos estruturados.</p>
                @endforelse

                <div class="mt-2"><strong>Perguntas do revisor</strong> <span class="text-muted">(opcional; a família responde em texto)</span></div>
                @for ($i = 0; $i < 3; $i++)
                    <div class="form-row mt-1">
                        <div class="col-md-2">
                            <select name="livres[{{ $i }}][day]" class="form-control form-control-sm">
                                <option value="">Semana</option>
                                @for ($d = 1; $d <= 7; $d++)<option value="{{ $d }}">Dia {{ $d }}</option>@endfor
                            </select>
                        </div>
                        <div class="col-md-10">
                            <input type="text" name="livres[{{ $i }}][pergunta]" maxlength="500" class="form-control form-control-sm" placeholder="Pergunta para a família">
                        </div>
                    </div>
                @endfor
                <button type="submit" class="btn btn-primary btn-sm mt-2">Pedir complemento à família</button>
            </form>
        @endif

        @if ($versoesDias->isNotEmpty())
            <hr>
            <h6>Versões anteriores dos dias</h6>
            <table class="table table-sm mb-0">
                <thead><tr><th>Dia</th><th>Guardada em</th><th>Motivo</th><th></th></tr></thead>
                <tbody>
                    @foreach ($versoesDias as $v)
                        <tr>
                            <td>Dia {{ $v->day }}</td>
                            <td>{{ $v->created_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $v->origem === 'complemento' ? 'complemento nº ' . $v->complemento_id : 'dia reenviado pela família' }}</td>
                            <td><a href="{{ route('challenge.rotina.versao', [$challenge->id, $v->id]) }}" target="_blank">ver dados anteriores</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
