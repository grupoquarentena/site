---
title: 'Interpretar comandos e bloquear abuso por grupo'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O Robô pode executar entradas indevidas ou responder várias vezes.

**Approach:** Separar reconhecimento, autorização e execução em handlers Laravel.

## Boundaries & Constraints

**Always:** [Story 12.2](../planning-artifacts/epics/epic-12.md#story-12-2) e matriz do Epic. Dependências diretas — 12.1; transporte 4.2. Usar identidade, autorização e trilha de 1 e transporte de 4. Adiar apenas o consumidor sem produtor real.

- AC-01–04 — `RF-WHATSAPP-003`, `RF-WHATSAPP-008`, `RF-AUTOMACOES-009`, `RF-AUTOMACOES-024`. RNF-03–05/08–10, RB-09/17/23, CA-11/25, UX-DR49/52.
- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar). Parecer CONCERNS aceito na Issue #36. Só 1.1 autorizada. Esta Story segue em backlog.
- Gate: Parâmetro 08, identidade verificável, autoridade, limites por grupo e corte da fonte ativa do Robô — permanece aberto (aplica-se antes de ativar a capacidade afetada). Sem homologação, manter desabilitada e usar “Recurso não habilitado” apenas se permitido responder.
- Gate: provas operacionais — permanece aberto (aplica-se antes de produção). Homologar fornecedor real, segurança, finalidade, documentação, replay, limites e permissões. Mocks não dão aceite.
- D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inclusivo até 00:00 exclusivo após o último dia, seis meses e um ano civis, instantes UTC.
- Aplicar política por classe para acesso, custódia, chaves, retenção, expurgo e restore. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Preservar NULL distinto de zero.
- Gravar alteração, auditoria mínima e intenção aplicável na mesma transação. HTTP só após commit. Atribuir eventos à origem de sistema, sem usuário fictício.

**Never:** Não criar segundo bot n8n; migrar Robô por handlers Laravel e critérios de fonte ativa. Não criar handler `!kit`, expor segredos em logs ou ampliar acesso a Kit e Tesouraria.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Permitido | !ajuda permitido com handler em teste | uma intenção por mensagem | bloquear repetição |
| Restrição ou falha | flood, !kit, texto com ! no meio ou SQL | zero consultas privadas | ignorar texto comum e negar abuso |

</frozen-after-approval>

## Code Map

- Base atual — `routes/web.php` concentra entradas HTTP. `tests/Feature/CsrfTest.php` cobre formulários. Reusar POST /webhooks/evolution de 12.1 sem rota ou view nova.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` incluem jobs e cache. Estrutura prevista abaixo. Caminhos de produtores nas tarefas são previstos e exigem conferir a entrega anterior.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000002_criar_comandos_recebidos.php` [novo] -- criar com id bigint PK e campos obrigatórios comandos_recebidos (grupo_id FK grupos_mensagem, mensagem_externa_id varchar UNIQUE, comando varchar, recebido_em timestamptz, resultado varchar) -- preservar integridade no PostgreSQL.
- [ ] `app/Models/ComandoRecebido.php` [novo] -- mapear comandos_recebidos com casts tipados e gravação restrita -- evitar serializar dados protegidos.
- [ ] `database/schema/pgsql-schema.sql` -- executar `./scripts/banco-atualizar.sh` após mudança estrutural e revisar o dump -- validar estrutura reproduzível.
- [ ] `docs/banco/db.md` -- documentar colunas, restrições e classificação e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se mudar o contrato -- manter o dicionário coerente.
- [ ] `app/Jobs/ProcessarEvolution.php` -- chamar InterpretarComando para envelope Evolution e concluir estado na transação -- usar a única entrada autenticada.
- [ ] `app/Funcionalidades/Comunicacao/EnviarMensagem.php` -- usar mensagens_saida com chave única por evento, comando e destino, revalidar fonte e público antes da saída e registrar resultado mínimo -- impedir duplicação e vazamento após revogação.
- [ ] `app/Policies/ComandoWhatsAppPolicy.php` -- aplicar regra explícita para InterpretarComando por instância, grupo ativo e ação. Exigir identidade comprovada e mandato vigente em comandos restritos -- negar por padrão.
- [ ] `app/Funcionalidades/Comunicacao/InterpretarComando.php` [novo] -- exigir ! inicial, normalizar nome, validar argumentos tipados e aplicar limitador atômico compartilhado por origem, grupo e ação antes da consulta. Resolver somente registro explícito e condicionar migração à paridade e fonte ativa única -- cumprir os limites da audiência.
- [ ] `tests/Feature/InterpretarComandoTest.php` [novo] -- cobrir cada linha da matriz e AC-01–04 com fixtures sintéticas de serviço S, membros M e grupo bloqueado X. Verificar positivos, negações, logs redigidos, rollback e concorrência em PostgreSQL, replay e provedor offline sem duplicação -- provar resultado e ausência de efeitos indevidos.

**Acceptance Criteria:**
- **AC-01.** **Given** mensagem legítima começa por ! e comando permitido no grupo; **When** processar parser normalizado; **Then** resolver handler autorizado, validar parâmetros e enfileirar uma resposta via outbox existente.
- **AC-02.** **Given** mesma mensagem, flood ou sender sem poder de comando restrito; **When** processar repetidamente; **Then** deduplicar efeito, limitar taxa por origem/grupo/ação e auditar tentativa sem ecoar segredo.
- **AC-03.** **Given** comando desconhecido, argumento malformado ou grupo incorreto; **When** consultar; **Then** fornecer ajuda limitada ao grupo ou negar, sem consulta a módulos sensíveis.
- **AC-04.** **Given** texto parecido com comando, script ou payload malicioso; **When** processar; **Then** tratar como dado, nunca executar PHP/SQL/shell nem confiar em papel declarado na mensagem.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/banco-atualizar.sh` -- após migration, atualização sem erro e dump coerente com o dicionário.
- `./scripts/testar.sh` -- suíte Feature verde incluindo InterpretarComandoTest.
- `./scripts/testar.sh --postgres` -- matriz aprovada com rollback íntegro e sem duplicação concorrente.
- `git diff --check` -- saída vazia e código zero.
