---
title: 'Versionar o modelo institucional de ata de serviço'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O padrão pode mudar após a reunião.

**Approach:** Validar seções e pauta permitidas, escapar prévia e trocar a versão ativa atomicamente, preservando conteúdo e autor. Comparar com versão histórica por ID quando disponível.

## Boundaries & Constraints

**Always:** [Story 8.1](../planning-artifacts/epics/epic-08.md#story-8-1) e matriz RF. Dependências diretas: 1.6 SG e auditoria. **RF principais:** `RF-ATASERVICO-002`, `RF-ATASERVICO-010`. RF-ATASERVICO-010 exige também 8.4. Contratos: RNF-03–06/09, RB-17/22, CA-24, UX-DR46.

Exigir pessoa, trilha e capacidade vigente de 1.6 no backend e na tela. Alteração, evento, auditoria mínima e intenção outbox aplicável na mesma transação. HTTP externo só após commit. Aplicar política definida por classe a acesso, finalidade, retenção, custódia, chaves, expurgo e restore. Preservar NULL, datas civis em America/Bahia e instantes UTC. D1 (identidade da instalação e prova independente) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Usar início inclusivo 00:00 e fim exclusivo 00:00 do dia seguinte ao último dia, com seis meses e um ano civis.

**Never:** Não armazenar documento institucional somente no Drive; metadados e revisão no PostgreSQL. Não simular produtores ausentes, inferir identidade pelo Zoom ou fundir homônimos. Notificação somente se prevista e habilitada com transporte do Epic 4.

Parecer CONCERNS aceito, somente 1.1 autorizada. Esta Story segue em backlog e depende de autorização expressa do responsável.

Gate: Modelo oficial e acesso documental — permanece aberto (aplica-se antes de usar dados reais).

Gate: D7 — permanece aberto (aplica-se antes de habilitar exceção root pessoal de 1.12, temporária, justificada e auditada).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Primeira edição | Pauta A válida | Ativar v1 e mostrar prévia | Reverter se auditoria falhar |
| Concorrência | Dois envios de v1 | Somente uma v2 | Recarregar versão confirmada |
| Injeção | Script na seção | Preservar v1 | Rejeitar sem executar |
| Mandato vencido | Sessão privada antiga | Nenhuma operação privilegiada | Negar sem revelar dados |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- sessão e identidade atuais. Verificar produtores indicados antes de implementar.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e estrutura inicial. Conferir tabelas já entregues antes de criar.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de testes. Caminhos novos abaixo são propostas relativas às predecessoras.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000001_modeloservico.php` [novo] -- Usar id bigint PK nas novas tabelas, FKs restritivas e instantes timestamptz. chave, versao positiva, conteudo, ativo, editado_por FK usuarios, publicado_em opcional. UNIQUE(chave,versao) e índice único por chave WHERE ativo -- proteger integridade no PostgreSQL.
- [ ] `app/Models/TemplateAtaServico.php` [novo] -- Mapear templates_ata_servico e relações pelas FKs indicadas -- limitar atribuição a campos permitidos.
- [ ] `database/schema/pgsql-schema.sql`, `docs/banco/db.md` -- Executar `./scripts/banco-atualizar.sh` e revisar ambos os arquivos -- sincronizar esquema e catálogo.
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar extensões do dicionário quando aprovadas -- evitar divergência estrutural.
- [ ] `app/Policies/ModeloServicoPolicy.php` [novo] -- Definir capacidades para editar e visualizar modelo como SG -- revalidar mandato inclusive após sessão dormente.
- [ ] `app/Funcionalidades/Servico/ModeloServico.php` [novo] -- Validar seções e pauta permitidas, escapar prévia e trocar a versão ativa atomicamente, preservando conteúdo e autor. Comparar com versão histórica por ID quando disponível. -- cumprir a matriz e auditar sem conteúdo pessoal.
- [ ] `app/Http/Controllers/ModeloServicoController.php` [novo] -- Validar entrada, chamar Gate com a Policy e delegar ao domínio -- impedir alteração direta de campos protegidos.
- [ ] `app/Providers/AppServiceProvider.php` -- Registrar gates explícitos da Policy por ação -- compartilhar autorização com Blade.
- [ ] `routes/web.php` -- GET /admin/servico/modelos, POST /admin/servico/modelos/previa e POST /admin/servico/modelos sob auth e usuario.ativo nas rotas privadas, com CSRF nas mutações -- proteger acesso direto.
- [ ] `resources/views/servico/modeloservico.blade.php` [novo] -- Estender layouts.base, renderizar ações permitidas, resultados e erros da matriz com foco e anúncio acessível -- permitir uso móvel e por teclado.
- [ ] `tests/Feature/ModeloServicoTest.php` [novo] -- Usar fixtures sintéticas de SG vigente, expirado, CG, moderador e visitante. Testar cada linha da matriz isoladamente e os quatro AC por HTTP, incluindo sessão dormente, repetição, rollback e corrida em PostgreSQL -- demonstrar sucesso e negações sem vazamento.

**Acceptance Criteria:**
- **AC-01.** **Given** SG com capacidade e modelo institucional homologado, inclusive primeira configuração; **When** criar/editar seções, textos/pauta e conferir prévia local; **Then** gravar versão auditada com uma única versão vigente por chave e manter versões anteriores imutáveis para atas já abertas, sem depender de ata/PDF futuro para usar o editor.
- **AC-02.** **Given** duas edições concorrentes ou template inválido; **When** salvar; **Then** recusar revisão obsoleta/injeção e manter última versão confirmada sem perder histórico.
- **AC-03.** **Given** CG, moderador ou conta sem SG vigente; **When** editar modelo por endpoint; **Then** negar mutação, sem conceder permissão pelo simples acesso ao painel.
- **AC-04.** **Given** novo modelo e reunião histórica; **When** abrir prévia; **Then** identificar versão e distinguir conteúdo padrão vigente de cópia usada pela ata histórica.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/banco-atualizar.sh` -- esquema e documentação atualizados sem divergência.
- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e acessos negados.
- `./scripts/testar.sh --postgres` -- integridade, rollback e concorrência passam em PostgreSQL real.
- `git diff --check` -- saída vazia e código zero.

Conferir manualmente em celular, teclado e leitor de tela os estados da matriz e a recuperação de falha. Mocks não comprovam homologação externa.
