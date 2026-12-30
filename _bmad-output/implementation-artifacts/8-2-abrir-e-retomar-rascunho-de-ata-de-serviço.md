---
title: 'Abrir e retomar rascunho de ata de serviço'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O SG precisa continuar o registro após interrupções.

**Approach:** Copiar o modelo ativo e sugerir apenas dados conhecidos da agenda ou entrada manual. Atualizar condicionalmente por versao_edicao e estado rascunho, sem aceitar status do cliente.

## Boundaries & Constraints

**Always:** [Story 8.2](../planning-artifacts/epics/epic-08.md#story-8-2) e matriz RF. Dependências diretas: 8.1; agenda 2 somente quando existir ocorrência apropriada. **RF principais:** `RF-ATASERVICO-001`, `RF-ATASERVICO-003`, `RF-ATASERVICO-004`. RF-ATASERVICO-004 exige também 8.4. Contratos: RNF-03–06/09, RB-01/04/22, CA-24/38, UX-DR47.

Exigir pessoa, trilha e capacidade vigente de 1.6 no backend e na tela. Alteração, evento, auditoria mínima e intenção outbox aplicável na mesma transação. HTTP externo só após commit. Aplicar política definida por classe a acesso, finalidade, retenção, custódia, chaves, expurgo e restore. Preservar NULL, datas civis em America/Bahia e instantes UTC. D1 (identidade da instalação e prova independente) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Usar início inclusivo 00:00 e fim exclusivo 00:00 do dia seguinte ao último dia, com seis meses e um ano civis.

**Never:** Não exigir segunda aprovação do CG; campo ausente de reunião não pode virar fato inventado. Não simular produtores ausentes, inferir identidade pelo Zoom ou fundir homônimos. Notificação somente se prevista e habilitada com transporte do Epic 4.

Parecer CONCERNS aceito, somente 1.1 autorizada. Esta Story segue em backlog e depende de autorização expressa do responsável.

Gate: Parâmetro 06 e ensaio móvel de salvamento e retomada — permanece aberto (aplica-se antes de ativar com dados reais).

Gate: D7 — permanece aberto (aplica-se antes de habilitar exceção root pessoal de 1.12, temporária, justificada e auditada).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Sem agenda | Encontro manual e modelo v2 | Retomar cópia v2 | Manter ausentes nulos |
| Rede interrompida | PATCH sem resposta | Consultar versão no servidor | Não anunciar sucesso local |
| Duas abas | Mesma versão | Confirmar uma edição | Exibir conflito sem apagar texto |
| Mandato vencido | Sessão privada antiga | Nenhuma operação privilegiada | Negar sem revelar dados |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- sessão e identidade atuais. Verificar produtores indicados antes de implementar.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e estrutura inicial. Conferir tabelas já entregues antes de criar.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de testes. Caminhos novos abaixo são propostas relativas às predecessoras.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000002_rascunhoservico.php` [novo] -- Usar id bigint PK nas novas tabelas, FKs restritivas e instantes timestamptz. reunioes_servico(titulo, realizada_em, tipo, status), atas_servico(reuniao_servico_id FK UNIQUE, conteudo, template_id FK, modelo_versao, status, revisao_atual >= 0, versao_edicao). CHECK status em rascunho, finalizada, revisada, corrigida, anulada -- proteger integridade no PostgreSQL.
- [ ] `app/Models/ReuniaoServico.php` [novo] -- Mapear reunioes_servico e relações pelas FKs indicadas -- limitar atribuição a campos permitidos.
- [ ] `app/Models/AtaServico.php` [novo] -- Mapear atas_servico e relações pelas FKs indicadas -- limitar atribuição a campos permitidos.
- [ ] `database/schema/pgsql-schema.sql`, `docs/banco/db.md` -- Executar `./scripts/banco-atualizar.sh` e revisar ambos os arquivos -- sincronizar esquema e catálogo.
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar extensões do dicionário quando aprovadas -- evitar divergência estrutural.
- [ ] `app/Policies/RascunhoServicoPolicy.php` [novo] -- Definir capacidades para abrir, ler e salvar rascunho como SG -- revalidar mandato inclusive após sessão dormente.
- [ ] `app/Funcionalidades/Servico/RascunhoServico.php` [novo] -- Copiar o modelo ativo e sugerir apenas dados conhecidos da agenda ou entrada manual. Atualizar condicionalmente por versao_edicao e estado rascunho, sem aceitar status do cliente. -- cumprir a matriz e auditar sem conteúdo pessoal.
- [ ] `app/Http/Controllers/RascunhoServicoController.php` [novo] -- Validar entrada, chamar Gate com a Policy e delegar ao domínio -- impedir alteração direta de campos protegidos.
- [ ] `app/Providers/AppServiceProvider.php` -- Registrar gates explícitos da Policy por ação -- compartilhar autorização com Blade.
- [ ] `routes/web.php` -- POST /admin/servico/atas e GET/PATCH /admin/servico/atas/{ata} sob auth e usuario.ativo nas rotas privadas, com CSRF nas mutações -- proteger acesso direto.
- [ ] `resources/views/servico/rascunhoservico.blade.php` [novo] -- Estender layouts.base, renderizar ações permitidas, resultados e erros da matriz com foco e anúncio acessível -- permitir uso móvel e por teclado.
- [ ] `tests/Feature/RascunhoServicoTest.php` [novo] -- Usar fixtures sintéticas de SG vigente, expirado, CG, moderador e visitante. Testar cada linha da matriz isoladamente e os quatro AC por HTTP, incluindo sessão dormente, repetição, rollback e corrida em PostgreSQL -- demonstrar sucesso e negações sem vazamento.

**Acceptance Criteria:**
- **AC-01.** **Given** SG ativo, reunião de serviço identificada e template vigente; **When** abrir ata; **Then** copiar versão imutável do modelo, sugerir data/tipo/servidores/pauta quando disponíveis e criar rascunho retomável no servidor.
- **AC-02.** **Given** salvamento sucessivo, desconexão celular ou dois editores; **When** salvar rascunho por versão esperada; **Then** confirmar persistência no servidor e detectar conflito sem apagar texto confirmado.
- **AC-03.** **Given** rascunho não finalizado; **When** consultar indicadores/publicações/PDF oficial; **Then** não contabilizar documento como oficial nem emitir versão definitiva.
- **AC-04.** **Given** SG termina mandato ou navegador tenta finalizar indevidamente; **When** abrir/editar por rota direta; **Then** revalidar capacidade na requisição e negar operação sem autoridade atual.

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
