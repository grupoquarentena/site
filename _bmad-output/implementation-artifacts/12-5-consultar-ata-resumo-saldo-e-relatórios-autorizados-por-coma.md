---
title: 'Consultar ata, resumo, saldo e relatórios autorizados por comando'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Uma cópia de ata ou saldo pode sobreviver à retirada da publicação.

**Approach:** Consultar somente projeções oficiais e conferir novamente no envio.

## Boundaries & Constraints

**Always:** [Story 12.5](../planning-artifacts/epics/epic-12.md#story-12-5) e matriz do Epic. Dependências diretas — 12.2; 5.5/5.8 atas, 7.6 saldo público, 11 relatórios conforme capacidade. Usar identidade, autorização e trilha de 1 e transporte de 4. Adiar apenas o consumidor sem produtor real.

- AC-01–04 — `RF-WHATSAPP-006`, `RF-TESOURARIA-015`. RNF-03/05/08–10/17, RB-01/09/10/19/20, CA-10/22/25, UX-DR38/39/52. RF-AUTOMACOES-024 e RF-WHATSAPP-004 AC-01–04, RF-WHATSAPP-005 AC-01/03/04.
- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar). Parecer CONCERNS aceito na Issue #36. Só 1.1 autorizada. Esta Story segue em backlog.
- Gate: Parâmetro 08, aceite individual dos produtores, publicação financeira, liberação editorial e opt-out de nomes e resumos — permanece aberto (aplica-se antes de ativar a capacidade afetada). Sem homologação, manter desabilitada e usar “Recurso não habilitado” apenas se permitido responder.
- Gate: provas operacionais — permanece aberto (aplica-se antes de produção). Homologar fornecedor real, segurança, finalidade, documentação, replay, limites e permissões. Mocks não dão aceite.
- D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inclusivo até 00:00 exclusivo após o último dia, seis meses e um ano civis, instantes UTC.
- Aplicar política por classe para acesso, custódia, chaves, retenção, expurgo e restore. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Preservar NULL distinto de zero.
- Gravar alteração, auditoria mínima e intenção aplicável na mesma transação. HTTP só após commit. Atribuir eventos à origem de sistema, sem usuário fictício.

Gate: E2-K — permanece aberto (aplica-se antes de consumir texto livre misto da ata afetado pela decisão de autoridade e PII).

**Never:** !ata e !resumo não publicam rascunho ou ata não liberada; sem acesso financeiro ordinário ao bot. Não criar handler `!kit`, expor segredos em logs ou ampliar acesso a Kit e Tesouraria.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Permitido | saldo publicado 0,00 e resumo liberado | valor real e resumo datado no serviço | recusar versão divergente |
| Restrição ou falha | ata em rascunho ou retirada após cache | sem conteúdo privado | informar recurso não habilitado |

</frozen-after-approval>

## Code Map

- Base atual — `routes/web.php` concentra entradas HTTP. `tests/Feature/CsrfTest.php` cobre formulários. Reusar POST /webhooks/evolution de 12.1 sem rota ou view nova.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` incluem jobs e cache. Sem nova tabela ou migration. Caminhos de produtores nas tarefas são previstos e exigem conferir a entrega anterior.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Funcionalidades/Comunicacao/InterpretarComando.php` -- registrar apenas os literais do AC-01 com produtor aceito e público explícito -- usar a única entrada autenticada.
- [ ] `app/Funcionalidades/Comunicacao/EnviarMensagem.php` -- usar mensagens_saida com chave única por evento, comando e destino, revalidar fonte e público antes da saída e registrar resultado mínimo -- impedir duplicação e vazamento após revogação.
- [ ] `app/Policies/ComandoWhatsAppPolicy.php` -- aplicar regra explícita para ConsultarProjecoes por instância, grupo ativo e ação. Exigir identidade comprovada e mandato vigente em comandos restritos -- negar por padrão.
- [ ] `app/Funcionalidades/Comunicacao/ConsultarProjecoes.php` [novo] -- resolver ata oficial e resumo liberado apenas no serviço, saldo decimal e relatório publicado por escopo nas duas audiências. Vincular versão e data à intenção, reconsultar visibilidade no worker e aplicar a mesma Policy a links e exportações -- cumprir os limites da audiência.
- [ ] `tests/Feature/ConsultarProjecoesTest.php` [novo] -- cobrir cada linha da matriz e AC-01–04 com fixtures sintéticas de serviço S, membros M e grupo bloqueado X. Verificar positivos, negações, logs redigidos, rollback e concorrência em PostgreSQL, replay e provedor offline sem duplicação -- provar resultado e ausência de efeitos indevidos.

**Acceptance Criteria:**
- **AC-01.** **Given** produtor real disponível e audiência homologada; **When** executar `!ata`/`!resumo` no serviço, ou `!saldo`/`!relatorio` no serviço e nos membros conforme catálogo; **Then** reusar projeção oficial sanitizada e responder conteúdo/link autorizado com data/escopo, sem reprocessar escrita da origem. Testar positivamente cada comando/grupo e todos os produtores exigidos para seu aceite, sem encerrar Story/RF integralmente por responder indisponível. Nomes mínimos e resumos respeitam liberação/opt-out e gates editoriais da fonte.
- **AC-02.** **Given** dados não implementados, retidos ou fonte sem publicação; **When** tentar consultar; **Then** não marcar requisito completo por indisponibilidade; indicar recurso não habilitado sem expor conteúdo restrito.
- **AC-03.** **Given** solicitação !saldo no grupo apropriado; **When** consultar livro; **Then** usar somente projeção contábil autorizada sem pagador/ID externo ou transação individual privada.
- **AC-04.** **Given** replay/frequência abusiva ou alteração de fonte depois de gerar cache; **When** responder; **Then** deduplicar por mensagem/comando e revalidar versão/visibilidade antes da saída.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo ConsultarProjecoesTest.
- `./scripts/testar.sh --postgres` -- matriz aprovada com rollback íntegro e sem duplicação concorrente.
- `git diff --check` -- saída vazia e código zero.
