---
title: 'Restringir lista nominal e relatório de conferência Zoom'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O relatório pode revelar nomes a quem só precisa de totais.

**Approach:** Isolar consulta nominal por ocorrência e auditar antes de liberar conteúdo.

## Boundaries & Constraints

**Always:** Exigir Policies e trilha do Epic 1, ocorrência de 2.2 e ata manual funcional de 5. Dependências diretas adicionais ou reiteradas — 9.2–9.3; Policies de 1. Adiar consumidor sem produtor real. Preservar NULL distinto de zero, instantes UTC e calendário America/Bahia.

**Never:** Não criar relatório de frequência pessoal; o Epic 11 não recebe nomes brutos Zoom. Não criar conta técnica fictícia, vínculo Zoom→pessoa, fusão de homônimos ou histórico individual.

[Story 9.4](../planning-artifacts/epics/epic-09.md#story-9-4) — `RF-ZOOM-008`, `RF-RELATORIOS-014`. Cobrir AC-01–04 com RNF-03–06/15/17, RB-02/10/17, CA-05/34, UX-DR31/52. RF-ZOOM-011 atravessa 9.1 AC-03, 9.2 AC-01–04, 9.3 AC-01/02, 9.4 AC-01 e 9.5 AC-01–04.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 9.4). CONCERNS aceito, só 1.1 autorizada. Esta Story continua em backlog.
- Gate: Validação da matriz nominal de acesso e finalidade por campo e retenção aplicada — permanece aberto (aplica-se antes de liberar relatório real).
- Gate: homologação operacional — permanece aberto (aplica-se antes de usar dados reais). Comprovar contrato Zoom, parâmetros 03/12, finalidade e acesso por campo, custódia, chaves, expurgo, indisponibilidade e restore isolado com a capacidade de recuperação do Epic 14.
- Issue #36 — D1 (prova independente e identidade da instalação) decidido em 30/12/2026 (Issue #36). D2 (vigência civil) decidido em 30/12/2026 (Issue #36). Política definida por classe, Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos à homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Conferência | SG vigente no escopo | Lista com prazo | Falha de auditoria nega tudo |
| Contagem | Moderador escalado | Somente agregado | Negar filtro nominal |
| Expiração | Cache aquecido e prazo atingido | Sem nomes | Distinguir vazio de zero |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php` e `app/Models/Usuario.php` -- base humana existente. Revalidar capacidade no servidor mesmo com sessão dormente.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` -- runtime atual sem tabelas Zoom. Caminhos abaixo são previstos, inclusive os de produtores futuros. Conferir entregas antes de editar.
- `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CsrfTest.php` e `phpunit.xml` -- padrões da suíte Feature.

## Tasks & Acceptance

**Execution:**
- [ ] `routes/web.php` -- registrar GET /admin/ocorrencias/{ocorrencia}/participantes-zoom com auth e usuario.ativo -- restringir página Participantes Zoom.
- [ ] `app/Policies/EventoZoomPolicy.php` -- revalidar conferirNominal e escopo em cada acesso, inclusive filtros e exportações, negar frequência individual -- impedir escalada pela URL.
- [ ] `app/Http/Controllers/ParticipantesZoomController.php`, `app/Funcionalidades/Relatorios/ConferirZoom.php` -- [novo] autorizar antes de consultar eventos_zoom, excluir inválidos e vencidos, auditar antes da entrega, responder private, no-store. Sem export novo. Manter contagem no fluxo separado de 9.3 via resumos_zoom -- evitar cache e vazamento por IDs.
- [ ] `resources/views/admin/participantes-zoom.blade.php` -- [novo] estender layouts.base, escapar nomes, mostrar eventos mínimos, grupos sugeridos e prazo vigente, distinguir sem dados e zero confirmado -- conferir sem ranking.
- [ ] `tests/Feature/ParticipantesZoomTest.php` -- [novo] testar matriz com nome sintético Sol, CG e delegação válida, visitante, ID adulterado, revogação, evento invalidado, acesso direto e export negado -- verificar corpo, cabeçalhos e trilha.

Aplicar [contratos transversais](../planning-artifacts/epics.md) aos caminhos acima.

- CL-01 — autorizar HTTP, CLI e jobs por origem e recurso. Testar mandato revogado em corrida, sessão antiga e cache quente. Root só após 1.12 em sessão pessoal elevada, justificada, temporária e auditada.
- CL-02 — comparar versão atomicamente, gravar alteração, auditoria redigida, evento e outbox aplicáveis na mesma transação. Registrar ator, ação, origem, recurso, correlação, instante e motivo pertinente. Falha reverte tudo ou nega leitura sensível. Testar rollback.
- CL-03 — minimizar e cifrar desde a entrada, vedar PII em logs, cache público, analytics e export comum. Negar vencidos mesmo sem job.
- CL-04 — usar fixtures sintéticas. Ensaiar coluna única em 360/375/768/1024/1440 px e zoom 200%, teclado, leitor, foco, contraste AA, movimento reduzido, rótulos e erros anunciados, carga, vazio e sucesso só após commit. Validar com servidor leigo sem rolagem horizontal essencial.
- CL-05 — HTTP externo somente após commit, revalidar destino, autoridade, flags e segredo, respeitar limites e reconciliar resultado incerto sem repetição cega. Mock não homologa conta.

**Acceptance Criteria:**
- **AC-01.** **Given** usuário explicitamente autorizado e ocorrência no escopo; **When** abrir lista temporária; **Then** exibir somente nomes temporários necessários, eventos e sugestões de duplicação com leitura sensível auditada/fail-closed e indicação da retenção vigente (inicial 365 dias, configurável CG/SG).
- **AC-02.** **Given** visitante ou moderador sem permissão específica; **When** abrir listagem, exportação, endpoint ou cache; **Then** negar lista nominal, incluindo filtros que revelem indivíduos.
- **AC-03.** **Given** consulta apenas de contagem autorizada; **When** gerar visão agregada; **Then** fornecer total sem lista de nomes e sem permitir inferir identidade por IDs de eventos.
- **AC-04.** **Given** retenção expirada ou evento invalidado; **When** reabrir relatório; **Then** ocultar dados expurgados e distinguir inexistência de dado de zero de participantes.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo matriz e negativas de 9.4.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de FK, CHECK, NOT NULL ou UNIQUE aplicáveis, sem perda ou duplicação em duas conexões concorrentes.
- `git diff --check` -- saída vazia e código zero.
