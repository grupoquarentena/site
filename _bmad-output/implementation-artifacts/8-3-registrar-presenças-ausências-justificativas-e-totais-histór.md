---
title: 'Registrar presenças, ausências, justificativas e totais históricos'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O legado pode ter números sem nomes.

**Approach:** Validar inteiros antes de converter, separar agregados de listas e conferir acesso aos documentos referenciados. Vincular decisões à ata pela reunião única e controlar versao_edicao do rascunho.

## Boundaries & Constraints

**Always:** [Story 8.3](../planning-artifacts/epics/epic-08.md#story-8-3) e matriz RF. Dependências diretas: 8.2. **RF principais:** `RF-ATASERVICO-006`. RF-ATASERVICO-008 AC-01 continua em 8.6 AC-02/03. Contratos: RNF-03–06, RB-04/05/13/22, CA-38, UX-DR47/48.

Exigir pessoa, trilha e capacidade vigente de 1.6 no backend e na tela. Alteração, evento, auditoria mínima e intenção outbox aplicável na mesma transação. HTTP externo só após commit. Aplicar política definida por classe a acesso, finalidade, retenção, custódia, chaves, expurgo e restore. Preservar NULL, datas civis em America/Bahia e instantes UTC. D1 (identidade da instalação e prova independente) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Usar início inclusivo 00:00 e fim exclusivo 00:00 do dia seguinte ao último dia, com seis meses e um ano civis.

**Never:** Não inferir presenças a partir do Zoom nem criar identidade por nome solto. Não simular produtores ausentes, inferir identidade pelo Zoom ou fundir homônimos. Notificação somente se prevista e habilitada com transporte do Epic 4.

Parecer CONCERNS aceito, somente 1.1 autorizada. Esta Story segue em backlog e depende de autorização expressa do responsável.

Gate: Verificação de visibilidade e retenção das justificativas conforme política definida — permanece aberto (aplica-se antes de usar justificativas reais).

Gate: D7 — permanece aberto (aplica-se antes de habilitar exceção root pessoal de 1.12, temporária, justificada e auditada).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Sem lista | 12 presentes e faltas NULL | Preservar 12 e NULL | Não fabricar pessoas |
| Lista parcial | Dois nomes para 12 | Manter 12 | Sinalizar divergência |
| Inválido | Faltas 1 e justificadas 2, fração ou negativo | Sem escrita | Indicar campo |
| Mandato vencido | Sessão privada antiga | Nenhuma operação privilegiada | Negar sem revelar dados |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- sessão e identidade atuais. Verificar produtores indicados antes de implementar.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e estrutura inicial. Conferir tabelas já entregues antes de criar.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de testes. Caminhos novos abaixo são propostas relativas às predecessoras.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000003_registroservico.php` [novo] -- Usar id bigint PK nas novas tabelas, FKs restritivas e instantes timestamptz. presencas_servico(reuniao_servico_id FK, pessoa_id FK opcional, situacao, justificativa restrita opcional), decisoes_coletivas(reuniao_servico_id FK, assunto, deliberacao, aprovada_em date, contexto, visibilidade privada inicial). Acrescentar a reunioes_servico contexto, referencias jsonb e interessados_total, presentes_total, faltas_total, justificadas_total integer nullable CHECK >= 0 e CHECK(justificadas_total <= faltas_total) -- proteger integridade no PostgreSQL.
- [ ] `app/Models/PresencaServico.php` [novo] -- Mapear presencas_servico e relações pelas FKs indicadas -- limitar atribuição a campos permitidos.
- [ ] `app/Models/DecisaoColetiva.php` [novo] -- Mapear decisoes_coletivas e relações pelas FKs indicadas -- limitar atribuição a campos permitidos.
- [ ] `app/Models/ReuniaoServico.php` -- Mapear colunas adicionais e proteger atributos restritos -- evitar exposição por serialização.
- [ ] `database/schema/pgsql-schema.sql`, `docs/banco/db.md` -- Executar `./scripts/banco-atualizar.sh` e revisar ambos os arquivos -- sincronizar esquema e catálogo.
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar extensões do dicionário quando aprovadas -- evitar divergência estrutural.
- [ ] `app/Policies/RegistroServicoPolicy.php` [novo] -- Definir capacidades para registrar dados e decisões como SG e restringir justificativas -- revalidar mandato inclusive após sessão dormente.
- [ ] `app/Funcionalidades/Servico/RegistroServico.php` [novo] -- Validar inteiros antes de converter, separar agregados de listas e conferir acesso aos documentos referenciados. Vincular decisões à ata pela reunião única e controlar versao_edicao do rascunho. -- cumprir a matriz e auditar sem conteúdo pessoal.
- [ ] `app/Http/Controllers/RegistroServicoController.php` [novo] -- Validar entrada, chamar Gate com a Policy e delegar ao domínio -- impedir alteração direta de campos protegidos.
- [ ] `app/Providers/AppServiceProvider.php` -- Registrar gates explícitos da Policy por ação -- compartilhar autorização com Blade.
- [ ] `routes/web.php` -- GET/PATCH /admin/servico/atas/{ata}/registros sob auth e usuario.ativo nas rotas privadas, com CSRF nas mutações -- proteger acesso direto.
- [ ] `resources/views/servico/registroservico.blade.php` [novo] -- Estender layouts.base, renderizar ações permitidas, resultados e erros da matriz com foco e anúncio acessível -- permitir uso móvel e por teclado.
- [ ] `tests/Feature/RegistroServicoTest.php` [novo] -- Usar fixtures sintéticas de SG vigente, expirado, CG, moderador e visitante. Testar cada linha da matriz isoladamente e os quatro AC por HTTP, incluindo sessão dormente, repetição, rollback e corrida em PostgreSQL -- demonstrar sucesso e negações sem vazamento.

**Acceptance Criteria:**
- **AC-01.** **Given** reunião com dados disponíveis; **When** SG registrar presença, ausência, justificativa, interessados, contexto, links/documentos relacionados e totais próprios; **Then** persistir valores inteiros não negativos e referências autorizadas sem somar a lista uma segunda vez. Registrar também decisões/consciências, inclusive restritas, com texto, data, contexto e vínculo à ata; registro não autoriza publicação nem concede mandato automaticamente.
- **AC-02.** **Given** reunião histórica só possui totais agregados; **When** registrar presentes_total, faltas_total e justificadas_total; **Then** aceitar totais desacompanhados de listas, mantendo identidade desconhecida sem criar pessoa fictícia.
- **AC-03.** **Given** total desconhecido, lista parcial ou inconsistência numérica; **When** validar/editar; **Then** preservar NULL distinto de zero e validar `justificadas_total <= faltas_total` quando ambos conhecidos; rejeitar negativos, frações e violação dessa relação, sem dispensá-la por justificativa. Divergência entre lista parcial e total declarado é identificada separadamente para conferência humana; desconhecido lícito não vira erro automático, nome fictício ou zero.
- **AC-04.** **Given** justificativa pessoal sensível; **When** consultar/exportar relatório público; **Then** proteger detalhes individuais e não os incluir em agregados ou logs.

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
