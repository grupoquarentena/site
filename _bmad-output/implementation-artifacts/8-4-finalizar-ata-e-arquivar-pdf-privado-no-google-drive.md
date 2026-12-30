---
title: 'Finalizar ata e arquivar PDF privado no Google Drive'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** A oficialização e a confirmação do arquivo podem ocorrer em momentos distintos.

**Approach:** Bloquear ata conferida, validar versão, gerar PDF privado do snapshot e registrar finalização, revisão e arquivo pendente como outbox documental. Recuperar pendências após commit por chave ata/revisão/efeito.

## Boundaries & Constraints

**Always:** [Story 8.4](../planning-artifacts/epics/epic-08.md#story-8-4) e matriz RF. Dependências diretas: 8.1–8.3; integração Drive com ACL própria. **RF principais:** `RF-ATASERVICO-005`, `RF-ADMINISTRACAO-009`. Completar RF-ATASERVICO-004 e RF-ATASERVICO-010 com AC-01–04. Contratos: RNF-01/03–05/08/09/11, RB-04/22, CA-24/38, UX-DR47.

Exigir pessoa, trilha e capacidade vigente de 1.6 no backend e na tela. Alteração, evento, auditoria mínima e intenção outbox aplicável na mesma transação. HTTP externo só após commit. Aplicar política definida por classe a acesso, finalidade, retenção, custódia, chaves, expurgo e restore. Preservar NULL, datas civis em America/Bahia e instantes UTC. D1 (identidade da instalação e prova independente) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Usar início inclusivo 00:00 e fim exclusivo 00:00 do dia seguinte ao último dia, com seis meses e um ano civis.

**Never:** PostgreSQL é fonte de estado e relação; Drive é armazenamento documental, não banco de decisões. Não simular produtores ausentes, inferir identidade pelo Zoom ou fundir homônimos. Notificação somente se prevista e habilitada com transporte do Epic 4.

Parecer CONCERNS aceito, somente 1.1 autorizada. Esta Story segue em backlog e depende de autorização expressa do responsável.

Gate: Parâmetro 06, credencial, ACL, acesso, restauração de PDFs, chaves e revisões — permanece aberto (aplica-se antes de usar Drive real em produção ou aceitar RF-ATASERVICO-005).

Gate: D7 — permanece aberto (aplica-se antes de habilitar exceção root pessoal de 1.12, temporária, justificada e auditada).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Normal | SG e pasta privada | Confirmar ID e hash | Bloquear ACL pública |
| Timeout | Objeto já enviado | Reconciliar sem duplicar | Manter pendente se incerto |
| Link adulterado | ID de outra revisão | Sem bytes ou IDs | Negar sem revelar existência |
| Mandato vencido | Sessão privada antiga | Nenhuma operação privilegiada | Negar sem revelar dados |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- sessão e identidade atuais. Verificar produtores indicados antes de implementar.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e estrutura inicial. Conferir tabelas já entregues antes de criar.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de testes. Caminhos novos abaixo são propostas relativas às predecessoras.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000004_finalizacaoservico.php` [novo] -- Usar id bigint PK nas novas tabelas, FKs restritivas e instantes timestamptz. revisoes_ata_servico(ata_servico_id FK, revisao positiva, conteudo_snapshot, alterado_por_usuario_id FK, motivo opcional, tipo, pdf_arquivo_id FK opcional, registrada_em, UNIQUE(ata_servico_id,revisao)), arquivos(caminho_privado opcional, provider, external_file_id, external_folder_id, versao_externa opcionais até confirmação, visibilidade, mime, bytes, sha256 char(64), criado_por FK, estado, chave_efeito UNIQUE). Acrescentar a atas_servico enviada_por_usuario_id FK, finalizada_em e pdf_arquivo_id FK opcionais -- proteger integridade no PostgreSQL.
- [ ] `app/Models/RevisaoAtaServico.php` [novo] -- Mapear revisoes_ata_servico e relações pelas FKs indicadas -- limitar atribuição a campos permitidos.
- [ ] `app/Models/Arquivo.php` [novo] -- Mapear arquivos e relações pelas FKs indicadas -- limitar atribuição a campos permitidos.
- [ ] `app/Models/AtaServico.php` -- Mapear colunas adicionais e proteger atributos restritos -- evitar exposição por serialização.
- [ ] `database/schema/pgsql-schema.sql`, `docs/banco/db.md` -- Executar `./scripts/banco-atualizar.sh` e revisar ambos os arquivos -- sincronizar esquema e catálogo.
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar extensões do dicionário quando aprovadas -- evitar divergência estrutural.
- [ ] `app/Funcionalidades/Integracoes/DrivePrivado.php` [novo] -- Verificar pasta e ACL, reconciliar ID externo, versão e SHA-256 antes de reenviar e servir download autorizado via aplicação -- impedir compartilhamento público e duplicação.
- [ ] `app/Jobs/ArquivarAtaServico.php` [novo] -- Consumir arquivo pendente após commit com lock por efeito, registrar falha redigida e retomar por chave -- tolerar timeout e credencial inválida.
- [ ] `routes/console.php` -- Agendar retomada de pendências pelo mesmo job -- recuperar falha de despacho.
- [ ] `app/Policies/FinalizacaoServicoPolicy.php` [novo] -- Definir capacidades para finalizar como SG e autorizar leitura documental separadamente por revisão -- revalidar mandato inclusive após sessão dormente.
- [ ] `app/Funcionalidades/Servico/FinalizacaoServico.php` [novo] -- Bloquear ata conferida, validar versão, gerar PDF privado do snapshot e registrar finalização, revisão e arquivo pendente como outbox documental. Recuperar pendências após commit por chave ata/revisão/efeito. -- cumprir a matriz e auditar sem conteúdo pessoal.
- [ ] `app/Http/Controllers/FinalizacaoServicoController.php` [novo] -- Validar entrada, chamar Gate com a Policy e delegar ao domínio -- impedir alteração direta de campos protegidos.
- [ ] `app/Providers/AppServiceProvider.php` -- Registrar gates explícitos da Policy por ação -- compartilhar autorização com Blade.
- [ ] `routes/web.php` -- POST /admin/servico/atas/{ata}/finalizar e GET /admin/servico/revisoes/{revisao}/pdf sob auth e usuario.ativo nas rotas privadas, com CSRF nas mutações -- proteger acesso direto.
- [ ] `resources/views/servico/finalizacaoservico.blade.php` [novo] -- Estender layouts.base, renderizar ações permitidas, resultados e erros da matriz com foco e anúncio acessível -- permitir uso móvel e por teclado.
- [ ] `tests/Feature/FinalizacaoServicoTest.php` [novo] -- Usar fixtures sintéticas de SG vigente, expirado, CG, moderador e visitante. Testar cada linha da matriz isoladamente e os quatro AC por HTTP, incluindo sessão dormente, repetição, rollback e corrida em PostgreSQL -- demonstrar sucesso e negações sem vazamento.

**Acceptance Criteria:**
- **AC-01.** **Given** ata conferida com dados e autoridade válidos; **When** SG solicitar finalização; **Then** gerar versão oficial identificada e PDF, registrar metadados PostgreSQL e arquivar em pasta privada Drive com ACL verificada.
- **AC-02.** **Given** Drive indisponível, credencial inválida ou upload incerto; **When** finalizar; **Then** não afirmar PDF arquivado sem confirmação; manter estado recuperável/reconciliação, sem duplicar arquivo nem perder a versão da ata.
- **AC-03.** **Given** repetição, duas finalizações concorrentes ou upload concluído após timeout; **When** retentar; **Then** deduplicar operação por versão/efeito e reconciliar ID/hashes do objeto com metadados sem substituir arquivo anterior.
- **AC-04.** **Given** visitante, servidor comum ou link público manipulado; **When** abrir PDF/listar IDs; **Then** negar acesso ao documento e às justificativas, aplicando ACL Drive e Policy Laravel coerentes.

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
