<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

class Challenge extends Model
{
    use Notifiable;

    protected $fillable = [
        'status','sended_at','answered_at','user_id','client_id','passo1','passo2',
        'passo3_despertar','passo3_rotina_alimentar',
        'passo3_rotina_sonecas','passo3_rotina_sonecas',
        'passo3_ambiente_sonecas','passo3_ambiente_noturno',
        'passo3_sono_noturno','passo4_associacoes_sonecas',
        'passo4_associacoes_noturno','conclusao','tipo',
        'prioridades','manha_final','manha_final_desconhecida'
    ];

    // C4: opções gravadas para cada estratégia já tentada
    const C4_FREQUENCIA = ['uma_vez' => 'uma vez', 'alguns_dias' => 'alguns dias', 'todo_dia' => 'todos os dias', 'nao_sei' => 'não sabe'];
    const C4_RESULTADO = ['ajudou' => 'ajudou', 'ajudou_pouco' => 'ajudou pouco', 'nao_mudou' => 'não mudou', 'piorou' => 'piorou', 'nao_sei' => 'não sabe'];
    const C4_ESFORCO = ['pouco' => 'pouco esforço', 'medio' => 'esforço médio', 'muito' => 'muito esforço', 'nao_sei' => 'não sabe'];

    protected $casts = [
        'analises' => 'array',
        'resposta_liberada_em' => 'datetime',
        'rascunho_em' => 'datetime',
        'prioridades' => 'array',
        'historico_estrategias' => 'array',
        'manha_final_desconhecida' => 'boolean',
    ];

    // Perguntas do item 10 (prioridade da família), na ordem em que aparecem
    const PERGUNTAS_PRIORIDADE = [
        'prioridade' => 'Se uma coisa melhorasse nesta semana, qual faria mais diferença?',
        'manter' => 'O que funciona e vocês querem manter?',
        'periodo' => 'Em qual momento a dificuldade pesa mais?',
        'ajuda_incomoda' => 'Alguma ajuda para dormir incomoda vocês hoje?',
        'quem_cuida' => 'Quem cuida do bebê durante o dia e à noite?',
        'esforco' => 'Quanto esforço vocês conseguem fazer nesta fase?',
        'condicoes' => 'Há algo na rotina que não pode mudar?',
        'ja_tentaram' => 'O que vocês já tentaram?',
    ];

    public function prioridadesRespondidas()
    {
        $p = $this->prioridades ?: [];

        return !empty($p['prioridade']) && !empty($p['manter']);
    }

    // Desafios do formato novo pedem as prioridades antes do envio
    public function pedePrioridades()
    {
        return $this->tipo == 2;
    }

    public function manhaFinalInformada()
    {
        return !empty($this->manha_final) || $this->manha_final_desconhecida;
    }

    public function temResposta()
    {
        return !empty($this->resposta_texto) || !empty($this->resposta_arquivo);
    }

    // A mãe só vê a resposta a partir da data de liberação (próximo dia útil)
    public function respostaLiberada()
    {
        return $this->temResposta() && $this->resposta_liberada_em && $this->resposta_liberada_em->lte(now());
    }

    // Desafio enviado depois que o fluxo de análise por IA entrou em uso
    public function usaAnaliseIa()
    {
        if ($this->temResposta()) {
            return true;
        }

        $inicio = config('services.analise_ia.inicio');

        return $inicio && $this->sended_at && \Carbon\Carbon::parse($this->sended_at)->gte(\Carbon\Carbon::parse($inicio));
    }
    
    // Data limite da análise pessoal: próximo dia útil após o envio
    public function prazoAnalise()
    {
        return $this->sended_at ? \App\Support\DiaUtil::proximo($this->sended_at) : null;
    }

    public function diasRegistrados()
    {
        if ($this->tipo == 2) {
            return $this->rotinas()->whereNotNull('data')->distinct()->count('day');
        }

        return $this->analyzes()->whereNotNull('timeWokeUp')->distinct()->count('day');
    }

    // Etapa única usada na lista da mãe, na tela do desafio e no painel
    public function etapa()
    {
        $e = function ($codigo, $rotulo, $acao) {
            return (object) compact('codigo', 'rotulo', 'acao');
        };

        if ($this->status === 'ABORTADO') {
            return $e('abortado', 'Desafio encerrado', null);
        }

        if ($this->analise_video === 'antigo') {
            return $e('nao_analisado', 'Não analisado (mais de 30 dias de rotina)', 'Recomendamos fazer um novo desafio.');
        }

        if ($this->sended_at) {
            if ($this->respostaLiberada() || $this->analise_video || !empty($this->analises)) {
                return $e('disponivel', 'Análise disponível', 'Abra o desafio para ver a sua análise.');
            }
            if (!$this->usaAnaliseIa()) {
                return $e('enviado', 'Enviado', null);
            }
            $prazo = $this->prazoAnalise()->format('d/m/Y');
            if ($this->rascunho_em) {
                return $e('em_analise', 'Em análise', "Análise prevista até {$prazo}.");
            }

            return $e('enviado', 'Enviado', "Análise prevista até {$prazo}.");
        }

        $dias = $this->diasRegistrados();
        if ($dias < 7) {
            return $e('dias', "Dias registrados: {$dias} de 7", 'Registre o próximo dia da rotina.');
        }

        if ($this->pedePrioridades() && !$this->prioridadesRespondidas()) {
            return $e('prioridades', 'Falta contar o que é prioridade', 'Conte o que mais faria diferença nesta semana.');
        }

        $form = $this->formulario()->first();
        if (!$form || $form->passo4 !== 'FEITO') {
            return $e('perguntas', 'Perguntas dos passos 2, 3 e 4', 'Responda os passos 2, 3 e 4.');
        }

        return $e('pronto', 'Pronto para enviar', 'Envie o desafio para análise do Dr. Odilo.');
    }

