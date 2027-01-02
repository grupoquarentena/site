---
title: 'Corrigir, categorizar, estornar e excluir logicamente lançamento'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Uma retificação pode apagar a origem ou compensar duas vezes o mesmo fato.

**Approach:** Serializar mudanças pela cadeia econômica e versionar cada ato autorizado.

## Boundaries & Constraints

**Always:** 7.1 e 7.2, com 7.3 para origem ASAAS. Confirmar produtores reais da fundação, autorização por designação vigente e trilha restrita. Aplicar a mesma Policy a filtros e exportações. Para mutações, revalidar sob transação e incluir alteração, auditoria e eventual intenção outbox no commit. HTTP externo só depois. Preservar NULL, decimais exatos e dados mínimos por classe.

**Never:** Não lançar pela ata, inventar usuário técnico, herdar permissão de administração ou criar aprovação financeira. Não criar aprovação financeira intermediária; saldo correto deriva dos fatos efetivos. Root somente em sessão pessoal elevada, temporal, justificada e auditada.

[Story 7.4 e matriz](../planning-artifacts/epics/epic-07.md#story-7-4) · [Índice](../planning-artifacts/epics.md) · [Contexto](epic-7-context.md)

- RF principais e compartilhados por critério — RF-TESOURARIA-005 AC-01 · RF-AUTOMACOES-025 AC-01–04 · RF-TESOURARIA-007 AC-01–04 · RF-TESOURARIA-008 AC-01–04 · RF-TESOURARIA-017 AC-01–04.
- Contratos AC-01–04 — RNF-03–05/08/09, RB-08/17/19, CA-21/28, UX-DR22/37.
- Backlog condicionado. Parecer CONCERNS aceito, só 1.1 autorizada. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story).
- Gate: Homologação das convenções de ajuste e da aplicação da guarda de trilhas e valores — permanece aberto (aplica-se antes de ajustes reais).
- Gate: recuperação testada e aceite por origem — permanece aberto (aplica-se antes de produção). Sem homologação, usar “Operação real indisponível” na capacidade afetada.
- Gate: D7 — permanece aberto (aplica-se antes de habilitar a exceção root). D3–D6, continuidade administrativa e E2-K seguem abertos nos respectivos consumidores.
- D1, prova independente e identidade da instalação — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia converter para UTC desde 00:00 inclusivo até 00:00 exclusivo do dia seguinte ao fim inclusivo. Seis meses e um ano seguem calendário civil.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Correção | Entrada 40,00 passa a 35,00 | Delta de −5,00 e histórico | Recusar sem motivo |
| Estorno | Estornar 35,00 e tentar excluir | Uma compensação | Recusar transição incompatível |
| Concorrência | Dois editores na mesma versão | Uma alteração | Informar conflito e recarregar |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão e vínculo pessoal da base, insuficientes para autorizar Tesouraria.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- infraestrutura atual sem livro financeiro.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e exemplos de sessão inativada.
- `app/Funcionalidades/Identidade/Capacidades.php` e `app/Funcionalidades/Identidade/RegistrarAuditoria.php` -- produtores previstos do Epic 1. Confirmar caminhos entregues antes de integrar.
- `app/Funcionalidades/Tesouraria/AjustarLancamento.php` [novo] -- Serializar mudanças pela cadeia econômica e versionar cada ato autorizado. Reutilizar app/Funcionalidades/Tesouraria/Livro.php e modelos de 7.1.

## Tasks & Acceptance

**Execution:**

