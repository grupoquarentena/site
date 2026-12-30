---
title: 'Criar lote de migração rastreável com reprocessamento controlado'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Responsáveis precisam distinguir retomadas de novas importações e explicar cada linha.

**Approach:** Validar o pacote E3-H/T antes de abrir o lote. Reservar a identidade no destino sob restrição única, conferir versão e correlacionar repetições ao efeito original. Somar resultados exclusivos por linha e contar avisos separadamente.

## Boundaries & Constraints

**Always:** 3.1–3.4 diagnóstico e 14.1–14.3 recuperação do escopo. **RF principais:** `RF-MIGRACAO-010`. Aplicar os contratos de [15.1](../planning-artifacts/epics/epic-15.md#story-15-1) e do [índice](../planning-artifacts/epics.md) aos quatro ACs. RNF-03–05/08/09/12/16, RB-05/12–14/17/20/21, CA-09/14/17/18, UX-DR50/63.

**Never:** Não publicar dado importado automaticamente; operação real requer gate de fonte/backup/autorização. Não inferir identidade por nome ou Zoom, substituir NULL por zero, publicar automaticamente ou simular produtor ausente. IA é opcional. Não presumir Telegram ou IA ativos.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog mantido após CONCERNS aceito na Issue #36. Só 1.1 foi autorizada.
- Gate: autorização por fonte, guarda e retorno de arquivos, critérios de reconciliação e recuperação — permanece aberto (aplica-se antes de abrir lote real).
- Gate: E3-A/F/P/T/N/H — permanece aberto (aplica-se antes de consumir a parcela real afetada). Validar autoridade por fonte/classe/ação, formatos e limites, custódia operacional, cadeia de versões, revisão humana e compatibilidade do pacote.
- Gate: D3–D7 e continuidade administrativa nos respectivos consumidores — permanece aberto (aplica-se antes de habilitar a capacidade afetada de credenciais, escala, destituição, delegação, elevação ou recuperação administrativa).
- D1 (prova independente e identidade da instalação) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Em America/Bahia usar início inclusivo às 00:00 e fim exclusivo às 00:00 do dia seguinte à data final inclusiva, converter para UTC e contar seis meses ou um ano pelo calendário.
- Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias como valores iniciais sujeitos a homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Conferência | Manifesto válido com três linhas | Uma importada, uma duplicada e uma em quarentena | Hash adulterado bloqueia abertura. Colisão incerta exige revisão |
| Acesso | Mandato expirado ou shell sem prova | Negar sem revelar conteúdo | Registrar recusa sanitizada |
| Retomada | Interrupção e replay concorrente | Preservar decisões e efeitos únicos | Reverter transação incompleta e sinalizar conflito |

</frozen-after-approval>

## Code Map

- `app/Console/Commands/CriarUsuario.php`, `tests/Feature/CriarUsuarioTest.php` -- referências de comando Artisan e teste da saída.
- `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade pessoal. Conferir vínculo e atividade de ambos.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php`, `database/schema/pgsql-schema.sql` -- baseline de identidade e runtime. Confirmar destinos entregues antes de integrar.
- `routes/console.php`, `routes/web.php`, `resources/views/admin/inicio.blade.php` -- manter sem agendamento, rota HTTP ou tela de migração. Usar CLI privada.
- `app/Funcionalidades/Integracoes/ProcessarLote.php` [novo] -- operação prevista para o escopo autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000001_criar_controle_importacao.php` [novo] -- criar PK bigint em cada tabela, FKs de lote e de usuário responsável, índices por lote e resultado -- garantir proveniência e consulta de pendências.
- [ ] `app/Models/LoteImportacao.php` [novo] -- mapear lotes_importacao (fonte, arquivo_sha256 char(64), iniciado_em, finalizado_em anulável, estado, responsavel_id) -- relacionar relatório e aceite à execução.
- [ ] `app/Models/RegistroImportado.php` [novo] -- mapear registros_importados (lote_id, linha_origem, tabela_destino, registro_destino_id anulável, hash_origem char(64), resultado) -- distinguir proveniência da chave única do domínio.
- [ ] `app/Models/ConflitoImportacao.php` [novo] -- mapear conflitos_importacao (lote_id, categoria, descricao, decisao e decidido_por anuláveis, estado) -- manter quarentena e vincular versões, avisos e transformações à auditoria correlacionada sem payload bruto.
- [ ] `database/schema/pgsql-schema.sql` e `docs/banco/db.md` -- executar `./scripts/banco-atualizar.sh` e revisar os dois resultados -- validar estrutura e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se houver mudança de decisão.
- [ ] `app/Policies/ProcessarLotePolicy.php` [novo] -- verificar capacidade por ação, classe, fonte e vigência para responsável pela migração autorizado. Reaplicar a Policy em filtros e exports -- separar execução técnica, decisão e leitura. Root somente em sessão pessoal elevada, justificada, temporária e auditada.
- [ ] `app/Console/Commands/MigrarLote.php` [novo] -- implementar comando Artisan com escopo explícito e saída sanitizada e invocar a Policy via Gate com ator verificado -- recusar autorização ausente antes de ler dados e revalidar antes de gravar.
- [ ] `app/Funcionalidades/Integracoes/ProcessarLote.php` [novo] -- Validar o pacote E3-H/T antes de abrir o lote. Reservar a identidade no destino sob restrição única, conferir versão e correlacionar repetições ao efeito original. Somar resultados exclusivos por linha e contar avisos separadamente. -- conservar evidência por fonte e versão. Transacionar efeitos locais, auditoria e eventual intenção outbox juntos. HTTP somente após commit.
- [ ] `tests/Feature/ProcessarLoteTest.php` [novo] -- criar fixtures sintéticas da matriz e dos quatro ACs, testar sucesso, recusa, sessão dormente, rollback e repetição -- conferir ausência de PII em erros e logs. Nas cargas, variar lote, mapa, hash e ordem com duas conexões PostgreSQL e verificar efeito único e preservação de correções.
- [ ] `CHANGELOG.md` -- resumir a capacidade quando implementada -- distinguir entrega de homologação operacional.

**Acceptance Criteria:**
- **AC-01.** **Given** pacote diagnóstico de 3 e destino existente; **When** CLI autorizada abrir lote por fonte; **Then** validar contrato E3-H/T: schema/versões compatíveis, manifesto/hashes, cadeia de decisões, referências e candidatos selecionados inequívocos, autorização vigente por classe, pendências e destinos físicos homologados. Negar pacote adulterado/incompatível/órfão ou decisão inválida sem conversão silenciosa; registrar lote/linha/arquivo/hash, transformações, resultados, contagens, avisos e decisões. Posse do shell não é autorização e não há tela de lotes.
- **AC-02.** **Given** lote interrompido, arquivo sobreposto/reordenado, novo hash/mapa ou dois lotes concorrentes da mesma fonte/negócio; **When** executar/retomar; **Then** deduplicar pela identidade estável de domínio independente de lote/posição/hash do arquivo e manter toda proveniência. Rejeitar colisão incerta para revisão humana, nunca unir por nome; revisão do mapa não autoriza segundo efeito nem sobrescreve correção posterior. Testar todas as cargas pertinentes entre lotes distintos e duas conexões PostgreSQL, além do replay idêntico.
- **AC-03.** **Given** linha inválida, origem incerta ou ambiguidade não revista; **When** processar; **Then** reter em quarentena de lote e contabilizar erro sem inventar identidade ou valor zero.
- **AC-04.** **Given** relatório final com linhas importadas/erros/avisos/duplicatas; **When** reconciliar; **Then** conciliar total de entrada com cada resultado e registrar assinatura/aceite do responsável.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/banco-atualizar.sh` -- snapshot e documentação reproduzem as três tabelas, índices e FKs.
- `./scripts/testar.sh` -- suíte Feature verde incluindo ProcessarLoteTest e recusas da matriz.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de integridade, concorrência ou repetição no escopo testado.
- `git diff --check` -- saída vazia e código zero.

Nas projeções afetadas, verificar celular, teclado, leitor de tela e indisponibilidade. Exigir prova real autorizada para homologar provedor externo.
