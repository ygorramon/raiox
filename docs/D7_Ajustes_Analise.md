# Análise do pedido "D7 / Ajustes na plataforma antiga" (22/12/2026)

Fonte: `D7_Ajustes_Plataforma_Antiga_TI.pdf` (17 páginas).
Código analisado: branch `analise-chatgpt`, commit `6638e42`, o mesmo que está em produção.
A análise foi feita sem alterar o código. Depois, a **Fase 1 foi implementada** (ainda sem commit); o que mudou e como foi conferido está na seção 13.

Legenda de situação: **OK** já atende · **PARCIAL** existe, mas falta parte · **FALTA** não existe · **DEFEITO** existe e está errado.

---

## 1. Resumo para decisão

1. **Os seis defeitos da prévia e do TXT (página 2) foram confirmados no código.** Os itens 01, 02, 05 e 06 têm a mesma raiz: o Passo 3 ("pilares") e a conclusão ainda leem o formato antigo (tipo 1) ou valores fixos. No desafio novo (tipo 2), as mensagens saem sempre as mesmas, qualquer que seja o registro.
2. **Há três defeitos estruturais que o documento não cita, mas que fazem falhar os testes T7, T31 e T33:**
   - dias duplicados (91 linhas em 76 desafios em produção);
   - rascunho do dia guardado no navegador sem separação por desafio e dia;
   - despertar que não pode ser salvo sem o horário de volta.
3. **Cerca de 60% do pedido é coleta e módulo novos** (E1–E7, R1, S2, R4 com minutos ninando, A2 com trocas por sentido, C1–C4, D0, ficha breve, decisões dos dias 4 e 7, versionamento de complementos). A ficha de acompanhamento depois da orientação **não existe** na plataforma: é um módulo inteiro.
4. **Os números da semana de teste (páginas 9, 13 e 16) são consistentes entre si.** Conferi todas as somas (seção 9). Dá para usar como gabarito.
5. **Há onze decisões em aberto** (seção 10): textos finais da prévia, onde fica a ficha breve, regra de "longo" no despertar, o que fazer com os dados antigos.
6. **Recomendação:** entregar em quatro fases (seção 11). A fase 1, corrigir o resultado, resolve a Prioridade 1 do documento sem mudar a coleta e pode ir ao ar primeiro.

---

## 2. Prioridade 1: diagnóstico confirmado no código (página 2)

| Item | O que o documento viu | Causa confirmada | Onde |
|---|---|---|---|
| **01 Sinais** | "Todos os primeiros sinais dentro da faixa" | `passo3_pilares()` lê só o **Dia 3** e só `analyzes->naps` (tipo 1). No tipo 2, a lista `$janelas` fica vazia, então cai no texto "percebendo todos os sinais de sono dentro do intervalo esperado". Também só conta os sinais **acima** da faixa (nunca os de antes) e usa `getSinalSono()` antigo, não `ReferenciaSono`. | `app/Http/Controllers/Site/ChallengeController.php:2572-2609`; `resources/views/site/desafio/passo3_pilares.blade.php:372-385` |
| **02 Ritual** | Elogia rituais com menos de 30 min; o mais curto tinha 30 | Mesma função: `$qtd_rituais_inadequadas` conta `windowSignalSlept > 30` das **sonecas** do Dia 3 no tipo 1. No tipo 2 dá 0, então sai "Vi que os rituais estão com menos de 30 minutos!". A conclusão também tem o texto fixo "o ideal é que dure menos de 30 minutos". | `passo3_pilares.blade.php:427-432`; `conclusao.blade.php:29-30` |
| **03 Janela** | Usa três sinais, chega a 333 e sugere 393 | A média usa só as sonecas com sinal **dentro** da faixa (3 de 7 = 333). O texto soma `media + sinalAoSonoMax` e apresenta o resultado como "janela de sono do seu bebê". | `passo3_rotina_sonecas.blade.php:177`; `ChallengeController::referenciaJanelas()` ~2390 |
| **04 Cobertura** | Zero noites incompletas, com cobertura sem informação nas 7 | `incompleta` só considera "parcial" ou "desconhecida". Cobertura **nula** (dado antigo ou sem resposta) não entra em nenhuma categoria. Em produção, 3.916 de 3.924 dias têm cobertura nula. | `app/Services/AnaliseRotina.php:202-203` |
| **05 Despertares** | Chama de curtos 17 despertares de 1 a 72 min | `$qtd_despertares_inadequadas = 0` fixo no controlador, então sai sempre "as durações dos despertares estão curtas". | `ChallengeController.php:2579`; `passo3_pilares.blade.php:362-366` |
| **06 Mensagens** | Descarta fome e dor, garante descanso, pede escuro total | Fome: textos fixos no navegador com "podemos descartar a fome" (`passo2.blade.php:634-646`, 557-560). Luz: a condição testa o campo errado (`ambiente_temperatura != 'escuro'`), então o aviso de luminosidade aparece **sempre**. O Passo 3 também diz que sonecas no escuro "garantem sono reparador" (`passo3_pilares.blade.php:568-577`). | `conclusao.blade.php:100` |
| **07 Lugar e ajuda** | "No carro" e "no berço" como forma de adormecer; zero passagens | **Dado antigo:** antes da Fase D, `comoAdormeceu` misturava lugar e ajuda e não havia pergunta de passagem. Desde a Fase D (16/12/2026), lugar, ajuda, passagem e resultado são separados. **Falta:** no TXT, marcar o registro antigo como "formato antigo, passagem não perguntada" em vez de contar zero passagens. | `DesafioExport::rotinasTipo2` (ramo `else` "Como adormeceu (família)") |
| **08 Coleta incompleta** | Faltam atividade, reação, minutos ninando, trocas, início da tentativa, histórico | Confirmado: **não existem** R1, E1, minutos ninando (R4), trocas por sentido (A2) e S2 noturno. `AnaliseRotina` lê `inicioTentativa`, mas **a tela nunca grava esse campo**. C4 existe só em parte, como texto livre ("O que já tentaram", nas prioridades). | `AnaliseRotina.php` (`inicioTentativa`); `create5.blade.php` |

**Os dois campos com origem duvidosa (página 2):**
- **"15" sem unidade.** É `tempo_sono`, da introdução: "Quanto tempo, em média, ele leva até COMEÇAR a sentir sono?" (minutos, contados desde o despertar). O TXT mostra só o número (`DesafioExport.php:51`). Para 18–36 meses, 15 min é incompatível com a faixa de 300–360. Provavelmente a família entendeu "do sinal até dormir". **Correção:** o TXT deve mostrar "N min (informado pela família, contado desde o despertar)" e sinalizar quando o valor estiver fora da faixa da idade.
- **"Ritual bom dia outros".** Não é vínculo errado: é o nome interno do campo livre **"Você deseja comentar sobre o Despertar do seu bebê?"** (`passo3_despertar_novo.blade.php:206`), por isso traz relato de chamados noturnos. **Correção:** mudar o rótulo no TXT. Na mesma tela, "NÃO SEI" grava `N`, igual a "NÃO" (`passo3_despertar_novo.blade.php:184`), o que é um **DEFEITO** no estado do campo.

---

## 3. Defeitos estruturais (não citados no documento, mas bloqueiam testes)

