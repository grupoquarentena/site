---
title: 'Analisar indicadores financeiros e reserva em painel próprio'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O saldo isolado não revela evolução nem sustentabilidade da reserva.

**Approach:** Projetar indicadores sobre o livro vigente e limitar cada visão pela capacidade efetiva.

## Boundaries & Constraints

**Always:** 7.1/7.2 e ajustes manuais de 7.4; 7.3 somente para incorporar origem ASAAS, não para consultar indicadores do livro manual. Confirmar produtores reais da fundação, autorização por designação vigente e trilha restrita. Aplicar a mesma Policy a filtros e exportações. Para mutações, revalidar sob transação e incluir alteração, auditoria e eventual intenção outbox no commit. HTTP externo só depois. Preservar NULL, decimais exatos e dados mínimos por classe.

**Never:** Não lançar pela ata, inventar usuário técnico, herdar permissão de administração ou criar aprovação financeira. Não depender do dashboard do Epic 11 nem emitir nomes de contribuintes ao público. Root somente em sessão pessoal elevada, temporal, justificada e auditada.

[Story 7.5 e matriz](../planning-artifacts/epics/epic-07.md#story-7-5) · [Índice](../planning-artifacts/epics.md) · [Contexto](epic-7-context.md)

- RF principais e compartilhados por critério — RF-TESOURARIA-012 AC-01–04 · RF-TESOURARIA-013 AC-01–04 · RF-RELATORIOS-012 AC-01–04.
- Contratos AC-01–04 — RNF-03/05/06/17, RB-08/17/19, CA-05/21, UX-DR23/37/41.
- Backlog condicionado. Parecer CONCERNS aceito, só 1.1 autorizada. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story).
- Gate: Validação com Tesoureiro de abertura, média e fórmulas de projeção — permanece aberto (aplica-se antes de exibir estimativas reais).
- Gate: recuperação testada e aceite por origem — permanece aberto (aplica-se antes de produção). Sem homologação, usar “Operação real indisponível” na capacidade afetada.
- Gate: D7 — permanece aberto (aplica-se antes de habilitar a exceção root). D3–D6, continuidade administrativa e E2-K seguem abertos nos respectivos consumidores.
- D1, prova independente e identidade da instalação — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia converter para UTC desde 00:00 inclusivo até 00:00 exclusivo do dia seguinte ao fim inclusivo. Seis meses e um ano seguem calendário civil.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Manual | Entrada 50,00 e saída 10,00 sem ASAAS | Variação de 40,00 | Sinalizar cobertura parcial se incompleta |
| Sem base | Denominador desconhecido | Projeção indisponível | Não dividir por zero |
| Atualização | Estorno da entrada | Variação de −10,00 | Não servir série antiga |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão e vínculo pessoal da base, insuficientes para autorizar Tesouraria.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- infraestrutura atual sem livro financeiro.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e exemplos de sessão inativada.
- `app/Funcionalidades/Identidade/Capacidades.php` e `app/Funcionalidades/Identidade/RegistrarAuditoria.php` -- produtores previstos do Epic 1. Confirmar caminhos entregues antes de integrar.
- `app/Funcionalidades/Tesouraria/PainelFinanceiro.php` [novo] -- Projetar indicadores sobre o livro vigente e limitar cada visão pela capacidade efetiva. Reutilizar app/Funcionalidades/Tesouraria/Livro.php e modelos de 7.1.

## Tasks & Acceptance

**Execution:**

- [ ] `app/Funcionalidades/Tesouraria/PainelFinanceiro.php` [novo] -- autorizar consultarPainel por conta e visão antes da agregação. Reusar recorte do livro sem cache inicial, agrupar por categoria e tempo, mostrar reserva separadamente e aplicar somente fórmulas validadas. Sem base ou fórmula usar “Projeção indisponível” -- cumprir os cenários da matriz
- [ ] `app/Policies/TesourariaPolicy.php` -- Implementar a regra de acesso descrita acima e aplicá-la no servidor e Blade, rechecando vigência no ato -- impedir acesso direto indevido
- [ ] `routes/web.php` -- Registrar GET /admin/tesouraria/painel. Usar auth e usuario.ativo apenas no grupo administrativo -- separar superfícies
- [ ] `app/Http/Controllers/PainelFinanceiroController.php` [novo] -- Validar entrada, chamar autorização e domínio, retornar somente a projeção permitida -- evitar serialização direta do modelo
- [ ] `resources/views/tesouraria/analisar.blade.php` [novo] -- Usar layouts.base, rótulos, foco e feedback acessíveis no celular e teclado. Implementar estados do AC-01, tabela e gráfico equivalentes -- facilitar conferência com leitor de tela
- [ ] `tests/Feature/PainelFinanceiroTest.php` [novo] -- Testar cada linha da matriz e AC com fixtures sintéticas, inclusive filtros manipulados, conta vedada, período vazio e gráfico após ajuste. Verificar URL privada com visitante, CG/SG, Kit e sessão dormente revogada frente ao Tesoureiro vigente -- provar positivos e negativos em PostgreSQL real

**Acceptance Criteria:**

**AC-01.** **Given** período e conta autorizados com lançamentos e reserva; **When** abrir dashboard privativo; **Then** mostrar entradas, saídas, categorias, saldo, reserva prudente, média de contribuição, evolução temporal e projeções de autossustentabilidade com fonte/fórmula/período. Cada gráfico tem eixos, unidade, granularidade e tabela alternativa; distinguir carregando, vazio, parcial, disponível e erro, com filtros operáveis por teclado/leitor. Origem ASAAS ausente não bloqueia análise dos movimentos manuais existentes.

**AC-02.** **Given** período vazio ou dados desconhecidos; **When** consultar indicadores; **Then** diferenciar sem movimentação confirmada de dados faltantes e incluir tabela acessível; não exibir projeção fabricada.

**AC-03.** **Given** Tesoureiro e CG/SG acessando o mesmo painel; **When** consultar dados; **Then** limitar acesso a visões explicitamente autorizadas; CG/SG não recebem edição financeira nem detalhes vedados por herança.

**AC-04.** **Given** estorno ou correção financeira efetivada; **When** atualizar indicadores/cache; **Then** refletir nova versão sem duplicar valores nem manter número obsoleto ao usuário.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde incluindo PainelFinanceiroTest e regressões de sessão.
- `./scripts/testar.sh --postgres` -- matriz e AC-01–04 passam no PostgreSQL real com valores exatos e sem efeito duplicado.
- `git diff --check` -- saída vazia e código zero.
