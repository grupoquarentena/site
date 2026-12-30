---
title: 'Administrar flags, modelos e falhas de rotinas autorizadas'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O operador precisa localizar e corrigir falhas sem atravessar módulos.

**Approach:** Agregar produtores por capacidade e encaminhar alterações à gestão existente.

## Boundaries & Constraints

**Always:** [Story 12.7](../planning-artifacts/epics/epic-12.md#story-12-7) e matriz do Epic. Dependências diretas — 12.2 e configuração/flags de 4.3/4.4; apenas ação já implementada. Usar identidade, autorização e trilha de 1 e transporte de 4. Adiar apenas o consumidor sem produtor real.

- AC-01–04 — `RF-AUTOMACOES-016`. RNF-03–06/08–10, RB-07/17/23, CA-05/25, UX-DR43/44/59.
- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar). Parecer CONCERNS aceito na Issue #36. Só 1.1 autorizada. Esta Story segue em backlog.
- Gate: Parâmetro 08, lista de rotinas, donos, frequências e destinos — permanece aberto (aplica-se antes de ativar a capacidade afetada). Sem homologação, manter desabilitada e usar “Recurso não habilitado” apenas se permitido responder.
- Gate: provas operacionais — permanece aberto (aplica-se antes de produção). Homologar fornecedor real, segurança, finalidade, documentação, replay, limites e permissões. Mocks não dão aceite.
- D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inclusivo até 00:00 exclusivo após o último dia, seis meses e um ano civis, instantes UTC.
- Aplicar política por classe para acesso, custódia, chaves, retenção, expurgo e restore. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Preservar NULL distinto de zero.
- Gravar alteração, auditoria mínima e intenção aplicável na mesma transação. HTTP só após commit. Root somente em sessão pessoal elevada, justificada, temporária e auditada. Gate: D7 — permanece aberto (aplica-se antes de usar a exceção root).

**Never:** Comandos Evolution continuam handlers; não criar engine alternativa de agenda/filas. O resultado novo é uma visão integrada e filtrada por capacidade das rotinas reais de múltiplos produtores, com dono, ativo, versão, última/próxima execução, falha e intervenção no mesmo lugar. Reutilizar configuração/modelos/diagnóstico/escopos de 4.3/4.6/4.7, sem reimplementar seus mecanismos; começar com produtores já disponíveis e ampliar sem esperar catálogo completo. Não criar handler `!kit`, expor segredos em logs ou ampliar acesso a Kit e Tesouraria.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Permitido | Tesoureiro repete falha financeira | um efeito rastreável | bloquear se flag desligada |
| Restrição ou falha | gestor geral acessa Kit ou injeta variável | sem payload ou alteração | negar acesso ou marcar campo |

</frozen-after-approval>

## Code Map

- Base atual — `routes/web.php` protege /admin com `app/Http/Middleware/UsuarioAtivo.php`. `resources/views/layouts/base.blade.php` fornece content. `tests/Feature/AutenticacaoTest.php` orienta testes de sessão.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` incluem jobs e cache. Sem nova tabela ou migration. Caminhos de produtores nas tarefas são previstos e exigem conferir a entrega anterior.

## Tasks & Acceptance

**Execution:**
- [ ] `routes/web.php` -- estender GET /admin/rotinas e POST /admin/rotinas/{acao} com prévia e retry permitidos -- exigir auth, usuario.ativo e CSRF nas mutações.
- [ ] `app/Http/Controllers/RotinaController.php` -- autorizar cada ação e validar campos antes de chamar PainelRotinas -- impedir troca de dono pelo cliente.
- [ ] `resources/views/admin/rotinas.blade.php` -- usar layouts.base, rótulos, erros por campo e estado anunciado, ocultar ações negadas e mostrar prévia sanitizada -- suportar celular, teclado e leitor de tela.
- [ ] `app/Policies/RotinaPolicy.php` -- separar consulta, edição, prévia, ativação e reprocessamento por dono e mandato. CG/SG no geral, Tesoureiro no financeiro e Coordenador Kit nas remessas -- negar por padrão.
- [ ] `app/Funcionalidades/Comunicacao/PainelRotinas.php` [novo] -- combinar rotinas_programadas e execucoes_rotinas por chave, filtrar antes de listar, mostrar dono, flag, versão, última e próxima execução e erro redigido. Delegar atualização a AdministrarRotina e retry ao produtor com identidade original -- cumprir os limites da audiência.
- [ ] `tests/Feature/PainelRotinasTest.php` [novo] -- cobrir cada linha da matriz e AC-01–04 com fixtures sintéticas de serviço S, membros M e grupo bloqueado X. Verificar positivos, negações, logs redigidos, rollback e concorrência em PostgreSQL, sessão dormente, mandato revogado e prévia sem efeito -- provar resultado e ausência de efeitos indevidos.

**Acceptance Criteria:**
- **AC-01.** **Given** rotinas reais de produtores existentes e operador com capacidade; **When** abrir gestão integrada e configurar flag, template, frequência/destino permitido de uma rotina; **Then** apresentar catálogo unificado filtrado por dono/escopo, estado/versão/última/próxima execução/falha e encaminhar edição ao mesmo mecanismo de 4, persistindo trilha e impedindo disparo após desativação efetiva. Visão integrada não concede acesso a payload Kit/financeiro.
- **AC-02.** **Given** job falhou e operador autorizado pede retry; **When** reprocessar; **Then** usar mesma identidade do efeito e não duplicar mensagem/lançamento/efeito de negócio.
- **AC-03.** **Given** usuário sem capacidade do módulo ou troca de mandato; **When** editar flag ou destino; **Then** negar gestão, mantendo Tesoureiro para rotinas financeiras e Coordenador Kit para suas rotinas.
- **AC-04.** **Given** template contém variável proibida ou destino externo não homologado; **When** salvar/prévia; **Then** rejeitar sem executar script ou expor segredo, usando prévia sanitizada.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo PainelRotinasTest.
- `./scripts/testar.sh --postgres` -- matriz aprovada com rollback íntegro e sem duplicação concorrente.
- `git diff --check` -- saída vazia e código zero.
