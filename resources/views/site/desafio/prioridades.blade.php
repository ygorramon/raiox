@extends('site.desafio.layouts.app')

@section('content')
@php
    $v = function ($campo) use ($respostas) {
        return old($campo, $respostas[$campo] ?? '');
    };
    $opcoes = [
        'periodo' => ['Nas sonecas do dia', 'Na hora de dormir à noite', 'Nos despertares da madrugada', 'No início do dia, cedo demais', 'Em vários momentos', 'Não sei'],
        'esforco' => ['Pouco: só mudanças pequenas agora', 'Moderado', 'Bastante: estamos prontos para mudar'],
    ];
    $dicas = [
        'prioridade' => 'Exemplo: “Quero facilitar a passagem para o berço.”',
        'manter' => 'Exemplo: “Quero manter as mamadas.” Se nada, escreva “Nada por enquanto”.',
        'ajuda_incomoda' => 'Exemplo: ninar por muito tempo, colo a soneca toda. Se nenhuma, deixe em branco.',
        'quem_cuida' => 'Exemplo: mãe de dia, avó à tarde, pai à noite.',
        'condicoes' => 'Exemplo: horário da creche, trabalho, irmãos, quarto compartilhado.',
        'ja_tentaram' => 'O que fizeram e como foi.',
    ];
@endphp
<div class="row">
    <div class="col s12 m10 offset-m1">
        <div class="card">
            <div class="card-content">
                <span class="card-title">O que é prioridade para vocês</span>
                <p>Estas respostas abrem a análise do Dr. Odilo. Responda com as suas palavras; as duas primeiras são obrigatórias.</p>

                @if ($errors->any())
                    <div class="card-panel red lighten-4">
                        @foreach ($errors->all() as $error)
                            {{ $error }}<br>
                        @endforeach
                    </div>
                @endif

                <form action="{{ route('desafio.prioridades.salvar', $challenge->id) }}" method="POST" style="margin-top: 20px;">
                    @csrf
                    {{ method_field('PUT') }}

                    @foreach ($perguntas as $campo => $pergunta)
                        <div style="margin-bottom: 22px;">
                            <label for="{{ $campo }}" style="font-size: 1rem; color: #333;">
                                <strong>{{ $pergunta }}</strong>
                                @if (in_array($campo, ['prioridade', 'manter'])) <span class="red-text">*</span> @endif
                            </label>
                            @if (isset($opcoes[$campo]))
                                <select id="{{ $campo }}" name="{{ $campo }}" class="browser-default">
                                    <option value="">Escolha</option>
                                    @foreach ($opcoes[$campo] as $o)
                                        <option {{ $v($campo) === $o ? 'selected' : '' }}>{{ $o }}</option>
                                    @endforeach
                                </select>
                            @else
                                <textarea id="{{ $campo }}" name="{{ $campo }}" class="materialize-textarea" maxlength="500"
                                    {{ in_array($campo, ['prioridade', 'manter']) ? 'required' : '' }}>{{ $v($campo) }}</textarea>
                                @if (isset($dicas[$campo]))
                                    <small class="grey-text">{{ $dicas[$campo] }}</small>
                                @endif
                            @endif
                        </div>
                    @endforeach

                    <button class="btn teal">Salvar</button>
                    <a href="{{ route('desafio.show', $challenge->id) }}" class="btn-flat">Voltar</a>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
