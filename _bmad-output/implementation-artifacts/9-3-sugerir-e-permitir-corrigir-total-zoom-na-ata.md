---
title: 'Sugerir e permitir corrigir total Zoom na ata'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** A dupla precisa preencher presenças mesmo quando a integração falha.

**Approach:** Acoplar sugestão agregada ao formulário versionado de 5.2, preservando RF-ATA-002.

## Boundaries & Constraints

**Always:** Exigir Policies e trilha do Epic 1, ocorrência de 2.2 e ata manual funcional de 5. Dependências diretas adicionais ou reiteradas — 9.1–9.2; formulário e versão da ata em 5. Adiar consumidor sem produtor real. Preservar NULL distinto de zero, instantes UTC e calendário America/Bahia.

**Never:** Adaptador enriquece 5; não recriar tela, rascunho ou envio oficial da ata. Não criar conta técnica fictícia, vínculo Zoom→pessoa, fusão de homônimos ou histórico individual.

[Story 9.3](../planning-artifacts/epics/epic-09.md#story-9-3) — `RF-ZOOM-006`, `RF-ZOOM-007`, `RF-ATA-006`. Cobrir AC-01–04 com RNF-03–06/09, RB-01/02/04, CA-03/34, UX-DR31. RF-ZOOM-011 atravessa 9.1 AC-03, 9.2 AC-01–04, 9.3 AC-01/02, 9.4 AC-01 e 9.5 AC-01–04.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 9.3). CONCERNS aceito, só 1.1 autorizada. Esta Story continua em backlog.
- Gate: Eventos anonimizados reais e ensaio de falhas — permanece aberto (aplica-se antes de declarar integração homologada).
- Gate: homologação operacional — permanece aberto (aplica-se antes de usar dados reais). Comprovar contrato Zoom, parâmetros 03/12, finalidade e acesso por campo, custódia, chaves, expurgo, indisponibilidade e restore isolado com a capacidade de recuperação do Epic 14.
- Issue #36 — D1 (prova independente e identidade da instalação) decidido em 30/12/2026 (Issue #36). D2 (vigência civil) decidido em 30/12/2026 (Issue #36). Política definida por classe, Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos à homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Conferência | Sugestão 8, ajuste 7 | Salvar 7 com motivo | Recusar motivo ausente |
| Falha | Timeout ou correlação incerta | Desconhecido e edição manual | Não gravar zero |
| Conflito | Revisão antiga ou evento tardio | Preservar versão salva | Recarregar ou retificar por 5.7 |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php` e `app/Models/Usuario.php` -- base humana existente. Revalidar capacidade no servidor mesmo com sessão dormente.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` -- runtime atual sem tabelas Zoom. Caminhos abaixo são previstos, inclusive os de produtores futuros. Conferir entregas antes de editar.
- `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CsrfTest.php` e `phpunit.xml` -- padrões da suíte Feature.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000002_resumir_zoom.php` -- [novo] criar resumos_zoom(id bigint PK, ocorrencia_id FK UNIQUE para ocorrencias_reuniao, participantes_sugeridos integer NULL CHECK >= 0, calculado_em timestamptz, fonte varchar). Reusar autoria, motivo e versão da trilha de 5 -- separar projeção de atas.presencas.
- [ ] `app/Models/ResumoZoom.php`, `app/Funcionalidades/Reunioes/SugerirPresencasZoom.php` -- [novo] mapear tabela e calcular por ocorrência a partir de entradas válidas deduplicadas tecnicamente, sem descontar hipóteses automaticamente. Atualizar resumo sob bloqueio e retornar somente total, disponibilidade e alerta booleano -- evitar inferência nominal.
- [ ] `app/Jobs/ProcessarZoom.php` -- recalcular projeção idempotente sem escrever na ata -- isolar atrasos.
- [ ] `routes/web.php`, `app/Policies/AtaPolicy.php`, `app/Http/Controllers/SalvarContagensController.php` -- reusar GET /admin/atas/{ata}/editar e PATCH /admin/atas/{ata}/contagens, validar dupla vigente e escopo no servidor -- não abrir acesso nominal.
- [ ] `app/Funcionalidades/Reunioes/SalvarContagens.php`, `resources/views/admin/atas/salvarcontagens.blade.php` -- exibir sugestão editável sem substituir valor salvo, conferir revisão e registrar divergência com motivo mínimo não nominal no mesmo commit -- preservar autossalvamento e envio.
- [ ] `tests/Feature/PresencasZoomTest.php` -- [novo] testar matriz, zero explícito, dupla revogada, HTML e JSON sem nomes ou IDs, corrida entre dois editores e ata oficial bloqueada para mero escalado -- garantir contingência manual.
- [ ] `scripts/banco-atualizar.sh`, `database/schema/pgsql-schema.sql`, `docs/banco/db.md` -- executar `./scripts/banco-atualizar.sh`, revisar snapshot e atualizar catálogo. Harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se o desenho aprovado divergir -- manter estrutura reproduzível.

Aplicar [contratos transversais](../planning-artifacts/epics.md) aos caminhos acima.

- CL-01 — autorizar HTTP, CLI e jobs por origem e recurso. Testar mandato revogado em corrida, sessão antiga e cache quente. Root só após 1.12 em sessão pessoal elevada, justificada, temporária e auditada.
- CL-02 — comparar versão atomicamente, gravar alteração, auditoria redigida, evento e outbox aplicáveis na mesma transação. Registrar ator, ação, origem, recurso, correlação, instante e motivo pertinente. Falha reverte tudo ou nega leitura sensível. Testar rollback.
- CL-03 — minimizar e cifrar desde a entrada, vedar PII em logs, cache público, analytics e export comum. Negar vencidos mesmo sem job.
- CL-04 — usar fixtures sintéticas. Ensaiar coluna única em 360/375/768/1024/1440 px e zoom 200%, teclado, leitor, foco, contraste AA, movimento reduzido, rótulos e erros anunciados, carga, vazio e sucesso só após commit. Validar com servidor leigo sem rolagem horizontal essencial.
- CL-05 — HTTP externo somente após commit, revalidar destino, autoridade, flags e segredo, respeitar limites e reconciliar resultado incerto sem repetição cega. Mock não homologa conta.

**Acceptance Criteria:**
- **AC-01.** **Given** eventos válidos correlacionados à ocorrência; **When** moderador escalado abrir conferência de contagem; **Then** mostrar total sugerido e sinalização não identificável de possível duplicação, sem nomes, IDs reversíveis ou dados nominais ocultos no HTML/JSON. Somente Policy nominal específica permite evidência identificável pelo fluxo autorizado, nunca a mera escala; sugestão não prova presença individual definitiva.
- **AC-02.** **Given** moderador confirma total diferente; **When** editar sugestão e salvar ata; **Then** persistir total manual com justificativa mínima não nominal, autoria/versão e não sobrescrevê-lo por webhook posterior; ata oficial continua sujeita à autorização de retificação de 5.7, não à mera escala.
- **AC-03.** **Given** Zoom indisponível, sem evento ou correlação incerta; **When** abrir ata; **Then** indicar dado desconhecido/indisponível e permitir total manual, nunca atribuir zero validado por ausência.
- **AC-04.** **Given** webhook atrasado após envio oficial da ata; **When** chegar evento; **Then** não alterar ata oficial automaticamente; revisão requer regra existente de correção e motivo.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/banco-atualizar.sh` -- migration aplicada, snapshot e catálogo coerentes.
- `./scripts/testar.sh` -- suíte Feature verde incluindo matriz e negativas de 9.3.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de FK, CHECK, NOT NULL ou UNIQUE aplicáveis, sem perda ou duplicação em duas conexões concorrentes.
- `git diff --check` -- saída vazia e código zero.
