@extends('site.desafio.layouts.app')

@section('css')
<style>
    .fb-noite { display: flex; align-items: center; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #eee; }
    .fb-noite:last-child { border-bottom: 0; }
    .fb-noite small { color: #757575; display: block; }
    .fb-msg { color: #c62828; font-size: .9rem; }
    .fb-linha { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; }
    .fb-linha input[type=number] { width: 80px !important; margin: 0 !important; }
    .fb-linha input[type=time] { width: 120px !important; margin: 0 !important; }
    .fb-fim { padding-bottom: 110px; }
    .fb-aviso { padding: 10px 14px; border-radius: 6px; background: #f6f4fb; margin: 8px 0; }
</style>
@stop

@section('content')
@php
    $F = \App\Services\FichaBreve::class;
    $noites = $a->noites->keyBy('noite');
    $proxima = null;
    for ($n = 1; $n <= $F::NOITES; $n++) {
        if (!$noites->has($n)) { $proxima = $n; break; }
    }
    $d0 = $a->d0;
    $mostrarD0 = !$d0 || $errors->has('d0') || request('corrigir') === 'd0';
@endphp
<div class="row">
    <div class="col s12">
        <div class="container">
            <div class="section fb-fim">
                <a href="{{ route('desafio.show', $challenge->id) }}" class="btn-flat"><i class="material-icons left">arrow_back</i>Voltar ao desafio</a>

                @if (session('sucesso'))
                    <div class="card-panel green lighten-5">{{ session('sucesso') }}</div>
                @endif

                <div class="card">
                    <div class="card-content">
                        <span class="card-title">Acompanhamento do plano</span>
                        <p>Uma ficha curta por noite, durante 7 noites, enquanto vocês testam o plano. Ela é separada do diário dos 7 dias, que continua guardado como foi enviado.</p>
                        <p>Preencha o que conseguir: nenhuma pergunta em branco impede registrar a noite seguinte, e você pode voltar e completar depois.</p>
                        @if ($a->rodada > 1)
                            <p class="grey-text">Plano: {{ $a->plano_versao }}</p>
                        @endif
                    </div>
                </div>

                {{-- D0: uma única vez, antes da primeira mudança --}}
                <div class="card" id="d0">
                    <div class="card-content">
                        <span class="card-title" style="font-size:1.1rem">Antes da primeira mudança</span>
                        @if ($mostrarD0)
                            <form method="POST" action="{{ route('desafio.acompanhamento.d0', $challenge->id) }}">
                                @csrf {{ method_field('PUT') }}
                                <p><strong>Nas últimas noites, quantos minutos costumavam passar desde a primeira ajuda para dormir até a criança pegar no sono?</strong></p>
                                <p class="grey-text">Conte as pausas, mas não o preparo anterior (banho, pijama, história). Uma estimativa já ajuda.</p>
                                @php $est = old('d0.estado', $d0['estado'] ?? null); @endphp
                                <p class="fb-linha">
                                    <label><input type="radio" class="with-gap" name="d0[estado]" value="minutos" {{ $est === 'minutos' ? 'checked' : '' }}><span>Cerca de</span></label>
                                    <input type="number" min="0" max="600" inputmode="numeric" name="d0[minutos]" value="{{ old('d0.minutos', $d0['minutos'] ?? '') }}" data-marca="d0[estado]"> minutos
                                </p>
                                <p><label><input type="radio" class="with-gap" name="d0[estado]" value="sem_ajuda" {{ $est === 'sem_ajuda' ? 'checked' : '' }}><span>Ela dormia sem ajuda</span></label></p>
                                <p><label><input type="radio" class="with-gap" name="d0[estado]" value="nao_sei" {{ $est === 'nao_sei' ? 'checked' : '' }}><span>Não sei</span></label></p>
                                <p><label><input type="radio" class="with-gap" name="d0[estado]" value="sem_resposta" {{ $est === 'sem_resposta' ? 'checked' : '' }}><span>Prefiro não responder agora</span></label></p>
                                @if ($errors->has('d0'))<p class="fb-msg">{{ $errors->first('d0') }}</p>@endif
                                <button type="submit" class="btn purple">Salvar</button>
                            </form>
                        @else
                            <p>Sua resposta: <strong>{{ ($d0['estado'] ?? null) === 'minutos' ? $d0['minutos'] . ' minutos' : (['sem_ajuda' => 'dormia sem ajuda', 'nao_sei' => 'não sei', 'sem_resposta' => 'não respondida'][$d0['estado']] ?? '') }}</strong></p>
                            <a href="{{ route('desafio.acompanhamento', [$challenge->id, 'corrigir' => 'd0']) }}#d0">Corrigir</a>
                        @endif
                    </div>
                </div>

                {{-- Retornos dos dias 4 e 7 --}}
                @foreach ([4, 7] as $dia)
                    @if ($F::retornoDisponivel($a, $dia))
                        @php $ret = $a->retornos->firstWhere('dia', $dia); @endphp
                        <div class="card {{ $ret && $ret->descanso ? '' : 'amber lighten-5' }}">
                            <div class="card-content">
                                <span class="card-title" style="font-size:1.1rem">Retorno do dia {{ $dia }}</span>
                                @if ($ret && $ret->descanso)
                                    <p>Descanso: <strong>{{ $F::descreverDescanso($ret->descanso) }}</strong></p>
                                @else
                                    <p>Em comparação com antes da mudança, como vocês descansaram?</p>
                                @endif
                            </div>
                            <div class="card-action">
                                <a href="{{ route('desafio.acompanhamento.retorno', [$challenge->id, $dia]) }}" class="btn {{ $ret && $ret->descanso ? 'grey' : 'purple' }}">{{ $ret && $ret->descanso ? 'Corrigir' : 'Responder' }}</a>
                            </div>
                        </div>
                    @endif
                @endforeach

                <div class="card">
                    <div class="card-content">
                        <span class="card-title" style="font-size:1.1rem">Noites</span>
                        @for ($n = 1; $n <= $F::NOITES; $n++)
                            @php
                                $reg = $noites->get($n);
                                $sit = $reg ? $F::situacaoNoite($reg->dados) : 'vazia';
                            @endphp
                            <div class="fb-noite">
                                <div>
                                    <strong>Noite {{ $n }}</strong>
                                    <small>
                                        @if ($reg)
                                            {{ $reg->data->format('d/m') }} · {{ $sit === 'completa' ? 'preenchida' : 'parcial: dá para completar depois' }}
                                        @else
                                            ainda não registrada
                                        @endif
                                    </small>
                                </div>
                                @if ($reg)
                                    <a href="{{ route('desafio.acompanhamento.noite', [$challenge->id, $n]) }}" class="btn-small grey">Abrir</a>
                                @elseif ($n === $proxima)
                                    <a href="{{ route('desafio.acompanhamento.noite', [$challenge->id, $n]) }}" class="btn-small purple">Registrar</a>
                                @else
                                    <a href="{{ route('desafio.acompanhamento.noite', [$challenge->id, $n]) }}" class="btn-small btn-flat">Registrar</a>
                                @endif
                            </div>
                        @endfor
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@stop

@section('js')
<script>
    // Ao digitar os minutos, marca a opção "Cerca de"
    document.addEventListener('input', function (ev) {
        var el = ev.target;
        if (!el.dataset || !el.dataset.marca || !el.value) return;
        var radio = document.querySelector('input[type=radio][name="' + el.dataset.marca + '"][value=minutos]');
        if (radio) radio.checked = true;
    });
</script>
@stop
