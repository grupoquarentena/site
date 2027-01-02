---
title: 'Efetivar entrada ou saída manual e reserva prudente'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** A reserva pode não receber webhook e exige registro pessoal imediato.

**Approach:** Salvar um fato por intenção confirmada e projetar a reserva pela conta e finalidade.

## Boundaries & Constraints

**Always:** 7.1. Confirmar produtores reais da fundação, autorização por designação vigente e trilha restrita. Aplicar a mesma Policy a filtros e exportações. Para mutações, revalidar sob transação e incluir alteração, auditoria e eventual intenção outbox no commit. HTTP externo só depois. Preservar NULL, decimais exatos e dados mínimos por classe.

**Never:** Não lançar pela ata, inventar usuário técnico, herdar permissão de administração ou criar aprovação financeira. Não criar etapa de conferência obrigatória nem duplicar a contabilidade pelo valor declarado da ata. Root somente em sessão pessoal elevada, temporal, justificada e auditada.

[Story 7.2 e matriz](../planning-artifacts/epics/epic-07.md#story-7-2) · [Índice](../planning-artifacts/epics.md) · [Contexto](epic-7-context.md)

- RF principais e compartilhados por critério — RF-TESOURARIA-004 AC-01/04 · RF-TESOURARIA-005 AC-01 · RF-TESOURARIA-009 AC-01–04 · RF-TESOURARIA-010 AC-01–04 · RF-TESOURARIA-016 AC-01–04 · RF-AUTOMACOES-025 AC-01–04.
- Contratos AC-01–04 — RNF-03–05/08/09, RB-08/17/19, CA-21, UX-DR22/37.
- Backlog condicionado. Parecer CONCERNS aceito, só 1.1 autorizada. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story).
- Gate: Parâmetro 07 e restore financeiro — permanece aberto (aplica-se antes de dados reais).
- Gate: recuperação testada e aceite por origem — permanece aberto (aplica-se antes de produção). Sem homologação, usar “Operação real indisponível” na capacidade afetada.
- Gate: D7 — permanece aberto (aplica-se antes de habilitar a exceção root). D3–D6, continuidade administrativa e E2-K seguem abertos nos respectivos consumidores.
- D1, prova independente e identidade da instalação — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia converter para UTC desde 00:00 inclusivo até 00:00 exclusivo do dia seguinte ao fim inclusivo. Seis meses e um ano seguem calendário civil.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Reserva | Entrada 30,00 e saída 4,00 | Variação de 26,00 uma vez | Recusar categoria incompatível |
| Replay | Mesma chave após perda da resposta | Mesmo recibo | Recusar conteúdo divergente |
| Sessão aberta | Mandato vencido ou valor negativo | Saldo intacto | Negar antes de gravar |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão e vínculo pessoal da base, insuficientes para autorizar Tesouraria.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- infraestrutura atual sem livro financeiro.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e exemplos de sessão inativada.
- `app/Funcionalidades/Identidade/Capacidades.php` e `app/Funcionalidades/Identidade/RegistrarAuditoria.php` -- produtores previstos do Epic 1. Confirmar caminhos entregues antes de integrar.
- `app/Funcionalidades/Tesouraria/MovimentoManual.php` [novo] -- Salvar um fato por intenção confirmada e projetar a reserva pela conta e finalidade. Reutilizar app/Funcionalidades/Tesouraria/Livro.php e modelos de 7.1.

## Tasks & Acceptance

**Execution:**

- [ ] `database/migrations/2026_12_30_000002_tesouraria_2.php` [novo] -- Adicionar a lancamentos_financeiros autor_id FK usuarios, chave_manual e finalidade, exigir autor e chave para manual e UNIQUE(autor_id, chave_manual). Permitir origem técnica sem autor humano -- garantir integridade no PostgreSQL
- [ ] `app/Models/LancamentoFinanceiro.php` -- Mapear os campos e relacionamentos adicionados sem aceitar autoria ou estado do cliente -- proteger origem
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar extensões de colunas e restrições propostas com o modelo aprovado antes da migration -- evitar divergência estrutural
- [ ] `database/schema/pgsql-schema.sql` -- Executar ./scripts/banco-atualizar.sh e revisar snapshot junto com `docs/banco/db.md`, atualizando dicionário, índices e classificação -- manter restauração e documentação alinhadas
- [ ] `app/Funcionalidades/Tesouraria/MovimentoManual.php` [novo] -- autorizar lancarManual, conferir conta ativa, finalidade da reserva, natureza e precisão, manter chave no reenvio e comparar conteúdo após conflito único, devolver recibo original somente para o mesmo autor e intenção -- cumprir os cenários da matriz
- [ ] `app/Policies/TesourariaPolicy.php` -- Implementar a regra de acesso descrita acima e aplicá-la no servidor e Blade, rechecando vigência no ato -- impedir acesso direto indevido
- [ ] `routes/web.php` -- Registrar GET e POST /admin/tesouraria/movimentos. Usar auth e usuario.ativo apenas no grupo administrativo -- separar superfícies
- [ ] `app/Http/Controllers/MovimentoManualController.php` [novo] -- Validar entrada, chamar autorização e domínio, retornar somente a projeção permitida -- evitar serialização direta do modelo
- [ ] `resources/views/tesouraria/efetivar.blade.php` [novo] -- Usar layouts.base, rótulos, foco e feedback acessíveis no celular e teclado. Explicar efeito imediato e manter chave no formulário protegido por CSRF -- facilitar conferência com leitor de tela
- [ ] `tests/Feature/MovimentoManualTest.php` [novo] -- Testar cada linha da matriz e AC com fixtures sintéticas, inclusive duplo clique concorrente e falha antes e depois do commit. Verificar URL privada com visitante, CG/SG, Kit e sessão dormente revogada frente ao Tesoureiro vigente -- provar positivos e negativos em PostgreSQL real

**Acceptance Criteria:**

**AC-01.** **Given** Tesoureiro ativo informa data, natureza, valor positivo decimal, categoria e descrição; **When** confirmar salvar; **Then** criar lançamento efetivo e auditoria na mesma transação; saldo considera o movimento imediatamente, sem rascunho ou segunda aprovação.

**AC-02.** **Given** registro de reserva prudente autorizado; **When** lançar entrada/saída vinculada à finalidade; **Then** preservar trilha e calcular projeção da reserva sem somar valores duas vezes.

**AC-03.** **Given** duplo clique/repetição da requisição ou falha depois de escrever; **When** repetir idempotency key; **Then** retornar mesmo lançamento/recibo sem criar segundo efeito no saldo.

**AC-04.** **Given** CG/SG ou mandato expirado; valor zero/negativo indevido; **When** tentar salvar; **Then** negar mutação e preservar livro anterior; nenhuma aprovação inventada em nome da Mesa.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` -- migration aplicada em ambiente isolado e snapshot conferido com o dicionário.
- `./scripts/testar.sh` -- suíte Feature verde incluindo MovimentoManualTest e regressões de sessão.
- `./scripts/testar.sh --postgres` -- matriz e AC-01–04 passam no PostgreSQL real com valores exatos e sem efeito duplicado.
- `git diff --check` -- saída vazia e código zero.
