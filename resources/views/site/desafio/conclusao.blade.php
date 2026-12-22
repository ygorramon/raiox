@extends('site.desafio.layouts.app')
@section('css')
    <link type="text/css" rel="stylesheet" href="{{ asset('css/login.css') }}" media="screen,projection" />
@stop



@section('content')
    @php
        $form = $challenge->formulario()->first();
        $textosD7 = $semana ? \App\Services\TextosSemana::todos($semana) : null;
    @endphp


    <div class="row">

        <div class="col s12">
            <div class="card">
                <div class="card-content row">
                    <div class="col s12 ">
                        <h3>Prévia automática</h3>
                                    <p class="orange-text text-darken-3">Esta prévia foi gerada automaticamente pela plataforma a partir dos seus registros. Ela não é a análise pessoal do Dr. Odilo, que você recebe depois de enviar o desafio.</p>
                        <textarea class="materialize-textarea">Finalmente chegamos ao fim da sua análise e eu vou listar aqui os pontos que precisam de ajustes, dentro do Método dos 4 Passos. Lembrando que essa foi uma análise automática, mas que nosso algoritmo consegue analisar o máximo de possibilidades de respostas e sempre trabalhamos para te dar as orientações mais precisas desde o primeiro momento.
            Sugiro fazer os ajustes na ordem de cada passo, assim como está listado abaixo: (Clique nos passos para Visualizar)</textarea>

                        <ul class="collapsible">
                            <li>
                                <div class="collapsible-header"><i class="material-icons">place</i>PASSO 1</div>
                                <div class="collapsible-body">

                                    <label>Sinal de Sono</label>
                                    @if($textosD7 && $ref)
                                    <textarea class="materialize-textarea">{{ $textosD7->sinais }} {{ $textosD7->sinalAoSono }} Comece a observar os sinais de sono a partir de {{ $ref->sinalMin }} minutos acordado (ou antes, se eles já aparecerem). Ao perceber o sinal, comece o “Desacelerar”.</textarea>
                                    @else
                                    <textarea class="materialize-textarea">@if(!$ref)Precisamos confirmar a idade do bebê antes de sugerir um tempo. Enquanto isso, observe os sinais de sono e, ao percebê-los, comece o “Desacelerar”.@elseif($media_janelas)Caso não perceba os sinais de sono antes, já comece o “Desacelerar” após {{ $media_janelas }} minutos.@else Comece a observar os sinais de sono a partir de {{ $ref->sinalMin }} minutos acordado (ou antes, se eles já aparecerem). Ao perceber o sinal, comece o “Desacelerar”.@endif</textarea>
                                    @endif
                                    <label>Ritual</label>
                                    @if($textosD7)
                                    <textarea class="materialize-textarea">{{ $textosD7->ritual }}</textarea>
                                    @else
                                    <textarea class="materialize-textarea">Lembre que o ideal de um ritual é que ele dure menos de 30 minutos e que seja sem choro.</textarea>
                                    @endif
                                    <label>Duração da Soneca</label>
                                    <textarea class="materialize-textarea">Lembre que o ideal de uma soneca é que ela dure mais de 40 minutos e que acorde bem, alegre e ativo.</textarea>



                                </div>
                            </li>

                            <li>
                                <div class="collapsible-header"><i class="material-icons">place</i>PASSO 2</div>
                                <div class="collapsible-body">

                                    <label>Fome</label>
                                    <textarea class="materialize-textarea">{{ $challenge->formulario()->first()->ajustes_fome ?? '' }}</textarea>
                                    <label>Dor</label>
                                    <textarea class="materialize-textarea">{{ $challenge->formulario()->first()->ajustes_dor ?? '' }}</textarea>
                                    @if ($babyAge < 540)
                                        <label>Salto</label>
                                        <textarea class="materialize-textarea">{{ $challenge->formulario()->first()->ajustes_salto }}</textarea>
                                    @endif
                                    @if ($babyAge < 180)
                                        <label>Angústia da Separação</label>
                                        <textarea class="materialize-textarea">A angústia da separação será aliviada quando o bebê perceber que você sai do campo de visão, mas sempre volta. Por isso que brincadeiras de “esconde-achou" e sair do campo de visão falando com o bebê para que ele ainda te ouça por mais um tempo, são tão importantes. Além da naninha, que é um objeto de transição desse período.</textarea>
                                    @endif
                                    @if (optional($form)->telas !== 'N')
                                    <label>Telas</label>
                                    <textarea class="materialize-textarea">A exposição às telas pode atrapalhar bastante o sono do bebê pelo excesso de estímulos e pelo exces-so de luz azul. Por isso a recomendação é que não haja essa exposição.
Se você não consegue evitar essa exposição, passaremos para o próximo passo, ainda temos muito trabalho pela frente, mas lembre que essa pode ser uma causa de despertar, dificultando chegar à noite inteira de sono.
</textarea>
                                    @endif

                                </div>
                            </li>

                            <li>
                                <div class="collapsible-header"><i class="material-icons">place</i>PASSO 3</div>
                                <div class="collapsible-body">
                                    @if ($qtd_dias_acordou_cedo > 0)
                                        <label>Despertar </label>
                                        <textarea class="materialize-textarea">Se seu bebê despertar antes de 06:00, avalie o ambiente para que ele fique o mais escuro possível, silencioso (ou isolado por um ruído branco) e com temperatura adequada.</textarea>
                                    @endif
                                    @if ($qtd_dias_acordou_tarde > 0)
                                        <label>Despertar </label>
                                        <textarea class="materialize-textarea">Se despertar após às 08:00 Lembre que acordar após às 08:00 não é o ideal para o organismo e para o sono do bebê. Por isso acorde progressivamente mais cedo até alcançar, pelo menos, 08:00.