- [ ] `database/migrations/2026_12_30_000004_tesouraria_4.php` [novo] -- Adicionar a lancamentos_financeiros versao, corrigido_por FK usuarios anulável e excluido_em timestamptz anulável. Restringir status a efetivo, estornado ou excluído logicamente. Vincular versões e motivo em auditorias pelo ID estável -- garantir integridade no PostgreSQL
- [ ] `app/Models/LancamentoFinanceiro.php` -- Mapear os campos e relacionamentos adicionados sem aceitar autoria ou estado do cliente -- proteger origem
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar extensões de colunas e restrições propostas com o modelo aprovado antes da migration -- evitar divergência estrutural
- [ ] `database/schema/pgsql-schema.sql` -- Executar ./scripts/banco-atualizar.sh e revisar snapshot junto com `docs/banco/db.md`, atualizando dicionário, índices e classificação -- manter restauração e documentação alinhadas
- [ ] `app/Funcionalidades/Tesouraria/AjustarLancamento.php` [novo] -- autorizar ajustar por operação, bloquear cadeia e validar versão, motivo e transição. Registrar snapshots na auditoria, recomputar contas anterior e nova e preservar chave original mesmo se mudar tipo. Invalidar consultas afetadas após commit -- cumprir os cenários da matriz
- [ ] `app/Policies/TesourariaPolicy.php` -- Implementar a regra de acesso descrita acima e aplicá-la no servidor e Blade, rechecando vigência no ato -- impedir acesso direto indevido
- [ ] `routes/web.php` -- Registrar GET e PATCH /admin/tesouraria/lancamentos/{lancamento} e POST no mesmo caminho com /estorno ou /exclusao. Usar auth e usuario.ativo apenas no grupo administrativo -- separar superfícies
- [ ] `app/Http/Controllers/AjustarLancamentoController.php` [novo] -- Validar entrada, chamar autorização e domínio, retornar somente a projeção permitida -- evitar serialização direta do modelo
- [ ] `resources/views/tesouraria/corrigir.blade.php` [novo] -- Usar layouts.base, rótulos, foco e feedback acessíveis no celular e teclado. Confirmar motivo, impacto e versão antes de enviar com CSRF -- facilitar conferência com leitor de tela
- [ ] `tests/Feature/AjustarLancamentoTest.php` [novo] -- Testar cada linha da matriz e AC com fixtures sintéticas, inclusive corrida com revogação, estorno seguido de replay e original intacto. Verificar URL privada com visitante, CG/SG, Kit e sessão dormente revogada frente ao Tesoureiro vigente -- provar positivos e negativos em PostgreSQL real

**Acceptance Criteria:**

**AC-01.** **Given** lançamento efetivo existente e Tesoureiro autorizado; **When** corrigir campos contábeis permitidos, inclusive valor/data/conta/tipo/descrição/categoria, com justificativa e versão esperada; **Then** validar invariantes e versionar antes/depois, origem, autor e impacto no saldo/projeções sem modificar evento bruto ASAAS. Reprocessar o evento original não sobrescreve a correção nem reabre efeito já satisfeito; conflito exige reconciliação pelo Tesoureiro.

**AC-02.** **Given** lançamento equivocadamente duplicado ou estorno autorizado; **When** aplicar ajuste ou exclusão lógica; **Then** registrar efeito corretivo único com justificativa, valores antes/depois e impacto no saldo, sem DELETE físico. Estornar e depois excluir logicamente não compensa duas vezes o mesmo movimento; rejeitar transição incompatível e preservar origem/evento e cadeia das correções. Reversão posterior é outro ato autorizado/rastreável, nunca edição da evidência original.

**AC-03.** **Given** duas correções concorrentes ou cancelamento de mandato; **When** confirmar mudança; **Then** revalidar versão/Policy na transação e recusar sobrescrita silenciosa.

**AC-04.** **Given** administrador geral, Kit ou usuário sem mandato; **When** acessar edição/exclusão por URL/API; **Then** negar acesso ordinário, preservando apenas exceção root pessoal auditada.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` -- migration aplicada em ambiente isolado e snapshot conferido com o dicionário.
- `./scripts/testar.sh` -- suíte Feature verde incluindo AjustarLancamentoTest e regressões de sessão.
- `./scripts/testar.sh --postgres` -- matriz e AC-01–04 passam no PostgreSQL real com valores exatos e sem efeito duplicado.
- `git diff --check` -- saída vazia e código zero.