| ID | Defeito | Evidência | Teste afetado |
|---|---|---|---|
| X1 | **Dia duplicado ao reenviar.** `RotinaController@store` sempre faz `Rotina::create`, e `AnaliseRotina::semana` soma todas as linhas, então despertares e sonecas contam em dobro. | Produção: 3.924 linhas, 3.833 únicas; 76 desafios com dia duplicado. `RotinaController.php:27` | T7, T31, T32 |
| X2 | **Corrigido na revisão: não é defeito.** A primeira versão desta análise dizia que não havia conferência de dono. Isso estava errado. O middleware `ClientOwnsChallenge` (commit `9f70523`) já protege todas as rotas `desafio/{id}` da mãe, inclusive o POST do dia, e responde 404 a outra família. As linhas `if (!$x->client_id == $userId)` do controlador são código morto e redundante (sempre falso pela precedência do `!`); podem ser removidas numa limpeza, sem efeito. Conferido no navegador: seção 13. | `app/Http/Middleware/ClientOwnsChallenge.php`; `ChallengeController.php:518, 579, 642, 692, 729` | T32: já atendido |
| X3 | **Rascunho do dia sem separação.** O navegador guarda o dia em andamento em chaves globais (`rotinaSono`, `ritualNoturno`), sem desafio e dia. Abrir outro dia ou desafio antes de finalizar herda os horários. | `create5.blade.php:1221-1304` | T7, T33 |
| X4 | **Despertar exige horário de volta.** Não dá para salvar episódio "sem fim" ou de duração desconhecida. | `create5.blade.php:5353` | E1 "rascunho sem fim", T27, página 16 |
| X5 | **Sem identificador único** por soneca, despertar ou tentativa (JSON com posição). Editar um episódio exige reescrever o dia inteiro. | `historicoSonecas`, `historicoDespertares` | Página 8 "Vínculos", T9, T32 |
| X6 | **Estados de campo colapsados.** O TXT escreve "não informado" para tudo. Não distingue não sei, não observei, não lembro, não se aplica, não perguntado e zero confirmado. | `DesafioExport::ou()`, `min()` | Página 8 "Estado do campo", T12, T20, T24 |
| X7 | **Dia gravado só no fim.** Todo o dia fica no navegador até "Finalizar dia". Se a conexão cair no envio, a tela não avisa nem tenta de novo. | `create5` + `RotinaController@store` | T7 |

---

## 4. Campos de coleta: situação atual (páginas 3 a 5 e 12)

| Campo | Pedido | Situação | Onde está hoje / o que falta |
|---|---|---|---|
| C1 Mudança | Início da queixa, mudanças em casa, suspeitas | **FALTA** | Há só os textos livres das prioridades (`prioridade`, `ja_tentaram`) |
| C2 Cobertura | Inteira, parcial com trecho, não acompanhei, não lembro; observador; hora de acordar de vez e de sair da cama | **PARCIAL** | Fase D: completa/parcial/desconhecida por dia. Faltam o trecho, o observador, "não lembro" separado e a hora de sair da cama. A manhã do Dia 7 existe (`manha_final`). |
| C3 Contexto | Exceção: data, período, motivo | **PARCIAL** | Fase D: "dia fora do comum" com motivo e detalhe |
| C4 Histórico | Estratégias: qual, quando, frequência, resultado, esforço; uma vez por acompanhamento, editável | **PARCIAL** | Texto livre `prioridades.ja_tentaram`. Falta a estrutura por estratégia, o histórico de edição e o reaproveitamento sem perguntar de novo. |
| S1 Primeiro sinal | Tipo de sinal + hora; "não percebi"/"não observei" | **PARCIAL** | Soneca: só a hora ("Que horas sentiu sono"). Noite: **não há** sinal. Não há tipo de sinal nem "não percebi". |
| S2 Tentativa | Hora da primeira ajuda, por sono | **FALTA** | Nem na soneca nem na noite. O cálculo já tem `inicioTentativa`, mas sem origem. |
| D1 Habilidade | Habilidade nova, prática de madrugada, quando | **PARCIAL** | Passo 2: "novos marcos?" sim/não. Faltam qual, quando e prática de madrugada. |
| D2 Separação | Reação, antes/depois da saída, outro cuidador | **PARCIAL** | Passo 2: 3 perguntas sim/não (campo de visão, pai atende) |
| D3 Saúde | Ronco, pausas, esforço respiratório; triagem imediata | **FALTA** | Nada sobre respiração. **Sem a triagem aprovada pelo Dr. Odilo, não implementar o alerta.** |
| D4 Dor e telas | Dois campos; horário; sinais e alívio | **PARCIAL** | Passo 2: dor com tipos, telas sim/não. Faltam o horário e "TV ao fundo". |
| E1 Estado ao acordar | Múltipla; abre com 30 min ou mais ou "longo"; "não sei" exclusivo | **FALTA** | O despertar tem horários, tentativas e desfecho (Fase D). Não tem estado. |
| E2 Alimentação | Por noite: última refeição, aceitação | **FALTA** | Passo 2 tem peso, ganho, fraldas e evacuações (padrão, não por noite) |
| E3 Fome | Por episódio: sinais, o que aceitou, reação | **FALTA** | — |
| E4 Frio e calor | Toque no tronco, roupa, ajuste e efeito | **FALTA** | Passo 3: temperatura do ambiente nas sonecas (agradável/frio/calor/não sei) |
| E5 Luz e som | Mudança antes/depois do chamado | **FALTA** | Passo 3: luz e som das sonecas (padrão) |
| E6 Sequência | Ajuda, ordem, efeito, cochilos | **PARCIAL** | Fase D: tentativas em ordem e desfecho. Faltam o efeito de cada uma e os cochilos. |
| E7 Comparação | Opcional entre episódios | **FALTA** | — |
| R1 Atividade | Minutos por dia (contada/estimada/não sei) + comparação com o habitual | **FALTA** | — |
| R2 Ambiente | Local por etapa; luz, som, temperatura; efeito da luz | **PARCIAL** | Fase D: quarto, adormeceu em, continuou em. Luz, som e temperatura só como padrão no Passo 3. Falta o **efeito** da luz (T17). |
| R3 Soneca | Gatilho do choro; parte que pesa | **PARCIAL** | Fase D: "incomoda / repete / mudar" por ajuda. Falta o gatilho. |
| R4 Ritual | Início, sono, **minutos ninando sem pausas**, o que acalmou | **PARCIAL** | Início e sono existem. Faltam os minutos ninando, a sequência e o tempo ativo. |
| A1 Ajuda | Tentativas, combinação final, local | **OK** (Fase D) | Lista atual: mamando, colo parado, colo em movimento, ninando, voz, carinho, chupeta, dedo, rede, carrinho, cama, outra. O documento pede também "presença" e "toque". |
| A2 Trocas | Número de trocas colo→berço e berço→colo antes de dormir | **PARCIAL** | Fase D: uma passagem e uma nova tentativa (ficou ou não). Não há **contagem por sentido**. |
| A3 "Sozinha" | Ausência / presença sem contato / voz / toque | **FALTA** | "Dormiu sem ajuda" não distingue presença |
| A4 Preferência | O que pesa, o que manter ou mudar | **PARCIAL** | Prioridades (`prioridade`, `manter`) e extras por ajuda |

