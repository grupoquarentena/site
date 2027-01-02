---
title: 'Publicar orientação operacional curta e administração segura'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Como servidor voluntário ou gestor autorizado,  quero realizar tarefa e recuperação cotidiana por documentação clara,  para reduzir dependência de conhecimento individual.

**Approach:** Organizar guias por audiência com entrada, passos, confirmação, erros e retomada. Conferir painel, atas regular e de serviço, encargos, relatórios, Kit, tesouraria e comandos a cada entrega. Separar pessoas, usuários, permissões, auditoria, correções e revisão institucional da CLI de migração. O objetivo é orientar apenas tarefas disponíveis sem criar menu de lotes.

## Boundaries & Constraints

**Always:** [Story 14.5](../planning-artifacts/epics/epic-14.md#story-14-5) — `RF-BACKUP-005`, `RF-DOCUMENTACAO-001`, `RF-DOCUMENTACAO-002`, `RF-DOCUMENTACAO-003`. Contratos dos quatro ACs conforme [índice](../planning-artifacts/epics.md), PRD e UX — RNF-06/13/16, RB-13/17, CA-13, UX-DR25/49/51/53. Dependências diretas — fluxos efetivamente existentes por Epic, não documentação antecipatória fictícia.

Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog condicionado. Parecer CONCERNS aceito na Issue #36, somente 1.1 autorizada.

Gate: treinamento observado por servidor leigo elegível — permanece aberto (aplica-se antes de aceite de cada fluxo publicado). Enquanto faltar prova, registrar “Pendente de homologação operacional”.
Gate: D3–D7 e continuidade administrativa — permanece aberto (aplica-se antes de orientar os respectivos fluxos de credenciais, titularidade, destituição, delegação e contingência).

- D1 — decidido em 30/12/2026 (Issue #36). Prova institucional independente do solicitante e do banco restaurável. Restore conserva consumo do bootstrap e fork exige nova identidade.
- D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia, incluir 00:00 inicial e excluir 00:00 do dia posterior à data final inclusiva. Converter limites para UTC e calcular seis meses ou um ano no calendário civil.
- Política definida por classe — aplicar finalidade, acesso, retenção, custódia, chaves, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- Verificar autoridade técnica e ACL antes da execução. Na aplicação, revalidar mandato e Policy do produtor no backend e na tela, inclusive filtros e exportações. Root apenas pessoal, elevado, justificado, temporário e auditado.

**Never:** Manual vivo por fluxo, sem arquivo histórico duplicado por alteração menor. Não versionar dados, dumps ou segredos, revelar PII em diagnóstico ou cruzar Kit e tesouraria. Não inferir pessoas pelo Zoom nem unir homônimos. Quando houver mutação de domínio, manter evento, auditoria e intenção outbox na mesma transação, sem HTTP externo antes do commit.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Primeiro acesso | Servidor com encargo vigente | Guia conduz à tarefa real | Explicar correção e retomada |
| Sessão expirada | Usuário sem capacidade | Orientar novo acesso ou explicar 403 | Ocultar conteúdo privado |
| Integração desligada | Função indisponível | Exibir “Indisponível nesta instalação” | Não sugerir ação fictícia |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `resources/views/admin/inicio.blade.php` e `tests/Feature/AutenticacaoTest.php` -- referências de integração. Scripts de Stories anteriores dependem da entrega do produtor.
- `database/schema/pgsql-schema.sql` e `app/Models/Usuario.php` -- conferir pessoas, usuarios.pessoa_id obrigatório e único, sessions e jobs no snapshot. Sem nova tabela, coluna, migration ou Model.
- `routes/web.php` e `resources/views/inicio.blade.php` -- / público e /admin protegido por auth e usuario.ativo. Sem nova rota, view ou Policy nesta entrega.
- `tests/Feature/AmbienteTest.php` -- padrão de testes de ambiente e processos na suíte Feature.

## Tasks & Acceptance

**Execution:**

- [ ] `README.md` -- Organizar guias por audiência com entrada, passos, confirmação, erros e retomada. Conferir painel, atas regular e de serviço, encargos, relatórios, Kit, tesouraria e comandos a cada entrega. Separar pessoas, usuários, permissões, auditoria, correções e revisão institucional da CLI de migração -- orientar apenas tarefas disponíveis sem criar menu de lotes.
- [ ] `tests/Feature/OrientacaoOperacionalTest.php` [novo] -- exercitar cada linha da matriz com fixtures sintéticas, caso autorizado e negativa de acesso, sem rede real -- detectar regressões e vazamento em erros.
- [ ] `CHANGELOG.md` -- resumir a capacidade efetivamente entregue -- manter histórico único.

**Acceptance Criteria:**

- **AC-01.** **Given** servidor novo precisa usar painel, ata regular/de serviço, serviço/encargos, relatórios, Kit, tesouraria ou comandos conforme função; **When** abrir guia contextual; **Then** ver passos e telas reais por audiência, com erro/retomada e acessibilidade no celular, cobrindo todos os módulos entregues sem antecipar fluxo fictício.
- **AC-02.** **Given** gestor precisa administrar pessoas, mandatos, auditoria, migração autorizada e correções; **When** abrir documentação administrativa; **Then** receber política de acesso, gates e procedimento sem segredos ou dados privados em capturas; distinguir revisão institucional e operação CLI extraordinária de migração, sem criar tela de lotes.
- **AC-03.** **Given** módulo ainda não implementado ou integração desabilitada; **When** consultar guia; **Then** declarar pendência/inaplicabilidade sem instruir ação que não existe.
- **AC-04.** **Given** servidor leigo elegível executa tarefa observada apenas com o material publicado; **When** seguir roteiro; **Then** registrar resultado e corrigir lacunas de orientação, repetindo o ensaio afetado antes do aceite. Existência do texto ou ajuda oral do autor não comprova treinamento; evidência fica no registro operacional existente, não relatório permanente paralelo.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde, incluindo OrientacaoOperacionalTest.
- `./scripts/testar.sh --postgres` -- suíte verde no PostgreSQL de teste isolado, sem tocar a origem.
- `git diff --check` -- saída vazia e código zero.

**Ensaio complementar:** Comparar links e instruções com rotas reais, GET /admin como visitante e usuário ativo, revogar mandato durante a sessão e negar a operação protegida. Observar interrupção, retomada e correção sem ajuda oral a 360/375/768/1024/1440 px, zoom 200%, sem JS, teclado, foco, contraste AA e leitor. Registrar no controle operacional existente e repetir após corrigir. Registrar resultado sanitizado. Simulações não substituem prova operacional nem homologação de provedor.
