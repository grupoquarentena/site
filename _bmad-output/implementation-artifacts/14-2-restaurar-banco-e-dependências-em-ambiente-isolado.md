---
title: 'Restaurar banco e dependências em ambiente isolado'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Como responsável técnico de recuperação,  quero ensaiar restore completo sem afetar produção,  para demonstrar possibilidade real de retomada.

**Approach:** Isolar rede, credenciais, workers, scheduler e webhooks antes de iniciar. Recusar alvo de origem, verificar manifesto, aplicar pg_restore em banco descartável e recuperar arquivos em volume separado. Invalidar sessões e tokens antigos, reaplicar expurgos e revogações independentes antes das consultas. Comparar contagens, amostras, hashes e indicadores recalculados. O objetivo é evitar replay e preservar o conjunto original para nova tentativa.

## Boundaries & Constraints

**Always:** [Story 14.2](../planning-artifacts/epics/epic-14.md#story-14-2) — `RF-BACKUP-002`. Contratos dos quatro ACs conforme [índice](../planning-artifacts/epics.md), PRD e UX — RNF-01/03–05/09/11/16, RB-06/17/18, CA-12, UX-DR49/52. Dependências diretas — 14.1; escopo de arquivos/chaves identificado.

Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog condicionado. Parecer CONCERNS aceito na Issue #36, somente 1.1 autorizada.

Gate: restore real por classe e custódia autorizada — permanece aberto (aplica-se antes de primeiro uso operacional e cada ampliação). Enquanto faltar prova, registrar “Pendente de homologação operacional”.
Gate: reconciliação externa e autorização de retomada — permanece aberto (aplica-se antes de reativar saídas produtivas).

- D1 — decidido em 30/12/2026 (Issue #36). Prova institucional independente do solicitante e do banco restaurável. Restore conserva consumo do bootstrap e fork exige nova identidade.
- D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia, incluir 00:00 inicial e excluir 00:00 do dia posterior à data final inclusiva. Converter limites para UTC e calcular seis meses ou um ano no calendário civil.
- Política definida por classe — aplicar finalidade, acesso, retenção, custódia, chaves, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- Verificar autoridade técnica e ACL antes da execução. Na aplicação, revalidar mandato e Policy do produtor no backend e na tela, inclusive filtros e exportações. Root apenas pessoal, elevado, justificado, temporário e auditado.

**Never:** Inclui dependências necessárias ao dado; snapshots/migrations não comprovam restore operacional. Não versionar dados, dumps ou segredos, revelar PII em diagnóstico ou cruzar Kit e tesouraria. Não inferir pessoas pelo Zoom nem unir homônimos. Quando houver mutação de domínio, manter evento, auditoria e intenção outbox na mesma transação, sem HTTP externo antes do commit.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Cópia íntegra | PDF e campo sintético cifrado | Abrir e decifrar com Policy vigente | Negar sessão revogada |
| Dependência ausente | Chave, versão ou arquivo inválido | Identificar parcela afetada | Não emitir PASS global |
| Cópia antiga | Job já enviado e bootstrap consumido | Saídas e bootstrap bloqueados | Exigir reconciliação independente |

</frozen-after-approval>

## Code Map

- `scripts/backup.sh` -- referências de integração. Scripts de Stories anteriores dependem da entrega do produtor.
- `database/schema/pgsql-schema.sql` e `app/Models/Usuario.php` -- conferir pessoas, usuarios.pessoa_id obrigatório e único, sessions e jobs no snapshot. Sem nova tabela, coluna, migration ou Model.
- `routes/web.php` e `resources/views/inicio.blade.php` -- / público e /admin protegido por auth e usuario.ativo. Sem nova rota, view ou Policy nesta entrega.
- `tests/Feature/AmbienteTest.php` -- padrão de testes de ambiente e processos na suíte Feature.

## Tasks & Acceptance

**Execution:**

- [ ] `scripts/restaurar.sh` [novo] -- Isolar rede, credenciais, workers, scheduler e webhooks antes de iniciar. Recusar alvo de origem, verificar manifesto, aplicar pg_restore em banco descartável e recuperar arquivos em volume separado. Invalidar sessões e tokens antigos, reaplicar expurgos e revogações independentes antes das consultas. Comparar contagens, amostras, hashes e indicadores recalculados -- evitar replay e preservar o conjunto original para nova tentativa.
- [ ] `README.md` -- documentar pré-requisitos, execução de restaurar.sh, saída, falhas e retorno seguro sem segredos -- permitir repetição por outro responsável
- [ ] `tests/Feature/RestauracaoIsoladaTest.php` [novo] -- exercitar cada linha da matriz com fixtures sintéticas, caso autorizado e negativa de acesso, sem rede real -- detectar regressões e vazamento em erros.
- [ ] `CHANGELOG.md` -- resumir a capacidade efetivamente entregue -- manter histórico único.

**Acceptance Criteria:**

- **AC-01.** **Given** conjunto de backup íntegro, ambiente isolado e custódia autorizada das chaves; **When** restaurar PostgreSQL, arquivos/documentos e dependências do manifesto; **Then** conferir contagens/amostras/hashes, abrir documento recuperado e decifrar dado sintético sob Policy autorizada, sem alterar origem nem revelar chaves. Reaplicar revogações/expurgos e política por classe antes de disponibilizar consultas; restore não ressuscita PII descartada, sessões privilegiadas ou bootstrap consumido.
- **AC-02.** **Given** chave ausente, arquivo externo faltante ou versão incompatível; **When** validar restore; **Then** indicar escopo não recuperado, sem declarar resultado PASS parcial como completo.
- **AC-03.** **Given** fork ou ambiente restaurado, inclusive backup anterior a efeitos externos já realizados; **When** inicializar serviços; **Then** manter workers de saída, rotinas, webhooks públicos e credenciais da origem desabilitados/quarentenados. Antes da retomada produtiva especificamente autorizada, reconciliar efeitos externos posteriores ao ponto do backup contra evidência confiável do provedor/registro independente; resultado não comprovável permanece bloqueado para intervenção. Restaurar marcas locais antigas não autoriza reenviar mensagem, duplicar movimento ou reabrir obrigação já satisfeita.
- **AC-04.** **Given** restauração repetida ou falha intermediária; **When** retomar ensaio; **Then** preservar registro da execução e caminho reversível sem apagar backup comprovado.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde, incluindo RestauracaoIsoladaTest.
- `./scripts/testar.sh --postgres` -- suíte verde no PostgreSQL de teste isolado, sem tocar a origem.
- `git diff --check` -- saída vazia e código zero.

**Ensaio complementar:** Interromper e repetir com novo destino, conferir origem intacta e histórico das tentativas. Simular pagamento confirmado após o corte, PII expurgada e sessão dormente. Exigir zero reenvios e bloquear retomada sem prova do provedor ou registro independente. Registrar resultado sanitizado. Simulações não substituem prova operacional nem homologação de provedor.