**Regra transversal ("Antes de criar novos campos", página 1):** antes de perguntar, mostrar o que a família já informou com opção "Editar". Hoje **nenhuma** tela reaproveita respostas anteriores.

---

## 5. Cálculos (página 6)

| Indicador | Situação | Observação |
|---|---|---|
| 1. Tempo total do ritual | **OK** (`duracaoRitual`) | Falta "não calculado + motivo" quando falta horário. Hoje sai só "não informado". |
| 2. Tempo efetivamente ninando | **FALTA** | Precisa de R4 (total ou trechos). Validação: não pode ser maior que o ritual (T12: 41 em 40 deve ser **recusado**). |
| 3. Trocas colo↔berço | **FALTA** | Precisa de A2 por sentido. Inteiro, ida e volta contam duas. |
| 4. Tempo de tentativa | **FALTA** | Precisa de S2. "Sem ajuda" vira "não se aplica"; mesmo minuto vira 0. |
| Comparação dos dias 4 e 7 | **FALTA** | Depende da ficha de acompanhamento (seção 8) |

Regras de semana que precisam mudar já na fase 1:
- **Faixa do sinal:** contar **antes / dentro / depois** e mostrar "X de N", com N = dias com registro válido. Hoje só se conta "acima".
- **Sinal ao sono:** contar à parte (T15).
- **Ritual:** contar abaixo de 30 / igual a 30 / acima de 30 (item 02). Não elogiar por duração.
- **Cobertura:** três totais: completas confirmadas, parciais e sem confirmação (inclui nula). Omitir cálculos que exigem noite completa quando não houver nenhuma.
- **Despertares:** frequência por noite, total, minutos somados, quantos com até 5 min e a lista dos demais (T3, T16).

---

## 6. Prévia automática (página 13, T15–T18)

| Teste | Hoje | Precisa |
|---|---|---|
| T15 Sinal | Texto de média/janela (item 03) | Contagem antes/dentro/depois + sinal ao sono. Remover a soma +60. |
| T16 Despertares | Não há na prévia (só o "curtos" do Passo 3) | Lista por noite + lacunas de R1 e E1. Sem atribuir causa. |
| T17 Claridade | Aviso de luz sempre (condição errada) | Depende do **efeito** da luz (R2). Sem efeito informado, só "observe". Nunca exigir escuro total. |
| T18 Fome | "Podemos descartar a fome" | Linguagem de probabilidade quando peso, ganho, urina, fezes e ausência de sinais de fome estão OK. Senão, mostrar a lacuna. |

Os textos entre aspas no documento são **exemplos** ("para o caso de teste"). Precisamos do texto final aprovado (decisão D1).
Regra de reemissão: ao corrigir dados, gerar nova prévia, retirar a antiga da tela da família e manter o histórico interno. **Hoje a prévia é recalculada a cada abertura e não tem histórico.**

---

## 7. Revisão e exportação (página 8)

| Grupo | Situação |
|---|---|
| Vínculos (código, versão, dia, noite de origem, IDs) | **PARCIAL.** Despertar fica no dia da noite (correto para depois da meia-noite). Sem IDs (X5) e sem versão do diário. |
| Tempo e precisão (data real, aproximado, horário de preenchimento) | **FALTA.** Só HH:MM. Data do evento depois da meia-noite não é calculada. Sem marca de "aproximado". Sem horário de preenchimento por evento. |
| Estado do campo | **DEFEITO** (X6) |
| Proveniência (original / complemento / cálculo / mensagem) | **PARCIAL.** O TXT já separa "respostas da família" de "textos automáticos" e informa a versão da regra (`D7-9ed-p7`). Falta "total válido / itens não calculados" por indicador. |
| Correções (atravessar meia-noite, sobreposição, recalcular) | **PARCIAL.** Meia-noite OK. Sem aviso de sobreposição e sem edição depois de salvo. |
| Fluxo de complemento (dúvidas por evento, a família responde só os itens, versão anterior, novo TXT, sem duplicar) | **FALTA** |
| Fechamento por passo (identifiquei / significa / fazer) e revisão antes de liberar | **PARCIAL.** A liberação já exige ação separada (Fase B: rascunho → aprovar). O modelo de três blocos não existe. |

---

## 8. Ficha breve de acompanhamento (páginas 15 a 17)

**FALTA por inteiro.** Hoje o fluxo termina na análise liberada. Não há "plano/ajuste", noites de teste, D0 nem retornos. O módulo precisa de:
- **D0:** uma pergunta, com origem, data e versão; aceita 0 confirmado, "sem ajuda", "não sei" ou vazio.
- **Ficha por noite** com quatro campos: tentativa, ninando, trocas e esforço (e quem cuidou). "Mais detalhes" opcionais; nenhuma lacuna bloqueia a noite seguinte.
- **Retornos dos dias 4 e 7:** descanso (melhor / igual / pior / não sei, por cuidador) e as cinco decisões do revisor (T23).
- **Comparação:** noites 1–3 com D0; noites 4–6 com D0 e com 1–3, preservando lacunas e zeros.
- **Separação de períodos:** a ficha não herda horários do diário (T33).

---

## 9. Conferência do próprio documento (gabarito)

Todos os números batem. O agente de testes pode usá-los como valores esperados.

| Conferência | Cálculo | Resultado |
|---|---|---|
| Faixa 18–36 meses no código | `ReferenciaSono::FAIXAS` = 300–360 / 60 | igual ao documento |
| Até o sinal (T1/T15) | 320, 290, 270, 405, 360, 320, 285 | antes 3 (290, 270, 285) · dentro 3 (320, 360, 320) · depois 1 (405) ✔ |
| Sem o primeiro valor | 6 dias | dentro 2 de 6 ✔ |
| Sinal ao sono | 15, 10, 15, 30, 20, 10, 25 | 7 de 7 ≤ 60 ✔ |
| Vigília | sinal + sinal ao sono | 335, 300, 285, 435, 380, 330, 310 ✔ |
| Média usada hoje (item 03) | (320 + 360 + 320) / 3 | 333; +60 = 393 ✔ (reproduz o defeito) |
| Ritual (item 02) | 58, 30, 30, 40, 30, 40, 90 | <30: 0 · =30: 3 · >30: 4 ✔ |
| Despertares (T3) | 2+3+3+2+3+3+1 | 17 episódios; 15+78+10+7+12+36+1 = **159 min**; até 5 min: 14; demais 10, 72, 30 ✔ |
| Datas (T4) | 4h18–5h30 / 4h15–4h17 / 5h–5h30 | 72 / 2 / 30 ✔ |
| Página 16 × página 9 | D2 acordou 8h00, D6 7h30, D3 7h50, D7 8h00 (sinal − até o sinal) | sinal→soneca e ritual→sono batem com a tabela ✔ |
| Quatro indicadores (T11) | ritual 20h30–21h10; ninando 20h40–50 + 20h55–21h05; ajuda 20h40 | 40 / 20 / 2 / 30 ✔ |

---

## 10. Decisões em aberto (precisam de resposta antes de implementar)

