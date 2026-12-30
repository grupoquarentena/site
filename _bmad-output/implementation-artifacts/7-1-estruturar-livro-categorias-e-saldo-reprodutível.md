---
title: 'Estruturar livro, categorias e saldo reprodutível'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Falta uma base conferível para consultar saldos sem planilhas.

**Approach:** Vincular abertura auditada à conta e consultar movimentos em ordem de ocorrido_em e id.

## Boundaries & Constraints

**Always:** 1.6 Policy Tesoureiro/trilha; BASE. Confirmar produtores reais da fundação, autorização por designação vigente e trilha restrita. Aplicar a mesma Policy a filtros e exportações. Para mutações, revalidar sob transação e incluir alteração, auditoria e eventual intenção outbox no commit. HTTP externo só depois. Preservar NULL, decimais exatos e dados mínimos por classe.

**Never:** Não lançar pela ata, inventar usuário técnico, herdar permissão de administração ou criar aprovação financeira. Livro autoritativo PostgreSQL; dados da 7ª Tradição de ata são declarativos e não lançamentos. Root somente em sessão pessoal elevada, temporal, justificada e auditada.

[Story 7.1 e matriz](../planning-artifacts/epics/epic-07.md#story-7-1) · [Índice](../planning-artifacts/epics.md) · [Contexto](epic-7-context.md)

- RF principais e compartilhados por critério — RF-TESOURARIA-004 AC-01 · RF-TESOURARIA-005 AC-02 · RF-TESOURARIA-006 AC-01–04 · RF-TESOURARIA-011 AC-01–04.
- Contratos AC-01–04 — RNF-03–06, RB-08/17/19, CA-05/21, UX-DR37.
- Backlog condicionado. Parecer CONCERNS aceito, só 1.1 autorizada. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story).
- Gate: Parâmetro 07, contas, categorias, regras e abertura conferida — permanece aberto (aplica-se antes de efeito real).
- Gate: recuperação testada e aceite por origem — permanece aberto (aplica-se antes de produção). Sem homologação, usar “Operação real indisponível” na capacidade afetada.
- Gate: D7 — permanece aberto (aplica-se antes de habilitar a exceção root). D3–D6, continuidade administrativa e E2-K seguem abertos nos respectivos consumidores.
- D1, prova independente e identidade da instalação — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia converter para UTC desde 00:00 inclusivo até 00:00 exclusivo do dia seguinte ao fim inclusivo. Seis meses e um ano seguem calendário civil.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Abertura | 100,00 sem movimentos | 100,00 | Recusar origem ausente |
| Janela | Entrada anterior 20,00 e saída atual 5,00 | 115,00 com abertura de 100,00 | Não zerar anterior |
| Conflito | Versão antiga ou trilha indisponível | Catálogo intacto | Reverter e informar falha |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão e vínculo pessoal da base, insuficientes para autorizar Tesouraria.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- infraestrutura atual sem livro financeiro.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e exemplos de sessão inativada.
- `app/Funcionalidades/Identidade/Capacidades.php` e `app/Funcionalidades/Identidade/RegistrarAuditoria.php` -- produtores previstos do Epic 1. Confirmar caminhos entregues antes de integrar.
- `app/Funcionalidades/Tesouraria/Livro.php` [novo] -- Vincular abertura auditada à conta e consultar movimentos em ordem de ocorrido_em e id.

## Tasks & Acceptance

**Execution:**

