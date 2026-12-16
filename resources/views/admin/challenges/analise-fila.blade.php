@extends('adminlte::page')

@section('title', 'Fila de análises')

@section('content_header')
    <h1>Fila de análises</h1>
@stop

@section('content')
    <div class="mb-3">
        <a href="{{ route('challenge.analise-ia.fila') }}" class="btn btn-sm {{ $todas ? 'btn-outline-primary' : 'btn-primary' }}">Pendentes</a>
        <a href="{{ route('challenge.analise-ia.fila', ['ver' => 'todas']) }}" class="btn btn-sm {{ $todas ? 'btn-primary' : 'btn-outline-primary' }}">Todas</a>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <table class="table table-striped mb-0">
                <thead>
                    <tr>
                        <th>Desafio</th>
                        <th>Mãe / bebê</th>
                        <th>Enviado em</th>
                        <th>Prazo</th>
                        <th>Situação</th>
                        <th>Pendências</th>
                        <th>Responsável</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($challenges as $c)
                        @php
                            $prazo = $c->prazoAnalise();
                            $atrasado = !$c->respostaLiberada() && $prazo && now()->gt($prazo->copy()->endOfDay());
                            $pendencias = [];
                            if (!$c->temRascunho()) $pendencias[] = 'Sem rascunho';
                            elseif ($c->rascunhoPendente()) $pendencias[] = $c->respostaLiberada() ? 'Nova versão aguardando aprovação' : 'Rascunho aguardando aprovação';
                            if ($c->dadosAlteradosAposAprovacao()) $pendencias[] = 'Registros alterados após a aprovação';
                        @endphp
                        <tr>
                            <td>{{ $c->id }}</td>
                            <td>{{ optional($c->client)->name }}<br><small>{{ optional($c->client)->nameBaby }}</small></td>
                            <td>{{ \Carbon\Carbon::parse($c->sended_at)->format('d/m/Y H:i') }}</td>
                            <td class="{{ $atrasado ? 'text-danger font-weight-bold' : '' }}">
                                {{ $prazo ? $prazo->format('d/m/Y') : '-' }}{{ $atrasado ? ' (atrasado)' : '' }}
                            </td>
                            <td>{{ $c->etapa()->rotulo }}</td>
                            <td>{{ $pendencias ? implode('; ', $pendencias) : '-' }}</td>
                            <td>
                                @if ($c->resposta_aprovada_por)
                                    Aprovada por {{ $usuarios[$c->resposta_aprovada_por] ?? '-' }}
                                @elseif ($c->rascunho_por)
                                    Rascunho de {{ $usuarios[$c->rascunho_por] ?? '?' }}
                                @else
                                    -
                                @endif
                            </td>
                            <td><a class="btn btn-sm btn-primary" href="{{ route('challenge.analise-ia', $c->id) }}">Abrir</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center p-4">Nenhum desafio {{ $todas ? 'no fluxo de análise' : 'pendente' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@stop
