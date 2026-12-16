@if ($challenge->sended_at)
    <span class="green-text">Enviado em {{ \Carbon\Carbon::parse($challenge->sended_at)->format('d/m/Y \à\s H:i') }}</span>
@elseif ($challenge->podeEnviar())
    @php $previsao = \App\Support\DiaUtil::proximo(now())->format('d/m/Y'); @endphp
    <form action="{{ route('desafio.finalizado', $challenge->id) }}" method="POST"
          onsubmit="if (!confirm('Enviar o desafio para a análise do Dr. Odilo?\n\nSeus registros seguem para a análise pessoal, prevista até {{ $previsao }} (próximo dia útil). Ela aparecerá nesta página.')) return false; var b = this.querySelector('button'); b.disabled = true; b.textContent = 'Enviando...'; return true;">
        @csrf
        {{ method_field('PUT') }}
        <button class="btn green">Enviar para análise do Dr. Odilo</button>
    </form>
    <small>Análise pessoal prevista até {{ $previsao }}, nesta página.</small>
@endif