- [ ] `database/migrations/2026_12_30_000001_tesouraria_1.php` [novo] -- Criar contas_financeiras (nome único, tipo corrente/reserva, ativa, saldo_inicial numeric(14,2), data_referencia date, origem_abertura, versao), categorias_financeiras (nome único, natureza entrada/saída/ambos, publicavel, versao) e lancamentos_financeiros (conta_id e categoria_id FK, tipo, valor numeric(14,2) CHECK > 0, ocorrido_em timestamptz, descricao text obrigatória, status, origem, chave_efeito única anulável). Usar id bigint PK em cada tabela -- garantir integridade no PostgreSQL
- [ ] `app/Models/ContaFinanceira.php` [novo] -- Mapear tabela explícita, casts decimais e temporais cabíveis e restringir atribuição e serialização -- preservar precisão e sigilo
- [ ] `app/Models/CategoriaFinanceira.php` [novo] -- Mapear tabela explícita, casts decimais e temporais cabíveis e restringir atribuição e serialização -- preservar precisão e sigilo
- [ ] `app/Models/LancamentoFinanceiro.php` [novo] -- Mapear tabela explícita, casts decimais e temporais cabíveis e restringir atribuição e serialização -- preservar precisão e sigilo
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar extensões de colunas e restrições propostas com o modelo aprovado antes da migration -- evitar divergência estrutural
- [ ] `database/schema/pgsql-schema.sql` -- Executar ./scripts/banco-atualizar.sh e revisar snapshot junto com `docs/banco/db.md`, atualizando dicionário, índices e classificação -- manter restauração e documentação alinhadas
- [ ] `app/Funcionalidades/Tesouraria/Livro.php` [novo] -- autorizar consultarLivro e gerirCatalogo, validar natureza, descrição não vazia e versão sob bloqueio, auditar abertura e alterações, calcular geral e recortes sem replicar abertura por categoria -- cumprir os cenários da matriz
- [ ] `app/Policies/TesourariaPolicy.php` [novo] -- Implementar a regra de acesso descrita acima e aplicá-la no servidor e Blade, rechecando vigência no ato -- impedir acesso direto indevido
- [ ] `app/Providers/AppServiceProvider.php` -- Registrar Gates explícitos apontando para a Policy financeira, usar a Policy diretamente para novos métodos posteriores -- evitar inferência por nome do modelo
- [ ] `routes/web.php` -- Registrar GET /admin/tesouraria e POST /admin/tesouraria/contas, POST e PATCH /admin/tesouraria/categorias (PATCH com /{categoria}). Usar auth e usuario.ativo apenas no grupo administrativo -- separar superfícies
- [ ] `app/Http/Controllers/LivroController.php` [novo] -- Validar entrada, chamar autorização e domínio, retornar somente a projeção permitida -- evitar serialização direta do modelo
- [ ] `resources/views/tesouraria/estruturar.blade.php` [novo] -- Usar layouts.base, rótulos, foco e feedback acessíveis no celular e teclado. Mostrar abertura, anterior, movimentos e saldo por filtros -- facilitar conferência com leitor de tela
- [ ] `tests/Feature/LivroTest.php` [novo] -- Testar cada linha da matriz e AC com fixtures sintéticas, inclusive corrida de catálogo e rollback de auditoria. Verificar URL privada com visitante, CG/SG, Kit e sessão dormente revogada frente ao Tesoureiro vigente -- provar positivos e negativos em PostgreSQL real

**Acceptance Criteria:**

**AC-01.** **Given** Tesoureiro vigente e categorias/contas institucionais homologadas; **When** cadastrar conta/categoria e registrar saldo de abertura conferido com data de referência, origem e trilha; **Then** oferecer livro consultável por conta/categoria/período, inclusive sem movimentos posteriores, sem depender da criação manual de 7.2 ou do ASAAS de 7.3. Calcular saldo inicial + entradas efetivas − saídas efetivas ± ajustes efetivos, preservando saldo anterior à janela e ordem temporal estável com decimal exato, sem float ou dupla contagem da abertura.

**AC-02.** **Given** descrição de lançamento ou categoria faltante; **When** validar registro ou classificação; **Then** exigir descrição e classificação cabível; manter valores nulos como desconhecidos, não como zero financeiro.

**AC-03.** **Given** CG/SG, Kit, visitante ou conta sem mandato; **When** pedir livro detalhado/alterar categoria por URL; **Then** negar a informação restrita e mutação, sem herança automática de admin.

**AC-04.** **Given** alteração concorrente de catálogo e transação sem trilha; **When** tentar salvar; **Then** revalidar permissão/versão e reverter mudança integralmente em caso de falha de auditoria.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` -- migration aplicada em ambiente isolado e snapshot conferido com o dicionário.
- `./scripts/testar.sh` -- suíte Feature verde incluindo LivroTest e regressões de sessão.
- `./scripts/testar.sh --postgres` -- matriz e AC-01–04 passam no PostgreSQL real com valores exatos e sem efeito duplicado.
- `git diff --check` -- saída vazia e código zero.
