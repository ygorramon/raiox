@if ($challenge->sended_at)
    <span class="green-text">Enviado em {{ \Carbon\Carbon::parse($challenge->sended_at)->format('d/m/Y \à\s H:i') }}</span>
@elseif ($challenge->podeEnviar())
    @php $previsao = \App\Support\DiaUtil::proximo(now())->format('d/m/Y'); @endphp
    <form action="{{ route('desafio.finalizado', $challenge->id) }}" method="POST"
          onsubmit="if (!confirm('Enviar o desafio para a análise do Dr. Odilo?\n\nSeus registros seguem para a análise pessoal, prevista até {{ $previsao }} (próximo dia útil). Ela aparecerá nesta página.')) return false; var b = this.querySelector('button'); b.disabled = true; b.textContent = 'Enviando...'; return true;">
        @csrf
        {{ method_field('PUT') }}
        @if ($challenge->tipo == 2)
            <div class="card-panel blue lighten-5" style="text-align: left;">
                <strong>Para fechar a última noite:</strong> que horas o bebê acordou de vez na manhã depois do Dia 7?
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-top: 8px;">
                    <input type="time" name="manha_final" value="{{ old('manha_final', $challenge->manha_final) }}" style="width: 140px;"
                           oninput="this.form.manha_final_desconhecida.checked = false">
                    <label><input type="checkbox" class="filled-in" name="manha_final_desconhecida" value="1"
                           {{ $challenge->manha_final_desconhecida ? 'checked' : '' }}
                           onchange="if (this.checked) this.form.manha_final.value = ''"><span>Não sei</span></label>
                </div>
            </div>
        @endif
        <button class="btn green">Enviar para análise do Dr. Odilo</button>
    </form>
    <small>Análise pessoal prevista até {{ $previsao }}, nesta página.</small>
@endif
