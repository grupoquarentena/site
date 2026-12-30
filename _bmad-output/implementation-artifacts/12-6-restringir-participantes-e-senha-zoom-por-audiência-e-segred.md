---
title: 'Restringir participantes e senha Zoom por audiência e segredo'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** A consulta de reunião pode revelar presença nominal ou credencial administrativa.

**Approach:** Separar contagem agregada e revelação autorizada do segredo de acesso.

## Boundaries & Constraints

**Always:** [Story 12.6](../planning-artifacts/epics/epic-12.md#story-12-6) e matriz do Epic. Dependências diretas — 12.2; fonte Zoom 9 para agregados, fonte autorizada de credencial de 2 e decisão institucional de segredo; uma consulta não exige outra fonte que não utiliza. Usar identidade, autorização e trilha de 1 e transporte de 4. Adiar apenas o consumidor sem produtor real.

- AC-01–04 — `RF-WHATSAPP-004`, `RF-AUTOMACOES-024`; aplica RF-AUDITORIA-008. RNF-01/03–05/10/15, RB-02/09/10, CA-05/23/34, UX-DR31/52. RF-WHATSAPP-004 exige os 19 comandos de serviço.
- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar). Parecer CONCERNS aceito na Issue #36. Só 1.1 autorizada. Esta Story segue em backlog.
- Gate: Parâmetro 08, visibilidade Zoom, contrato de segredo e audiência, prova de identidade e testes de autorização — permanece aberto (aplica-se antes de ativar a capacidade afetada). Sem homologação, manter desabilitada e usar “Recurso não habilitado” apenas se permitido responder.
- Gate: provas operacionais — permanece aberto (aplica-se antes de produção). Homologar fornecedor real, segurança, finalidade, documentação, replay, limites e permissões. Mocks não dão aceite.
- D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inclusivo até 00:00 exclusivo após o último dia, seis meses e um ano civis, instantes UTC.
- Aplicar política por classe para acesso, custódia, chaves, retenção, expurgo e restore. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Preservar NULL distinto de zero.
- Gravar alteração, auditoria mínima e intenção aplicável na mesma transação. HTTP só após commit. Atribuir eventos à origem de sistema, sem usuário fictício.

**Never:** !senha não autoriza tornar credencial do host ou token administrativo públicos. Não criar handler `!kit`, expor segredos em logs ou ampliar acesso a Kit e Tesouraria.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Permitido | contagem válida 0 ou titular autorizado | zero ou segredo permitido | bloquear se perder vigência |
| Restrição ou falha | NULL, membro, senha expirada, Zoom offline | nenhum nome ou fragmento | indicar indisponibilidade ou negar |

</frozen-after-approval>

## Code Map

- Base atual — `routes/web.php` concentra entradas HTTP. `tests/Feature/CsrfTest.php` cobre formulários. Reusar POST /webhooks/evolution de 12.1 sem rota ou view nova.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` incluem jobs e cache. Sem nova tabela ou migration. Caminhos de produtores nas tarefas são previstos e exigem conferir a entrega anterior.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Funcionalidades/Comunicacao/InterpretarComando.php` -- registrar apenas os literais dos AC-01 e AC-02 pertinentes com produtor aceito e público explícito -- usar a única entrada autenticada.
- [ ] `app/Funcionalidades/Comunicacao/EnviarMensagem.php` -- usar mensagens_saida com chave única por evento, comando e destino, revalidar fonte e público antes da saída e registrar resultado mínimo -- impedir duplicação e vazamento após revogação.
- [ ] `app/Policies/ComandoWhatsAppPolicy.php` -- aplicar regra explícita para ConsultarSala por instância, grupo ativo e ação. Exigir identidade comprovada e mandato vigente em comandos restritos -- negar por padrão.
- [ ] `app/Funcionalidades/Comunicacao/ConsultarSala.php` [novo] -- ler apenas agregado da ocorrência em 9. Para senha validar grupo de serviço, remetente vinculado, titularidade e validade em 2 inclusive no envio. Transportar apenas referência protegida até resolver o segredo no adaptador e auditar revelação por correlação -- cumprir os limites da audiência.
- [ ] `tests/Feature/ConsultarSalaTest.php` [novo] -- cobrir cada linha da matriz e AC-01–04 com fixtures sintéticas de serviço S, membros M e grupo bloqueado X. Verificar positivos, negações, logs redigidos, rollback e concorrência em PostgreSQL, replay e provedor offline sem duplicação -- provar resultado e ausência de efeitos indevidos.

**Acceptance Criteria:**
- **AC-01.** **Given** !participantes com fonte de contagem vigente e audiência autorizada; **When** solicitar resposta; **Then** exibir somente número agregado, sem lista, apelidos/IDs individuais ou inferência de pessoas.
- **AC-02.** **Given** !senha em grupo de servidores com titular autorizado; **When** pedir segredo; **Then** revalidar Policy e contrato de publicação/audiência, auditar revelação sem gravar segredo em log.
- **AC-03.** **Given** visitante/membro comum pede !senha ou usa outro grupo; **When** consultar; **Then** negar sem refletir segredo ou informar credencial parcialmente.
- **AC-04.** **Given** Zoom offline ou segredo expirado; **When** processar comando; **Then** não inventar senha ou total zero e não criar link público alternativo inseguro.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo ConsultarSalaTest.
- `./scripts/testar.sh --postgres` -- matriz aprovada com rollback íntegro e sem duplicação concorrente.
- `git diff --check` -- saída vazia e código zero.