</textarea>
                                    @endif
                                    <label>Ritual do Bom dia</label>
                                    <textarea class="materialize-textarea">O ritual do bom dia te ajudará a dar ainda mais previsibilidade para o seu bebê! Não deixe de fazer!</textarea>

                                    <label>ROTINA DE SONECAS - JANELA DE SONO</label>
                                    <textarea class="materialize-textarea">@if($textosD7 && $ref)Sugiro que comece a observar os sinais de sono a partir de {{ $ref->sinalMin }} minutos acordado e que, ao perceber o sinal, comece o desacelerar, para que a criança durma em até {{ $ref->sinalAoSonoMax }} minutos.@elseif(!$ref)Precisamos confirmar a idade do bebê antes de sugerir um tempo para a janela de sono. Confira a data de nascimento em “Meus Dados”.@elseif($media_janelas)Sugiro que, CASO NÃO PERCEBA sinais de sono antes, comece o desacelerar em até {{ $media_janelas }} minutos, para que ele durma em até {{ $ref->sinalAoSonoMax }} minutos e permaneça dentro da janela de sono esperada.@else Sugiro que comece a observar os sinais de sono a partir de {{ $ref->sinalMin }} minutos acordado e que, ao perceber o sinal, comece o desacelerar, para que ele durma em até {{ $ref->sinalAoSonoMax }} minutos.@endif</textarea>
                                    @if ($qtd_sonecas_inadequadas > 0)
                                        <label>ROTINA DE SONECAS - DURAÇÃO </label>
                                        <textarea class="materialize-textarea">Sonecas curtas: Reavalie os 5 pilares das sonecas e siga as orientações sobre prolonga-las para que durem pelo menos 40 minutos.</textarea>
                                    @endif
                                    @if (optional($form)->desacelera == 'N')
                                        <label>ROTINA DE SONECAS - DESACELERAR </label>
                                        <textarea class="materialize-textarea">Lembre de desacelerar! Isso vai te ajudar na hora de colocar o bebê para dormir!</textarea>
                                    @endif
                                    @if (optional($form)->ambiente_barulho == 'barulho')
                                        <label>Ambiente do Sono - Som </label>
                                        <textarea class="materialize-textarea">Lembre que quanto menos ruídos externos o ambiente tiver, maior a chance do seu bebê tirar boas sonecas, acordar menos e acordar mais tarde.
E você conseguirá isso com um ambiente silencioso ou isolando a acústica com um ruído branco.
</textarea>
                                    @endif
                                    @if (optional($form)->ambiente_temperatura && $form->ambiente_temperatura != 'agradavel')
                                        <label>Ambiente do Sono - Temperatura </label>
                                        <textarea class="materialize-textarea">Faça o melhor que puder para o ajuste da temperatura!
Isso é essencial para um sono de qualidade.
</textarea>
                                    @endif
                                    @if (optional($form)->ambiente_luz && $form->ambiente_luz != 'escuro')
                                        <label>Ambiente do Sono - Luminosidade </label>
                                        <textarea class="materialize-textarea">Um quarto parcialmente escuro não é um problema por si só. Observem se a luz distrai a criança, encurta a soneca ou deixa o sono mais leve. Se a luz distrair, experimentem fechar um pouco mais a cortina.</textarea>
                                    @endif
                                    @if($textosD7)
                                    <label>Despertares da noite</label>
                                    <textarea class="materialize-textarea">{{ $textosD7->despertares }}@if($textosD7->cobertura) {{ $textosD7->cobertura }}@endif</textarea>
                                    @else
                                    <label>ROTINA DE SONECAS - RITUAL DO SONO </label>
                                    <textarea class="materialize-textarea">Rituais que duram mais de 30 minutos e/ou contem muito choro costumam prejudicar o sono do bebê pois ele fica cansado/estressado demais por isso.
Reveja as orientações dadas, busque por gatilhos de choro e busque um ritual rápido e sem choro.

</textarea>
                                    @endif

                                </div>


                            </li>

                            <li>
                                <div class="collapsible-header"><i class="material-icons">place</i>PASSO 4</div>
                                <div class="collapsible-body">
                                    <textarea class="materialize-textarea">
                                        Agora é hora de falarmos sobre o Passo 4- O sono noturno e as associações.
Como esse é um tópico muito individual, recomendo que assista a aula referente à associação que mais te incomoda primeiro.
Não tente desfazer todas as associações de uma vez porque poderá ser muita mudança para o/a bebê, ou seja, poderá ter choro e o nosso objetivo é que não haja choro em nenhum momento.
E caso ainda tenha dúvidas, participe dos encontros ao vivo para expôr seu caso e suas individualidades e para que possamos entender e te ajudar ainda mais.
</textarea>

                                </div>


                            </li>

                        </ul>






                    </div>
                </div>
            </div>

        </div>


    </div>

@endsection
@section('js')
    <script>
        @if (session('sucesso'))
            M.toast({
                html: '{{ session('sucesso') }}'
            })
        @endif
        $(document).ready(function() {
            $('.collapsible').collapsible({
                accordion: true
            });
        });
    </script>
@endsection