1. **Textos finais da prévia** (T15–T18, item 06) e dos textos do Passo 3 que hoje elogiam ou descartam causas: o Dr. Odilo aprova os exemplos do documento como texto final?
2. **Dados antigos:** recalcular a prévia e o TXT dos desafios já enviados com a regra nova? O documento diz "não alterar devolutivas já assinadas". Proposta: recalcular só o TXT e o painel; nunca a resposta liberada.
3. **Despertar "longo":** o corte de 30 min abre E1 automaticamente. Confirmar que 30 entra (T9 diz que sim) e que o botão "detalhar" aparece nos menores.
4. **D3 Saúde:** qual é a "triagem aprovada"? Sem o texto e o fluxo, deixar só o registro, sem alerta.
5. **Onde fica a ficha breve:** etapa nova liberada depois da análise (proposta) ou dentro do desafio atual? Quanto tempo depois? Uma ou mais rodadas por família?
6. **Quem registra as decisões dos dias 4 e 7:** o mesmo revisor da análise ou qualquer usuário do painel?
7. **Complemento (página 8):** a família responde por um link no próprio desafio? Há prazo?
8. **Permissão de editar perguntas (página 11):** as perguntas estão no código (Blade). Não existe editor de perguntas. Confirmar que as perguntas novas são implementadas por código (proposta) e que nenhum perfil do painel edita o formulário.
9. **Redirecionamentos do painel:** para onde levar depois do login? Hoje `LoginController` manda para `/admin/clients`, mas `/admin/home` mostra a página padrão do Laravel.
10. **Telas fixas do Passo 3** que também atendem tipo 1 (desafios antigos): manter o comportamento antigo para tipo 1 e corrigir só o tipo 2 (proposta)?
11. **"Presença" e "toque"** na lista de ajudas (A1/A3): incluir agora?

---

## 11. Proposta de entrega em fases

**Fase 1: corrigir o resultado (Prioridade 1, sem nova coleta).** Itens 01–07, campos "15" e "Ritual bom dia outros", X1, X2, X3 e o painel (página 11).
- Passo 3 lê `AnaliseRotina` no tipo 2: sinais antes/dentro/depois, ritual </=/>30, despertares reais.
- Remove a soma +60. Corrige a condição da luz. Troca os textos de certeza pelos aprovados.
- Cobertura em três totais.
- TXT: unidade do `tempo_sono`, rótulo do comentário sobre o despertar, "NÃO SEI" separado, formato antigo marcado.
- Gravação do dia idempotente: atualiza em vez de duplicar e deduplica os existentes por consulta, **sem apagar**.
- ~~Conferência de dono nas rotas da mãe~~ (já existia; ver X2).
- Rascunho do navegador separado por desafio e dia.
- Painel: sem loop em `/admin/login`, `/admin/home` leva ao painel, sem o link "Home" para `/home`.
- Testes: T1, T3 (parte), T4, T15, T16 (parte sem R1/E1), T31 (parte), item 04, e os do painel.

**Fase 2: completar a coleta do diário.** S1 tipo de sinal e S2; R1 diário; R4 minutos ninando; A2 trocas por sentido; E1 em cada despertar (regra dos 30 min, "longo", rascunho sem fim, X4); E3–E5 básicos; A3 presença; C2 completo; C4 estruturado com reaproveitamento.
- Quatro indicadores com validações (página 6).
- Estados de campo (X6). IDs por episódio (X5).
- Testes: T2, T5, T8–T13, T17, T18, T19–T22, T28 (parte).

**Fase 3: revisão e exportação.** Painel com uma linha por noite e comparação ordenável (página 16); hipóteses (página 7); proveniência e "não calculado"; fluxo de complemento com versões; modelo de três blocos por passo.
- Testes: T6, T7, T14 (só a exibição), T27, T31, T32.

**Fase 4: ficha breve de acompanhamento.** D0, ficha por noite, retornos dos dias 4 e 7, cinco decisões, comparação.
- Testes: T23–T30, T33.

---

## 12. Roteiro para o agente de testes

Ambiente: local (`php artisan serve`, SQLite) e, depois da publicação, produção com conta de teste.
Para cada teste, conferir **quatro lugares**: tela da família, dado gravado (`rotinas`/`formularios`/`challenges`), painel `/admin/desafios/{id}/analise-ia` e TXT exportado.
Registrar versão (commit), resultado e divergência.

**Preparação.** Criar um desafio tipo 2 para bebê de 24 meses, com os 7 dias da página 9 e os horários da página 16. Para os dias sem horário na página 16, derivar das colunas da página 9: acordar 08h00, sinal = acordar + "até o sinal", soneca = sinal + "do sinal ao sono", ritual 20h30 + "ritual até dormir" (D5 21h00, D7 20h00), despertares com as durações listadas, cobertura sem resposta.

| # | Verificação | Esperado | Fase |
|---|---|---|---|
| A1 | Passo 3, sinais (tipo 2) | 3 antes · 3 dentro · 1 depois; sinal→sono 7 de 7 ≤ 60. Nunca "todos dentro". | 1 |
| A2 | Remover o registro de sinal do D1 | dentro 2 de 6; 1 dia sem registro | 1 |
| A3 | Janela | Nenhum texto com 393 nem "janela de sono do seu bebê" = média + 60 | 1 |
| A4 | Ritual | 0 abaixo, 3 iguais, 4 acima de 30. Nenhum elogio "menos de 30". | 1 |
| A5 | Despertares | 17 episódios; por noite 2, 3, 3, 2, 3, 3, 1; 159 min; 14 ≤ 5 min; demais 10, 72, 30. Nunca "curtos". | 1 |
| A6 | Datas | D2 04:18–05:30 = 72 (noite do D2); D3 04:15–04:17 = 2; D6 05:00–05:30 = 30 | 1 |
| A7 | Cobertura | 0 completas confirmadas · 0 parciais · 7 sem confirmação | 1 |
| A8 | Luz | Com "Escuro" no Passo 3, a prévia **não** mostra o aviso de luminosidade | 1 |
| A9 | Fome | Nenhum texto "descartar a fome" na prévia nem no Passo 2 | 1 |
| A10 | TXT introdução | "15 min (informado pela família na introdução; contado do despertar até começar a sentir sono)" + aviso "ATENÇÃO" de valor fora da faixa da idade | 1 |
| A11 | TXT comentário | O texto livre sai como "Comentário da família sobre o despertar da manhã (pergunta: ...)", não "Ritual bom dia outros" | 1 |
| A12 | Ritual do bom dia "NÃO SEI" | Grava e exporta "Não sei", diferente de "Não" | 1 |
| A13 | Reenvio do dia | Enviar o mesmo dia 2 vezes cria **uma** linha; contagens iguais | 1 |
| A14 | Dono | Mãe B, logada, ao abrir `/desafio/{id da mãe A}/create/1/new` ou ao enviar POST, recebe 404 e nada é gravado | já OK |
| A15 | Rascunho | Iniciar o Dia 1 do desafio X e abrir o Dia 1 do desafio Y: Y começa vazio | 1 |
| A16 | Painel | `/admin/login` logado não entra em loop; `/admin/home` leva ao painel; não existe link para `/home` | 1 |
| A17 | Rascunho da análise | "Salvar rascunho" não muda `resposta_texto`, não envia e-mail e não aparece para a família | já OK (conferir) |
| A18 | Dado antigo | Desafio anterior a 16/12/2026: TXT marca "formato antigo" e não informa "0 passagens" | 1 |
| T2, T5, T8–T13, T17–T22, T28 | Conforme páginas 9, 10, 12, 13, 14 e 17 do documento | Valores do documento | 2 |
| T6, T7, T14, T27, T31, T32 | Conforme páginas 9, 10 e 17 | Valores do documento | 3 |
| T23–T26, T29, T30, T33 | Conforme páginas 14 e 17 | Valores do documento | 4 |

