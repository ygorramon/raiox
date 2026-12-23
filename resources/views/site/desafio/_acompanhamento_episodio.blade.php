@php
    $F = \App\Services\FichaBreve::class;
    $p = 'f[detalhes][episodios][' . $i . ']';
    $acoes = (array) ($ep['acoes'] ?? []);
@endphp
<div class="fb-ep">
    <strong>Despertar {{ is_numeric($i) ? $i + 1 : '__N__' }}</strong>
    <p class="fb-linha">Acordou às <input type="time" name="{{ $p }}[inicio]" value="{{ $ep['inicio'] ?? '' }}"> voltou a dormir às <input type="time" name="{{ $p }}[volta]" value="{{ $ep['volta'] ?? '' }}"></p>
    <p class="fb-linha">
        @foreach ($F::AJUDA as $valor => $rotulo)
            <label><input type="radio" class="with-gap" name="{{ $p }}[ajuda]" value="{{ $valor }}" {{ ($ep['ajuda'] ?? null) === $valor ? 'checked' : '' }}><span>{{ ucfirst($rotulo) }}</span></label>
        @endforeach
    </p>
    <p class="fb-linha">O que fizeram (pode marcar mais de um):
        @foreach ($F::ACOES as $valor => $rotulo)
            <label><input type="checkbox" class="filled-in" name="{{ $p }}[acoes][]" value="{{ $valor }}" {{ in_array($valor, $acoes, true) ? 'checked' : '' }}><span>{{ $rotulo }}</span></label>
        @endforeach
    </p>
    <input type="text" name="{{ $p }}[obs]" maxlength="300" placeholder="Como foi (opcional)" value="{{ $ep['obs'] ?? '' }}">
</div>
