---
title: 'Analisar conquistas, ingressos, temáticas e visitas'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Detalhes incompletos ou relacionados podem multiplicar os totais e identificar participantes.

**Approach:** Reutilizar ResumoReunioes e separar séries declaradas dos detalhes autorizados por ocorrência.

## Boundaries & Constraints

**Always:** [Story 11.3](../planning-artifacts/epics/epic-11.md#story-11-3). 11.2 e detalhes de atas de 5; projeção nominal pública somente com 10. **RF principais:** `RF-RELATORIOS-007`, `RF-RELATORIOS-008`, `RF-RELATORIOS-009`.

- RNF-03/05/06/17, RB-02/03/10/20, CA-14/22, UX-DR39/41/58. Aplicar CT-01–06 da identidade e CL-01–05 do [índice](../planning-artifacts/epics.md) conforme o efeito. Exigir autorização, consulta e trilha do Epic 1. Adiar apenas capacidades sem produtor real.
- CONCERNS aceito em 30/12/2026 (#36). Só 1.1 autorizada. Esta Story segue em backlog e exige autorização expressa do responsável.
- D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Converter de America/Bahia para UTC o intervalo de 00:00 inicial inclusivo a 00:00 do dia seguinte ao fim inclusivo, limite superior exclusivo. Seis meses e um ano seguem calendário civil.
- Política por classe decidida. Aplicar finalidade, acesso, retenção, custódia, cifra, chaves e expurgo. Zoom padrão 365 dias configurável por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- Gate: visibilidade editorial e comparação dos cálculos por fonte — permanece aberto (aplica-se antes de liberar resultados reais ou nomes pelo Epic 10). Usar “Visão nominal indisponível.” no fluxo afetado.
- Gate: E2-K — permanece aberto (aplica-se antes de consumir texto livre afetado da ata). Omitir o campo e indicar “Texto restrito.”
- Contribui para RF-RELATORIOS-001/003 (AC-01–04) e RF-RELATORIOS-002 + RF-AUTOMACOES-013 (AC-01/03). Paridade composta exige 15.6 AC-03 e 15.7 AC-02 com fontes reais.
- Gate: E14-recuperação — permanece aberto (aplica-se antes de usar dados reais). Homologar guarda, descarte, chaves e restore isolado. Até lá usar apenas fixtures sintéticas. Antes de produção provar parâmetros 05/11, fórmulas, acesso, exportação e cache aplicáveis.

**Never:** Proibido ranking individual de frequência e exposição de nome Zoom. Não duplicar livro financeiro, fila Kit, serviço ou lista Zoom. Não inferir identidade nem fundir homônimos. Não guardar dados privados em navegador, cache compartilhado, logs ou analytics. Sem privilégios implícitos. Root excepcional somente via 1.12 disponível, pessoal, elevado, justificado, temporário e auditado.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Detalhes | 3 declarados e um nome | Mostrar 3 e 1 separadamente | Sinalizar divergência |
| Vínculo | Visita ligada a ingresso sem conta e conquista de quantidade 2 | Um ingresso e duas conquistas no detalhe | Não preencher lacunas |
| Privacidade | Nome ocultado ou partilhador histórico restrito | Apenas agregado | Bloquear filtro nominal e exportação indevida |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão e identidade existentes. Conta ativa vinculada a pessoa ativa por pessoa_id único.
- `database/schema/pgsql-schema.sql` e `database/migrations/2026_10_20_000002_create_usuarios_table.php` -- fundação atual. Sem migration ou tabela nova. Ler somente projeções dos produtores entregues.
- `resources/views/layouts/base.blade.php` e `tests/Feature/AutenticacaoTest.php` -- layout e exemplos de identidade sintética. Caminhos de domínio abaixo são previstos.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/IndicadoresTematicosPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar e aplicar AtaPolicy e projeção editorial de 10 para cada nome, filtro e saída, respeitando triagem e ocultação. Revalidar no servidor antes da entrega ou efeito -- impedir acesso após revogação.
- [ ] `app/Funcionalidades/Relatorios/IndicadoresTematicos.php` [novo] -- Pré-agregar visitas, ingressos e conquistas separadamente por ata_id, lendo quantidade de visitas e conquistas. Relacionar atas_tematicas, tematicas, origens_visita e tipos_conquista sem multiplicar resultados. Manter pessoa_id opcional -- preservar fonte e versão.
- [ ] `routes/web.php` e `app/Http/Controllers/IndicadoresTematicosController.php` [novo] -- sob auth e usuario.ativo no prefixo `/admin/relatorios/`, registrar GET conquistas-ingressos, GET tematicas, GET visitas. Validar entrada por lista permitida e consumir apenas projeção autorizada. Auditar leituras sensíveis e negativas em eventos distintos com ator, ação, módulo, origem, alvo, correlação, UTC, motivo, IP e agente disponíveis, sem conteúdo privado. Bloquear leitura se a trilha obrigatória falhar -- proteger acesso direto.
- [ ] `routes/web.php` e `app/Http/Controllers/IndicadoresTematicosController.php` -- somente após liberação editorial, registrar sob `/relatorios/` as consultas GET aprovadas da lista administrativa, com Policy pública independente e projeção mínima antes da serialização. Testar ausência de campos restritos em HTML e cache -- separar publicação de administração.
- [ ] `resources/views/relatorios/tematicos.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- Exibir três páginas com séries por categoria, tabela por gráfico, divergências e ação “Solicitar ocultação ou correção” via Fale Conosco quando disponível. Mostrar ações por capacidade, erros associados e estados anunciados, sucesso após confirmação -- orientar operação sem expor campos ocultos.
- [ ] `tests/Feature/IndicadoresTematicosTest.php` [novo] -- testar isoladamente cada linha da matriz com fixtures sintéticas e cobrir AC-01–04 via HTTP. Exercitar titular válido, anônimo, outro encargo, ID adulterado, falha de auditoria, repetição e duas conexões PostgreSQL com sessão dormente, cache e sessão database, alteração concorrente de versão, revogação e scheduler parado -- provar isolamento e ausência de vazamento.

**Acceptance Criteria:**
- **AC-01.** **Given** atas oficiais com visitas, conquistas, ingressos e temática; **When** consultar relatórios específicos; **Then** oferecer conquistas/ingressos, visitas/origens/relação com ingressos e reuniões temáticas com títulos, partilhadores e presenças, por período/ocorrência, reutilizando filtros e tabelas alternativas de 11.1. Totais globais de visitas/ingressos/conquistas vêm dos respectivos totais declarados da ata; detalhes discriminam origem/tipo/nome quando existentes. Nomes históricos de partilhador não recebem automaticamente a exceção editorial opt-out de ingresso/conquista.
- **AC-02.** **Given** ingresso relacionado a visita ou conquista com pessoa opcional; **When** agregar; **Then** não duplicar por vínculo contextual e jamais exigir usuário/login do ingressante.
- **AC-03.** **Given** total declarado 3 com apenas um detalhe, total desconhecido, detalhe com quantidade própria ou ata retificada/anulada; **When** agregar; **Then** manter total 3 e detalhe 1 separados, sem inferir nomes/origens faltantes, contar quantidade de conquista e não meramente linhas, preservar NULL e excluir versões substituídas/rascunhos/anuladas. Exibir divergência total/detalhe para conferência, sem corrigir a origem automaticamente.
- **AC-04.** **Given** visitante sem autorização de visão nominal; **When** consultar filtros de nome/export; **Then** projetar somente agregado ou nome mínimo já liberado no Epic 10, sem PII de Kit.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo a matriz e acessos negados.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de concorrência, integridade ou autorização.
- `git diff --check` -- saída vazia e código zero.

Conferir com servidor leigo em 360/375/768/1024/1440 px e zoom 200%, coluna única no celular, foco, teclado, leitor, contraste AA, movimento reduzido e ausência de rolagem horizontal essencial.