Testes de regressão (sempre): registrar um dia completo no celular (soneca, ritual, despertar, finalizar) e conferir que grava; exportar o TXT de um desafio tipo 1 e de um tipo 2 antigos sem erro; a fila `/admin/analises` abre.

---

## 13. Fase 1 implementada (22/12/2026, sem commit)

### 13.1 Decisões aplicadas por padrão

As decisões 1, 2, 9 e 10 da seção 10 não tinham sido respondidas. Foram aplicadas as propostas abaixo, que podem ser trocadas antes da publicação.
- **Decisão 1 (textos):** foram usados os exemplos do documento, adaptados para um texto neutro, sem elogio nem certeza.
- **Decisão 2 (dados antigos):** prévia, Passo 3, painel e TXT são recalculados na hora com a regra nova. A resposta já liberada (`resposta_texto`) nunca é alterada.
- **Decisão 9 (painel):** o login continua levando a `/admin/clients`. `/admin/home` também redireciona para lá.
- **Decisão 10 (tipo 1):** as telas do tipo 1 mantêm o comportamento antigo. Só o tipo 2 usa `AnaliseRotina` e `TextosSemana`. As exceções são os textos de fome, dor e luz, que valem para os dois tipos.

### 13.2 O que mudou

| Item | Mudança | Arquivos |
|---|---|---|
| 01–05 | `AnaliseRotina::resumo()` calcula sinais antes/dentro/depois, sinal→sono, ritual <30, =30 e >30, despertares por noite e cobertura em três totais. `TextosSemana` monta as frases. O Passo 3 (pilares e sonecas) e a prévia usam essas frases no tipo 2. A soma "média + 60" foi removida. | `app/Services/AnaliseRotina.php`, `app/Services/TextosSemana.php` (novo), `ChallengeController::passo3_pilares`, `passo3_pilares`, `passo3_rotina_sonecas` e `conclusao.blade.php` |
| 06 | Os textos "descartar a fome" e "dor descartada" foram trocados. A condição da luz agora testa `ambiente_luz`, e "Telas" só aparece se a família usa telas. O texto "escuro garante sono reparador" foi trocado. | `passo2`, `passo3_pilares`, `conclusao.blade.php` |
| 07 | No TXT, a soneca antiga é marcada como "[Formato antigo: lugar e ajuda na mesma lista; passagem para o berço não perguntada]". Os indicadores avisam quantos registros estão no formato antigo. | `DesafioExport.php` |
| "15" | O TXT informa a unidade e de onde o número vem, e mostra um aviso quando o valor está fora da faixa da idade. | `DesafioExport::tempoSono()` |
| Bom dia | "NÃO SEI" agora grava `NS` e exporta "Não sei". O campo livre recebeu o rótulo da pergunta real. | `passo3_despertar*.blade.php`, `DesafioExport` |
| TXT | Os indicadores incluem cobertura, sinais, ritual e despertares por noite (D1=2…), mais o bloco "Frases da prévia". A tentativa sem horário sai como "não perguntado no diário". | `DesafioExport.php` |
| X1 | `store` atualiza o dia que já existe em vez de criar outro. A relação `Challenge::rotinas()` ignora as linhas duplicadas antigas (fica a mais recente), **sem apagar nada**. | `RotinaController.php`, `Challenge.php`, `AnaliseRotina::semana` |
| X3 | O rascunho do navegador agora tem prefixo `d7:{desafio}:{dia}:`. O rascunho antigo, guardado em chaves globais, é adotado uma vez e depois removido. O rascunho só é apagado depois que o servidor confirma a gravação (`session('limpar_rascunho')`). | `create5.blade.php`, `layouts/app.blade.php` |
| Painel | O `/admin` logado leva a `/admin/clients` (acabou o laço com `/admin/login`). `/admin/home` redireciona para lá. Foi removido o selo "Boa noite / Noite agitada". | `routes/web.php`, `new-show-2.blade.php`, `create5.blade.php` |

### 13.3 Conferência feita (local, PHP 8.2 + SQLite, semana da página 9, criança de 24 meses)

- **Resumo da semana:**
  - sinais: 3 antes, 3 dentro e 1 depois, de 7 válidos;
  - sinal→sono: 7 de 7 em até 60 min;
  - ritual: 0 abaixo de 30, 3 iguais e 4 acima, de 30 a 90 min;
  - despertares: 17 (2, 3, 3, 2, 3, 3, 1 por noite), somando 159 min, com 14 em até 5 min e os demais de 10, 72 e 30 min;
  - cobertura: 0, 0 e 7;
  - dias: 7, mesmo com uma linha duplicada do D2. **Confere com o gabarito** (A1, A4–A7).
- **A2 (sinal do D1 apagado, em transação desfeita):** "Em 2 das 6 sonecas… Em 3 veio antes e em 1, depois. Em 1 soneca, o sinal não foi registrado." Confere.
- **Navegador (pilares, sonecas e prévia):** as frases novas aparecem. Nenhuma ocorrência de "393", "todos os sinais", "menos de 30 minutos!", "estão curtas", "descartar a fome", "está descartada", "janela de sono do seu bebê fica" ou "quanto mais escuro" (A3, A8, A9).
- **Dono (A14):** outra mãe logada recebeu 404 em `create/1/new`, `conclusao`, `view/2` e `passo3_pilares`.
- **Dia (A13, A15):**
  - o rascunho global antigo foi adotado com o prefixo do desafio e dia;
  - depois de salvar, o rascunho daquele dia foi apagado e o de outro desafio ficou;
  - o reenvio atualizou a mesma linha (1 linha, horário novo).
- **Painel (A16):** todos os casos responderam como esperado.

  | Situação | Endereço | Destino |
  |---|---|---|
  | deslogado | `/admin` | `/admin/login` |
  | logado | `/admin` | `/admin/clients` |
  | logado | `/admin/login` | `/admin` → `/admin/clients` (sem laço) |
  | logado | `/admin/home` | `/admin/clients` |
- **TXT (A10–A12, A18):** os seis desafios locais (tipo 1 e tipo 2, antigos e novos) foram exportados sem erro.
- **Compatibilidade:** não há sintaxe exclusiva do PHP 8 nas linhas alteradas (produção usa PHP 7.4).

### 13.4 Observações para o agente de testes

- **Servidor local:** `php artisan serve` com PHP 8.2 escreve avisos "Deprecated" antes dos cabeçalhos HTTP, e o login falha sem mensagem. Para testar, use:
  ```
  php -d error_reporting=24575 -d display_errors=0 -S 127.0.0.1:8000 -t public server.php
  ```
- **Erro de JS que já existia:** `Cannot read properties of null (reading 'children')` aparece em todas as páginas da mãe. O layout inicia o `MStepper` mesmo sem `.stepper` na página. Não foi causado pela Fase 1 e não impede o uso.
- **Fora da Fase 1:** X4 (despertar sem horário de volta), X5 e X6 ficam para a Fase 2.

---

## 14. Fase 2 implementada (22/12/2026, sem commit)

### 14.1 Decisões aplicadas (tiradas do próprio documento)

