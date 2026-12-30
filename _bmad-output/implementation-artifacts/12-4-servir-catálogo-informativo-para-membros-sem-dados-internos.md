---
title: 'Servir catálogo informativo para membros sem dados internos'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Links internos e dados de servidores podem chegar ao público errado.

**Approach:** Usar lista literal por grupo e projeção publicável do quadro.

## Boundaries & Constraints

**Always:** [Story 12.4](../planning-artifacts/epics/epic-12.md#story-12-4) e matriz do Epic. Dependências diretas — 12.2, conteúdo editorial autorizado em 2.1/4.3 e consulta de servidores já entregue em 12.3. Usar identidade, autorização e trilha de 1 e transporte de 4. Adiar apenas o consumidor sem produtor real.

- AC-01–04 — `RF-WHATSAPP-005`. RNF-03/05/08–10/17, RB-09/10/20, CA-10/25, UX-DR38/40/52. RF-AUTOMACOES-024 AC-01/02. Saldo e relatórios ficam para 12.5.
- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar). Parecer CONCERNS aceito na Issue #36. Só 1.1 autorizada. Esta Story segue em backlog.
- Gate: Parâmetro 08, diretrizes públicas, destinos e versões editoriais — permanece aberto (aplica-se antes de ativar a capacidade afetada). Sem homologação, manter desabilitada e usar “Recurso não habilitado” apenas se permitido responder.
- Gate: provas operacionais — permanece aberto (aplica-se antes de produção). Homologar fornecedor real, segurança, finalidade, documentação, replay, limites e permissões. Mocks não dão aceite.
- D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inclusivo até 00:00 exclusivo após o último dia, seis meses e um ano civis, instantes UTC.
- Aplicar política por classe para acesso, custódia, chaves, retenção, expurgo e restore. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Preservar NULL distinto de zero.
- Gravar alteração, auditoria mínima e intenção aplicável na mesma transação. HTTP só após commit. Atribuir eventos à origem de sistema, sem usuário fictício.

O aceite completo exige os 13 comandos de membros.

**Never:** Não inventar grupos ou links ainda não homologados; catálogo literal consta no PRD. Não criar handler `!kit`, expor segredos em logs ou ampliar acesso a Kit e Tesouraria.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Permitido | !zap_novaera publicado e !servidores | destino correto e quadro mínimo | pendência se offline |
| Restrição ou falha | !zap_*, !ata ou URL trocada | nenhum dado interno | negar ou oferecer ajuda pública |

</frozen-after-approval>

## Code Map

- Base atual — `routes/web.php` concentra entradas HTTP. `tests/Feature/CsrfTest.php` cobre formulários. Reusar POST /webhooks/evolution de 12.1 sem rota ou view nova.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` incluem jobs e cache. Sem nova tabela ou migration. Caminhos de produtores nas tarefas são previstos e exigem conferir a entrega anterior.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Funcionalidades/Comunicacao/InterpretarComando.php` -- registrar apenas os literais do AC-01 com produtor aceito e público explícito -- usar a única entrada autenticada.
- [ ] `app/Funcionalidades/Comunicacao/EnviarMensagem.php` -- usar mensagens_saida com chave única por evento, comando e destino, revalidar fonte e público antes da saída e registrar resultado mínimo -- impedir duplicação e vazamento após revogação.
- [ ] `app/Policies/ComandoWhatsAppPolicy.php` -- aplicar regra explícita para CatalogoMembros por instância, grupo ativo e ação. Exigir identidade comprovada e mandato vigente em comandos restritos -- negar por padrão.
- [ ] `app/Funcionalidades/Comunicacao/CatalogoMembros.php` [novo] -- associar cada sufixo literal de link e zap ao destino aprovado correspondente, validar versão e destino final antes do envio e rejeitar redirecionamento fora da lista. Reusar consulta de CatalogoServico com filtro de membros -- cumprir os limites da audiência.
- [ ] `tests/Feature/CatalogoMembrosTest.php` [novo] -- cobrir cada linha da matriz e AC-01–04 com fixtures sintéticas de serviço S, membros M e grupo bloqueado X. Verificar positivos, negações, logs redigidos, rollback e concorrência em PostgreSQL, replay e provedor offline sem duplicação -- provar resultado e ausência de efeitos indevidos.

**Acceptance Criteria:**
- **AC-01.** **Given** mensagem no grupo de membros autorizado; **When** executar `!ajuda`, `!coletiva`, `!diretriz`, `!setima`, `!servidores`, `!link_cpsanto`, `!link_quarentena`, `!link_novaera`, `!zap_cpsanto`, `!zap_novaera` ou `!zap_quarentena`; **Then** retornar respectivamente ajuda habilitada, conteúdo/decisão coletiva, diretriz, referência institucional de contribuição, relação de servidores publicável e os links/grupos institucionais exatos da allowlist versionada. Reutilizar fonte/consulta autorizada de serviço, sem contatos pessoais ou justificativas. Testar cada comando literal, audiência e conteúdo/reformulação homologados; `*` não é wildcard de autorização. RF-WHATSAPP-005 permanece parcial até `!relatorio`/`!saldo` funcionarem em 12.5.
- **AC-02.** **Given** comando do grupo de serviço não permitido a membros; **When** enviar no grupo público; **Then** negar ou oferecer alternativa permitida sem dados internos.
- **AC-03.** **Given** destino/link foi despublicado ou alterado; **When** consultar novamente; **Then** usar configuração vigente, bloqueando link inválido/redirecionamento malicioso.
- **AC-04.** **Given** mensagem repetida, destino offline ou rate limit; **When** responder; **Then** usar transporte 4.2 idempotente e registrar falha/pendência sem duplicar.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo CatalogoMembrosTest.
- `./scripts/testar.sh --postgres` -- matriz aprovada com rollback íntegro e sem duplicação concorrente.
- `git diff --check` -- saída vazia e código zero.
