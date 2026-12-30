---
title: 'Migrar encargos, escalas, atas de serviço e documentos'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Registros antigos podem conceder acesso indevido ou sugerir presenças inexistentes.

**Approach:** Separar a adaptação de designacoes_servico e escalas_reuniao da referência privada a atas_servico e documentos. Validar intervalos e autoridade sem ativação implícita. Conferir versão e ACL do PDF.

## Boundaries & Constraints

**Always:** 15.1 e recuperação 14 do escopo selecionado; mandatos/escalas usam somente 1/2, documentos/atas de serviço usam somente os produtores pertinentes de 8. **RF principais:** `RF-MIGRACAO-004`, `RF-MIGRACAO-005`. Aplicar os contratos de [15.5](../planning-artifacts/epics/epic-15.md#story-15-5) e do [índice](../planning-artifacts/epics.md) aos quatro ACs. RNF-03–05/08/09/12, RB-04/05/11/12/15/16/22, CA-09/19/24/38, UX-DR40/47/48/50/63.

**Never:** Uma carga não concede mandato atual sem validação de vigência e autoridade. Não inferir identidade por nome ou Zoom, substituir NULL por zero, publicar automaticamente ou simular produtor ausente. IA é opcional. Não presumir Telegram ou IA ativos.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog mantido após CONCERNS aceito na Issue #36. Só 1.1 foi autorizada.
- Gate: 02/05/09, D4 para titularidade e escala, D5 se houver destituição, acesso documental e recuperação — permanece aberto (aplica-se antes de migrar a parcela correspondente).
- Gate: E3-A/F/P/T/N/H — permanece aberto (aplica-se antes de consumir a parcela real afetada). Validar autoridade por fonte/classe/ação, formatos e limites, custódia operacional, cadeia de versões, revisão humana e compatibilidade do pacote.
- Gate: D3–D7 e continuidade administrativa nos respectivos consumidores — permanece aberto (aplica-se antes de habilitar a capacidade afetada de credenciais, escala, destituição, delegação, elevação ou recuperação administrativa).
- D1 (prova independente e identidade da instalação) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Em America/Bahia usar início inclusivo às 00:00 e fim exclusivo às 00:00 do dia seguinte à data final inclusiva, converter para UTC e contar seis meses ou um ano pelo calendário.
- Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias como valores iniciais sujeitos a homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Conferência | Ata com presentes_total 8 e faltas_total NULL | Agregados filtráveis sem nomes criados | PDF ausente bloqueia o item documental |
| Acesso | Mandato expirado ou shell sem prova | Negar sem revelar conteúdo | Registrar recusa sanitizada |
| Retomada | Interrupção e replay concorrente | Preservar decisões e efeitos únicos | Reverter transação incompleta e sinalizar conflito |

</frozen-after-approval>

## Code Map

- `app/Console/Commands/CriarUsuario.php`, `tests/Feature/CriarUsuarioTest.php` -- referências de comando Artisan e teste da saída.
- `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade pessoal. Conferir vínculo e atividade de ambos.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php`, `database/schema/pgsql-schema.sql` -- baseline de identidade e runtime. Confirmar destinos entregues antes de integrar.
- `routes/console.php`, `routes/web.php`, `resources/views/admin/inicio.blade.php` -- manter sem agendamento, rota HTTP ou tela de migração. Usar CLI privada.
- `app/Funcionalidades/Servico/ImportarServico.php` [novo] -- operação prevista para o escopo autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Funcionalidades/Servico/ImportarDocumentosServico.php` [novo] -- isolar o adaptador documental do quadro de serviço -- permitir carga sem Drive. Antes do build, avaliar formatos reais e ratificar divisão mínima com rastreabilidade se exceder um agente. Exigir ambos os adaptadores aplicáveis no aceite integral.
- [ ] `app/Policies/ImportarServicoPolicy.php` [novo] -- verificar capacidade por ação, classe, fonte e vigência para SG/CG e responsáveis antigos autorizados. Reaplicar a Policy em filtros e exports -- separar execução técnica, decisão e leitura. Root somente em sessão pessoal elevada, justificada, temporária e auditada.
- [ ] `app/Console/Commands/MigrarLote.php` [previsto em 15.1] -- integrar o adaptador ao comando de lote e ao ProcessarLote de 15.1 e invocar a Policy via Gate com ator verificado -- recusar autorização ausente antes de ler dados e revalidar antes de gravar.
- [ ] `app/Funcionalidades/Servico/ImportarServico.php` [novo] -- Separar a adaptação de designacoes_servico e escalas_reuniao da referência privada a atas_servico e documentos. Validar intervalos e autoridade sem ativação implícita. Conferir versão e ACL do PDF. -- conservar evidência por fonte e versão. Transacionar efeitos locais, auditoria e eventual intenção outbox juntos. HTTP somente após commit.
- [ ] `tests/Feature/ImportarServicoTest.php` [novo] -- criar fixtures sintéticas da matriz e dos quatro ACs, testar sucesso, recusa, sessão dormente, rollback e repetição -- conferir ausência de PII em erros e logs. Nas cargas, variar lote, mapa, hash e ordem com duas conexões PostgreSQL e verificar efeito único e preservação de correções.
- [ ] `CHANGELOG.md` -- resumir a capacidade quando implementada -- distinguir entrega de homologação operacional.

**Acceptance Criteria:**
- **AC-01.** **Given** fonte de servidores com datas e nomes históricos; **When** migrar mandatos/escalas; **Then** preservar estado/vigência e origem; vincular pessoa apenas após revisão humana de homônimos.
- **AC-02.** **Given** documento ou PDF histórico de ata de serviço; **When** importar/referenciar; **Then** registrar identificador/versão/ACL Drive sem sobrescrever original, preservando agregados conhecidos.
- **AC-03.** **Given** acervo contém só presentes_total/faltas_total/justificadas_total; **When** conciliar; **Then** não gerar lista nominal fictícia nem converter NULL em zero.
- **AC-04.** **Given** falta documento ou encargo com intervalo inconsistente; **When** reconciliar; **Then** registrar divergência e bloquear liberação daquele item/lote até decisão competente.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo ImportarServicoTest e recusas da matriz.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de integridade, concorrência ou repetição no escopo testado.
- `git diff --check` -- saída vazia e código zero.

Nas projeções afetadas, verificar celular, teclado, leitor de tela e indisponibilidade. Exigir prova real autorizada para homologar provedor externo.
