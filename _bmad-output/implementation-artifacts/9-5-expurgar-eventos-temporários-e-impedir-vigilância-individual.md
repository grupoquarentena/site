---
title: 'Expurgar eventos temporários e impedir vigilância individual'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Um job atrasado ou restore pode tornar nomes vencidos acessíveis novamente.

**Approach:** Negar leitura pelo relógio e aplicar descarte repetível inclusive após recuperação.

## Boundaries & Constraints

**Always:** Exigir Policies e trilha do Epic 1, ocorrência de 2.2 e ata manual funcional de 5. Dependências diretas adicionais ou reiteradas — 9.2–9.4. Adiar consumidor sem produtor real. Preservar NULL distinto de zero, instantes UTC e calendário America/Bahia.

**Never:** Expurgo real deve incluir backups/projeções na política por classe, sem apagar trilha lícita obrigatória. Não criar conta técnica fictícia, vínculo Zoom→pessoa, fusão de homônimos ou histórico individual.

[Story 9.5](../planning-artifacts/epics/epic-09.md#story-9-5) — `RF-ZOOM-009`. Cobrir AC-01–04 com RNF-03–05/09/15/17, RB-02/10, CA-34, UX-DR31/52. RF-ZOOM-011 atravessa 9.1 AC-03, 9.2 AC-01–04, 9.3 AC-01/02, 9.4 AC-01 e 9.5 AC-01–04.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 9.5). CONCERNS aceito, só 1.1 autorizada. Esta Story continua em backlog.
- Gate: Método de descarte e restore, parâmetros 03/12 e revisão LGPD — permanece aberto (aplica-se antes de operar dados reais).
- Gate: homologação operacional — permanece aberto (aplica-se antes de usar dados reais). Comprovar contrato Zoom, parâmetros 03/12, finalidade e acesso por campo, custódia, chaves, expurgo, indisponibilidade e restore isolado com a capacidade de recuperação do Epic 14.
- Issue #36 — D1 (prova independente e identidade da instalação) decidido em 30/12/2026 (Issue #36). D2 (vigência civil) decidido em 30/12/2026 (Issue #36). Política definida por classe, Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos à homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Limite | Agora igual a expira_em | Negar imediatamente | Mesmo sem scheduler |
| Repetição | Dois workers no mesmo lote | Descarte idempotente | Reverter lote falho |
| Restore | Backup anterior ao expurgo | Reaplicar descarte isolado | Bloquear reabertura insegura |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php` e `app/Models/Usuario.php` -- base humana existente. Revalidar capacidade no servidor mesmo com sessão dormente.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` -- runtime atual sem tabelas Zoom. Caminhos abaixo são previstos, inclusive os de produtores futuros. Conferir entregas antes de editar.
- `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CsrfTest.php` e `phpunit.xml` -- padrões da suíte Feature.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Funcionalidades/Integracoes/RetencaoZoom.php`, `app/Models/EventoZoom.php` -- comparar expira_em com instante atual em toda leitura, eliminar fisicamente identificadores de eventos_zoom, inbox, filas, caches e projeções, preservar só agregado permitido em resumos_zoom e trilha lícita mínima -- soft delete não basta.
- [ ] `app/Funcionalidades/Integracoes/ReceberZoom.php`, `app/Policies/EventoZoomPolicy.php` -- aplicar marcador opaco autorizado e validade original também a replay e reimportação, negar pesquisa por indivíduo entre ocorrências -- não renovar prazo por reentrada de dados.
- [ ] `app/Jobs/ExpurgarZoom.php`, `app/Console/Commands/ExpurgarZoom.php` -- [novo] executar zoom:expurgar por lotes transacionais com bloqueio e auditoria sem nomes, reutilizar descarte de 9.1 -- permitir retomada e execução isolada no restore.
- [ ] `routes/console.php` -- agendar job conforme operação homologada e verificar atraso -- não depender do scheduler para negar acesso.
- [ ] `tests/Feature/ExpurgoZoomTest.php` -- [novo] testar matriz com relógio congelado antes, no limite e depois, replay, importação, busca por conta e rollback. Ensaiar backup sintético isolado com controle de descarte atualizado antes de liberar consultas -- provar ausência de ressurreição.

Aplicar [contratos transversais](../planning-artifacts/epics.md) aos caminhos acima.

- CL-01 — autorizar HTTP, CLI e jobs por origem e recurso. Testar mandato revogado em corrida, sessão antiga e cache quente. Root só após 1.12 em sessão pessoal elevada, justificada, temporária e auditada.
- CL-02 — comparar versão atomicamente, gravar alteração, auditoria redigida, evento e outbox aplicáveis na mesma transação. Registrar ator, ação, origem, recurso, correlação, instante e motivo pertinente. Falha reverte tudo ou nega leitura sensível. Testar rollback.
- CL-03 — minimizar e cifrar desde a entrada, vedar PII em logs, cache público, analytics e export comum. Negar vencidos mesmo sem job.
- CL-04 — usar fixtures sintéticas.
- CL-05 — HTTP externo somente após commit, revalidar destino, autoridade, flags e segredo, respeitar limites e reconciliar resultado incerto sem repetição cega. Mock não homologa conta.

**Acceptance Criteria:**
- **AC-01.** **Given** evento identificável alcança prazo configurado; **When** job de expurgo executar; **Then** eliminar os identificadores conforme política, preservar apenas contagem agregada autorizada e evidência mínima não identificável.
- **AC-02.** **Given** job atrasado ou desativado; **When** consultar dado com prazo vencido; **Then** negação por data efetiva não depende do job; não permitir leitura de nome expirado.
- **AC-03.** **Given** replay de webhook antigo, restore de backup ou nova importação; **When** tentar ressuscitar evento expurgado; **Then** aplicar marcador/controle de retenção e impedir reintrodução indevida de PII.
- **AC-04.** **Given** usuário tenta relatório longitudinal de indivíduos; **When** pedir frequência por nome/conta; **Then** negar por concepção de dados/Policy; indicadores só agregados.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo matriz e negativas de 9.5.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de FK, CHECK, NOT NULL ou UNIQUE aplicáveis, sem perda ou duplicação em duas conexões concorrentes.
- `git diff --check` -- saída vazia e código zero.
