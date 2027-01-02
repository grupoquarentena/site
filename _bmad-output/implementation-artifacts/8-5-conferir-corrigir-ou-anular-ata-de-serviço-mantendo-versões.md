---
title: 'Conferir, corrigir ou anular ata de serviço mantendo versões'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Uma conferência e uma retificação têm efeitos distintos no acervo.

**Approach:** Bloquear versão atual e registrar conferencia como ato associado ao conteúdo e PDF existentes. Para correcao ou anulacao exigir motivo, atualizar estado e projeção corrente, anexar snapshot e novo arquivo pendente na mesma transação.

## Boundaries & Constraints

**Always:** [Story 8.5](../planning-artifacts/epics/epic-08.md#story-8-5) e matriz RF. Dependências diretas: 8.4. **RF principais:** `RF-ATASERVICO-007`. RF-ATASERVICO-007 continua em 8.6 AC-01/03/04. Contratos: RNF-03–05/08/09, RB-04/22, CA-38, UX-DR48.

Exigir pessoa, trilha e capacidade vigente de 1.6 no backend e na tela. Alteração, evento, auditoria mínima e intenção outbox aplicável na mesma transação. HTTP externo só após commit. Aplicar política definida por classe a acesso, finalidade, retenção, custódia, chaves, expurgo e restore. Preservar NULL, datas civis em America/Bahia e instantes UTC. D1 (identidade da instalação e prova independente) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Usar início inclusivo 00:00 e fim exclusivo 00:00 do dia seguinte ao último dia, com seis meses e um ano civis.

**Never:** Não usar DELETE do Drive para representar anulação institucional; não criar aprovação extra. Não simular produtores ausentes, inferir identidade pelo Zoom ou fundir homônimos. Notificação somente se prevista e habilitada com transporte do Epic 4.

Parecer CONCERNS aceito, somente 1.1 autorizada. Esta Story segue em backlog e depende de autorização expressa do responsável.

Gate: Homologação pela Secretaria dos critérios de correção e retenção histórica — permanece aberto (aplica-se antes de retificar atas reais).

Gate: D7 — permanece aberto (aplica-se antes de habilitar exceção root pessoal de 1.12, temporária, justificada e auditada).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Conferência | Finalizada ou corrigida | Revisada com mesmo PDF | Recusar conteúdo alterado |
| Anulação | Motivo e versão atual | Novo PDF e original preservado | Retomar upload pendente |
| Corrida | Versão antiga ou anulada | Preservar histórico | Recusar transição |
| Mandato vencido | Sessão privada antiga | Nenhuma operação privilegiada | Negar sem revelar dados |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- sessão e identidade atuais. Verificar produtores indicados antes de implementar.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e estrutura inicial. Usar revisoes_ata_servico e arquivos de 8.4, sem migration.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de testes. Caminhos novos abaixo são propostas relativas às predecessoras.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Funcionalidades/Servico/FinalizacaoServico.php` -- Reutilizar geração de PDF e ArquivarAtaServico por nova revisão, mantendo conferência sem novo upload -- preservar reconciliação de 8.4.
- [ ] `app/Policies/RevisaoServicoPolicy.php` [novo] -- Definir capacidades para conferir, corrigir ou anular como SG ou root pessoal elevado válido e conferir permissão de PDF antigo -- revalidar mandato inclusive após sessão dormente.
- [ ] `app/Funcionalidades/Servico/RevisaoServico.php` [novo] -- Bloquear versão atual e registrar conferencia como ato associado ao conteúdo e PDF existentes. Para correcao ou anulacao exigir motivo, atualizar estado e projeção corrente, anexar snapshot e novo arquivo pendente na mesma transação. -- cumprir a matriz e auditar sem conteúdo pessoal.
- [ ] `app/Http/Controllers/RevisaoServicoController.php` [novo] -- Validar entrada, chamar Gate com a Policy e delegar ao domínio -- impedir alteração direta de campos protegidos.
- [ ] `app/Providers/AppServiceProvider.php` -- Registrar gates explícitos da Policy por ação -- compartilhar autorização com Blade.
- [ ] `routes/web.php` -- GET/PATCH /admin/servico/atas/{ata}/revisao sob auth e usuario.ativo nas rotas privadas, com CSRF nas mutações -- proteger acesso direto.
- [ ] `resources/views/servico/revisaoservico.blade.php` [novo] -- Estender layouts.base, renderizar ações permitidas, resultados e erros da matriz com foco e anúncio acessível -- permitir uso móvel e por teclado.
- [ ] `tests/Feature/RevisaoServicoTest.php` [novo] -- Usar fixtures sintéticas de SG vigente, expirado, CG, moderador e visitante. Testar cada linha da matriz isoladamente e os quatro AC por HTTP, incluindo sessão dormente, repetição, rollback e corrida em PostgreSQL -- demonstrar sucesso e negações sem vazamento.

**Acceptance Criteria:**
- **AC-01.** **Given** ata oficial existente e responsável autorizado; **When** conferir sem alterar conteúdo; **Then** registrar conferência distinguindo revisão de correção material, com autoria e instante.
- **AC-02.** **Given** correção autorizada com motivo ou anulação justificada por SG vigente/root pessoal elevado; **When** confirmar mudança; **Then** criar revisão imutável e nova versão documental/PDF privado correspondente à correção/anulação, mantendo versões, PDFs e motivos anteriores acessíveis ao autorizado. Conferência sem alteração registra seu ato sem recriar conteúdo. Nenhuma segunda aprovação é exigida; finalização/correção/anulação e outbox são transacionais, upload posterior aplica o mesmo mecanismo de reconciliação de 8.4.
- **AC-03.** **Given** versão desatualizada, conflito simultâneo ou upload incompleto; **When** corrigir/anular; **Then** bloquear sobrescrita ou inconsistência entre estado e arquivo, fornecendo retomada segura.
- **AC-04.** **Given** visitante ou servidor sem poder de retificação; **When** enviar PATCH ou tentar arquivo Drive anterior; **Then** negar mutação/leitura e não apagar original.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e acessos negados.
- `./scripts/testar.sh --postgres` -- integridade, rollback e concorrência passam em PostgreSQL real.
- `git diff --check` -- saída vazia e código zero.

Conferir manualmente em celular, teclado e leitor de tela os estados da matriz e a recuperação de falha. Mocks não comprovam homologação externa.
