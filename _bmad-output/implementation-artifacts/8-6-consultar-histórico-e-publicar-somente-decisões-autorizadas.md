---
title: 'Consultar histórico e publicar somente decisões autorizadas'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Consultar o acervo pode expor informações pessoais.

**Approach:** Filtrar versões vigentes antes de agregar ou gerar CSV. Validar autoridade editorial independente e vincular síntese à versão autorizada. Revalidar na leitura pública e impedir cache obsoleto.

## Boundaries & Constraints

**Always:** [Story 8.6](../planning-artifacts/epics/epic-08.md#story-8-6) e matriz RF. Dependências diretas: 8.3–8.5. **RF principais:** `RF-ATASERVICO-008`, `RF-ATASERVICO-009`, `RF-RELATORIOS-011`. RF-ATASERVICO-007 inclui AC-01/03/04 e RF-ATASERVICO-008 inclui AC-02/03. Contratos: RNF-03/05/06/17, RB-04/10/22, CA-38, UX-DR48/52.

Exigir pessoa, trilha e capacidade vigente de 1.6 no backend e na tela. Alteração, evento, auditoria mínima e intenção outbox aplicável na mesma transação. HTTP externo só após commit. Aplicar política definida por classe a acesso, finalidade, retenção, custódia, chaves, expurgo e restore. Preservar NULL, datas civis em America/Bahia e instantes UTC. D1 (identidade da instalação e prova independente) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Usar início inclusivo 00:00 e fim exclusivo 00:00 do dia seguinte ao último dia, com seis meses e um ano civis.

**Never:** Não criar dashboard geral do Epic 11; consulta da reunião de serviço é domínio próprio. Não simular produtores ausentes, inferir identidade pelo Zoom ou fundir homônimos. Notificação somente se prevista e habilitada com transporte do Epic 4.

Parecer CONCERNS aceito, somente 1.1 autorizada. Esta Story segue em backlog e depende de autorização expressa do responsável.

Gate: Autoridade e política de divulgação, aplicação da retenção e testes de links e documentos Drive — permanece aberto (aplica-se antes de habilitar divulgação ou consulta real).

Gate: D7 — permanece aberto (aplica-se antes de habilitar exceção root pessoal de 1.12, temporária, justificada e auditada).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Legado | 12 presentes sem lista | Filtrar pelo total | Indicar lista indisponível |
| Publicação | Síntese autorizada vigente | Mostrar referência segura | Negar SG sem autoridade editorial |
| Anulação | URL anterior e CSV | Retirar projeção | Invalidar cache |
| Mandato vencido | Sessão privada antiga | Nenhuma operação privilegiada | Negar sem revelar dados |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- sessão e identidade atuais. Verificar produtores indicados antes de implementar.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e estrutura inicial. Conferir tabelas já entregues antes de criar.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de testes. Caminhos novos abaixo são propostas relativas às predecessoras.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000005_historicoservico.php` [novo] -- Usar id bigint PK nas novas tabelas, FKs restritivas e instantes timestamptz. Ampliar decisoes_coletivas com sintese, autorizada_por_usuario_id FK, autorizada_em, revisao_autorizada_id FK e registro_autorizacao, todos opcionais. Exigir autorização completa para visibilidade pública -- proteger integridade no PostgreSQL.
- [ ] `app/Models/DecisaoColetiva.php` -- Mapear colunas adicionais e proteger atributos restritos -- evitar exposição por serialização.
- [ ] `database/schema/pgsql-schema.sql`, `docs/banco/db.md` -- Executar `./scripts/banco-atualizar.sh` e revisar ambos os arquivos -- sincronizar esquema e catálogo.
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar extensões do dicionário quando aprovadas -- evitar divergência estrutural.
- [ ] `app/Funcionalidades/Servico/RevisaoServico.php` -- Revogar projeção afetada na transação de correção ou anulação e invalidar cache após commit -- preservar apenas rastro privado.
- [ ] `app/Policies/HistoricoServicoPolicy.php` [novo] -- Definir capacidades para separar consulta agregada, individual, PDF e autorização editorial. Permitir ao visitante apenas projeção pública homologada -- revalidar mandato inclusive após sessão dormente.
- [ ] `app/Funcionalidades/Servico/HistoricoServico.php` [novo] -- Filtrar versões vigentes antes de agregar ou gerar CSV. Validar autoridade editorial independente e vincular síntese à versão autorizada. Revalidar na leitura pública e impedir cache obsoleto. -- cumprir a matriz e auditar sem conteúdo pessoal.
- [ ] `app/Http/Controllers/HistoricoServicoController.php` [novo] -- Validar entrada, chamar Gate com a Policy e delegar ao domínio -- impedir alteração direta de campos protegidos.
- [ ] `app/Providers/AppServiceProvider.php` -- Registrar gates explícitos da Policy por ação -- compartilhar autorização com Blade.
- [ ] `routes/web.php` -- GET /admin/servico/historico, GET /admin/servico/historico/csv, POST /admin/servico/decisoes/{decisao}/autorizar e GET público /decisoes sob auth e usuario.ativo nas rotas privadas, com CSRF nas mutações -- proteger acesso direto.
- [ ] `resources/views/servico/historicoservico.blade.php` [novo] -- Estender layouts.base, renderizar ações permitidas, resultados e erros da matriz com foco e anúncio acessível -- permitir uso móvel e por teclado.
- [ ] `tests/Feature/HistoricoServicoTest.php` [novo] -- Usar fixtures sintéticas de SG vigente, expirado, CG, moderador e visitante. Testar cada linha da matriz isoladamente e os quatro AC por HTTP, incluindo sessão dormente, repetição, rollback e corrida em PostgreSQL -- demonstrar sucesso e negações sem vazamento.

**Acceptance Criteria:**
- **AC-01.** **Given** atas oficiais e seus totais próprios; **When** filtrar relatório por data/tipo/presenças/faltas/justificativas/decisões; **Then** retornar agregados e versões oficiais corretos, excluindo rascunhos/anuladas dos indicadores e aplicando correções vigentes. Ao autorizado, oferecer participantes, faltas e justificativas individuais existentes e PDFs privados com Policy própria; quando lista histórica não existir, totais continuam consultáveis/filtráveis sem fabricar indivíduos.
- **AC-02.** **Given** decisão/consciência registrada em 8.3 com referência de ata, data/contexto e classificação publicável; **When** operador competente registrar a autorização institucional de divulgação homologada; **Then** mostrar somente síntese autorizada, data/contexto/registro, sem PDF privado ou justificativas pessoais. Ser SG ou cadastrar a decisão não substitui a autoridade editorial ainda sujeita a homologação; decisão restrita permanece no acervo privado.
- **AC-03.** **Given** decisão restrita, correção ou anulação posterior; **When** abrir rota pública/cache/exportação; **Then** negar ou invalidar versão pública afetada, preservando rastro privado.
- **AC-04.** **Given** servidor não autorizado a detalhes pessoais; **When** acessar filtros/CSV/documentos; **Then** mostrar somente projeção permitida; documentos privados requerem permissão própria.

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