    public function podeEnviar()
    {
        return !$this->sended_at && $this->etapa()->codigo === 'pronto';
    }

    public function versoesAnalise()
    {
        return $this->hasMany('App\Models\AnaliseVersao')->orderByDesc('id');
    }

    public function temRascunho()
    {
        return !empty($this->rascunho_texto) || !empty($this->rascunho_arquivo);
    }

    // Rascunho diferente da versão que a mãe vê hoje
    public function rascunhoPendente()
    {
        return $this->temRascunho() && (
            $this->rascunho_texto !== $this->resposta_texto
            || $this->rascunho_arquivo !== $this->resposta_arquivo
            || !$this->respostaLiberada()
        );
    }

    // Registros da mãe alterados depois da versão aprovada
    public function dadosAlteradosAposAprovacao()
    {
        if (!$this->resposta_liberada_em) {
            return false;
        }
        $ultima = collect([
            $this->rotinas()->max('updated_at'),
            $this->analyzes()->max('updated_at'),
            optional($this->formulario()->first())->updated_at,
        ])->filter()->map(function ($d) {
            return \Carbon\Carbon::parse($d);
        })->max();

        return $ultima && $ultima->gt($this->resposta_liberada_em);
    }

    public function analyzes()
    {
        return $this->hasMany('App\Models\Analyze');
    }
    // Um dia reenviado pode ter mais de uma linha (antes de 23/12/2026): vale só a mais recente.
    // As linhas antigas ficam no banco, fora das contas.
    public function rotinas()
    {
        return $this->hasMany('App\Models\Rotina')->whereNotExists(function ($q) {
            $q->selectRaw('1')->from('rotinas as r2')
                ->whereColumn('r2.challenge_id', 'rotinas.challenge_id')
                ->whereColumn('r2.day', 'rotinas.day')
                ->whereColumn('r2.id', '>', 'rotinas.id');
        });
    }

    // Fase 3: pedidos de complemento à família e versões anteriores dos dias
    public function complementos()
    {
        return $this->hasMany('App\Models\Complemento')->orderBy('id');
    }

    public function complementoAberto()
    {
        return $this->hasOne('App\Models\Complemento')->where('status', 'aberto')->latest('id');
    }

    public function rotinaVersoes()
    {
        return $this->hasMany('App\Models\RotinaVersao')->orderBy('id');
    }

    // Fase 4: rodadas da ficha breve de acompanhamento
    public function acompanhamentos()
    {
        return $this->hasMany('App\Models\Acompanhamento')->orderBy('rodada');
    }

    public function acompanhamentoAberto()
    {
        return $this->hasOne('App\Models\Acompanhamento')->where('status', 'aberto')->latest('id');
    }

    public function form()
    {
        return $this->hasOne('App\Models\Form');
  
    }
    public function formulario()
    {
        return $this->hasOne('App\Models\Formulario');
  
    }

    public function client()
    {
        return $this->belongsTo('App\Models\Client');
    }
    public function chat()
    {
        return $this->hasOne('App\Models\Chat');
  
    }

    public function naps()
    {
        return $this->hasManyThrough('App\Models\Nap', 'App\Models\Analyze',
    
        'challenge_id', // Foreign key on users table...
        'analyze_id', // Foreign key on posts table...
        'id', // Local key on countries table...
        'id' );

    }

    public function rituals()
    {
        return $this->hasManyThrough('App\Models\Ritual', 'App\Models\Analyze',
    
        'challenge_id', // Foreign key on users table...
        'analyze_id', // Foreign key on posts table...
        'id', // Local key on countries table...
        'id' );

    }

    public function wakes()
    {
        return $this->hasManyThrough('App\Models\Wake', 'App\Models\Analyze',
    
        'challenge_id', // Foreign key on users table...
        'analyze_id', // Foreign key on posts table...
        'id', // Local key on countries table...
        'id' );

    }
    public function user(){
        return $this->belongsTo('App\User');

    }

    public function videos()
    {
        return $this->belongsToMany(Video::class);
    }
}
