---
title: 'Preservar exportações e arquivos antes de cada lote de migração'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Como responsável pela migração autorizada,  quero criar snapshot recuperável do acervo envolvido,  para possibilitar comparação e retorno antes de virada.

**Approach:** Inventariar originais, exportações, destino e dados importados por lote e fonte. Associar hashes, proveniência, classes e versões das chaves. Reutilizar cópia e restore para conferir amostra e registrar diferenças no procedimento de reconciliação offline. O objetivo é condicionar cada virada à prova do escopo correspondente.

## Boundaries & Constraints

**Always:** [Story 14.3](../planning-artifacts/epics/epic-14.md#story-14-3) — `RF-BACKUP-003`. Contratos dos quatro ACs conforme [índice](../planning-artifacts/epics.md), PRD e UX — RNF-03–05/11/12/16, RB-12/17, CA-12/14/17, UX-DR50/63. Dependências diretas — 14.1/14.2, fontes autorizadas conforme Epic 3.

Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog condicionado. Parecer CONCERNS aceito na Issue #36, somente 1.1 autorizada.

Gate: parâmetros 03/09/11, direitos, tolerâncias e autorização institucional por fonte e lote — permanece aberto (aplica-se antes de pré-carga e cutover afetados). Enquanto faltar prova, registrar “Pendente de homologação operacional”.
Gate: E2-K — permanece aberto (aplica-se antes de tratar original misto ou texto livre de ata com PII).

- D1 — decidido em 30/12/2026 (Issue #36). Prova institucional independente do solicitante e do banco restaurável. Restore conserva consumo do bootstrap e fork exige nova identidade.
- D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia, incluir 00:00 inicial e excluir 00:00 do dia posterior à data final inclusiva. Converter limites para UTC e calcular seis meses ou um ano no calendário civil.
- Política definida por classe — aplicar finalidade, acesso, retenção, custódia, chaves, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- Verificar autoridade técnica e ACL antes da execução. Na aplicação, revalidar mandato e Policy do produtor no backend e na tela, inclusive filtros e exportações. Root apenas pessoal, elevado, justificado, temporário e auditado.

**Never:** Não executar migração operacional nesta Story; entregar contrato e prova de recuperação por escopo. Não versionar dados, dumps ou segredos, revelar PII em diagnóstico ou cruzar Kit e tesouraria. Não inferir pessoas pelo Zoom nem unir homônimos. Quando houver mutação de domínio, manter evento, auditoria e intenção outbox na mesma transação, sem HTTP externo antes do commit.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Lote autorizado | CSV e PDF sintéticos | Amostra recuperada e conciliada | Bloquear divergência |
| Lote ampliado | Kit sem chave ou PDF ausente | Preservação parcial indicada | Suspender lote afetado |
| Retorno | Carga interrompida em ensaio | Comparar origem e destino | Manter diferenças pendentes |

</frozen-after-approval>

## Code Map

- `scripts/backup.sh` e `scripts/restaurar.sh` -- referências de integração. Scripts de Stories anteriores dependem da entrega do produtor.
- `database/schema/pgsql-schema.sql` e `app/Models/Usuario.php` -- conferir pessoas, usuarios.pessoa_id obrigatório e único, sessions e jobs no snapshot. Sem nova tabela, coluna, migration ou Model.
- `routes/web.php` e `resources/views/inicio.blade.php` -- / público e /admin protegido por auth e usuario.ativo. Sem nova rota, view ou Policy nesta entrega.
- `tests/Feature/AmbienteTest.php` -- padrão de testes de ambiente e processos na suíte Feature.

## Tasks & Acceptance

**Execution:**

- [ ] `scripts/preservar-lote.sh` [novo] -- Inventariar originais, exportações, destino e dados importados por lote e fonte. Associar hashes, proveniência, classes e versões das chaves. Reutilizar cópia e restore para conferir amostra e registrar diferenças no procedimento de reconciliação offline -- condicionar cada virada à prova do escopo correspondente.
- [ ] `README.md` -- documentar pré-requisitos, execução de preservar-lote.sh, saída, falhas e retorno seguro sem segredos -- permitir repetição por outro responsável
- [ ] `tests/Feature/PreservacaoLoteTest.php` [novo] -- exercitar cada linha da matriz com fixtures sintéticas, caso autorizado e negativa de acesso, sem rede real -- detectar regressões e vazamento em erros.
- [ ] `CHANGELOG.md` -- resumir a capacidade efetivamente entregue -- manter histórico único.

**Acceptance Criteria:**

- **AC-01.** **Given** fonte legada e destino de lote definidos; **When** autorizar etapa pré-carga; **Then** exigir backup dos dados importados e originais com hash/escopo/proveniência e restore de amostra.
- **AC-02.** **Given** backup incompleto ou arquivo histórico indisponível; **When** tentar liberar carga/cutover; **Then** bloquear lote afetado, sem alegar preservação integral.
- **AC-03.** **Given** novo lote acrescenta PDFs/Kit/chaves; **When** ampliar snapshot; **Then** incluir componentes novos e acesso segregado conforme a classe, sem copiar ao repositório.
- **AC-04.** **Given** falha na carga ou rollback solicitado; **When** restaurar ensaio do conjunto; **Then** provar recuperabilidade e reconciliar estado de origem/destino sem perda silenciosa.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde, incluindo PreservacaoLoteTest.
- `./scripts/testar.sh --postgres` -- suíte verde no PostgreSQL de teste isolado, sem tocar a origem.
- `git diff --check` -- saída vazia e código zero.

**Ensaio complementar:** Repetir com arquivo modificado depois do inventário, homônimos, NULL e zero distintos e valor decimal. Negar leitura de Kit por tesouraria e carga sem autorização. Manter IA apenas assistiva e decisão humana. Registrar resultado sanitizado. Simulações não substituem prova operacional nem homologação de provedor.