- **Despertar "longo" (decisão 3):** a pergunta E1 abre sozinha a partir de 30 min, quando a família marca "longo" ou quando o horário de volta ainda não é conhecido. Nos episódios menores, o link "Detalhar como a criança acordou" abre a mesma pergunta, que fica opcional (T9).
- **"Presença" e "toque" (decisão 11):** entram na lista de ajudas. "Carinho" passa a aparecer como "Toque ou carinho", mantendo o valor gravado.

### 14.2 O que mudou no diário (tela da família)

| Campo | Onde | Como |
|---|---|---|
| S1 Primeiro sinal | Soneca e início da noite | Lista de sinais (aceita vários), "Outro", "Não percebi sinal" e "Não observei". O horário só é exigido quando o sinal foi percebido e pode ser marcado como aproximado. Uma soneca sem sinal não gera mais o intervalo do sinal: aparece como "sem registro". |
| S2 Início da ajuda | Soneca e início da noite | Horário (aproximado ou não), "Não precisou de ajuda" ou "Não sei". Na noite, se a ajuda ficar fora do intervalo entre o início do ritual e o sono, a tela pede confirmação. |
| R1 Movimento do dia | Ritual noturno (uma vez por dia) | Minutos inteiros, contados ou estimados, ou "Não sei" (com o motivo, sem minutos). Também a comparação com o habitual: menos, igual, mais ou não sei. |
| E2 Alimentação | Ritual noturno (opcional) | Comparação com o costume e horário da última refeição. |
| R4 Ninando | Ritual noturno | Total (contado ou estimado), trechos com horário (mostra a soma), "Não ninamos" ou "Não sei", além de um campo livre "o que acalmou ou agitou". **Recusa** um tempo ninando maior que o ritual (T12), trechos fora do ritual e trechos sobrepostos. |
| A2 Trocas | Ritual noturno | Colo→berço e berço→colo, ou "sei só o total", ou "Nenhuma troca", ou "Não sei". Só aceita números inteiros. |
| A1 Ajudas | Todas as listas | Inclui "Presença ao lado, sem contato". |
| E1 Estado ao acordar | Despertar | Aceita várias opções. "Não sei", "Não observei" e "Não lembro" só valem sozinhas. Traz o aviso sobre "Querendo brincar". |
| A3 "Sozinha" | Despertar com "Dormiu sem ajuda" | Ninguém chegou perto, alguém ao lado sem contato, só a voz, alguém tocou ou não sei. |
| E3, E4 e E5 | Despertar, em "Mais detalhes" (opcional) | Sinais de fome e o que aceitou; peito ou costas no primeiro contato e ajuste; para claridade, barulho, música, ruído branco e ventilação, se mudaram antes ou depois do chamado, mais a opção "Nada mudou". |
| X4 Volta sem horário | Despertar | "Ainda não sei que horas voltou a dormir". O episódio entra na contagem com a duração marcada como não calculada (T27). |
| Edição | Despertar | Botão "Editar": reabre o episódio preenchido e atualiza o mesmo registro (mesmo identificador), sem mexer nos outros (T9). |
| X5 Identificadores | Soneca, noite e despertar | Cada registro novo ganha um identificador (`S…`, `N…`, `E…`). Os registros antigos aparecem no TXT pela posição (`D2-E3`). |
| C2 Cobertura | Fechamento do dia | Opções: noite toda, só parte (com o trecho), não acompanhei ou não lembro. Também quem acompanhou e, se já souber, a hora em que acordou de vez e saiu da cama. A hora de acordar de vez fecha a noite quando não há o dia seguinte. |
| C4 Histórico | Cartão fixo em todos os dias | Perguntado uma vez no desafio e editável em qualquer dia. Mostra o que a família já escreveu em "O que vocês já tentaram". Guarda a rotina atual, se já tentaram mudar e, por estratégia, qual, quando, frequência, resultado e esforço. Cada edição preserva a versão anterior. |

### 14.3 Servidor, prévia e TXT

- **`AnaliseRotina::indicadores()`** calcula os quatro indicadores por noite e separa "calculado", "zero confirmado", "não sei", "não perguntado", "sem resposta", "não se aplica" e "revisar/conferir".
- **Resumo da semana:** inclui a ajuda por episódio (com, sem e desconhecida), as voltas sem horário, os despertares longos sem E1 e o R1 por dia.
- **Prévia (T16):**
  - a frase dos despertares informa a ajuda por episódio quando ela foi registrada;
  - as lacunas de R1 e E1 passam a ser calculadas;
  - na semana do gabarito (registros antigos), a frase continua igual à da Fase 1.
- **TXT e painel `/admin/desafios/{id}/analise-ia`:**
  - seção C4, com o número de versões anteriores;
  - indicadores por noite;
  - linha de hipótese de pouca atividade "sem conclusão automática" (T13 e T16);
  - em cada despertar: identificador, noite de origem, E1, ajuda, A3, E3 a E5 e o R1 do dia de origem (T8);
  - estados de campo distintos (X6).
- **Registros anteriores à Fase 2:** saem com **uma** marca por soneca e por noite ("registro anterior às perguntas …: não perguntadas"), em vez de repetir a marca campo a campo.
- **Banco:** migração `2026_12_23_120000_add_historico_estrategias_to_challenges` (coluna `challenges.historico_estrategias`). Rota `PUT /desafio/{id}/estrategias`, protegida pelo `ClientOwnsChallenge`.

### 14.4 Conferência feita (local)

- **Indicadores (testados direto na função):**

  | Teste | Caso | Resultado |
  |---|---|---|
  | T11 | Exemplo da página 6 | 40 / 20 / 2 / 30 |
  | T12 | Sem embalo e sem trocas confirmados | 0 e 0 |
  | T12 | "Não sei" | Sem zeros |
  | T12 | 41 min ninando num ritual de 40 | "conferir" |
  | T19 | Ajuda 23h50, sono 00h20 | 30 min |
  | T19 | Início corrigido para 23h55 | 25 min |
  | T19 | Ajuda antes do ritual | "revisar" |
  | T20 | Ajuda e sono no mesmo minuto | 0 |
  | T20 | Sem ajuda | "não se aplica" |
  | A2 | Só o total | 3 |
  | A2 | Um sentido só | Total não calculado |
- **Diário no navegador (celular 420 px), um dia completo:**
  - recusas com aviso, nesta ordem: sinal sem resposta, sinal sem horário, falta do início da ajuda, 41 min ninando num ritual de 40, despertar de 30 min sem E1, "sem ajuda" sem A3 e noite acompanhada sem dizer quem acompanhou;
  - E1 aparece com 30 min e não aparece com 29;
  - a edição do 3º despertar (de "sem volta" para 72 min) exigiu E1 e não alterou os outros dois;
  - no E1, "Não lembro" desmarcou "Querendo brincar";
  - o C4 foi salvo por AJAX;
  - depois do envio, o rascunho foi apagado;
  - nenhum erro de JS.
- **TXT do dia gravado pela tela:**
  - indicadores 40 / 20 / 2 / 30;
  - ajuda por episódio 1 / 1 / 1 (T28);
  - E1, A3, R1 do dia de origem e cobertura com trecho e quem acompanhou.
