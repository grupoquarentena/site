---
title: 'Migrar atas regulares preservando registros e versões'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** A memória das reuniões pode perder autoria histórica ou reaparecer em resumos públicos.

**Approach:** Mapear Responses para atas por ocorrência e versões oficiais. Preservar membros_total, partilhas_total, campos históricos, texto original e estado editorial em_triagem. Conferir a versão sob bloqueio antes de atualizar.

## Boundaries & Constraints

**Always:** 15.1 e destino oficial do Epic 5. **RF principais:** `RF-MIGRACAO-001`. Aplicar os contratos de [15.2](../planning-artifacts/epics/epic-15.md#story-15-2) e do [índice](../planning-artifacts/epics.md) aos quatro ACs. RNF-03–05/08/09/12/17, RB-01–05/12/20/21, CA-09/14/18, UX-DR28/50/58/63.

**Never:** Sem repetir workflow de rascunho oficial como usuário fictício; proveniência distingue importação. Não inferir identidade por nome ou Zoom, substituir NULL por zero, publicar automaticamente ou simular produtor ausente. IA é opcional. Não presumir Telegram ou IA ativos.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog mantido após CONCERNS aceito na Issue #36. Só 1.1 foi autorizada.
- Gate: E2-K para texto misto e PII, esquema, campos, paridade por servidores antigos e autoridade editorial — permanece aberto (aplica-se antes de tratar texto afetado ou publicar o acervo, conforme a decisão).
- Gate: E3-A/F/P/T/N/H — permanece aberto (aplica-se antes de consumir a parcela real afetada). Validar autoridade por fonte/classe/ação, formatos e limites, custódia operacional, cadeia de versões, revisão humana e compatibilidade do pacote.
- Gate: D3–D7 e continuidade administrativa nos respectivos consumidores — permanece aberto (aplica-se antes de habilitar a capacidade afetada de credenciais, escala, destituição, delegação, elevação ou recuperação administrativa).
- D1 (prova independente e identidade da instalação) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Em America/Bahia usar início inclusivo às 00:00 e fim exclusivo às 00:00 do dia seguinte à data final inclusiva, converter para UTC e contar seis meses ou um ano pelo calendário.
- Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias como valores iniciais sujeitos a homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Conferência | Duas ocorrências com grafia igual | Atas distintas sem envio de resumo | Hora ambígua ou versão superada bloqueia alteração |
| Acesso | Mandato expirado ou shell sem prova | Negar sem revelar conteúdo | Registrar recusa sanitizada |
| Retomada | Interrupção e replay concorrente | Preservar decisões e efeitos únicos | Reverter transação incompleta e sinalizar conflito |

</frozen-after-approval>

## Code Map

- `app/Console/Commands/CriarUsuario.php`, `tests/Feature/CriarUsuarioTest.php` -- referências de comando Artisan e teste da saída.
- `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade pessoal. Conferir vínculo e atividade de ambos.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php`, `database/schema/pgsql-schema.sql` -- baseline de identidade e runtime. Confirmar destinos entregues antes de integrar.
- `routes/console.php`, `routes/web.php`, `resources/views/admin/inicio.blade.php` -- manter sem agendamento, rota HTTP ou tela de migração. Usar CLI privada.
- `app/Funcionalidades/Reunioes/ImportarAtas.php` [novo] -- operação prevista para o escopo autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/ImportarAtasPolicy.php` [novo] -- verificar capacidade por ação, classe, fonte e vigência para responsável autorizado pelo acervo de reuniões. Reaplicar a Policy em filtros e exports -- separar execução técnica, decisão e leitura. Root somente em sessão pessoal elevada, justificada, temporária e auditada.
- [ ] `app/Console/Commands/MigrarLote.php` [previsto em 15.1] -- integrar o adaptador ao comando de lote e ao ProcessarLote de 15.1 e invocar a Policy via Gate com ator verificado -- recusar autorização ausente antes de ler dados e revalidar antes de gravar.
- [ ] `app/Funcionalidades/Reunioes/ImportarAtas.php` [novo] -- Mapear Responses para atas por ocorrência e versões oficiais. Preservar membros_total, partilhas_total, campos históricos, texto original e estado editorial em_triagem. Conferir a versão sob bloqueio antes de atualizar. -- conservar evidência por fonte e versão. Transacionar efeitos locais, auditoria e eventual intenção outbox juntos. HTTP somente após commit.
- [ ] `tests/Feature/ImportarAtasTest.php` [novo] -- criar fixtures sintéticas da matriz e dos quatro ACs, testar sucesso, recusa, sessão dormente, rollback e repetição -- conferir ausência de PII em erros e logs. Nas cargas, variar lote, mapa, hash e ordem com duas conexões PostgreSQL e verificar efeito único e preservação de correções.
- [ ] `CHANGELOG.md` -- resumir a capacidade quando implementada -- distinguir entrega de homologação operacional.

**Acceptance Criteria:**
- **AC-01.** **Given** planilha Responses inventariada, mapa e campo histórico completo; **When** importar lote de atas; **Then** criar registros em triagem por ocorrência, preservar texto/nome original, valores/contagens e origem/linha/hash sem autor fictício.
- **AC-02.** **Given** data/horário ambíguos, mesmas grafias ou referência financeira declarativa; **When** transformar; **Then** manter exceção para revisão humana; não fundir pessoas nem gerar lançamento contábil/Kit por simples carga.
- **AC-03.** **Given** ata histórica já importada ou lote repetido; **When** reprocessar; **Then** upsert apenas quando identidade estável e versão compatível, sem sobrepor correção autorizada mais recente.
- **AC-04.** **Given** lote não foi liberado editorialmente; **When** abrir relatório público/resumo; **Then** manter em_triagem, sem publicação nominal ou disparos externos.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo ImportarAtasTest e recusas da matriz.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de integridade, concorrência ou repetição no escopo testado.
- `git diff --check` -- saída vazia e código zero.

Nas projeções afetadas, verificar celular, teclado, leitor de tela e indisponibilidade. Exigir prova real autorizada para homologar provedor externo.
