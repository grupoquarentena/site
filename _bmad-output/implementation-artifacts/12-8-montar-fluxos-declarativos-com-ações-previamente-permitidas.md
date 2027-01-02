---
title: 'Montar fluxos declarativos com ações previamente permitidas'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Um editor sem restrições pode executar código ou contornar o dono.

**Approach:** Usar menus tipados de gatilho, condição e ação com prévia isolada.

## Boundaries & Constraints

**Always:** [Story 12.8](../planning-artifacts/epics/epic-12.md#story-12-8) e matriz do Epic. Dependências diretas — 12.7; catálogo mínimo de ações implementadas de 4. Usar identidade, autorização e trilha de 1 e transporte de 4. Adiar apenas o consumidor sem produtor real.

- AC-01–04 — `RF-AUTOMACOES-017`. RNF-03–06/08–10, RB-13/17/23, CA-25, UX-DR59.
- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar). Parecer CONCERNS aceito na Issue #36. Só 1.1 autorizada. Esta Story segue em backlog.
- Gate: Parâmetro 08, catálogo de ações, permissões e ensaio de composição por rotina — permanece aberto (aplica-se antes de ativar a capacidade afetada). Sem homologação, manter desabilitada e usar “Recurso não habilitado” apenas se permitido responder.
- Gate: provas operacionais — permanece aberto (aplica-se antes de produção). Homologar fornecedor real, segurança, finalidade, documentação, replay, limites e permissões. Mocks não dão aceite.
- D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inclusivo até 00:00 exclusivo após o último dia, seis meses e um ano civis, instantes UTC.
- Aplicar política por classe para acesso, custódia, chaves, retenção, expurgo e restore. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Preservar NULL distinto de zero.
- Gravar alteração, auditoria mínima e intenção aplicável na mesma transação. HTTP só após commit. Root somente em sessão pessoal elevada, justificada, temporária e auditada. Gate: D7 — permanece aberto (aplica-se antes de usar a exceção root).

**Never:** Não clonar n8n nem permitir programação arbitrária; editor cobre somente ações já disponíveis. Não criar handler `!kit`, expor segredos em logs ou ampliar acesso a Kit e Tesouraria.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Permitido | gatilho permitido com condição válida | prévia sem envio e salvamento versionado | recusar conflito de versão |
| Restrição ou falha | URL livre, classe PHP ou ação alheia | nenhuma execução | identificar campo inválido |

</frozen-after-approval>

## Code Map

- Base atual — `routes/web.php` protege /admin com `app/Http/Middleware/UsuarioAtivo.php`. `resources/views/layouts/base.blade.php` fornece content. `tests/Feature/AutenticacaoTest.php` orienta testes de sessão.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` incluem jobs e cache. Estrutura prevista abaixo. Caminhos de produtores nas tarefas são previstos e exigem conferir a entrega anterior.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000003_criar_gatilhos_automacao.php` [novo] -- criar com id bigint PK e campos obrigatórios gatilhos_automacao (tipo varchar, rotina_id FK rotinas_programadas, versao integer, parametros jsonb), condicoes_automacao (operador varchar, rotina_id FK rotinas_programadas, versao integer, parametros jsonb), acoes_automacao (handler_chave varchar, ordem integer CHECK (ordem >= 0), rotina_id FK rotinas_programadas, versao integer, parametros jsonb) -- preservar integridade no PostgreSQL.
- [ ] `app/Models/GatilhoAutomacao.php` [novo] -- mapear gatilhos_automacao com casts tipados e gravação restrita -- evitar serializar dados protegidos.
- [ ] `app/Models/CondicaoAutomacao.php` [novo] -- mapear condicoes_automacao com casts tipados e gravação restrita -- evitar serializar dados protegidos.
- [ ] `app/Models/AcaoAutomacao.php` [novo] -- mapear acoes_automacao com casts tipados e gravação restrita -- evitar serializar dados protegidos.
- [ ] `database/schema/pgsql-schema.sql` -- executar `./scripts/banco-atualizar.sh` após mudança estrutural e revisar o dump -- validar estrutura reproduzível.
- [ ] `docs/banco/db.md` -- documentar colunas, restrições e classificação e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se mudar o contrato -- manter o dicionário coerente.
- [ ] `routes/web.php` -- adicionar GET /admin/rotinas/{rotina}/fluxo e POST no mesmo caminho para salvar e em /previa para simular -- exigir auth, usuario.ativo e CSRF nas mutações.
- [ ] `app/Http/Controllers/RotinaController.php` -- autorizar cada ação e validar campos antes de chamar ComporFluxo -- impedir troca de dono pelo cliente.
- [ ] `resources/views/admin/fluxo.blade.php` [novo] -- usar layouts.base, rótulos, erros por campo e estado anunciado, ocultar ações negadas e mostrar prévia sanitizada -- suportar celular, teclado e leitor de tela.
- [ ] `app/Policies/RotinaPolicy.php` -- separar consulta, edição, prévia, ativação e reprocessamento por dono e mandato. CG/SG no geral, Tesoureiro no financeiro e Coordenador Kit nas remessas -- negar por padrão.
- [ ] `app/Funcionalidades/Comunicacao/ComporFluxo.php` [novo] -- validar esquema, transições, módulo e destino no servidor. Simular sem gravar intenção de saída. Ao salvar bloquear rotina, conferir versão esperada e gravar composição em nova versão. No processamento revalidar flag, versão, Policy e chave do efeito original -- cumprir os limites da audiência.
- [ ] `tests/Feature/ComporFluxoTest.php` [novo] -- cobrir cada linha da matriz e AC-01–04 com fixtures sintéticas de serviço S, membros M e grupo bloqueado X. Verificar positivos, negações, logs redigidos, rollback e concorrência em PostgreSQL, sessão dormente, mandato revogado e prévia sem efeito -- provar resultado e ausência de efeitos indevidos.

**Acceptance Criteria:**
- **AC-01.** **Given** gatilho, condição e ação já registrados em allowlist tipada; **When** compor e pré-visualizar fluxo; **Then** persistir configuração versionada e validar cada transição, sem linguagem livre ou acesso a classes PHP.
- **AC-02.** **Given** regra contém código PHP/SQL/shell, URL livre ou ação de módulo não autorizado; **When** salvar ou testar; **Then** rejeitar com mensagem clara e sem execução do payload.
- **AC-03.** **Given** regra de Tesouraria/Kit ou acesso root excepcional; **When** gestor geral tenta alterar; **Then** respeitar dono/mandato; exceção root exige sessão pessoal elevada e auditoria.
- **AC-04.** **Given** teste de rotina ou reprocessamento depois de mudança; **When** executar em sandbox/ambiente controlado; **Then** não disparar mensagem ou efeito real por simples prévia, aplicar versão e dedup no processamento autorizado.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/banco-atualizar.sh` -- após migration, atualização sem erro e dump coerente com o dicionário.
- `./scripts/testar.sh` -- suíte Feature verde incluindo ComporFluxoTest.
- `./scripts/testar.sh --postgres` -- matriz aprovada com rollback íntegro e sem duplicação concorrente.
- `git diff --check` -- saída vazia e código zero.
