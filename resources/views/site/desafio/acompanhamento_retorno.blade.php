@extends('site.desafio.layouts.app')

@section('css')
<style>
    .fb-campo { padding: 12px 14px; border-radius: 6px; background: #f6f4fb; margin: 12px 0; }
    .fb-campo.fb-erro { background: #fdecea; }
    .fb-msg { color: #c62828; font-size: .9rem; }
    .fb-cuidador { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 6px 0; }
    .fb-cuidador input[type=text] { width: 180px; }
    .fb-fim { padding-bottom: 110px; }
</style>
@stop

@section('content')
@php
    $F = \App\Services\FichaBreve::class;
    $salvo = $retorno ? ($retorno->descanso ?: []) : [];
    $geral = old('descanso.geral', $salvo['geral'] ?? null);
    $cuidadores = array_values((array) old('descanso.cuidadores', $salvo['cuidadores'] ?? []));
    while (count($cuidadores) < 2) { $cuidadores[] = []; }
@endphp
<div class="row">
    <div class="col s12">
        <div class="container">
            <div class="section">
                <a href="{{ route('desafio.acompanhamento', $challenge->id) }}" class="btn-flat"><i class="material-icons left">arrow_back</i>Voltar ao acompanhamento</a>

                <form method="POST" action="{{ route('desafio.acompanhamento.retorno.salvar', [$challenge->id, $dia]) }}">
                    @csrf {{ method_field('PUT') }}
                    <div class="card">
                        <div class="card-content">
                            <span class="card-title">Retorno do dia {{ $dia }}</span>
                            <div class="fb-campo {{ $errors->has('geral') ? 'fb-erro' : '' }}">
                                <p><strong>Em comparação com antes da mudança, como vocês descansaram?</strong></p>
                                @foreach ($F::DESCANSO as $valor => $rotulo)
                                    <p><label><input type="radio" class="with-gap" name="descanso[geral]" value="{{ $valor }}" {{ $geral === $valor ? 'checked' : '' }}><span>{{ ucfirst($rotulo) }}</span></label></p>
                                @endforeach
                                @if ($errors->has('geral'))<p class="fb-msg">{{ $errors->first('geral') }}</p>@endif
                            </div>

                            <div class="fb-campo">
                                <p><strong>Cada cuidador sentiu diferente?</strong> <span class="grey-text">(opcional)</span></p>
                                @foreach ($cuidadores as $i => $c)
                                    <div class="fb-cuidador">
                                        <input type="text" name="descanso[cuidadores][{{ $i }}][quem]" maxlength="60" placeholder="Quem (ex.: pai)" value="{{ $c['quem'] ?? '' }}">
                                        @foreach ($F::DESCANSO as $valor => $rotulo)
                                            <label><input type="radio" class="with-gap" name="descanso[cuidadores][{{ $i }}][resposta]" value="{{ $valor }}" {{ ($c['resposta'] ?? null) === $valor ? 'checked' : '' }}><span>{{ $rotulo }}</span></label>
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>

                            <div class="fb-campo">
                                <p><strong>Quer contar algo mais?</strong></p>
                                <textarea class="materialize-textarea" name="descanso[comentario]" maxlength="1000">{{ old('descanso.comentario', $salvo['comentario'] ?? '') }}</textarea>
                            </div>
                        </div>
                    </div>
                    <div class="fb-fim">
                        <button type="submit" class="btn purple">Salvar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@stop
