---
title: 'Migrar histórico Kit sob segregação e sem contato indevido'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** A recarga de remessas pode expor contatos ou reabrir expedições concluídas.

**Approach:** Relacionar kits_ingresso e remessas pelo vínculo confirmado. Usar cifra e estados oficiais, anexar eventos somente com rastreio disponível e suprimir solicitações, avisos e chamadas postais.

## Boundaries & Constraints

**Always:** 15.1 e capacidades Kit de 6.1/6.2/6.4/6.5 para estados/endereço/remessas; persistência de eventos de 6.6 somente quando a fonte contiver rastreio, e recuperação do escopo em 14. **RF principais:** `RF-MIGRACAO-002`. Aplicar os contratos de [15.3](../planning-artifacts/epics/epic-15.md#story-15-3) e do [índice](../planning-artifacts/epics.md) aos quatro ACs. RNF-03–05/08/09/12/17, RB-07/12/17/21, CA-07/09/16/22/36, UX-DR34–36/50/63.

**Never:** Não alterar serviço postal externo nem reconstituir endereço ausente de forma inferida. Não inferir identidade por nome ou Zoom, substituir NULL por zero, publicar automaticamente ou simular produtor ausente. IA é opcional. Não presumir Telegram ou IA ativos.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog mantido após CONCERNS aceito na Issue #36. Só 1.1 foi autorizada.
- Gate: 03/05/09 na operação Kit, autorização exclusiva e prova de recuperação da classe — permanece aberto (aplica-se antes de carregar dados reais).
- Gate: E3-A/F/P/T/N/H — permanece aberto (aplica-se antes de consumir a parcela real afetada). Validar autoridade por fonte/classe/ação, formatos e limites, custódia operacional, cadeia de versões, revisão humana e compatibilidade do pacote.
- Gate: D3–D7 e continuidade administrativa nos respectivos consumidores — permanece aberto (aplica-se antes de habilitar a capacidade afetada de credenciais, escala, destituição, delegação, elevação ou recuperação administrativa).
- D1 (prova independente e identidade da instalação) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Em America/Bahia usar início inclusivo às 00:00 e fim exclusivo às 00:00 do dia seguinte à data final inclusiva, converter para UTC e contar seis meses ou um ano pelo calendário.
- Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias como valores iniciais sujeitos a homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Conferência | Ingresso confirmado com remessa expedida | Estado preservado e nenhuma mensagem | Endereço divergente fica restrito ao Coordenador Kit |
| Acesso | Mandato expirado ou shell sem prova | Negar sem revelar conteúdo | Registrar recusa sanitizada |
| Retomada | Interrupção e replay concorrente | Preservar decisões e efeitos únicos | Reverter transação incompleta e sinalizar conflito |

</frozen-after-approval>

## Code Map

- `app/Console/Commands/CriarUsuario.php`, `tests/Feature/CriarUsuarioTest.php` -- referências de comando Artisan e teste da saída.
- `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade pessoal. Conferir vínculo e atividade de ambos.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php`, `database/schema/pgsql-schema.sql` -- baseline de identidade e runtime. Confirmar destinos entregues antes de integrar.
- `routes/console.php`, `routes/web.php`, `resources/views/admin/inicio.blade.php` -- manter sem agendamento, rota HTTP ou tela de migração. Usar CLI privada.
- `app/Funcionalidades/KitIngresso/ImportarKit.php` [novo] -- operação prevista para o escopo autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/ImportarKitPolicy.php` [novo] -- verificar capacidade por ação, classe, fonte e vigência para Coordenador Kit vigente, com execução técnica sob autorização específica da classe. Reaplicar a Policy em filtros e exports -- separar execução técnica, decisão e leitura. Root somente em sessão pessoal elevada, justificada, temporária e auditada.
- [ ] `app/Console/Commands/MigrarLote.php` [previsto em 15.1] -- integrar o adaptador ao comando de lote e ao ProcessarLote de 15.1 e invocar a Policy via Gate com ator verificado -- recusar autorização ausente antes de ler dados e revalidar antes de gravar.
- [ ] `app/Funcionalidades/KitIngresso/ImportarKit.php` [novo] -- Relacionar kits_ingresso e remessas pelo vínculo confirmado. Usar cifra e estados oficiais, anexar eventos somente com rastreio disponível e suprimir solicitações, avisos e chamadas postais. -- conservar evidência por fonte e versão. Transacionar efeitos locais, auditoria e eventual intenção outbox juntos. HTTP somente após commit.
- [ ] `tests/Feature/ImportarKitTest.php` [novo] -- criar fixtures sintéticas da matriz e dos quatro ACs, testar sucesso, recusa, sessão dormente, rollback e repetição -- conferir ausência de PII em erros e logs. Nas cargas, variar lote, mapa, hash e ordem com duas conexões PostgreSQL e verificar efeito único e preservação de correções.
- [ ] `CHANGELOG.md` -- resumir a capacidade quando implementada -- distinguir entrega de homologação operacional.

**Acceptance Criteria:**
- **AC-01.** **Given** fonte Kit autorizada e mapa de ingresso/remessa conferido; **When** importar lote; **Then** preservar estado, contato cifrado, código protegido, eventos e origem/linha sob Policy Kit.
- **AC-02.** **Given** homônimo, endereço divergente ou ingresso sem vínculo confiável; **When** mapear; **Then** registrar sugestão/pendência para o Coordenador Kit; servidores antigos recebem apenas contexto legitimamente autorizado e sanitizado, nunca PII Kit por integrarem a equipe. Não fundir automaticamente nem conceder acesso operacional ao executor técnico por posse do shell; aplicar E3-A/P e exclusividade da fonte.
- **AC-03.** **Given** remessa histórica expedida e evento de ata reprocessado; **When** integrar; **Then** não criar novo Kit ou reenviar solicitação/endereço/código de rastreio.
- **AC-04.** **Given** CG/SG, público ou arquivo de relatório geral; **When** consultar resultado da migração; **Then** não revelar payload bruto, telefone, endereço nem código individual.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo ImportarKitTest e recusas da matriz.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de integridade, concorrência ou repetição no escopo testado.
- `git diff --check` -- saída vazia e código zero.

Nas projeções afetadas, verificar celular, teclado, leitor de tela e indisponibilidade. Exigir prova real autorizada para homologar provedor externo.
