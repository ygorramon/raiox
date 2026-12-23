@extends('site.desafio.layouts.app')

@section('css')
<style>
    .cmp-grupo { margin-bottom: 18px; }
    .cmp-item { padding: 12px 14px; border-radius: 6px; background: #f6f4fb; margin: 10px 0; }
    .cmp-item.cmp-erro { background: #fdecea; }
    .cmp-item h6 { font-weight: 500; margin: 0 0 8px; }
    .cmp-item p { margin: 4px 0; }
    .cmp-msg { color: #c62828; font-size: .9rem; }
    .cmp-linha input[type=time], .cmp-linha input[type=number] { width: 130px; display: inline-block; margin-right: 8px; }
    .cmp-acoes { padding-bottom: 110px; }
    .cmp-acoes .btn { margin: 6px 6px 6px 0; }
</style>
@stop

@section('content')
@php
    $C = \App\Services\Complementos::class;
    $salvas = $complemento->respostas ?: [];
    $v = function ($item, $campo, $padrao = null) use ($salvas) {
        return old('r.' . $item['id'] . '.' . $campo, $salvas[$item['id']][$campo] ?? $padrao);
    };
    $grupos = collect($complemento->itens)->groupBy('rotulo');
    $nome = 'r';
@endphp
<div class="row">
    <div class="col s12">
        <div class="container">
            <div class="section">
                <a href="{{ route('desafio.show', $challenge->id) }}" class="btn-flat"><i class="material-icons left">arrow_back</i>Voltar ao desafio</a>
                <div class="card">
                    <div class="card-content">
                        <span class="card-title">Alguns detalhes para a sua análise</span>
                        <p>A equipe precisa de poucas informações a mais. Responda só o que está abaixo; o restante do desafio continua como você enviou.</p>
                        <p>Se não observou ou não lembra, escolha essa opção: ela também ajuda. Você pode salvar e terminar depois.</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('desafio.complemento.salvar', $challenge->id) }}" id="form-complemento">
                    @csrf
                    {{ method_field('PUT') }}

                    @foreach ($grupos as $rotulo => $itens)
                        <div class="card cmp-grupo">
                            <div class="card-content">
                                <span class="card-title" style="font-size:1.1rem">{{ $rotulo }}</span>

                                @foreach ($itens as $item)
                                    @php $n = $nome . '[' . $item['id'] . ']'; @endphp
                                    <div class="cmp-item {{ $errors->has($item['id']) ? 'cmp-erro' : '' }}" id="cmp-{{ $item['id'] }}">
                                        <h6>{{ $item['pergunta'] }}</h6>

                                        @switch($item['tipo'])
                                            @case('despertar_volta')
                                            @case('tentativa_noite')
                                                @php $est = $v($item, 'estado'); @endphp
                                                <p class="cmp-linha">
                                                    <label><input type="radio" class="with-gap" name="{{ $n }}[estado]" value="hora" {{ $est === 'hora' ? 'checked' : '' }}><span>Às</span></label>
                                                    <input type="time" name="{{ $n }}[hora]" value="{{ $v($item, 'hora') }}">
                                                    @if ($item['tipo'] === 'tentativa_noite')
                                                        <label><input type="checkbox" class="filled-in" name="{{ $n }}[aproximado]" value="1" {{ $v($item, 'aproximado') ? 'checked' : '' }}><span>Horário aproximado</span></label>
                                                    @endif
                                                </p>
                                                @if ($item['tipo'] === 'tentativa_noite')
                                                    <p><label><input type="radio" class="with-gap" name="{{ $n }}[estado]" value="sem_ajuda" {{ $est === 'sem_ajuda' ? 'checked' : '' }}><span>Adormeceu sem ajuda</span></label></p>
                                                @endif
                                                <p><label><input type="radio" class="with-gap" name="{{ $n }}[estado]" value="nao_sei" {{ $est === 'nao_sei' ? 'checked' : '' }}><span>Não sei / não lembro</span></label></p>
                                                @break

                                            @case('despertar_estado')
                                                @php $ops = (array) $v($item, 'opcoes', []); @endphp
                                                <p class="grey-text">Pode marcar mais de uma.</p>
                                                @foreach (array_merge($C::ESTADOS, $C::ESTADOS_EXCLUSIVOS) as $op)
                                                    <p><label><input type="checkbox" class="filled-in {{ in_array($op, $C::ESTADOS_EXCLUSIVOS, true) ? 'cmp-exclusiva' : 'cmp-comum' }}" name="{{ $n }}[opcoes][]" value="{{ $op }}" {{ in_array($op, $ops, true) ? 'checked' : '' }}><span>{{ $op }}</span></label></p>
                                                @endforeach
                                                <input type="text" name="{{ $n }}[outro]" maxlength="80" placeholder="Se marcou Outra: como estava?" value="{{ $v($item, 'outro') }}">
                                                @break

                                            @case('despertar_temperatura')
                                                @php $tr = $v($item, 'tronco'); @endphp
                                                @foreach ($C::TRONCO as $val => $txt)
                                                    <p><label><input type="radio" class="with-gap" name="{{ $n }}[tronco]" value="{{ $val }}" {{ $tr === $val ? 'checked' : '' }}><span>{{ $txt }}</span></label></p>
                                                @endforeach
                                                <input type="text" name="{{ $n }}[ajuste]" maxlength="300" placeholder="Se mudaram a roupa ou a ventilação, o que aconteceu depois? (opcional)" value="{{ $v($item, 'ajuste') }}">
                                                @break

                                            @case('atividade')
                                                @php $med = $v($item, 'medida'); $hab = $v($item, 'habitual'); @endphp
                                                <p class="cmp-linha"><input type="number" min="0" max="1440" step="1" name="{{ $n }}[minutos]" placeholder="minutos" value="{{ $v($item, 'minutos') }}"></p>
                                                @foreach ($C::MEDIDA as $val => $txt)
                                                    <p><label><input type="radio" class="with-gap" name="{{ $n }}[medida]" value="{{ $val }}" {{ $med === $val ? 'checked' : '' }}><span>{{ $txt }}</span></label></p>
                                                @endforeach
                                                <input type="text" name="{{ $n }}[motivo]" maxlength="300" placeholder="Se não sabe: por quê? (opcional)" value="{{ $v($item, 'motivo') }}">
                                                <h6 style="margin-top:10px">Em relação ao habitual?</h6>
                                                @foreach ($C::HABITUAL as $val => $txt)
                                                    <label style="margin-right:14px"><input type="radio" class="with-gap" name="{{ $n }}[habitual]" value="{{ $val }}" {{ $hab === $val ? 'checked' : '' }}><span>{{ $txt }}</span></label>
                                                @endforeach
                                                @break

                                            @case('cobertura')
                                                @php $cob = $v($item, 'cobertura'); $obs = $v($item, 'observador'); @endphp
                                                @foreach ($C::COBERTURA as $val => $txt)
                                                    <p><label><input type="radio" class="with-gap" name="{{ $n }}[cobertura]" value="{{ $val }}" {{ $cob === $val ? 'checked' : '' }}><span>{{ $txt }}</span></label></p>
                                                @endforeach
                                                <p class="cmp-linha">Se foi só parte: das <input type="time" name="{{ $n }}[de]" value="{{ $v($item, 'de', $salvas[$item['id']]['trecho']['de'] ?? null) }}"> às <input type="time" name="{{ $n }}[ate]" value="{{ $v($item, 'ate', $salvas[$item['id']]['trecho']['ate'] ?? null) }}"></p>
                                                <h6 style="margin-top:10px">Quem acompanhou?</h6>
                                                @foreach ($C::OBSERVADOR as $val => $txt)
                                                    <label style="margin-right:14px"><input type="radio" class="with-gap" name="{{ $n }}[observador]" value="{{ $val }}" {{ $obs === $val ? 'checked' : '' }}><span>{{ $txt }}</span></label>
                                                @endforeach
                                                @break

                                            @default
                                                <textarea name="{{ $n }}[texto]" class="materialize-textarea" maxlength="2000" placeholder="Sua resposta (se não souber, escreva “não sei”)">{{ $v($item, 'texto') }}</textarea>
                                        @endswitch

                                        @if ($errors->has($item['id']))
                                            <p class="cmp-msg">{{ $errors->first($item['id']) }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach

                    <div class="cmp-acoes">
                        <button type="submit" name="acao" value="salvar" class="btn grey">Salvar e continuar depois</button>
                        <button type="submit" name="acao" value="concluir" class="btn purple">Enviar respostas</button>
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
        // T7: se a conexão cair ao salvar, o que foi marcado fica guardado neste aparelho
        var chave = 'd7c:{{ $complemento->id }}';
        var form = document.getElementById('form-complemento');
        @if (session('sucesso'))
            localStorage.removeItem(chave);
            M.toast({ html: @json(session('sucesso')) });
        @endif
        @if (session('erro'))
            M.toast({ html: @json(session('erro')) });
        @endif

        var temOld = {{ old('r') ? 'true' : 'false' }};
        var rascunho = null;
        try { rascunho = JSON.parse(localStorage.getItem(chave) || 'null'); } catch (e) {}
        if (rascunho && !temOld) {
            Array.prototype.forEach.call(form.elements, function (el) {
                if (!el.name || el.name.indexOf('r[') !== 0) return;
                if (el.type === 'radio' || el.type === 'checkbox') {
                    var marcados = rascunho[el.name] || [];
                    el.checked = marcados.indexOf(el.value) !== -1;
                } else if (rascunho[el.name] !== undefined) {
                    el.value = rascunho[el.name][0];
                }
            });
        }

        function guardar() {
            var dados = {};
            Array.prototype.forEach.call(form.elements, function (el) {
                if (!el.name || el.name.indexOf('r[') !== 0) return;
                dados[el.name] = dados[el.name] || [];
                if (el.type === 'radio' || el.type === 'checkbox') {
                    if (el.checked) dados[el.name].push(el.value);
                } else {
                    dados[el.name].push(el.value);
                }
            });
            localStorage.setItem(chave, JSON.stringify(dados));
        }
        form.addEventListener('change', guardar);
        form.addEventListener('input', guardar);

        // "Não sei", "Não observei" e "Não lembro" ficam sozinhos
        form.addEventListener('change', function (ev) {
            var el = ev.target;
            if (!el.checked || el.type !== 'checkbox' || el.name.indexOf('[opcoes]') === -1) return;
            var irmaos = form.querySelectorAll('input[name="' + el.name + '"]');
            Array.prototype.forEach.call(irmaos, function (o) {
                if (o === el) return;
                if (el.classList.contains('cmp-exclusiva') || o.classList.contains('cmp-exclusiva')) o.checked = false;
            });
            guardar();
        });

        // Ao digitar um horário, marca a opção "Às"
        form.addEventListener('input', function (ev) {
            var el = ev.target;
            if (el.type !== 'time' || !/\[hora\]$/.test(el.name)) return;
            var radio = form.querySelector('input[type=radio][name="' + el.name.replace('[hora]', '[estado]') + '"][value=hora]');
            if (radio && el.value) radio.checked = true;
        });
    })();
</script>
@stop
