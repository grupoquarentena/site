---
title: 'Guardar identificadores temporários cifrados e sugerir duplicações'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Entradas repetidas e homônimos tornam a contagem incerta.

**Approach:** Comparar evidências temporárias dentro da ocorrência e devolver grupos revisáveis ao consumidor autorizado.

## Boundaries & Constraints

**Always:** Exigir Policies e trilha do Epic 1, ocorrência de 2.2 e ata manual funcional de 5. Dependências diretas adicionais ou reiteradas — 9.1. Adiar consumidor sem produtor real. Preservar NULL distinto de zero, instantes UTC e calendário America/Bahia.

**Never:** Nenhuma ligação automática com cadastro institucional; dados Zoom são temporários. Não criar conta técnica fictícia, vínculo Zoom→pessoa, fusão de homônimos ou histórico individual.

[Story 9.2](../planning-artifacts/epics/epic-09.md#story-9-2) — `RF-ZOOM-005`, `RF-ZOOM-011`. Cobrir AC-01–04 com RNF-03–05/15/17, RB-02/05/10, CA-34, UX-DR31/52. RF-ZOOM-011 atravessa 9.1 AC-03, 9.2 AC-01–04, 9.3 AC-01/02, 9.4 AC-01 e 9.5 AC-01–04.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 9.2). CONCERNS aceito, só 1.1 autorizada. Esta Story continua em backlog.
- Gate: Ensaio de cifra e descarte no prazo configurado — permanece aberto (aplica-se antes de coletar nomes reais).
- Gate: homologação operacional — permanece aberto (aplica-se antes de usar dados reais). Comprovar contrato Zoom, parâmetros 03/12, finalidade e acesso por campo, custódia, chaves, expurgo, indisponibilidade e restore isolado com a capacidade de recuperação do Epic 14.
- Issue #36 — D1 (prova independente e identidade da instalação) decidido em 30/12/2026 (Issue #36). D2 (vigência civil) decidido em 30/12/2026 (Issue #36). Política definida por classe, Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos à homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Reentrada | Lua e LUA na mesma execução | Hipótese revisável | Não fundir homônimos |
| Isolamento | Lua em duas ocorrências | Grupos separados | Não criar histórico |
| Falha | Chave indisponível | Coleta bloqueada | Alerta sem nome |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php` e `app/Models/Usuario.php` -- base humana existente. Revalidar capacidade no servidor mesmo com sessão dormente.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` -- runtime atual sem tabelas Zoom. Caminhos abaixo são previstos, inclusive os de produtores futuros. Conferir entregas antes de editar.
- `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CsrfTest.php` e `phpunit.xml` -- padrões da suíte Feature.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Funcionalidades/Integracoes/ReceberZoom.php`, `app/Models/EventoZoom.php` -- usar eventos_zoom.tipo, ocorreu_em, expira_em e nome_exibicao_cipher com cifra autenticada, referência temporária restrita à ocorrência só se necessária. Rejeitar falha antes do commit -- não duplicar tabela nem cifrar duas vezes.
- [ ] `app/Funcionalidades/Integracoes/RetencaoZoom.php` -- ler prazo do parâmetro institucional autorizado, restringir alteração a CG/SG vigente e validar homologação operacional -- impedir mudança por permissão de leitura.
- [ ] `app/Policies/EventoZoomPolicy.php` -- [novo] definir conferirNominal por ocorrência para CG/SG vigente ou permissão específica e configurarRetencao só para CG/SG -- separar finalidades.
- [ ] `app/Funcionalidades/Integracoes/SugerirDuplicacoesZoom.php` -- [novo] comparar em memória nomes semelhantes, reentradas e sobreposições comprováveis em eventos válidos. Separar sinal booleano de grupos nominais auditados. Sem rota ou view própria -- servir 9.3 e 9.4 sem expor identificadores.
- [ ] `tests/Feature/DuplicacoesZoomTest.php` -- [novo] testar matriz, texto ausente no banco bruto, logs, fila de falhas, cache e analytics, CG/SG versus leitor, exportação negada e cifra interrompida -- provar isolamento e rollback.

Aplicar [contratos transversais](../planning-artifacts/epics.md) aos caminhos acima.

- CL-01 — autorizar HTTP, CLI e jobs por origem e recurso. Testar mandato revogado em corrida, sessão antiga e cache quente. Root só após 1.12 em sessão pessoal elevada, justificada, temporária e auditada.
- CL-02 — comparar versão atomicamente, gravar alteração, auditoria redigida, evento e outbox aplicáveis na mesma transação. Registrar ator, ação, origem, recurso, correlação, instante e motivo pertinente. Falha reverte tudo ou nega leitura sensível. Testar rollback.
- CL-03 — minimizar e cifrar desde a entrada, vedar PII em logs, cache público, analytics e export comum. Negar vencidos mesmo sem job.
- CL-04 — usar fixtures sintéticas.
- CL-05 — HTTP externo somente após commit, revalidar destino, autoridade, flags e segredo, respeitar limites e reconciliar resultado incerto sem repetição cega. Mock não homologa conta.

**Acceptance Criteria:**
- **AC-01.** **Given** participantes com nome exibido em evento validado; **When** guardar dado necessário à conferência; **Then** cifrar nome temporário separado de pessoas/usuarios, registrar origem/instante e prazo padrão 365 dias configurável CG/SG.
- **AC-02.** **Given** nomes semelhantes, reentrada ou eventos sobrepostos; **When** calcular sugestão de duplicidade; **Then** apresentar hipótese revisável, sem fusão de pessoa nem prova de presença individual.
- **AC-03.** **Given** solicitante não autorizado ou sistema de logs comuns; **When** tentar ler/exportar nome/evento; **Then** rejeitar e evitar identificáveis em logs, cache público e analytics.
- **AC-04.** **Given** prazo de retenção não homologado, chave ausente ou cifragem falha; **When** iniciar coleta real; **Then** bloquear a coleta afetada e sinalizar gate, sem gravar nome em claro.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo matriz e negativas de 9.2.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de FK, CHECK, NOT NULL ou UNIQUE aplicáveis, sem perda ou duplicação em duas conexões concorrentes.
- `git diff --check` -- saída vazia e código zero.
