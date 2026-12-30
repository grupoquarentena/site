---
title: 'Publicar prestação financeira sem identificação de contribuintes'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O livro contém dados que poderiam identificar contribuintes na prestação.

**Approach:** Construir uma consulta pública independente com lista fechada de campos liberados.

## Boundaries & Constraints

**Always:** 7.1/7.4; portal 2 quando publicar link. Confirmar produtores reais da fundação, autorização por designação vigente e trilha restrita. Aplicar a mesma Policy a filtros e exportações. Para mutações, revalidar sob transação e incluir alteração, auditoria e eventual intenção outbox no commit. HTTP externo só depois. Preservar NULL, decimais exatos e dados mínimos por classe.

**Never:** Não lançar pela ata, inventar usuário técnico, herdar permissão de administração ou criar aprovação financeira. Publicação financeira é diferente da publicação nominal de ingressos; não depende do Epic 10. Root somente em sessão pessoal elevada, temporal, justificada e auditada.

[Story 7.6 e matriz](../planning-artifacts/epics/epic-07.md#story-7-6) · [Índice](../planning-artifacts/epics.md) · [Contexto](epic-7-context.md)

- RF principais e compartilhados por critério — RF-TESOURARIA-014 AC-01–04 · RF-RELATORIOS-017 AC-01–04 · RF-COMUNICACAO-002 AC-01–04.
- Contratos AC-01–04 — RNF-05–07/17, RB-09/10/19, CA-10/22, UX-DR38/52.
- Backlog condicionado. Parecer CONCERNS aceito, só 1.1 autorizada. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story).
- Gate: Parâmetro 07 e homologação da divulgação e retenção da prestação — permanece aberto (aplica-se antes de publicação real).
- Gate: recuperação testada e aceite por origem — permanece aberto (aplica-se antes de produção). Sem homologação, usar “Operação real indisponível” na capacidade afetada.
- Gate: D7 — permanece aberto (aplica-se antes de habilitar a exceção root). D3–D6, continuidade administrativa e E2-K seguem abertos nos respectivos consumidores.
- D1, prova independente e identidade da instalação — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia converter para UTC desde 00:00 inclusivo até 00:00 exclusivo do dia seguinte ao fim inclusivo. Seis meses e um ano seguem calendário civil.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Visitante | Período liberado | Tabela e evolução sem login | Sem liberação usar “Prestação indisponível” |
| Inferência | Filtro por pagador ou ID | Nenhum detalhe | Rejeitar parâmetro |
| Retificação | Exclusão de entrada de 12,00 | Remover efeito da consulta | Não reutilizar página antiga |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão e vínculo pessoal da base, insuficientes para autorizar Tesouraria.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- infraestrutura atual sem livro financeiro.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e exemplos de sessão inativada.
- `app/Funcionalidades/Identidade/Capacidades.php` e `app/Funcionalidades/Identidade/RegistrarAuditoria.php` -- produtores previstos do Epic 1. Confirmar caminhos entregues antes de integrar.
- `app/Funcionalidades/Tesouraria/PrestacaoPublica.php` [novo] -- Construir uma consulta pública independente com lista fechada de campos liberados. Reutilizar app/Funcionalidades/Tesouraria/Livro.php e modelos de 7.1.

## Tasks & Acceptance

**Execution:**

- [ ] `app/Funcionalidades/Tesouraria/PrestacaoPublica.php` [novo] -- aplicar regra podePublicar por categoria publicavel e período antes de agregar. Selecionar só data, categoria liberada, valor e saldo permitidos, validar filtros por lista fechada e negar recortes inferenciais. Recalcular por consulta sem cache e invalidar cópias existentes após alteração -- cumprir os cenários da matriz
- [ ] `app/Policies/TesourariaPolicy.php` -- Implementar a regra de acesso descrita acima e aplicá-la no servidor e Blade inclusive para visitante com usuário anulável, sem conceder consulta privada -- impedir acesso direto indevido
- [ ] `routes/web.php` -- Registrar GET /tesouraria fora do grupo autenticado -- separar superfícies
- [ ] `app/Http/Controllers/PrestacaoPublicaController.php` [novo] -- Validar entrada, chamar autorização e domínio, retornar somente a projeção permitida -- evitar serialização direta do modelo
- [ ] `resources/views/tesouraria/publicar.blade.php` [novo] -- Usar layouts.base, rótulos, foco e feedback acessíveis no celular e teclado. Renderizar tabela e gráfico com os mesmos quatro campos autorizados -- facilitar conferência com leitor de tela
- [ ] `tests/Feature/PrestacaoPublicaTest.php` [novo] -- Testar cada linha da matriz e AC com fixtures sintéticas, inclusive nome Sentinela, email teste@example.invalid, ID e banco ausentes em HTML, impressão, cache e JSON/CSV se oferecidos, negando formatos não previstos. Verificar URL privada com visitante, CG/SG, Kit e sessão dormente revogada frente ao Tesoureiro vigente -- provar positivos e negativos em PostgreSQL real

**Acceptance Criteria:**

**AC-01.** **Given** lançamentos válidos e política de divulgação homologada; **When** abrir relatório público; **Then** exibir apenas data, categoria, valor e saldo permitidos em consulta sem login.

**AC-02.** **Given** transação contém nome, e-mail, ID externo ou dado bancário individual; **When** gerar HTML/JSON/CSV/cache/impressão públicos; **Then** não projetar nenhum identificador de contribuinte nem payload bruto do ASAAS.

**AC-03.** **Given** Tesoureiro retifica/exclui logicamente lançamento; **When** reconsultar relatório público; **Then** invalidar projeção/cache associado e recalcular a partir do livro vigente.

**AC-04.** **Given** visitante aplica filtros arbitrários ou explora URL administrativa; **When** consultar exportações/detalhes; **Then** autorizar somente campos agregados e rotas públicas previstas, com testes negativos de inferência.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde incluindo PrestacaoPublicaTest e regressões de sessão.
- `./scripts/testar.sh --postgres` -- matriz e AC-01–04 passam no PostgreSQL real com valores exatos e sem efeito duplicado.
- `git diff --check` -- saída vazia e código zero.
