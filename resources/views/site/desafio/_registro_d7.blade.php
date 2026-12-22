{{-- Perguntas do diário (itens 13 a 17): adormecer, colo → berço, como acordou e perguntas extras --}}
<style>
    .d7-bloco { border-radius: 6px; padding: 12px 14px; margin-top: 15px; }
    .d7-bloco h6 { font-weight: 600; margin: 4px 0 6px; }
    .d7-pendente { outline: 2px solid #e53935; outline-offset: 2px; border-radius: 6px; }
    .d7-ajuda { font-size: 0.85rem; color: #666; margin: 0 0 8px; }
    .d7-opcoes { display: flex; flex-wrap: wrap; gap: 6px 14px; }
    .d7-opcoes p { margin: 2px 0; }
    .d7-ordem { display: inline-block; min-width: 20px; height: 20px; line-height: 20px; border-radius: 10px;
        background: #26a69a; color: #fff; text-align: center; font-size: 0.75rem; margin-left: 4px; }
    .d7-ordem.hidden { display: none; }
    .d7-bloco [type="checkbox"] + span, .d7-bloco [type="radio"] + span { color: #333; }
    #d7-acoes .btn-large { display: flex; align-items: center; justify-content: center; width: 100%; max-width: 380px;
        margin: 8px auto !important; height: auto; min-height: 54px; line-height: 1.3; padding: 12px 16px; white-space: normal; }
    #d7-acoes .btn-large i { float: none; margin-right: 10px; line-height: 1; }
    .d7-sub { margin: 8px 0 0 12px; padding-left: 10px; border-left: 3px solid #ddd; }
    .d7-erro { color: #c62828; font-size: 0.9rem; margin-top: 6px; }
    .d7-extra-linha { border-top: 1px solid #eee; padding: 8px 0; }
    .d7-extra-linha select { display: inline-block; width: auto; height: 2.2rem; margin: 2px 6px 2px 0; }
</style>

<script>
    // Ajudas para adormecer. O texto gravado (v) mantém os nomes já usados nos passos.
    const D7_AJUDAS = [
        { v: 'Mamando', t: 'Mamando' },
        { v: 'Colo parado', t: 'Colo parado' },
        { v: 'Colo em movimento', t: 'Colo em movimento' },
        { v: 'Ninando', t: 'Ninando' },
        { v: 'Voz', t: 'Voz (cantando, falando, chiado)' },
        { v: 'Carinho', t: 'Toque ou carinho' },
        { v: 'Presença', t: 'Presença ao lado, sem contato' },
        { v: 'Chupeta', t: 'Chupeta' },
        { v: 'Chupando o dedo', t: 'Chupando o dedo' },
        { v: 'Rede', t: 'Rede' },
        { v: 'Carrinho', t: 'Carrinho' },
        { v: 'Cama compartilhada', t: 'Na cama com os pais', noite: true },
        { v: 'Outra forma', t: 'Outra forma', outro: true },
    ];
    const D7_SEM_AJUDA = 'Sem ajuda';
    const D7_NAO_SEI = 'Não sei';
    const D7_LOCAIS = ['Colo', 'Berço ou cama', 'Cama com os pais', 'Carrinho', 'Rede', 'Sling ou carregador', 'Outro'];
    const D7_ordem = {};
    const D7_OPCOES_DESPERTAR = {
        noite: true,
        tituloTentativa: 'O que vocês tentaram para o bebê voltar a dormir, em que ordem?',
        tituloDesfecho: 'O que estava acontecendo quando voltou a dormir?',
    };

    // Mostra o aviso e leva a mãe até a pergunta que falta responder
    function d7Avisar(msg, alvo) {
        M.Toast.dismissAll();
        M.toast({ html: msg, displayLength: 6000 });
        const el = alvo ? $(alvo).filter(':visible').first() : $();
        if (!el.length) return;
        $('.d7-pendente').removeClass('d7-pendente');
        el.addClass('d7-pendente');
        el[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        el.one('change input', function () { el.removeClass('d7-pendente'); });
    }

    // Primeiro bloco do componente com pergunta sem resposta
    function d7BlocoPendente(id) {
        let alvo = null;
        $('#' + id + ' .d7-bloco').each(function () {
            if (alvo) return;
            const bloco = $(this);
            if (bloco.find('.d7-desf').length && !bloco.find('.d7-desf:checked').length) { alvo = bloco; return; }
            const nomes = {};
            bloco.find('input[type=radio]').filter(':visible').each(function () { nomes[this.name] = true; });
            for (const n in nomes) {
                if (!bloco.find('input[name="' + n + '"]:checked').length) { alvo = $('input[name="' + n + '"]').first().closest('p').prevAll('h6').first(); if (!alvo.length) alvo = bloco; return; }
            }
            const horas = bloco.find('input[type=time]').filter(':visible').filter(function () { return !this.value; });
            if (horas.length) { alvo = horas.first(); }
        });
        return alvo || $('#' + id);
    }

    function d7Esc(t) {
        return String(t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function d7Radios(nome, opcoes) {
        return '<div class="d7-opcoes">' + opcoes.map(o => {
            const v = typeof o === 'string' ? o : o.v;
            const t = typeof o === 'string' ? o : o.t;
            return `<p><label><input type="radio" class="with-gap" name="${nome}" value="${d7Esc(v)}"><span>${d7Esc(t)}</span></label></p>`;
        }).join('') + '</div>';
    }

    function d7Valor(nome) {
        const el = document.querySelector(`input[name="${nome}"]:checked`);
        return el ? el.value : null;
    }

    // ---------- Item 13: o que tentaram (em ordem) e o que acontecia quando dormiu ----------
    function d7RenderAdormecer(id, opcoes) {
        opcoes = opcoes || {};
        const ajudas = D7_AJUDAS.filter(a => !a.noite || opcoes.noite);
        D7_ordem[id] = [];
        const tent = ajudas.map(a => `<p><label><input type="checkbox" class="filled-in d7-tent" data-v="${d7Esc(a.v)}"><span>${d7Esc(a.t)}<span class="d7-ordem hidden"></span></span></label></p>`).join('');
        const desf = ajudas.map(a => `<p><label><input type="checkbox" class="filled-in d7-desf" data-v="${d7Esc(a.v)}"><span>${d7Esc(a.t)}</span></label></p>`).join('');

        $('#' + id).html(`
            <div class="d7-bloco blue lighten-5">
                <h6>${d7Esc(opcoes.tituloTentativa || 'O que vocês tentaram, em que ordem?')}</h6>
                <p class="d7-ajuda">Toque nas opções na ordem em que fizeram. Se não tentaram nada, deixe em branco.</p>
                <div class="d7-opcoes">${tent}</div>
                <input type="text" class="d7-tent-outro hidden" placeholder="Qual outra forma?" maxlength="80">
            </div>
            <div class="d7-bloco green lighten-5">
                <h6>${d7Esc(opcoes.tituloDesfecho || 'O que estava acontecendo quando dormiu?')}</h6>
                <p class="d7-ajuda">Marque só o que acontecia no momento em que pegou no sono. Exemplo: mamou, soltou o peito acordado e dormiu ninando → marque só “Ninando”.</p>
                <div class="d7-opcoes">${desf}
                    <p><label><input type="checkbox" class="filled-in d7-desf d7-exclusiva" data-v="${D7_SEM_AJUDA}"><span>Dormiu sem ajuda</span></label></p>
                    <p><label><input type="checkbox" class="filled-in d7-desf d7-exclusiva" data-v="${D7_NAO_SEI}"><span>Não sei</span></label></p>
                </div>
                <input type="text" class="d7-desf-outro hidden" placeholder="Qual outra forma?" maxlength="80">
                <div class="d7-sub d7-sucao hidden">
                    <h6>Depois de dormir, ficou sugando o peito sem mamar boa parte do tempo?</h6>
                    ${d7Radios(id + '-sucao', ['Sim', 'Não', 'Não sei'])}
                </div>
            </div>`);

        const raiz = $('#' + id);
        raiz.find('.d7-tent').on('change', function () {
            const v = $(this).data('v');
            const ordem = D7_ordem[id];
            const pos = ordem.indexOf(v);
            if (this.checked && pos === -1) ordem.push(v);
            if (!this.checked && pos !== -1) ordem.splice(pos, 1);
            raiz.find('.d7-tent').each(function () {
                const i = ordem.indexOf($(this).data('v'));
                $(this).siblings('span').find('.d7-ordem').text(i + 1).toggleClass('hidden', i === -1);
            });
            raiz.find('.d7-tent-outro').toggleClass('hidden', ordem.indexOf('Outra forma') === -1);
        });
        raiz.find('.d7-desf').on('change', function () {
            // "Sem ajuda" e "Não sei" não combinam com outras respostas
            if (this.checked) {
                if ($(this).hasClass('d7-exclusiva')) {
                    raiz.find('.d7-desf').not(this).prop('checked', false);
                } else {
                    raiz.find('.d7-exclusiva').prop('checked', false);
                }
            }
            const marcadas = raiz.find('.d7-desf:checked').map(function () { return $(this).data('v'); }).get();
            raiz.find('.d7-desf-outro').toggleClass('hidden', marcadas.indexOf('Outra forma') === -1);
            const mamando = marcadas.indexOf('Mamando') !== -1;
            raiz.find('.d7-sucao').toggleClass('hidden', !mamando);
            if (!mamando) raiz.find('.d7-sucao input').prop('checked', false);
        });
    }

    function d7ColetarAdormecer(id) {
        const raiz = $('#' + id);
        const outro = (sel) => (raiz.find(sel).val() || '').trim();
        const nomear = (v, sel) => v === 'Outra forma' ? 'Outra: ' + (outro(sel) || 'não especificada') : v;

        const tentativas = (D7_ordem[id] || []).map(v => nomear(v, '.d7-tent-outro'));
        const desfecho = raiz.find('.d7-desf:checked').map(function () { return nomear($(this).data('v'), '.d7-desf-outro'); }).get();
        const resultado = { tentativas, desfecho, sucao: null, erro: null };

        if (!desfecho.length) {
            resultado.erro = 'Marque o que estava acontecendo quando o bebê dormiu (ou “Não sei”).';
        }
        if (desfecho.indexOf('Mamando') !== -1) {
            resultado.sucao = d7Valor(id + '-sucao');
        }

        return resultado;
    }

    // ---------- Item 14: quarto, onde adormeceu, transferência e onde continuou ----------
    function d7RenderTransferencia(id) {
        $('#' + id).html(`
            <div class="d7-bloco amber lighten-5">
                <h6>Em que quarto estava?</h6>
                ${d7Radios(id + '-quarto', ['Quarto do bebê', 'Quarto dos pais', 'Outro cômodo', 'Fora de casa'])}
                <h6 style="margin-top:12px">Onde estava quando adormeceu?</h6>
                ${d7Radios(id + '-adormeceu', D7_LOCAIS)}
                <div class="d7-sub d7-transf hidden">
                    <h6>Tentou passar para o berço ou cama?</h6>
                    ${d7Radios(id + '-tentou', [
                        { v: 'sim', t: 'Sim, tentei' },
                        { v: 'nao_escolha', t: 'Não, preferi deixar assim' },
                        { v: 'nao_acorda', t: 'Não, porque costuma acordar' },
                    ])}
                    <div class="d7-sub d7-resultado hidden">
                        <h6>Como foi?</h6>
                        ${d7Radios(id + '-resultado', [
                            'Continuou dormindo', 'Acordou ao encostar', 'Acordou ao retirar as mãos', 'Acordou depois', 'Não sei',
                        ])}
                        <div class="d7-sub d7-tempo hidden">
                            <h6>Quanto tempo ficou dormindo depois da passagem?</h6>
                            <input type="number" min="0" max="300" class="d7-tempo-min" placeholder="minutos" style="width:120px">
                            <label style="margin-left:10px"><input type="checkbox" class="filled-in d7-tempo-nsei"><span>Não sei</span></label>
                        </div>
                        <div class="d7-sub d7-nova hidden">
                            <h6>Tentou de novo?</h6>
                            ${d7Radios(id + '-nova', [
                                { v: 'ficou', t: 'Sim, e ficou no berço ou cama' },
                                { v: 'nao_ficou', t: 'Sim, mas não ficou' },
                                { v: 'nao', t: 'Não' },
                            ])}
                        </div>
                    </div>
                </div>
                <h6 style="margin-top:12px">Onde continuou dormindo a maior parte do tempo?</h6>
                ${d7Radios(id + '-continuou', D7_LOCAIS)}
            </div>`);

        const raiz = $('#' + id);
        const atualizar = function () {
            const adormeceu = d7Valor(id + '-adormeceu');
            const precisa = adormeceu && adormeceu !== 'Berço ou cama';
            raiz.find('.d7-transf').toggleClass('hidden', !precisa);

            const tentou = precisa ? d7Valor(id + '-tentou') : null;
            raiz.find('.d7-resultado').toggleClass('hidden', tentou !== 'sim');

            const resultado = tentou === 'sim' ? d7Valor(id + '-resultado') : null;
            const acordou = resultado && resultado.indexOf('Acordou') === 0;
            raiz.find('.d7-tempo').toggleClass('hidden', resultado !== 'Acordou depois');
            raiz.find('.d7-nova').toggleClass('hidden', !acordou);
        };
        raiz.off('change').on('change', 'input', atualizar);
        raiz.find('.d7-tempo-nsei').on('change', function () {
            raiz.find('.d7-tempo-min').prop('disabled', this.checked).val(this.checked ? '' : raiz.find('.d7-tempo-min').val());
        });
    }

    function d7ColetarTransferencia(id) {
        const raiz = $('#' + id);
        const quarto = d7Valor(id + '-quarto');
        const adormeceuEm = d7Valor(id + '-adormeceu');
        const continuouEm = d7Valor(id + '-continuou');
        const r = { quarto, adormeceuEm, continuouEm, transferencia: null, erro: null };

        if (!adormeceuEm || !continuouEm) {
            r.erro = 'Informe onde o bebê adormeceu e onde continuou dormindo.';
            return r;
        }

        // Só pergunta da passagem quando não adormeceu no berço ou cama.
        // Respostas de perguntas que deixaram de aparecer não são gravadas.
        if (adormeceuEm !== 'Berço ou cama') {
            const tentou = d7Valor(id + '-tentou');
            if (!tentou) {
                r.erro = 'Conte se tentou passar o bebê para o berço ou cama.';
                return r;
            }
            const t = { tentou, resultado: null, tempoMin: null, tempoDesconhecido: false, novaTentativa: null };
            if (tentou === 'sim') {
                t.resultado = d7Valor(id + '-resultado');
                if (!t.resultado) {
                    r.erro = 'Conte como foi a passagem para o berço ou cama.';
                    return r;
                }
                if (t.resultado === 'Acordou depois') {
                    t.tempoDesconhecido = raiz.find('.d7-tempo-nsei').is(':checked');
                    const min = raiz.find('.d7-tempo-min').val();
                    t.tempoMin = !t.tempoDesconhecido && min !== '' ? parseInt(min, 10) : null;
                    if (!t.tempoDesconhecido && t.tempoMin === null) {
                        r.erro = 'Informe quanto tempo ficou dormindo depois da passagem (ou marque “Não sei”).';
                        return r;
                    }
                }
                if (t.resultado.indexOf('Acordou') === 0) {
                    t.novaTentativa = d7Valor(id + '-nova');
                }
            }
            r.transferencia = t;
        }

        return r;
    }

    // Campos antigos que os passos e telas atuais ainda leem
    function d7Compat(adormecer, local) {
        const depois = [];
        const detalhes = {};
        if (adormecer.sucao === 'Sim') {
            depois.push('Sucção não nutritiva');
        }
        if (local) {
            const t = local.transferencia;
            if (local.continuouEm === 'Colo') {
                depois.push('Ficou no colo');
                if (t && t.tentou === 'sim' && t.resultado && t.resultado.indexOf('Acordou') === 0) {
                    detalhes.colo = 'Tentou tirar do colo';
                } else if (t && t.tentou === 'nao_acorda') {
                    detalhes.colo = 'Não tentou tirar do colo';
                } else if (t && t.tentou === 'nao_escolha') {
                    detalhes.colo = 'Ficou no colo por escolha';
                }
            } else if (local.continuouEm === 'Berço ou cama') {
                depois.push('Berço/cama');
            } else if (local.continuouEm === 'Cama com os pais') {
                depois.push('Cama compartilhada');
            } else if (local.continuouEm === 'Carrinho' || local.continuouEm === 'Rede') {
                depois.push(local.continuouEm);
            } else {
                depois.push('Outro: ' + local.continuouEm);
            }
        }

        return {
            comoAdormeceu: adormecer.desfecho,
            depoisAdormecer: depois,
            detalhesAdormecer: detalhes,
        };
    }

    // ---------- Item 15: como acordou e se voltou a dormir ----------
    function d7RenderAcordar(id) {
        $('#' + id).html(`
            <div class="d7-bloco purple lighten-5">
                <h6>Como acordou?</h6>
                ${d7Radios(id + '-como', [
                    { v: 'natural', t: 'Acordou sozinho' },
                    { v: 'externo', t: 'Algo acordou (barulho, luz, alguém)' },
                    { v: 'acordamos', t: 'Nós acordamos (horário, compromisso)' },
                    { v: 'nao_sei', t: 'Não sei' },
                ])}
                <h6 style="margin-top:12px">Ao acordar, ainda parecia cansado?</h6>
                ${d7Radios(id + '-cansado', ['Sim', 'Não', 'Não sei'])}
                <h6 style="margin-top:12px">O que vocês fizeram?</h6>
                ${d7Radios(id + '-acao', [
                    { v: 'levantou', t: 'Nada, o bebê levantou' },
                    { v: 'tentou_sem_sucesso', t: 'Tentamos fazer voltar a dormir, mas não voltou' },
                    { v: 'voltou', t: 'Voltou a dormir (com ou sem ajuda)' },
                ])}
                <div class="d7-sub d7-volta hidden">
                    <div class="row" style="margin-bottom:0">
                        <div class="col s12 m6">
                            <label>Que horas voltou a dormir?</label>
                            <input type="time" class="time-input d7-retomada">
                        </div>
                        <div class="col s12 m6">
                            <label>Que horas acordou de vez?</label>
                            <input type="time" class="time-input d7-fim">
                        </div>
                    </div>
                    <p class="d7-ajuda">O tempo acordado entre os dois sonos não conta como sono.</p>
                </div>
            </div>`);

        $('#' + id).off('change').on('change', `input[name="${id}-acao"]`, function () {
            const voltou = d7Valor(id + '-acao') === 'voltou';
            $('#' + id + ' .d7-volta').toggleClass('hidden', !voltou);
            if (!voltou) $('#' + id + ' .d7-volta input').val('');
        });
    }

    function d7Minutos(h) {
        if (!h) return null;
        const [a, b] = h.split(':').map(Number);
        return a * 60 + b;
    }

    // inicio e primeiroDespertar: horários do formulário principal da soneca
    function d7ColetarAcordar(id, inicio, primeiroDespertar) {
        const r = {
            comoAcordou: d7Valor(id + '-como'),
            parecia_cansado: d7Valor(id + '-cansado'),
            acao: d7Valor(id + '-acao'),
            retomada: null,
            fimDefinitivo: null,
            pausa: 0,
            sonoEfetivo: null,
            prolongada: false,
            erro: null,
        };
        if (!r.comoAcordou || !r.acao) {
            r.erro = 'Conte como o bebê acordou e o que vocês fizeram.';
            return r;
        }

        const dif = (a, b) => (d7Minutos(b) - d7Minutos(a) + 1440) % 1440;
        const primeiro = dif(inicio, primeiroDespertar);
        r.sonoEfetivo = primeiro;

        if (r.acao === 'voltou') {
            r.retomada = $('#' + id + ' .d7-retomada').val();
            r.fimDefinitivo = $('#' + id + ' .d7-fim').val();
            if (!r.retomada || !r.fimDefinitivo) {
                r.erro = 'Informe que horas voltou a dormir e que horas acordou de vez.';
                return r;
            }
            const pausa = dif(primeiroDespertar, r.retomada);
            const segundo = dif(r.retomada, r.fimDefinitivo);
            // Pausa ou segundo sono acima de 4 h indicam horário trocado
            if (pausa > 240 || segundo === 0 || segundo > 240) {
                r.erro = 'Confira os horários: voltou a dormir depois de acordar e acordou de vez depois de voltar a dormir.';
                return r;
            }
            r.pausa = pausa;
            r.sonoEfetivo = primeiro + segundo;
            r.prolongada = true;
        }

        return r;
    }

    // ---------- Item 17: perguntas extras depois de salvar o registro ----------
    function d7AjudasDoDesfecho(desfecho) {
        return (desfecho || []).filter(v => v !== D7_SEM_AJUDA && v !== D7_NAO_SEI);
    }

    function d7RenderExtras(id, desfecho) {
        const ajudas = d7AjudasDoDesfecho(desfecho);
        if (!ajudas.length) {
            $('#' + id).empty();
            return;
        }
        const sel = (nome, opcoes) => `<select class="browser-default" name="${nome}"><option value="">—</option>${opcoes.map(o => `<option>${d7Esc(o)}</option>`).join('')}</select>`;
        const linhas = ajudas.map((a, i) => `
            <div class="d7-extra-linha" data-ajuda="${d7Esc(a)}">
                <strong>${d7Esc(a)}</strong><br>
                ${sel(`${id}-inc-${i}`, ['Não incomoda', 'Incomoda um pouco', 'Incomoda muito'])}
                ${sel(`${id}-rep-${i}`, ['Foi a primeira vez', 'Às vezes', 'Quase sempre'])}
                ${sel(`${id}-mud-${i}`, ['Quero mudar', 'Ainda não quero mudar'])}
            </div>`).join('');

        $('#' + id).html(`
            <div class="d7-bloco grey lighten-4">
                <h6>Sobre a ajuda para dormir (opcional)</h6>
                <p class="d7-ajuda">Para cada ajuda: incomoda vocês? Costuma se repetir? Querem mudar?</p>
                ${linhas}
            </div>`);
    }

    function d7ColetarExtras(id) {
        const r = {};
        $('#' + id + ' .d7-extra-linha').each(function (i) {
            const v = (n) => $(this).find(`select[name="${id}-${n}-${i}"]`).val() || null;
            const item = { incomoda: v('inc'), repete: v('rep'), mudar: v('mud') };
            if (item.incomoda || item.repete || item.mudar) {
                r[$(this).data('ajuda')] = item;
            }
        });

        return r;
    }

    // Compatível com o antigo "Essa associação te incomoda?"
    function d7IncomodaCompat(extras) {
        const respostas = Object.values(extras || {}).map(e => e.incomoda).filter(Boolean);
        if (!respostas.length) return null;

        return respostas.some(x => x !== 'Não incomoda') ? 'Sim' : 'Não';
    }

    // ---------- Item 17: dia fora do comum ----------
    function d7ColetarAtipico() {
        const atipico = d7Valor('d7-atipico');
        if (atipico !== 'sim') {
            return { atipico: atipico === 'nao' ? false : null, motivo: null, detalhe: null };
        }

        return {
            atipico: true,
            motivo: $('#d7-atipico-motivo').val() || null,
            detalhe: ($('#d7-atipico-detalhe').val() || '').trim() || null,
        };
    }

    // Monta as perguntas uma vez ao abrir a página
    $(function () {
        d7RenderAdormecer('d7-soneca-adormecer');
        d7RenderTransferencia('d7-soneca-local');
        d7RenderAcordar('d7-soneca-acordar');
        d7RenderAdormecer('d7-noite-adormecer', {
            noite: true,
            tituloDesfecho: 'O que estava acontecendo quando dormiu à noite?',
        });
        d7RenderTransferencia('d7-noite-local');
        d7RenderAdormecer('d7-despertar-adormecer', D7_OPCOES_DESPERTAR);

        $(document).on('change', 'input[name="d7-atipico"]', function () {
            const sim = d7Valor('d7-atipico') === 'sim';
            $('#d7-atipico-sub').toggleClass('hidden', !sim);
            if (!sim) { $('#d7-atipico-motivo').val(''); $('#d7-atipico-detalhe').val(''); }
        });
        // Ao abrir o fechamento do dia, pergunta sobre despertares só se nenhum foi registrado
        $(document).on('click', 'a[href="#modal-observacoes-dia"]', function () {
            const nenhum = typeof historicoDespertares === 'undefined' || historicoDespertares.length === 0;
            $('#d7-sem-despertares').toggleClass('hidden', !nenhum);
            if (!nenhum) $('input[name="d7-despertares"]').prop('checked', false);
        });
    });
</script>