- **Telas que leem o diário:** abrem com o dia novo e com um despertar sem horário de volta (T27):
  - da família: visualização do dia, Passos 2 a 4, prévia e pré-análise;
  - do painel: `/admin/desafios/meus/{id}` e `analise-ia`.
- **Erros 500 encontrados nas telas de teste:** existem iguais na versão publicada (conferido rodando o commit `9bafd71` lado a lado). São dados locais incompletos ou rotas para telas inexistentes (`novo.passo1` e `novo.passo2`); não foram introduzidos.
- **Sem regressão:** a semana do gabarito (Fase 1) segue igual, e outra família recebe 404, inclusive na rota nova do C4.
- **Compatibilidade:** não há sintaxe exclusiva do PHP 8.

### 14.5 Fica para a Fase 3

- **E6:** efeito de cada tentativa e os cochilos.
- **E7 / T10:** comparação entre episódios.
- **Prévia T17 com o efeito da luz (R2):** hoje continua o texto neutro da Fase 1.
- **Passo 2:** D1 a D4 (habilidade nova, separação, saúde e horário das telas).
- **Correção de um dia já enviado** (complemento com versões, T32) e horário de preenchimento por evento (existe só nos despertares: `registradoEm` e `editadoEm`).
- **T22:** aviso ao revisor de uma proposta que repete algo já tentado; os dados do C4 já estão no TXT.

## 15. Fase 3 implementada (22/12/2026, sem commit)

Revisão e exportação: painel noite a noite, complemento da família com versões, hipóteses, proveniência e modelo de três blocos.

### 15.1 Decisões aplicadas

- **Decisão 7 (complemento):** a família responde dentro do próprio desafio. A página dele mostra um aviso com o botão "Responder agora". Não há prazo. Só um pedido fica aberto por vez; a revisora pode cancelá-lo.
- **Só lacunas, escolhidas pela revisora:** o painel sugere as lacunas encontradas nos dados, agrupadas por evento. A revisora marca só o que o texto livre não explicou e pode acrescentar até 3 perguntas livres, por dia ou para a semana.
- **Toda pergunta aceita "não sei" ou "não observei".** Essa resposta fica guardada como tal e nunca vira "não" (T6).

### 15.2 O que mudou

| Item | Onde | O quê |
|---|---|---|
| T32 versões do dia | `RotinaController@store`, tabela `rotina_versoes`, modelo `RotinaVersao` | Antes de regravar um dia que mudou, guarda os valores anteriores como estavam no banco. Um reenvio idêntico não cria versão nem linha. Diferença só de segundos no horário (07:00 x 07:00:00) não conta. |
| Complemento (página 8) | tabela `complementos`, `App\Services\Complementos`, `Admin\AnaliseIaController@complementoCriar/Cancelar`, `Site\ComplementoController` | Lacunas detectadas: despertar sem horário de volta, despertar longo sem E1, despertar longo sem E4 (T6), dia sem R1, noite sem S2 e noite sem cobertura ou sem quem acompanhou. A família responde só esses itens e pode salvar e retomar. Ao concluir, cada dia afetado ganha uma versão guardada; só o campo pedido muda, com a marca `complemento: {nº, em}`; o formato do JSON é preservado (as telas antigas continuam lendo). Concluir de novo ou reenviar o formulário não reaplica nada (bloqueio da linha e status). Se a conexão cair, o que foi marcado fica no aparelho (T7). |
| Painel noite a noite (página 16, T31) | `_painel_noites.blade.php`, `App\Services\PainelNoites` | Uma linha por noite: início do dia, sonecas com sinal, movimento, ritual → sono, quatro indicadores, despertares (sequência em minutos), minutos com duração válida, ajuda com / sem / desconhecida e cobertura. Ordena por coluna, com botão "Ordem original". Valores ausentes vão para o fim e nunca viram zero. Clicando na noite, abrem os episódios. Os totais ficam fora da tabela e não mudam ao ordenar. Os dias atípicos ficam destacados e a noite sem cobertura continua na tabela. |
| Versão anterior acessível | `/admin/desafios/{id}/versoes/{versao}` | Mostra os dados anteriores do dia. Fica restrita ao desafio: um ID de outro desafio dá 404. |
| Hipóteses (página 7) | TXT, seção nova | Para cada hipótese (fome, dor, telas, frio ou calor, luz ou ruído, salto, separação, pouca atividade, exaustão ou horário, associação), os dados do diário e do questionário, separando "sem resposta" de "não perguntado". Os campos ainda não coletados (D1–D4) aparecem como tal. Não há conclusão automática. |
| Proveniência e total válido (página 8) | TXT | Por indicador: noites válidas de N, faixa e itens não calculados com o motivo. Por dia: as versões anteriores. Por campo complementado: "[Origem: … complemento nº X em …]". Por despertar: o horário de preenchimento, separado do horário do fato. A seção "Complementos e correções depois do envio" lista perguntas e respostas. |
| Três blocos por passo | `analise-ia`, botão "Inserir modelo de três blocos por passo" | Acrescenta ao fim do rascunho, em cada passo de 1 a 4: "O que identifiquei", "O que isso significa para o sono do seu bebê" e "O que você deve fazer a partir de agora". Antes de repetir o modelo, pergunta. |

**Migração:** `2026_12_24_120000_create_rotina_versoes_and_complementos.php`, com as tabelas `rotina_versoes` e `complementos`. Na publicação, rodar com `--path`.

### 15.3 Conferência feita (local)

- **Fluxo do complemento no navegador (mãe a 420 px, revisora a 1400 px):**
  - **Pedido:** a revisora pediu 3 itens: E4 do despertar 1, volta do despertar 3 e uma pergunta livre. Com um pedido aberto, não aparece o formulário de outro.
  - **Aviso e primeira resposta:** a mãe vê o aviso. Ao digitar o horário, a opção "Às" fica marcada. O salvamento parcial persiste depois de recarregar a página.
  - **Concluir incompleto:** mostra o erro "Responda este item" nos 2 que faltavam.
  - **Rascunho no aparelho:** a resposta marcada voltou depois de sair da página sem salvar.
  - **Conclusão:** depois de concluir, o aviso some e o rascunho local é apagado. Reenviar o mesmo formulário só leva de volta ao desafio.
- **Dados depois do complemento:**
  - há uma única versão do Dia 2 (origem: complemento);
  - o despertar 3 passou de "sem volta" para 05h30, com 72 min (o valor esperado no T4);
  - o E4 do despertar 1 ficou "Não verifiquei" e o TXT não conclui ausência de frio ou calor (T6);
  - nos dois campos aparece a linha "[Origem: …]";
  - a versão anterior abre e mostra `fimDesconhecido: true`.
- **T32 (reenvio do dia):**
  - um reenvio idêntico não cria versão nem linha;
  - com uma correção, o valor ativo muda na mesma linha e a versão anterior guarda o valor antigo;
  - a marca do complemento no despertar continua.
- **Dono:**
  - outra família recebe 404 no GET e no PUT do complemento, este com token válido;
  - a versão anterior de outro desafio dá 404.
- **T31 com a semana da página 9:**
  - são 7 noites e 17 episódios, com totais de 159 min em 17 episódios com duração válida;
  - o D2 mostra a sequência 4, 2 e 72; o D3, 4, 4 e 2; o D6, 4, 2 e 30; o D7, 1;
  - a ordenação por despertares funciona nos dois sentidos, as noites sem valor de tentativa ficam no fim e "Ordem original" restaura 1 a 7.
