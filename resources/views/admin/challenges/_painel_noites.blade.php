{{-- Página 16 do documento D7: uma linha por noite, ordenável, com os episódios e os totais sempre visíveis --}}
@php
    $painel = \App\Services\PainelNoites::montar($semana);
    $t = $painel->totais;
    $cel = function ($i) {
        if (!$i) return '<span class="text-muted">—</span>';
        $cls = $i->alerta ? 'text-danger font-weight-bold' : ($i->valor === null ? 'text-muted' : '');
        return '<span class="' . $cls . '">' . e($i->texto) . '</span>';
    };
    $num = function ($v) { return $v === null ? '' : $v; };
    $soz = ['ausencia' => 'ninguém perto', 'presenca' => 'alguém ao lado', 'voz' => 'só a voz', 'toque' => 'toque', 'nao_sei' => 'não sabe'];
    $ajudaTxt = ['com_ajuda' => 'com ajuda', 'sem_ajuda' => 'sem ajuda', 'desconhecida' => 'desconhecida'];
@endphp
<div class="card" id="painel-noites">
    <div class="card-body">
        <h5>Noites da semana</h5>
        <p class="mb-2 small text-muted">
            Cada linha junta o dia à noite seguinte. Clique no número da noite para ver os despertares. Clique no título de uma coluna para ordenar;
            os totais não mudam e nenhum valor ausente é preenchido. Indicadores em minutos (ritual, ninando, tentativa) e trocas em número.
        </p>
        <p class="mb-2">
            <strong>Totais:</strong>
            {{ $t->noites }} noites · {{ $t->despertares }} despertares
            ({{ $t->comAjuda }} com ajuda, {{ $t->semAjuda }} sem ajuda, {{ $t->ajudaDesconhecida }} com ajuda desconhecida) ·
            {{ $t->minutos }} min acordado somados em {{ $t->comDuracao }} episódios com duração válida{{ $t->semDuracao ? ' (' . $t->semDuracao . ' sem duração: soma parcial)' : '' }} ·
            {{ $t->atipicos }} dia(s) atípico(s) · {{ $t->coberturaDesconhecida }} noite(s) sem cobertura completa ou parcial confirmada
        </p>
        <button type="button" class="btn btn-sm btn-outline-secondary mb-2" id="painel-ordem-original">Ordem original</button>
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0" id="tabela-noites" style="font-size: .85rem;">
                <thead class="thead-light">
                    <tr>
                        <th data-ordem="day" style="cursor:pointer">Noite ⇅</th>
                        <th>Início do dia / sonecas</th>
                        <th data-ordem="atividade" style="cursor:pointer">Movimento ⇅</th>
                        <th>Ritual → sono</th>
                        <th data-ordem="sono" style="cursor:pointer">Sono ⇅</th>
                        <th data-ordem="ritual" style="cursor:pointer">Ritual ⇅</th>
                        <th data-ordem="ninando" style="cursor:pointer">Ninando ⇅</th>
                        <th data-ordem="trocas" style="cursor:pointer">Trocas ⇅</th>
                        <th data-ordem="tentativa" style="cursor:pointer">Tentativa ⇅</th>
                        <th data-ordem="qtd" style="cursor:pointer">Despertares ⇅</th>
                        <th data-ordem="minutos" style="cursor:pointer">Min. acordado ⇅</th>
                        <th data-ordem="ajuda" style="cursor:pointer">Com / sem / ? ajuda ⇅</th>
                        <th>Cobertura</th>
                    </tr>
                </thead>
                @foreach ($painel->linhas as $pos => $l)
                    <tbody class="noite" data-pos="{{ $pos }}" data-day="{{ $l->day }}" data-atividade="{{ $num($l->atividadeMin) }}"
                           data-sono="{{ $num($l->sonoOrdem) }}" data-ritual="{{ $num($l->ritual->valor ?? null) }}"
                           data-ninando="{{ $num($l->ninando->valor ?? null) }}" data-trocas="{{ $num($l->trocas->valor ?? null) }}"
                           data-tentativa="{{ $num($l->tentativa->valor ?? null) }}" data-qtd="{{ $l->qtd }}"
                           data-minutos="{{ $l->comDuracao ? $l->minutos : '' }}" data-ajuda="{{ $l->ajuda['com_ajuda'] }}">
                        <tr class="{{ $l->atipico ? 'table-warning' : '' }}">
                            <td>
                                <a href="#" class="noite-abrir" title="Ver despertares">D{{ $l->day }}</a>
                                <div class="text-muted">{{ $l->data }}</div>
                                @if ($l->atipico)<span class="badge badge-warning" title="{{ $l->atipico }}">atípico</span>@endif
                            </td>
                            <td>
                                acordou {{ $l->inicioDia ?: '?' }}
                                @foreach ($l->sonecas as $s)<div>{{ $s }}</div>@endforeach
                                @if (!$l->sonecas)<div class="text-muted">sem sonecas registradas</div>@endif
                            </td>
                            <td>{!! $l->atividade ? e($l->atividade) : '<span class="text-muted">sem registro</span>' !!}</td>
                            <td>{{ $l->inicioRitual ?: '?' }} → {{ $l->sono ?: '?' }}</td>
                            <td>{{ $l->sono ?: '—' }}</td>
                            <td>{!! $cel($l->ritual) !!}</td>
                            <td>{!! $cel($l->ninando) !!}</td>
                            <td>{!! $cel($l->trocas) !!}</td>
                            <td>{!! $cel($l->tentativa) !!}</td>
                            <td>
                                {{ $l->qtd }}
                                @if ($l->qtd)
                                    <div class="text-muted">{{ implode(', ', $l->sequencia) }} min</div>
                                @elseif ($l->despertaresInfo === 'nenhum_observado')
                                    <div class="text-muted">nenhum (confirmado)</div>
                                @else
                                    <div class="text-muted">{{ $l->despertaresInfo === 'nao_registrados' ? 'houve, sem registro' : ($l->despertaresInfo === 'nao_sei' ? 'não sabe' : 'sem resposta') }}</div>
                                @endif
                            </td>
                            <td>
                                {{ $l->comDuracao ? $l->minutos : '—' }}
                                @if ($l->qtd && $l->comDuracao < $l->qtd)<div class="text-muted">parcial: {{ $l->comDuracao }} de {{ $l->qtd }}</div>@endif
                            </td>
                            <td>{{ $l->ajuda['com_ajuda'] }} / {{ $l->ajuda['sem_ajuda'] }} / {{ $l->ajuda['desconhecida'] }}</td>
                            <td class="{{ $l->coberturaDesconhecida ? 'text-muted' : '' }}">
                                {{ $l->cobertura ?: 'não informada' }}
                                @if ($l->incompleta)<div class="text-muted">noite incompleta</div>@endif
                            </td>
                        </tr>
                        <tr class="noite-episodios" style="display:none">
                            <td colspan="13" class="bg-light">
                                @if (!$l->episodios)
                                    <span class="text-muted">Nenhum despertar registrado nesta noite.</span>
                                @else
                                    <table class="table table-sm mb-0 bg-white">
                                        <thead><tr><th>#</th><th>Início</th><th>Volta</th><th>Min.</th><th>Estado ao acordar</th><th>Ajuda</th><th>Tentativas</th><th>Como voltou</th><th>Id</th></tr></thead>
                                        <tbody>
                                            @foreach ($l->episodios as $d)
                                                <tr>
                                                    <td>{{ $d->numero }}</td>
                                                    <td>{{ $d->acordou ?: '?' }}</td>
                                                    <td>{{ $d->fimDesconhecido ? 'não informada' : ($d->dormiu ?: '?') }}</td>
                                                    <td>{{ $d->duracao !== null ? $d->duracao : 'não calculada' }}{{ $d->longo ? ' (longo)' : '' }}</td>
                                                    <td>
                                                        @if ($d->estado)
                                                            {{ implode(', ', $d->estado['opcoes'] ?? []) }}{{ !empty($d->estado['outro']) ? ': ' . $d->estado['outro'] : '' }}
                                                        @elseif (!$d->estadoPerguntado)
                                                            <span class="text-muted">não perguntado</span>
                                                        @else
                                                            <span class="text-muted">{{ $d->pedeEstado ? 'sem resposta' : 'não detalhado' }}</span>
                                                        @endif
                                                    </td>
                                                    <td>{{ $ajudaTxt[$d->ajuda] }}{{ $d->sozinha ? ' (' . ($soz[$d->sozinha] ?? $d->sozinha) . ')' : '' }}</td>
                                                    <td>{{ $d->tentativas ? implode(' → ', (array) $d->tentativas) : '—' }}</td>
                                                    <td>{{ implode(', ', (array) ($d->desfecho ?? $d->formasVolta)) ?: '—' }}</td>
                                                    <td class="text-muted">{{ $d->id ?: 'D' . $l->day . '-E' . $d->numero }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @endif
                            </td>
                        </tr>
                    </tbody>
                @endforeach
            </table>
        </div>
    </div>
</div>
<script>
    (function () {
        var tabela = document.getElementById('tabela-noites');
        if (!tabela) return;
        var estado = { campo: null, asc: true };
        tabela.addEventListener('click', function (ev) {
            var a = ev.target.closest('.noite-abrir');
            if (a) {
                ev.preventDefault();
                var linha = a.closest('tbody').querySelector('.noite-episodios');
                linha.style.display = linha.style.display === 'none' ? '' : 'none';
            }
            var th = ev.target.closest('th[data-ordem]');
            if (th) ordenar(th.getAttribute('data-ordem'));
        });
        function ordenar(campo, original) {
            estado.asc = estado.campo === campo ? !estado.asc : true;
            estado.campo = campo;
            var corpos = Array.prototype.slice.call(tabela.querySelectorAll('tbody.noite'));
            corpos.sort(function (a, b) {
                if (original) return a.dataset.pos - b.dataset.pos;
                var va = a.dataset[campo], vb = b.dataset[campo];
                // Sem valor válido vai sempre para o fim, sem virar zero
                if (va === '' && vb === '') return a.dataset.pos - b.dataset.pos;
                if (va === '') return 1;
                if (vb === '') return -1;
                var d = Number(va) - Number(vb);
                return (estado.asc ? d : -d) || (a.dataset.pos - b.dataset.pos);
            });
            corpos.forEach(function (c) { tabela.appendChild(c); });
        }
        document.getElementById('painel-ordem-original').addEventListener('click', function () {
            estado.campo = null;
            ordenar('pos', true);
        });
    })();
</script>
