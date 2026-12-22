{{-- Fase 2 do D7: sinal (S1), início da ajuda (S2), movimento do dia (R1), ninando (R4), trocas (A2),
     alimentação (E2), estado ao acordar (E1), "sozinha" (A3) e detalhes do despertar (E3–E5) --}}
<style>
    .d7-trecho { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .d7-trecho input[type=time] { width: 120px; }
    .d7-num { width: 110px !important; }
    .d7-mais { margin-top: 10px; }
    .d7-mais > a { cursor: pointer; font-weight: 600; }
    .d7-e5 td { padding: 4px 6px; }
    .d7-e5 select { display: inline-block; width: auto; height: 2.2rem; }
</style>

<script>
    // Identificador de cada soneca, noite e despertar (não muda ao editar)
    function d7NovoId(prefixo) {
        return prefixo + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
    }

    function d7Inteiro(v) {
        if (v === '' || v === null || v === undefined) return null;
        const n = Number(v);
        return Number.isInteger(n) ? n : NaN;
    }

    function d7Checks(classe, opcoes) {
        return '<div class="d7-opcoes">' + opcoes.map(o => {
            const v = typeof o === 'string' ? o : o.v;
            const t = typeof o === 'string' ? o : o.t;
            const extra = o.exclusiva ? ' d7-exclusiva' : '';
            return `<p><label><input type="checkbox" class="filled-in ${classe}${extra}" data-v="${d7Esc(v)}"><span>${d7Esc(t)}</span></label></p>`;
        }).join('') + '</div>';
    }

    // Marcar uma opção exclusiva desmarca as outras, e vice-versa
    function d7Exclusivas(raiz, classe) {
        raiz.on('change', '.' + classe, function () {
            if (!this.checked) return;
            if ($(this).hasClass('d7-exclusiva')) {
                raiz.find('.' + classe).not(this).prop('checked', false);
            } else {
                raiz.find('.' + classe + '.d7-exclusiva').prop('checked', false);
            }
        });
    }

    function d7Marcadas(raiz, classe) {
        return raiz.find('.' + classe + ':checked').map(function () { return String($(this).data('v')); }).get();
    }

    function d7Marcar(raiz, classe, valores) {
        raiz.find('.' + classe).each(function () {
            $(this).prop('checked', (valores || []).indexOf(String($(this).data('v'))) !== -1);
        });
    }

    function d7MarcarRadio(nome, valor) {
        $(`input[name="${nome}"]`).prop('checked', false);
        if (valor !== null && valor !== undefined) {
            $(`input[name="${nome}"][value="${valor}"]`).prop('checked', true);
        }
    }

    // ---------- S1: primeiro sinal de sono ----------
    const D7_SINAIS = ['Bocejou', 'Esfregou os olhos', 'Olhar parado ou distante', 'Ficou mais quieta', 'Ficou agitada ou chorosa',
        'Puxou a orelha ou o cabelo', 'Pediu colo ou para mamar', 'Outro'];

    // opcoes.campoHora: seletor do horário que já existe na tela (soneca); sem ele, o bloco cria o seu (noite)
    function d7RenderSinal(id, opcoes) {
        opcoes = opcoes || {};
        const hora = opcoes.campoHora ? '' : `
            <div class="d7-sub d7-sinal-hora">
                <label>A que horas?</label>
                <input type="time" class="time-input d7-sinal-h" style="width:140px">
            </div>`;
        $('#' + id).html(`
            <div class="d7-bloco teal lighten-5">
                <h6>${d7Esc(opcoes.titulo || 'Que sinal de sono vocês perceberam primeiro?')}</h6>
                <p class="d7-ajuda">Pode marcar mais de um. Se não perceberam ou não estavam junto, marque a opção correspondente.</p>
                ${d7Checks('d7-sinal', D7_SINAIS.map(v => ({ v, t: v })).concat([
                    { v: 'nao_percebi', t: 'Não percebi sinal', exclusiva: true },
                    { v: 'nao_observei', t: 'Não observei (não estava junto)', exclusiva: true },
                ]))}
                <input type="text" class="d7-sinal-outro hidden" placeholder="Qual outro sinal?" maxlength="80">
                ${hora}
                <p style="margin:6px 0 0"><label><input type="checkbox" class="filled-in d7-sinal-aprox"><span>O horário do sinal é aproximado</span></label></p>
            </div>`);
        const raiz = $('#' + id);
        d7Exclusivas(raiz, 'd7-sinal');
        raiz.on('change', '.d7-sinal', function () {
            const v = d7Marcadas(raiz, 'd7-sinal');
            raiz.find('.d7-sinal-outro').toggleClass('hidden', v.indexOf('Outro') === -1);
            const sem = v.indexOf('nao_percebi') !== -1 || v.indexOf('nao_observei') !== -1;
            const alvoHora = opcoes.campoHora ? $(opcoes.campoHora) : raiz.find('.d7-sinal-h');
            alvoHora.prop('disabled', sem);
            if (sem) alvoHora.val('');
            raiz.find('.d7-sinal-hora').toggleClass('hidden', sem);
        });
        raiz.data('campoHora', opcoes.campoHora || null);
    }

    function d7ColetarSinal(id) {
        const raiz = $('#' + id);
        const marcadas = d7Marcadas(raiz, 'd7-sinal');
        const campoHora = raiz.data('campoHora');
        const hora = (campoHora ? $(campoHora).val() : raiz.find('.d7-sinal-h').val()) || null;
        const r = { estado: null, tipos: [], outro: null, hora: null, aproximado: raiz.find('.d7-sinal-aprox').is(':checked'), erro: null };
        if (marcadas.indexOf('nao_percebi') !== -1 || marcadas.indexOf('nao_observei') !== -1) {
            r.estado = marcadas[0];
            r.aproximado = false;
            return r;
        }
        if (!marcadas.length) {
            r.erro = 'Conte qual sinal de sono perceberam primeiro (ou marque que não perceberam).';
            return r;
        }
        r.estado = 'percebi';
        r.tipos = marcadas;
        if (marcadas.indexOf('Outro') !== -1) r.outro = (raiz.find('.d7-sinal-outro').val() || '').trim() || null;
        r.hora = hora;
        if (!r.hora) r.erro = 'Informe a que horas perceberam o sinal de sono (pode ser aproximado).';
        return r;
    }

    // ---------- S2: início da ajuda para adormecer ----------
    function d7RenderInicioAjuda(id, titulo) {
        $('#' + id).html(`
            <div class="d7-bloco cyan lighten-5">
                <h6>${d7Esc(titulo || 'A que horas vocês começaram a ajudar a criança a adormecer?')}</h6>
                <p class="d7-ajuda">É a primeira ação para fazer dormir (colo, embalo, peito, voz...). Pode ser antes do sinal de sono.</p>
                <div class="d7-trecho">
                    <input type="time" class="time-input d7-ajuda-h">
                    <label><input type="checkbox" class="filled-in d7-ajuda-aprox"><span>Aproximado</span></label>
                </div>
                ${d7Radios(id + '-ajuda-est', [
                    { v: 'hora', t: 'Informei o horário' },
                    { v: 'sem_ajuda', t: 'Não precisou de ajuda' },
                    { v: 'nao_sei', t: 'Não sei' },
                ])}
            </div>`);
        const raiz = $('#' + id);
        raiz.on('input change', '.d7-ajuda-h', function () {
            if (this.value) d7MarcarRadio(id + '-ajuda-est', 'hora');
        });
        raiz.on('change', `input[name="${id}-ajuda-est"]`, function () {
            const comHora = d7Valor(id + '-ajuda-est') === 'hora';
            raiz.find('.d7-ajuda-h').prop('disabled', !comHora);
            if (!comHora) raiz.find('.d7-ajuda-h').val('');
        });
    }

    function d7ColetarInicioAjuda(id) {
        const raiz = $('#' + id);
        const estado = d7Valor(id + '-ajuda-est');
        const hora = raiz.find('.d7-ajuda-h').val() || null;
        const r = { estado, hora: estado === 'hora' ? hora : null, aproximado: estado === 'hora' && raiz.find('.d7-ajuda-aprox').is(':checked'), erro: null };
        if (!estado) r.erro = 'Conte a que horas começaram a ajudar a criança a adormecer (ou marque uma opção).';
        else if (estado === 'hora' && !hora) r.erro = 'Informe o horário em que começaram a ajudar.';
        return r;
    }

    // ---------- R1: movimento livre do dia ----------
    function d7RenderAtividade(id) {
        $('#' + id).html(`
            <div class="d7-bloco lime lighten-5">
                <h6>Hoje, por quantos minutos a criança se movimentou livremente?</h6>
                <p class="d7-ajuda">Some o tempo em que engatinhou, andou, correu, dançou ou jogou bola. Deixe de fora o tempo no colo ou no carrinho. Pode ser uma estimativa.</p>
                <div class="d7-trecho">
                    <input type="number" min="0" max="1440" step="1" class="d7-num d7-ativ-min" placeholder="minutos">
                </div>
                ${d7Radios(id + '-medida', [
                    { v: 'contada', t: 'Contada' },
                    { v: 'estimada', t: 'Estimada' },
                    { v: 'nao_sei', t: 'Não sei' },
                ])}
                <div class="d7-sub d7-ativ-motivo hidden">
                    <input type="text" class="d7-ativ-motivo-txt" maxlength="120" placeholder="Por que não sabe? (opcional)">
                </div>
                <h6 style="margin-top:12px">Em relação ao habitual?</h6>
                ${d7Radios(id + '-habitual', [
                    { v: 'menos', t: 'Menos' }, { v: 'igual', t: 'Igual' }, { v: 'mais', t: 'Mais' }, { v: 'nao_sei', t: 'Não sei' },
                ])}
            </div>`);
        const raiz = $('#' + id);
        raiz.on('change', `input[name="${id}-medida"]`, function () {
            const nsei = d7Valor(id + '-medida') === 'nao_sei';
            raiz.find('.d7-ativ-min').prop('disabled', nsei);
            if (nsei) raiz.find('.d7-ativ-min').val('');
            raiz.find('.d7-ativ-motivo').toggleClass('hidden', !nsei);
        });
    }

    function d7ColetarAtividade(id) {
        const raiz = $('#' + id);
        const medida = d7Valor(id + '-medida');
        const minutos = d7Inteiro(raiz.find('.d7-ativ-min').val());
        const r = {
            minutos: medida === 'nao_sei' ? null : minutos,
            medida,
            motivo: medida === 'nao_sei' ? ((raiz.find('.d7-ativ-motivo-txt').val() || '').trim() || null) : null,
            habitual: d7Valor(id + '-habitual'),
            erro: null,
        };
        if (!medida) r.erro = 'Conte quanto a criança se movimentou hoje: contado, estimado ou “Não sei”.';
        else if (medida !== 'nao_sei' && (r.minutos === null || Number.isNaN(r.minutos) || r.minutos < 0 || r.minutos > 1440)) {
            r.erro = 'Informe os minutos de movimento em número inteiro (0 só se não houve movimento livre).';
        } else if (!r.habitual) r.erro = 'Conte se o movimento de hoje foi menos, igual ou mais que o habitual (ou “Não sei”).';
        return r;
    }

    // ---------- R4: tempo efetivamente ninando ----------
    function d7RenderNinando(id) {
        $('#' + id).html(`
            <div class="d7-bloco orange lighten-5">
                <h6>Quanto tempo vocês passaram ninando (embalando), sem contar as pausas?</h6>
                <p class="d7-ajuda">Conte só o tempo embalando de fato. Não conte pausas, espera, leitura nem colo parado.</p>
                ${d7Radios(id + '-modo', [
                    { v: 'total', t: 'Sei o total' },
                    { v: 'trechos', t: 'Sei os horários de cada trecho' },
                    { v: 'nao_ninou', t: 'Não ninamos' },
                    { v: 'nao_sei', t: 'Não sei' },
                ])}
                <div class="d7-sub d7-nin-total hidden">
                    <div class="d7-trecho">
                        <input type="number" min="0" max="600" step="1" class="d7-num d7-nin-min" placeholder="minutos">
                        ${d7Radios(id + '-nin-medida', [{ v: 'contado', t: 'Contado' }, { v: 'estimado', t: 'Estimado' }])}
                    </div>
                </div>
                <div class="d7-sub d7-nin-trechos hidden">
                    <div class="d7-nin-lista"></div>
                    <a class="btn-flat d7-nin-add" style="padding:0 6px"><i class="material-icons left">add</i>Outro trecho</a>
                    <p class="d7-ajuda d7-nin-soma"></p>
                </div>
                <input type="text" class="d7-nin-acalmou" maxlength="150" placeholder="O que acalmou ou agitou? (opcional)">
            </div>`);
        const raiz = $('#' + id);
        const linha = () => `<div class="d7-trecho d7-nin-linha">das <input type="time" class="time-input d7-nin-a"> às <input type="time" class="time-input d7-nin-b">
            <a class="d7-nin-del" style="cursor:pointer"><i class="material-icons tiny">close</i></a></div>`;
        const somar = () => {
            const t = d7TrechosNinando(id);
            raiz.find('.d7-nin-soma').text(t.validos ? `Soma: ${t.soma} min` : '');
        };
        raiz.on('change', `input[name="${id}-modo"]`, function () {
            const modo = d7Valor(id + '-modo');
            raiz.find('.d7-nin-total').toggleClass('hidden', modo !== 'total');
            raiz.find('.d7-nin-trechos').toggleClass('hidden', modo !== 'trechos');
            if (modo === 'trechos' && !raiz.find('.d7-nin-linha').length) raiz.find('.d7-nin-lista').append(linha());
        });
        raiz.on('click', '.d7-nin-add', function () { raiz.find('.d7-nin-lista').append(linha()); });
        raiz.on('click', '.d7-nin-del', function () { $(this).closest('.d7-nin-linha').remove(); somar(); });
        raiz.on('change input', '.d7-nin-a, .d7-nin-b', somar);
    }

    function d7TrechosNinando(id) {
        const trechos = [];
        let soma = 0;
        let validos = 0;
        $('#' + id + ' .d7-nin-linha').each(function () {
            const a = $(this).find('.d7-nin-a').val();
            const b = $(this).find('.d7-nin-b').val();
            if (!a && !b) return;
            const min = a && b ? (d7Minutos(b) - d7Minutos(a) + 1440) % 1440 : null;
            trechos.push({ inicio: a || null, fim: b || null, minutos: min });
            if (min !== null) { soma += min; validos++; }
        });
        return { trechos, soma, validos };
    }

    // inicioRitual e sono: para conferir o tempo ativo com a duração do ritual
    function d7ColetarNinando(id, inicioRitual, sono) {
        const raiz = $('#' + id);
        const modo = d7Valor(id + '-modo');
        const ritual = inicioRitual && sono ? (d7Minutos(sono) - d7Minutos(inicioRitual) + 1440) % 1440 : null;
        const r = { modo, minutos: null, medida: null, trechos: [], acalmou: (raiz.find('.d7-nin-acalmou').val() || '').trim() || null, erro: null };
        if (!modo) {
            r.erro = 'Conte quanto tempo passaram ninando (ou marque “Não ninamos” ou “Não sei”).';
            return r;
        }
        if (modo === 'nao_ninou') r.minutos = 0;
        if (modo === 'total') {
            r.minutos = d7Inteiro(raiz.find('.d7-nin-min').val());
            r.medida = d7Valor(id + '-nin-medida');
            if (r.minutos === null || Number.isNaN(r.minutos) || r.minutos < 0) {
                r.erro = 'Informe os minutos ninando em número inteiro.';
                return r;
            }
            if (!r.medida) {
                r.erro = 'Conte se o tempo ninando foi contado ou estimado.';
                return r;
            }
        }
        if (modo === 'trechos') {
            const t = d7TrechosNinando(id);
            r.trechos = t.trechos;
            if (!t.trechos.length || t.trechos.some(x => x.minutos === null)) {
                r.erro = 'Informe o início e o fim de cada trecho em que ninaram.';
                return r;
            }
            if (t.trechos.some(x => x.minutos === 0 || x.minutos > 240)) {
                r.erro = 'Confira os trechos: o fim de cada trecho precisa ser depois do início.';
                return r;
            }
            if (ritual !== null) {
                const rel = h => (d7Minutos(h) - d7Minutos(inicioRitual) + 1440) % 1440;
                const fora = t.trechos.some(x => rel(x.inicio) > ritual || rel(x.inicio) + x.minutos > ritual);
                if (fora) {
                    r.erro = `Confira os trechos: eles precisam ficar entre o início do ritual (${inicioRitual}) e o sono (${sono}).`;
                    return r;
                }
                const ordenados = t.trechos.map(x => [rel(x.inicio), rel(x.inicio) + x.minutos]).sort((a, b) => a[0] - b[0]);
                for (let i = 1; i < ordenados.length; i++) {
                    if (ordenados[i][0] < ordenados[i - 1][1]) {
                        r.erro = 'Confira os trechos: dois deles se sobrepõem.';
                        return r;
                    }
                }
            }
            r.minutos = t.soma;
            r.medida = 'trechos';
        }
        if (ritual !== null && r.minutos !== null && r.minutos > ritual) {
            r.erro = `O tempo ninando (${r.minutos} min) não pode ser maior que o ritual (${ritual} min). Confira os minutos ou os horários.`;
        }
        return r;
    }

    // ---------- A2: trocas entre colo e berço ----------
    function d7RenderTrocas(id) {
        $('#' + id).html(`
            <div class="d7-bloco brown lighten-5">
                <h6>Antes de dormir, quantas vezes passou do colo para o berço? E do berço para o colo?</h6>
                <p class="d7-ajuda">Conte só as mudanças concluídas. Se tentou deitar mas a criança não saiu do colo, não conta. Ida e volta contam como duas.</p>
                ${d7Radios(id + '-est', [
                    { v: 'informado', t: 'Houve trocas' },
                    { v: 'nenhuma', t: 'Nenhuma troca' },
                    { v: 'nao_sei', t: 'Não sei' },
                ])}
                <div class="d7-sub d7-trocas-num hidden">
                    <div class="d7-trecho">Colo → berço <input type="number" min="0" step="1" class="d7-num d7-tr-cb"></div>
                    <div class="d7-trecho">Berço → colo <input type="number" min="0" step="1" class="d7-num d7-tr-bc"></div>
                    <p style="margin:4px 0"><label><input type="checkbox" class="filled-in d7-tr-sototal"><span>Não sei separar: sei só o total</span></label></p>
                    <div class="d7-trecho d7-tr-total-l hidden">Total de trocas <input type="number" min="0" step="1" class="d7-num d7-tr-total"></div>
                </div>
            </div>`);
        const raiz = $('#' + id);
        raiz.on('change', `input[name="${id}-est"]`, function () {
            raiz.find('.d7-trocas-num').toggleClass('hidden', d7Valor(id + '-est') !== 'informado');
        });
        raiz.on('change', '.d7-tr-sototal', function () {
            raiz.find('.d7-tr-total-l').toggleClass('hidden', !this.checked);
            raiz.find('.d7-tr-cb, .d7-tr-bc').prop('disabled', this.checked);
            if (this.checked) raiz.find('.d7-tr-cb, .d7-tr-bc').val('');
            else raiz.find('.d7-tr-total').val('');
        });
    }

    function d7ColetarTrocas(id) {
        const raiz = $('#' + id);
        const estado = d7Valor(id + '-est');
        const r = { estado, coloBerco: null, bercoColo: null, total: null, erro: null };
        if (!estado) {
            r.erro = 'Conte quantas vezes passou do colo para o berço e de volta (ou “Nenhuma troca” ou “Não sei”).';
            return r;
        }
        if (estado === 'nenhuma') {
            r.coloBerco = 0; r.bercoColo = 0; r.total = 0;
            return r;
        }
        if (estado === 'nao_sei') return r;
        const inteiro = v => v === null || (!Number.isNaN(v) && v >= 0);
        if (raiz.find('.d7-tr-sototal').is(':checked')) {
            r.total = d7Inteiro(raiz.find('.d7-tr-total').val());
            if (r.total === null || !inteiro(r.total) || r.total < 1) r.erro = 'Informe o total de trocas em número inteiro.';
            return r;
        }
        r.coloBerco = d7Inteiro(raiz.find('.d7-tr-cb').val());
        r.bercoColo = d7Inteiro(raiz.find('.d7-tr-bc').val());
        if (!inteiro(r.coloBerco) || !inteiro(r.bercoColo)) {
            r.erro = 'As trocas precisam ser números inteiros.';
            return r;
        }
        if (r.coloBerco === null && r.bercoColo === null) {
            r.erro = 'Informe as trocas em cada sentido (ou marque que sabe só o total).';
            return r;
        }
        // Um sentido em branco fica sem informação; o total só é calculado com os dois
        r.total = r.coloBerco !== null && r.bercoColo !== null ? r.coloBerco + r.bercoColo : null;
        if (r.total === 0) r.erro = 'Se não houve troca, marque “Nenhuma troca”.';
        return r;
    }

    // ---------- E2: alimentação do dia (opcional) ----------
    function d7RenderAlimentacao(id) {
        $('#' + id).html(`
            <div class="d7-bloco pink lighten-5">
                <h6>Hoje, comeu ou mamou como de costume? (opcional)</h6>
                ${d7Radios(id + '-aceit', [
                    { v: 'menos', t: 'Menos' }, { v: 'igual', t: 'Como de costume' }, { v: 'mais', t: 'Mais' }, { v: 'nao_sei', t: 'Não sei' },
                ])}
                <div class="d7-trecho" style="margin-top:6px">Última refeição ou mamada antes de dormir: <input type="time" class="time-input d7-alim-h"></div>
            </div>`);
    }

    function d7ColetarAlimentacao(id) {
        const aceitacao = d7Valor(id + '-aceit');
        const hora = $('#' + id + ' .d7-alim-h').val() || null;
        return aceitacao || hora ? { aceitacao, ultimaRefeicao: hora } : null;
    }

    // ---------- E1: estado ao acordar no despertar ----------
    const D7_ESTADOS = ['Sonolenta', 'Alerta', 'Agitada', 'Querendo brincar', 'Aflita', 'Buscando presença', 'Com desconforto', 'Outra'];

    function d7RenderEstado(id) {
        $('#' + id).html(`
            <div class="d7-bloco indigo lighten-5">
                <h6>Assim que acordou, antes de receber ajuda, como a criança estava?</h6>
                <p class="d7-ajuda">Pode marcar mais de uma. Marque “Querendo brincar” só se perceberam essa vontade: agitação ou olhos abertos, sozinhos, não indicam isso.</p>
                ${d7Checks('d7-est', D7_ESTADOS.map(v => ({ v, t: v })).concat([
                    { v: 'Não sei', t: 'Não sei', exclusiva: true },
                    { v: 'Não observei', t: 'Não observei', exclusiva: true },
                    { v: 'Não lembro', t: 'Não lembro', exclusiva: true },
                ]))}
                <input type="text" class="d7-est-outro hidden" maxlength="80" placeholder="Como estava?">
            </div>`);
        const raiz = $('#' + id);
        d7Exclusivas(raiz, 'd7-est');
        raiz.on('change', '.d7-est', function () {
            raiz.find('.d7-est-outro').toggleClass('hidden', d7Marcadas(raiz, 'd7-est').indexOf('Outra') === -1);
        });
    }

    function d7ColetarEstado(id) {
        const raiz = $('#' + id);
        const opcoes = d7Marcadas(raiz, 'd7-est');
        return {
            opcoes,
            outro: opcoes.indexOf('Outra') !== -1 ? ((raiz.find('.d7-est-outro').val() || '').trim() || null) : null,
        };
    }

    function d7PreencherEstado(id, e) {
        const raiz = $('#' + id);
        d7Marcar(raiz, 'd7-est', e ? e.opcoes : []);
        raiz.find('.d7-est-outro').val(e && e.outro ? e.outro : '').toggleClass('hidden', !(e && (e.opcoes || []).indexOf('Outra') !== -1));
    }

    // ---------- A3: "voltou sozinha" com ou sem alguém junto ----------
    function d7RenderSozinha(id) {
        $('#' + id).html(`
            <div class="d7-bloco green lighten-5">
                <h6>Quando voltou a dormir sem ajuda, alguém estava junto?</h6>
                ${d7Radios(id + '-soz', [
                    { v: 'ausencia', t: 'Ninguém chegou perto' },
                    { v: 'presenca', t: 'Alguém ao lado, sem contato' },
                    { v: 'voz', t: 'Só a voz de alguém' },
                    { v: 'toque', t: 'Alguém tocou a criança' },
                    { v: 'nao_sei', t: 'Não sei' },
                ])}
            </div>`).addClass('hidden');
    }

    // ---------- E3 a E5: detalhes opcionais do despertar ----------
    const D7_E5 = { luz: 'Claridade', barulho: 'Barulho', musica: 'Música', ruido_branco: 'Ruído branco', ventilacao: 'Ventilação' };

    function d7RenderDetalhes(id) {
        const linhas = Object.keys(D7_E5).map(k => `<tr><td>${D7_E5[k]}</td><td><select class="browser-default d7-e5-sel" data-k="${k}">
            <option value="">não mudou / sem resposta</option><option value="antes">Mudou antes do chamado</option><option value="depois">Mudou só depois</option>
            <option value="incerto">Mudou, não sei quando</option><option value="nao_observado">Não observei</option></select></td></tr>`).join('');
        $('#' + id).html(`
            <div class="d7-mais"><a class="d7-mais-abrir"><i class="material-icons tiny">add</i> Mais detalhes deste despertar (opcional)</a></div>
            <div class="d7-mais-corpo hidden">
                <div class="d7-bloco yellow lighten-5">
                    <h6>Apareceram sinais de fome antes de oferecer algo?</h6>
                    ${d7Radios(id + '-fome', [{ v: 'nao_houve', t: 'Não houve' }, { v: 'houve', t: 'Houve' }, { v: 'nao_observei', t: 'Não observei' }])}
                    <input type="text" class="d7-fome-sinais hidden" maxlength="120" placeholder="Quais sinais?">
                    <input type="text" class="d7-fome-aceitou" maxlength="150" placeholder="Se ofereceram algo: o que aceitou e como reagiu?">
                </div>
                <div class="d7-bloco blue-grey lighten-5">
                    <h6>No primeiro contato, como estavam o peito ou as costas?</h6>
                    ${d7Radios(id + '-tronco', [
                        { v: 'frio', t: 'Frio' }, { v: 'confortavel', t: 'Confortável' }, { v: 'quente', t: 'Quente' },
                        { v: 'suado', t: 'Suado' }, { v: 'nao_conferi', t: 'Não conferi' },
                    ])}
                    <input type="text" class="d7-temp-ajuste" maxlength="150" placeholder="Mudaram a roupa ou a ventilação? O que aconteceu depois?">
                </div>
                <div class="d7-bloco grey lighten-4">
                    <h6>Mudou a claridade, o barulho, a música, o ruído branco ou a ventilação?</h6>
                    <p style="margin:2px 0"><label><input type="checkbox" class="filled-in d7-e5-nada"><span>Nada mudou</span></label></p>
                    <table class="d7-e5"><tbody>${linhas}</tbody></table>
                </div>
            </div>`);
        const raiz = $('#' + id);
        raiz.on('click', '.d7-mais-abrir', function () { raiz.find('.d7-mais-corpo').toggleClass('hidden'); });
        raiz.on('change', `input[name="${id}-fome"]`, function () {
            raiz.find('.d7-fome-sinais').toggleClass('hidden', d7Valor(id + '-fome') !== 'houve');
        });
        raiz.on('change', '.d7-e5-nada', function () {
            raiz.find('.d7-e5-sel').prop('disabled', this.checked);
            if (this.checked) raiz.find('.d7-e5-sel').val('');
        });
    }

    function d7ColetarDetalhes(id) {
        const raiz = $('#' + id);
        const txt = sel => (raiz.find(sel).val() || '').trim() || null;
        const fomeEst = d7Valor(id + '-fome');
        const fome = fomeEst || txt('.d7-fome-aceitou')
            ? { estado: fomeEst, sinais: fomeEst === 'houve' ? txt('.d7-fome-sinais') : null, aceitou: txt('.d7-fome-aceitou') } : null;
        const tronco = d7Valor(id + '-tronco');
        const temperatura = tronco || txt('.d7-temp-ajuste') ? { tronco, ajuste: txt('.d7-temp-ajuste') } : null;
        const mudancas = {};
        raiz.find('.d7-e5-sel').each(function () { if (this.value) mudancas[$(this).data('k')] = this.value; });
        const nada = raiz.find('.d7-e5-nada').is(':checked');
        const ambiente = nada || Object.keys(mudancas).length ? { nadaMudou: nada, mudancas } : null;
        return { fome, temperatura, ambiente };
    }

    function d7PreencherDetalhes(id, d) {
        const raiz = $('#' + id);
        d = d || {};
        const f = d.fome || {};
        d7MarcarRadio(id + '-fome', f.estado || null);
        raiz.find('.d7-fome-sinais').val(f.sinais || '').toggleClass('hidden', f.estado !== 'houve');
        raiz.find('.d7-fome-aceitou').val(f.aceitou || '');
        const t = d.temperatura || {};
        d7MarcarRadio(id + '-tronco', t.tronco || null);
        raiz.find('.d7-temp-ajuste').val(t.ajuste || '');
        const a = d.ambiente || {};
        raiz.find('.d7-e5-nada').prop('checked', !!a.nadaMudou);
        raiz.find('.d7-e5-sel').each(function () {
            $(this).val((a.mudancas || {})[$(this).data('k')] || '').prop('disabled', !!a.nadaMudou);
        });
        raiz.find('.d7-mais-corpo').toggleClass('hidden', !(d.fome || d.temperatura || d.ambiente));
    }

    // Repõe as respostas do bloco "o que tentaram / como dormiu" ao editar um episódio
    function d7PreencherAdormecer(id, tentativas, desfecho, sucao) {
        const raiz = $('#' + id);
        const base = v => (String(v).indexOf('Outra: ') === 0 ? 'Outra forma' : v);
        const outro = lista => {
            const o = (lista || []).find(v => String(v).indexOf('Outra: ') === 0);
            return o ? String(o).slice(7) : '';
        };
        (tentativas || []).forEach(v => {
            raiz.find(`.d7-tent[data-v="${d7Esc(base(v))}"]`).prop('checked', true).trigger('change');
        });
        raiz.find('.d7-tent-outro').val(outro(tentativas) === 'não especificada' ? '' : outro(tentativas));
        (desfecho || []).forEach(v => {
            raiz.find(`.d7-desf[data-v="${d7Esc(base(v))}"]`).prop('checked', true).trigger('change');
        });
        raiz.find('.d7-desf-outro').val(outro(desfecho) === 'não especificada' ? '' : outro(desfecho));
        if (sucao) d7MarcarRadio(id + '-sucao', sucao);
    }
</script>

<script>
    // Tempo de tentativa mostrado na análise da soneca (indicador 4)
    function d7TextoTentativa(ajuda, sono) {
        if (!ajuda || !ajuda.estado) return 'não informado';
        if (ajuda.estado === 'sem_ajuda') return 'não se aplica (não precisou de ajuda)';
        if (ajuda.estado === 'nao_sei') return 'não sabe o início da ajuda';
        const min = (d7Minutos(sono) - d7Minutos(ajuda.hora) + 1440) % 1440;
        return min > 240 ? 'conferir horários' : min + ' min' + (ajuda.aproximado ? ' (aproximado)' : '');
    }

    // ---------- C4: histórico de estratégias (uma vez no desafio) ----------
    let D7_C4 = @json(optional($challenge)->historico_estrategias);
    const D7_C4_URL = @json(route('desafio.estrategias.salvar', ['id' => $challenge->id]));
    const D7_C4_OPCOES = {
        frequencia: @json(\App\Models\Challenge::C4_FREQUENCIA),
        resultado: @json(\App\Models\Challenge::C4_RESULTADO),
        esforco: @json(\App\Models\Challenge::C4_ESFORCO),
    };

    function d7C4Resumo() {
        if (!D7_C4) {
            $('#d7-c4-resumo').text('Ainda não respondido. É uma pergunta só, para o desafio todo.');
            $('#d7-c4-botao').text('Responder');
            return;
        }
        const n = (D7_C4.estrategias || []).length;
        const partes = [];
        if (D7_C4.atual) partes.push('Hoje: ' + D7_C4.atual);
        partes.push(D7_C4.mudou === 'ainda_nao' ? 'Ainda não tentaram mudar.' : n + (n === 1 ? ' estratégia registrada.' : ' estratégias registradas.'));
        $('#d7-c4-resumo').text(partes.join(' · '));
        $('#d7-c4-botao').text('Ver ou editar');
    }

    function d7C4Linha(e) {
        e = e || {};
        const sel = (campo, rotulo) => `<select class="browser-default d7-c4-${campo}"><option value="">${rotulo}</option>${
            Object.keys(D7_C4_OPCOES[campo]).map(k => `<option value="${k}" ${e[campo] === k ? 'selected' : ''}>${d7Esc(D7_C4_OPCOES[campo][k])}</option>`).join('')}</select>`;
        return `<div class="d7-extra-linha d7-c4-item">
            <input type="text" class="d7-c4-qual" maxlength="200" placeholder="Qual estratégia?" value="${d7Esc(e.qual || '')}">
            <input type="text" class="d7-c4-quando" maxlength="100" placeholder="Quando? (ex.: há 2 meses)" value="${d7Esc(e.quando || '')}">
            ${sel('frequencia', 'Com que frequência?')} ${sel('resultado', 'Como foi?')} ${sel('esforco', 'Quanto esforço?')}
            <a class="d7-c4-del" style="cursor:pointer"><i class="material-icons tiny">close</i> remover</a>
        </div>`;
    }

    function d7AbrirEstrategias() {
        const c = D7_C4 || {};
        $('#d7-c4-atual').val(c.atual || '');
        d7MarcarRadio('d7-c4-mudou', c.mudou || null);
        $('#d7-c4-lista').html((c.estrategias || []).map(d7C4Linha).join(''));
        d7C4Mostrar();
        if (window.M && M.textareaAutoResize) M.textareaAutoResize($('#d7-c4-atual'));
    }

    function d7C4Mostrar() {
        const sim = d7Valor('d7-c4-mudou') === 'sim';
        $('#d7-c4-lista, #d7-c4-add').toggleClass('hidden', !sim);
        if (sim && !$('#d7-c4-lista .d7-c4-item').length) $('#d7-c4-lista').append(d7C4Linha());
    }

    function d7SalvarEstrategias() {
        const mudou = d7Valor('d7-c4-mudou');
        if (!mudou) {
            d7Avisar('Conte se vocês já tentaram mudar algo (ou “Ainda não tentamos mudar”).', $('#modal-estrategias input[name="d7-c4-mudou"]').first().closest('.d7-bloco'));
            return;
        }
        const estrategias = [];
        let faltaQual = null;
        $('#d7-c4-lista .d7-c4-item').each(function () {
            const v = c => ($(this).find('.d7-c4-' + c).val() || '').trim() || null;
            const e = { qual: v('qual'), quando: v('quando'), frequencia: v('frequencia'), resultado: v('resultado'), esforco: v('esforco') };
            if (!e.qual && !e.quando && !e.frequencia && !e.resultado && !e.esforco) return;
            if (!e.qual) faltaQual = $(this).find('.d7-c4-qual');
            estrategias.push(e);
        });
        if (mudou === 'sim' && faltaQual) {
            d7Avisar('Escreva qual foi cada estratégia.', faltaQual);
            return;
        }
        if (mudou === 'sim' && !estrategias.length) {
            d7Avisar('Conte pelo menos uma estratégia que já tentaram.', $('#d7-c4-lista .d7-c4-qual').first());
            return;
        }
        const dados = { atual: ($('#d7-c4-atual').val() || '').trim() || null, mudou, estrategias: mudou === 'sim' ? estrategias : [] };
        $.ajax({
            url: D7_C4_URL,
            method: 'PUT',
            contentType: 'application/json',
            headers: { 'X-CSRF-TOKEN': $('input[name="_token"]').first().val(), 'Accept': 'application/json' },
            data: JSON.stringify(dados),
        }).done(function () {
            D7_C4 = Object.assign({}, dados);
            d7C4Resumo();
            $('#modal-estrategias').modal('close');
            M.toast({ html: 'Respostas salvas. Vocês podem editar quando quiserem.' });
        }).fail(function (xhr) {
            const msg = xhr.responseJSON && (xhr.responseJSON.erro || (xhr.responseJSON.errors && Object.values(xhr.responseJSON.errors)[0][0]));
            M.toast({ html: msg || 'Não foi possível salvar agora. Confira a conexão e tente de novo.', displayLength: 6000 });
        });
    }

    $(function () {
        // Blocos montados uma vez ao abrir a página; os modais os remontam ao abrir
        d7RenderSinal('d7-soneca-sinal', { campoHora: '#hora-sentiu-sono' });
        d7RenderInicioAjuda('d7-soneca-ajuda');
        d7RenderAtividade('d7-atividade');
        d7RenderAlimentacao('d7-alimentacao');
        d7RenderSinal('d7-noite-sinal', { titulo: 'Antes do ritual, que sinal de sono vocês perceberam primeiro?' });
        d7RenderInicioAjuda('d7-noite-ajuda');
        d7RenderNinando('d7-ninando');
        d7RenderTrocas('d7-trocas');
        d7RenderEstado('d7-despertar-estado');
        d7RenderSozinha('d7-despertar-sozinha');
        d7RenderDetalhes('d7-despertar-detalhes');

        d7C4Resumo();
        $(document).on('change', 'input[name="d7-c4-mudou"]', d7C4Mostrar);
        $(document).on('click', '#d7-c4-add', function () { $('#d7-c4-lista').append(d7C4Linha()); });
        $(document).on('click', '.d7-c4-del', function () { $(this).closest('.d7-c4-item').remove(); });

        // C2: trecho só na noite parcial; quem acompanhou, quando houve acompanhamento
        $(document).on('change', 'input[name="d7-cobertura"]', function () {
            const v = d7Valor('d7-cobertura');
            $('#d7-cob-trecho').toggleClass('hidden', v !== 'parcial');
            $('#d7-cob-quem').toggleClass('hidden', v !== 'completa' && v !== 'parcial');
            if (v !== 'parcial') $('#d7-cob-de, #d7-cob-ate').val('');
            if (v !== 'completa' && v !== 'parcial') $('input[name="d7-observador"]').prop('checked', false);
        });
    });
</script>