- **Telas que leem o dia complementado** abrem com 200:
  - da família: visualização do dia 2, conclusão e Passo 3;
  - do painel: `meus/7`, `analise-ia` dos desafios 5, 6, 7 e 8 e a fila.
- **Sem regressão:**
  - os textos da semana do gabarito (Fase 1) seguem iguais;
  - outra família recebe 404 nas rotas antigas;
  - não houve erro de JS, fora o do MStepper, que já existia.
- **Compatibilidade:** a busca não encontrou sintaxe exclusiva do PHP 8. O PHP 7.4 local não roda, por falta da biblioteca libffi; no servidor, conferir com `php -l` na publicação.

### 15.4 Observações para o agente de testes

- **Painel da revisora:** fica em `/admin/desafios/{id}/analise-ia`, com os cartões "Noites da semana" e "Complemento da família". O complemento só pode ser pedido depois do envio.
- **Pré-carregador do AdminLTE:** cobre a tela por menos de 1 s depois de carregar. No celular, o anúncio do rodapé pode cobrir o último botão; por isso, a página do complemento tem uma folga embaixo.
- **Reenvio de um dia já complementado:** se a família regravar o dia inteiro pelo diário, o que veio da tela dela passa a valer. A versão com o complemento fica guardada e acessível.

### 15.5 Continua fora (como na seção 14.5)

- E6 (efeito de cada tentativa e cochilos), E7 / T10 (comparação entre episódios) e T22 (aviso de proposta repetida).
- Prévia T17 com o efeito da luz (R2).
- D1–D4 no Passo 2 (as hipóteses mostram "ainda não coletado").
- Ficha breve, D0 e decisões dos dias 4 e 7 (T24–T30, T33).

## 16. Fase 4 implementada (23/12/2026, sem commit)

Ficha breve de acompanhamento depois da orientação (páginas 14, 15 e 17).

### 16.1 Decisões aplicadas (aprovadas pelo responsável em 23/12/2026)

- **Abertura:** a revisora abre a rodada pelo painel (`/admin/desafios/{id}/analise-ia`, bloco "Acompanhamento do plano") depois que a análise é liberada para a família. Antes disso, nem o painel nem a família veem a ficha.
- **Rodadas:** várias por desafio, uma aberta por vez. Cada rodada tem a versão do plano, o ajuste, um D0 próprio e os retornos próprios. Abrir uma nova rodada encerra a anterior, que fica guardada. A revisora pode reusar o D0 da rodada anterior; sem marcar, a família responde de novo (T33).
- **Decisões dos dias 4 e 7:** qualquer usuário do painel registra. O sistema guarda quem registrou e quando; a decisão anterior vai para o histórico.
- **Descanso dos dias 4 e 7:** a família responde na própria ficha. O retorno do dia 4 aparece depois que a noite 3 é registrada, e o do dia 7 depois da noite 6.

### 16.2 O que mudou

- **Tabelas novas:** `acompanhamentos` (rodada, plano, D0), `acompanhamento_noites` (uma linha por noite, sem duplicar), `acompanhamento_retornos` (descanso e decisão) e `acompanhamento_versoes` (valor anterior de cada correção).
- **Família:**
  - aviso na página do desafio com a próxima noite;
  - D0 perguntado uma vez, com "cerca de N min", "sem ajuda", "não sei" ou "prefiro não responder agora". Origem, data, versão do plano e relato tardio ficam guardados;
  - por noite, os quatro campos em primeiro plano (tentativa, ninando, trocas, esforço e quem cuidou);
  - "Mais detalhes" opcional: horários da primeira ajuda e do sono, ritual, movimento do dia, primeira ida ao berço, total de despertares e episódios com ajuda e ações;
  - nenhuma lacuna bloqueia a próxima noite. A data da noite é sugerida, não pode ser futura nem repetir outra noite da rodada, e aceita até 7 dias antes da abertura da rodada.
- **Regras (`App\Services\FichaBreve`):**
  - tentativa por uma só fonte: os horários válidos têm prioridade, e a estimativa diferente fica guardada e sinalizada (T26);
  - 23h50 → 0h20 = 30 min; mesmo minuto = 0;
  - sono que parece anterior à ajuda (mais de 240 min) pede revisão sem calcular (T19);
  - "sem ajuda" fica como "não se aplica" e "não sei" fica separado de "sem resposta" (T20);
  - o total de despertares declarado e os episódios detalhados não se somam, e a diferença é sinalizada (T27); a ajuda é contada por categoria (T28).
- **Comparação nos retornos (T29, T30):**
  - noites 1 a 3 × D0; no dia 7, as noites 4 a 6 × D0 e × 1 a 3, com a lacuna mantida na posição ("N3 —");
  - sem D0 numérico, só a evolução;
  - sinais de ganho parcial, descanso pior e aumento. Nenhum sinal encerra o teste; a decisão é do revisor, entre as cinco da página 14.
- **Painel e TXT:** seção "ACOMPANHAMENTO DO PLANO (FICHA BREVE) - SEMANA DE TESTE, SEPARADA DO DIÁRIO INICIAL", com todas as rodadas, noites, episódios, retornos, decisões e correções. No painel, cada valor anterior abre em texto simples.

### 16.3 Conferência feita (local)

- **Teste de ponta a ponta:** 36 de 36 checks (`f4.js`) com admin, família e outra família:
  - desafio não liberado não abre rodada, nem por POST forçado;
  - T24: D0 60 não é perguntado de novo; 0, sem ajuda, não sei e vazio são aceitos (teste de serviço);
  - T25: 25 / 15 / 6 / maior sem detalhes; ao reabrir e acrescentar o ritual, a versão anterior fica guardada sem o ritual;
  - T26: 35 estimados e depois 20h40 → 21h10 = 30 calculados, com a diferença sinalizada;
  - T27/T28: 4 declarados × 3 detalhados, com divergência; 1 com ajuda, 1 sem e 1 sem informação; duração incompleta marcada;
  - T29: D0 60, média 28, esforço maior e descanso pior geram "ganho parcial"; com esforço menor e descanso melhor, nenhum sinal;
  - T30: lacuna na posição; dia 7 com 4–6 × 1–3 × D0; sem D0, só evolução;
  - decisão registrada e corrigida, com a anterior no histórico;
  - outra família recebe 404 no GET e no PUT;
  - T33: na rodada 2, D0 é perguntado de novo e as 7 noites ficam vazias, sem herança; o diário de 7 dias ficou idêntico (mesmo hash antes e depois);
  - rodada encerrada: o aviso some e a ficha redireciona.
- Reenvio idêntico não cria versão nem linha nova.
- Telas do admin (desafios 5, 6, 8 e fila) e teste da Fase 1 sem mudança. O único erro de JS é o do MStepper do layout, que já existia.

### 16.4 Continua fora

- "Aproveitar o diário sem duplicar" e "reutilizar trechos" de embalo: a ficha não importa dados do diário. É a leitura mais segura de T33 (nenhum horário herdado).
- E6, E7/T10, T22, prévia T17 com o efeito da luz e D1–D4 (como na seção 15.5).
- Aviso por e-mail ou WhatsApp: a família só vê o aviso ao entrar na plataforma.
