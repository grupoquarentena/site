---
title: 'Receber webhook Evolution e identificar audiência válida'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Uma mensagem forjada pode atravessar grupos ou se perder após a confirmação.

**Approach:** Autenticar no adaptador Evolution e confirmar somente o envelope durável.

## Boundaries & Constraints

**Always:** [Story 12.1](../planning-artifacts/epics/epic-12.md#story-12-1) e matriz do Epic. Dependências diretas — 4.1/4.2 transporte e integração; origem/allowlist de grupo homologadas. Usar identidade, autorização e trilha de 1 e transporte de 4. Adiar apenas o consumidor sem produtor real.

- AC-01–04 — `RF-WHATSAPP-001`, `RF-WHATSAPP-002`, `RF-WHATSAPP-007`. RNF-01/03–05/08–10, RB-05/09/17, CA-11/25/35, UX-DR49/52.
- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar). Parecer CONCERNS aceito na Issue #36. Só 1.1 autorizada. Esta Story segue em backlog.
- Gate: Parâmetro 08, autenticação Evolution, instância, grupos e aplicação da política de logs — permanece aberto (aplica-se antes de ativar a capacidade afetada). Sem homologação, manter desabilitada e usar “Recurso não habilitado” apenas se permitido responder.
- Gate: provas operacionais — permanece aberto (aplica-se antes de produção). Homologar fornecedor real, segurança, finalidade, documentação, replay, limites e permissões. Mocks não dão aceite.
- D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inclusivo até 00:00 exclusivo após o último dia, seis meses e um ano civis, instantes UTC.
- Aplicar política por classe para acesso, custódia, chaves, retenção, expurgo e restore. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Preservar NULL distinto de zero.
- Gravar alteração, auditoria mínima e intenção aplicável na mesma transação. HTTP só após commit. Atribuir eventos à origem de sistema, sem usuário fictício.

**Never:** Webhook de entrada não reimplementa engine de saída de 4.2. Não criar handler `!kit`, expor segredos em logs ou ampliar acesso a Kit e Tesouraria.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Permitido | mensagem E1 de serviço / outro configurado | um envelope antes do ACK | rollback sem ACK |
| Restrição ou falha | autenticação inválida, replay, queda após commit | nenhum efeito duplicado | recuperar pendência local |

</frozen-after-approval>

## Code Map

- Base atual — `routes/web.php` concentra entradas HTTP. `tests/Feature/CsrfTest.php` cobre formulários. Sem view.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` incluem jobs e cache. Estrutura prevista abaixo. Caminhos de produtores nas tarefas são previstos e exigem conferir a entrega anterior.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000001_criar_eventos_webhook.php` [novo] -- somente se a inbox comum ainda não existir, criar com id bigint PK e campos obrigatórios eventos_webhook (provedor, identificador, UNIQUE(provedor, identificador), recebido_em timestamptz, status, payload_minimizado jsonb) -- preservar integridade no PostgreSQL.
- [ ] `app/Models/EventoWebhook.php` [novo] -- reusar se entregue, senão criar e mapear eventos_webhook com casts tipados e gravação restrita -- evitar serializar dados protegidos.
- [ ] `database/schema/pgsql-schema.sql` -- executar `./scripts/banco-atualizar.sh` após mudança estrutural e revisar o dump -- validar estrutura reproduzível.
- [ ] `docs/banco/db.md` -- documentar colunas, restrições e classificação e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se mudar o contrato -- manter o dicionário coerente.
- [ ] `routes/web.php` -- registrar POST /webhooks/evolution fora da sessão humana e limitar exceção CSRF em `bootstrap/app.php` a esse endpoint -- preservar proteção dos formulários.
- [ ] `app/Http/Controllers/EvolutionController.php` [novo] -- delegar a ReceberEvolution e confirmar somente após commit -- conter falhas de persistência.
- [ ] `app/Jobs/ProcessarEvolution.php` [novo] -- receber ID após commit e reclamar pendência atomicamente apenas com consumidor disponível -- permitir retomada sem antecipar parser.
- [ ] `app/Console/Commands/RetomarEvolution.php` [novo] -- agendar em `routes/console.php` varredura de pendentes e falhas recuperáveis com lock -- recuperar queda de enqueue.
- [ ] `app/Policies/ComandoWhatsAppPolicy.php` [novo] -- validar origem técnica sem exigir login humano e aplicar regra explícita para ReceberEvolution por instância, grupo ativo e ação. Exigir identidade comprovada e mandato vigente em comandos restritos -- negar por padrão.
- [ ] `app/Funcionalidades/Comunicacao/ReceberEvolution.php` [novo] -- registrar correlação, audiência, grupo_id, referência protegida do remetente e dados mínimos protegidos para interpretação. Validar contrato de origem, instância, identidade externa e grupos_mensagem ativo antes da transação -- cumprir os limites da audiência.
- [ ] `tests/Feature/ReceberEvolutionTest.php` [novo] -- cobrir cada linha da matriz e AC-01–04 com fixtures sintéticas de serviço S, membros M e grupo bloqueado X. Verificar positivos, negações, logs redigidos, rollback e concorrência em PostgreSQL, replay e provedor offline sem duplicação -- provar resultado e ausência de efeitos indevidos.

**Acceptance Criteria:**
- **AC-01.** **Given** webhook Evolution autenticado, canal/grupo/instância reconhecidos; **When** receber mensagem; **Then** persistir inbox durável minimizada com evento único, origem/correlação/instante e grupo serviço/membros/outro antes do ACK ao provedor. Falha de persistência não confirma recepção; evento commitado não despachado após queda/erro de enqueue é recuperado sem depender de reentrega externa, com o mesmo efeito idempotente.
- **AC-02.** **Given** origem falsa, instância desconhecida, replay ou grupo não permitido; **When** postar webhook; **Then** rejeitar sem executar comando nem enviar resposta indiscriminada.
- **AC-03.** **Given** mensagem de grupo com PII ou segredo; **When** registrar log de recepção; **Then** guardar somente metadados mínimos autorizados, sem texto integral/contato pessoal em log genérico.
- **AC-04.** **Given** provedor fora ou entrega repetida; **When** retomar worker; **Then** deduplicar evento por identidade confiável e tornar falha observável sem perder integridade.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/banco-atualizar.sh` -- após migration, atualização sem erro e dump coerente com o dicionário.
- `./scripts/testar.sh` -- suíte Feature verde incluindo ReceberEvolutionTest.
- `./scripts/testar.sh --postgres` -- matriz aprovada com rollback íntegro e sem duplicação concorrente.
- `git diff --check` -- saída vazia e código zero.
