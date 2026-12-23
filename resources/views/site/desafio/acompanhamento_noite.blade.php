@extends('site.desafio.layouts.app')

@section('css')
<style>
    .fb-campo { padding: 12px 14px; border-radius: 6px; background: #f6f4fb; margin: 12px 0; }
    .fb-campo.fb-erro { background: #fdecea; }
    .fb-campo h6 { font-weight: 500; margin: 0 0 8px; }
    .fb-campo p { margin: 4px 0; }
    .fb-msg { color: #c62828; font-size: .9rem; }
    .fb-linha { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; }
    .fb-linha input[type=number] { width: 80px !important; margin: 0 !important; }
    .fb-linha input[type=time] { width: 120px !important; margin: 0 !important; }
    .fb-ep { border: 1px solid #e0e0e0; border-radius: 6px; padding: 8px 12px; margin: 8px 0; background: #fff; }
    .fb-ep .fb-linha label { margin-right: 10px; }
    details.fb-detalhes summary { cursor: pointer; font-weight: 500; padding: 10px 0; color: #6a1b9a; }
    .fb-fim { padding-bottom: 110px; }
    .fb-fim .btn { margin: 6px 6px 6px 0; }
</style>
@stop

@section('content')
@php
    $F = \App\Services\FichaBreve::class;
    $dados = $registro ? $registro->dados : [];
    // Valor do formulário: o que acabou de ser enviado (se voltou com erro) ou o salvo
    $v = function ($campo, $padrao = null) use ($dados) {
        return old('f.' . $campo, data_get($dados, $campo, $padrao));
    };
    $erro = function ($campo) use ($errors) { return $errors->has($campo) ? 'fb-erro' : ''; };
    $msg = function ($campo) use ($errors) {
        return $errors->has($campo) ? '<p class="fb-msg">' . e($errors->first($campo)) . '</p>' : '';
    };
    $episodios = old('f.detalhes.episodios', data_get($dados, 'detalhes.episodios', []));
    $episodios = array_values((array) $episodios);
    if (!$episodios) { $episodios = [[]]; }
    $abrirDetalhes = $errors->has('primeiraAjuda') || $errors->has('sono') || $errors->has('despertares') || $errors->has('ritualMinutos')
        || collect(data_get($dados, 'detalhes', []))->filter()->isNotEmpty();
@endphp
<div class="row">
    <div class="col s12">
        <div class="container">
            <div class="section">
                <a href="{{ route('desafio.acompanhamento', $challenge->id) }}" class="btn-flat"><i class="material-icons left">arrow_back</i>Voltar ao acompanhamento</a>

                @if (session('erro'))
                    <div class="card-panel red lighten-5">{{ session('erro') }}</div>
                @endif

                <form method="POST" action="{{ route('desafio.acompanhamento.noite.salvar', [$challenge->id, $noite]) }}" id="form-noite">
                    @csrf {{ method_field('PUT') }}

                    <div class="card">
                        <div class="card-content">
                            <span class="card-title">Noite {{ $noite }} do plano</span>
                            <div class="fb-campo {{ $erro('data') }}">
                                <h6>Qual noite você está registrando?</h6>
                                <input type="date" name="data" max="{{ today()->format('Y-m-d') }}" value="{{ old('data', $registro ? $registro->data->format('Y-m-d') : $F::dataSugerida($a, $noite)) }}">
                                <p class="grey-text">A data da noite em que vocês colocaram para dormir (se passou da meia-noite, a data em que começou).</p>
                                {!! $msg('data') !!}
                            </div>

                            {{-- Quatro campos em primeiro plano (página 15) --}}
                            <div class="fb-campo {{ $erro('tentativa') }}">
                                <h6>Quantos minutos levou da primeira ajuda até dormir?</h6>
                                @php $est = $v('tentativa.estado'); @endphp
                                <p class="fb-linha">
                                    <label><input type="radio" class="with-gap" name="f[tentativa][estado]" value="minutos" {{ $est === 'minutos' ? 'checked' : '' }}><span>Cerca de</span></label>
                                    <input type="number" min="0" max="600" inputmode="numeric" name="f[tentativa][minutos]" value="{{ $v('tentativa.minutos') }}" data-marca="f[tentativa][estado]"> minutos
                                </p>
                                <p><label><input type="radio" class="with-gap" name="f[tentativa][estado]" value="sem_ajuda" {{ $est === 'sem_ajuda' ? 'checked' : '' }}><span>Dormiu sem ajuda</span></label></p>
                                <p><label><input type="radio" class="with-gap" name="f[tentativa][estado]" value="nao_sei" {{ $est === 'nao_sei' ? 'checked' : '' }}><span>Não sei</span></label></p>
                                {!! $msg('tentativa') !!}
                            </div>

                            <div class="fb-campo {{ $erro('ninando') }}">
                                <h6>Por quantos minutos vocês embalaram a criança?</h6>
                                <p class="grey-text">Some só o tempo embalando, sem as pausas e sem o tempo de colo parado.</p>
                                @php $est = $v('ninando.estado'); @endphp
                                <p class="fb-linha">
                                    <label><input type="radio" class="with-gap" name="f[ninando][estado]" value="minutos" {{ $est === 'minutos' ? 'checked' : '' }}><span>Cerca de</span></label>
                                    <input type="number" min="0" max="600" inputmode="numeric" name="f[ninando][minutos]" value="{{ $v('ninando.minutos') }}" data-marca="f[ninando][estado]"> minutos
                                </p>
                                <p><label><input type="radio" class="with-gap" name="f[ninando][estado]" value="nao_embalou" {{ $est === 'nao_embalou' ? 'checked' : '' }}><span>Não embalamos</span></label></p>
                                <p><label><input type="radio" class="with-gap" name="f[ninando][estado]" value="nao_sei" {{ $est === 'nao_sei' ? 'checked' : '' }}><span>Não sei</span></label></p>
                                {!! $msg('ninando') !!}
                            </div>

                            <div class="fb-campo {{ $erro('trocas') }}">
                                <h6>Quantas vezes passou do colo para o berço ou voltou ao colo?</h6>
                                @php $est = $v('trocas.estado'); @endphp
                                <p class="fb-linha">
                                    <label><input type="radio" class="with-gap" name="f[trocas][estado]" value="total" {{ $est === 'total' ? 'checked' : '' }}><span>Total</span></label>
                                    <input type="number" min="0" max="100" inputmode="numeric" name="f[trocas][total]" value="{{ $v('trocas.total') }}" data-marca="f[trocas][estado]" data-valor="total"> vezes
                                </p>
                                <p><label><input type="radio" class="with-gap" name="f[trocas][estado]" value="sentidos" {{ $est === 'sentidos' ? 'checked' : '' }}><span>Separado por direção:</span></label></p>
                                <p class="fb-linha" style="padding-left:35px">Do colo para o berço <input type="number" min="0" max="100" inputmode="numeric" name="f[trocas][paraBerco]" value="{{ $v('trocas.paraBerco') }}" data-marca="f[trocas][estado]" data-valor="sentidos"> vezes</p>
                                <p class="fb-linha" style="padding-left:35px">Do berço para o colo <input type="number" min="0" max="100" inputmode="numeric" name="f[trocas][paraColo]" value="{{ $v('trocas.paraColo') }}" data-marca="f[trocas][estado]" data-valor="sentidos"> vezes</p>
                                <p><label><input type="radio" class="with-gap" name="f[trocas][estado]" value="nao_sei" {{ $est === 'nao_sei' ? 'checked' : '' }}><span>Não sei</span></label></p>
                                {!! $msg('trocas') !!}
                            </div>

                            <div class="fb-campo">
                                <h6>Comparado ao habitual, cuidar dela exigiu menos, o mesmo ou mais esforço?</h6>
                                @php $est = $v('esforco'); @endphp
                                @foreach (['menor' => 'Menos esforço', 'igual' => 'O mesmo', 'maior' => 'Mais esforço', 'nao_sei' => 'Não sei'] as $valor => $rotulo)
                                    <p><label><input type="radio" class="with-gap" name="f[esforco]" value="{{ $valor }}" {{ $est === $valor ? 'checked' : '' }}><span>{{ $rotulo }}</span></label></p>
                                @endforeach
                                <p style="margin-top:10px">Quem cuidou nesta noite?</p>
                                @php $quem = (array) $v('quemCuidou', []); @endphp
                                @foreach ($F::CUIDADORES as $valor => $rotulo)
                                    <label style="margin-right:14px"><input type="checkbox" class="filled-in" name="f[quemCuidou][]" value="{{ $valor }}" {{ in_array($valor, $quem, true) ? 'checked' : '' }}><span>{{ ucfirst($rotulo) }}</span></label>
                                @endforeach
                                <input type="text" name="f[quemCuidouOutra]" maxlength="80" placeholder="Outra pessoa: quem?" value="{{ $v('quemCuidouOutra') }}">
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-content">
                            <details class="fb-detalhes" {{ $abrirDetalhes ? 'open' : '' }}>
                                <summary>Mais detalhes (opcional)</summary>

                                <div class="fb-campo {{ $erro('primeiraAjuda') }} {{ $erro('sono') }}">
                                    <h6>Horários, se vocês souberem</h6>
                                    <p class="fb-linha" id="linha-ajuda">Primeira ajuda para dormir às <input type="time" name="f[detalhes][primeiraAjuda]" value="{{ $v('detalhes.primeiraAjuda') }}"></p>
                                    <p class="fb-linha">Pegou no sono às <input type="time" name="f[detalhes][sono]" value="{{ $v('detalhes.sono') }}"></p>
                                    <p class="grey-text">Com os dois horários, a equipe calcula o tempo; a estimativa acima fica guardada também.</p>
                                    {!! $msg('primeiraAjuda') !!}{!! $msg('sono') !!}
                                </div>

                                <div class="fb-campo {{ $erro('ritualMinutos') }}">
                                    <h6>Quanto tempo durou o ritual antes de dormir?</h6>
                                    <p class="fb-linha"><input type="number" min="0" max="300" inputmode="numeric" name="f[detalhes][ritualMinutos]" value="{{ $v('detalhes.ritualMinutos') }}"> minutos</p>
                                    {!! $msg('ritualMinutos') !!}
                                </div>

                                <div class="fb-campo">
                                    <h6>Como foi o movimento do dia?</h6>
                                    <textarea class="materialize-textarea" name="f[detalhes][movimentoDia]" maxlength="500">{{ $v('detalhes.movimentoDia') }}</textarea>
                                </div>

                                <div class="fb-campo">
                                    <h6>Como foi a primeira ida ao berço?</h6>
                                    <textarea class="materialize-textarea" name="f[detalhes][primeiraIdaBerco]" maxlength="500">{{ $v('detalhes.primeiraIdaBerco') }}</textarea>
                                </div>

                                <div class="fb-campo {{ $erro('despertares') }}">
                                    <h6>Quantas vezes acordou durante a noite?</h6>
                                    @php $est = $v('detalhes.despertares.estado'); @endphp
                                    <p class="fb-linha">
                                        <label><input type="radio" class="with-gap" name="f[detalhes][despertares][estado]" value="numero" {{ $est === 'numero' ? 'checked' : '' }}><span>Total</span></label>
                                        <input type="number" min="0" max="30" inputmode="numeric" name="f[detalhes][despertares][total]" value="{{ $v('detalhes.despertares.total') }}" data-marca="f[detalhes][despertares][estado]" data-valor="numero">
                                        <span class="grey-text">(0 = não acordou)</span>
                                    </p>
                                    <p><label><input type="radio" class="with-gap" name="f[detalhes][despertares][estado]" value="nao_sei" {{ $est === 'nao_sei' ? 'checked' : '' }}><span>Não sei</span></label></p>
                                    {!! $msg('despertares') !!}

                                    <p style="margin-top:10px">Se quiser, descreva cada despertar (também os longos):</p>
                                    <div id="episodios">
                                        @foreach ($episodios as $i => $ep)
                                            @include('site.desafio._acompanhamento_episodio', ['i' => $i, 'ep' => (array) $ep])
                                        @endforeach
                                    </div>
                                    <button type="button" class="btn-small btn-flat" id="add-episodio"><i class="material-icons left">add</i>Outro despertar</button>
                                    <template id="tpl-episodio">
                                        @include('site.desafio._acompanhamento_episodio', ['i' => '__I__', 'ep' => []])
                                    </template>
                                </div>

                                <div class="fb-campo">
                                    <h6>Algo mais sobre esta noite?</h6>
                                    <textarea class="materialize-textarea" name="f[detalhes][observacoes]" maxlength="1000">{{ $v('detalhes.observacoes') }}</textarea>
                                </div>
                            </details>
                        </div>
                    </div>

                    <div class="fb-fim">
                        <button type="submit" class="btn purple">Salvar noite {{ $noite }}</button>
                        <a href="{{ route('desafio.acompanhamento', $challenge->id) }}" class="btn-flat">Cancelar</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@stop

@section('js')
<script>
    (function () {
        var form = document.getElementById('form-noite');

        // Ao digitar um número, marca a opção correspondente
        form.addEventListener('input', function (ev) {
            var el = ev.target;
            if (!el.dataset || !el.dataset.marca || !el.value) return;
            var radio = form.querySelector('input[type=radio][name="' + el.dataset.marca + '"][value="' + (el.dataset.valor || 'minutos') + '"]');
            if (radio) radio.checked = true;
        });

        // Sem ajuda, o horário da primeira ajuda não se aplica (T20)
        function ajuda() {
            var sem = form.querySelector('input[name="f[tentativa][estado]"][value=sem_ajuda]');
            document.getElementById('linha-ajuda').style.display = sem && sem.checked ? 'none' : '';
        }
        form.addEventListener('change', ajuda);
        ajuda();

        var n = {{ count($episodios) }};
        document.getElementById('add-episodio').addEventListener('click', function () {
            if (document.querySelectorAll('#episodios .fb-ep').length >= 15) return;
            var html = document.getElementById('tpl-episodio').innerHTML.replace(/__I__/g, n).replace(/__N__/g, n + 1);
            n++;
            document.getElementById('episodios').insertAdjacentHTML('beforeend', html);
        });
    })();
</script>
@stop
