---
title: 'Realizar virada assistida por rotina e testar retorno'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Dois gatilhos ativos podem duplicar efeitos e dificultar o retorno.

**Approach:** Conferir aceite, reprocessamento, backup e restore por rotina. Registrar checklist e versão na auditoria antes da troca assistida. Delimitar o último efeito confirmado, suspender novas escritas na contingência e reconciliar o intervalo antes de retomar a origem anterior.

## Boundaries & Constraints

**Always:** 15.1 e carga, equivalência e reconciliação de 15.2–15.7 pertinentes à fonte/rotina selecionada, backup/restore 14 e capacidades reais usadas por esse escopo. Não exige cargas de outros domínios para cutover parcial; encerramento integral exige todas as fontes/rotinas aplicáveis. **RF principais:** `RF-AUTOMACOES-015`. Aplicar os contratos de [15.8](../planning-artifacts/epics/epic-15.md#story-15-8) e do [índice](../planning-artifacts/epics.md) aos quatro ACs. RNF-01/03–05/08/09/11/12/16/17, RB-12/13/17/20, CA-12/14/17/18/35, UX-DR49/50/53/63.

**Never:** Virada incremental por domínio, jamais big-bang obrigatório. Não inferir identidade por nome ou Zoom, substituir NULL por zero, publicar automaticamente ou simular produtor ausente. IA é opcional. Não presumir Telegram ou IA ativos.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog mantido após CONCERNS aceito na Issue #36. Só 1.1 foi autorizada.
- Gate: 05/09/11, autorização humana, homologação por rotina, recuperação e rollback comprovados — permanece aberto (aplica-se antes de desligar qualquer gatilho legado).
- Gate: E3-A/F/P/T/N/H — permanece aberto (aplica-se antes de consumir a parcela real afetada). Validar autoridade por fonte/classe/ação, formatos e limites, custódia operacional, cadeia de versões, revisão humana e compatibilidade do pacote.
- Gate: D3–D7 e continuidade administrativa nos respectivos consumidores — permanece aberto (aplica-se antes de habilitar a capacidade afetada de credenciais, escala, destituição, delegação, elevação ou recuperação administrativa).
- D1 (prova independente e identidade da instalação) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Em America/Bahia usar início inclusivo às 00:00 e fim exclusivo às 00:00 do dia seguinte à data final inclusiva, converter para UTC e contar seis meses ou um ano pelo calendário.
- Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias como valores iniciais sujeitos a homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Conferência | Webhook repetido na janela aprovada | Um efeito e duplicidade rastreada | Falha aciona retorno ensaiado e impede aceite global |
| Acesso | Mandato expirado ou shell sem prova | Negar sem revelar conteúdo | Registrar recusa sanitizada |
| Retomada | Interrupção e replay concorrente | Preservar decisões e efeitos únicos | Reverter transação incompleta e sinalizar conflito |

</frozen-after-approval>

## Code Map

- `app/Console/Commands/CriarUsuario.php`, `tests/Feature/CriarUsuarioTest.php` -- referências de comando Artisan e teste da saída.
- `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade pessoal. Conferir vínculo e atividade de ambos.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php`, `database/schema/pgsql-schema.sql` -- baseline de identidade e runtime. Confirmar destinos entregues antes de integrar.
- `routes/console.php`, `routes/web.php`, `resources/views/admin/inicio.blade.php` -- manter sem agendamento, rota HTTP ou tela de migração. Usar CLI privada.
- `app/Funcionalidades/Integracoes/ConduzirVirada.php` [novo] -- operação prevista para o escopo autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/ConduzirViradaPolicy.php` [novo] -- verificar capacidade por ação, classe, fonte e vigência para responsável institucional pela transição. Reaplicar a Policy em filtros e exports -- separar execução técnica, decisão e leitura. Root somente em sessão pessoal elevada, justificada, temporária e auditada.
- [ ] `app/Console/Commands/ConduzirViradaCommand.php` [novo] -- implementar comando Artisan com escopo explícito e saída sanitizada e invocar a Policy via Gate com ator verificado -- recusar autorização ausente antes de ler dados e revalidar antes de gravar.
- [ ] `app/Funcionalidades/Integracoes/ConduzirVirada.php` [novo] -- Conferir aceite, reprocessamento, backup e restore por rotina. Registrar checklist e versão na auditoria antes da troca assistida. Delimitar o último efeito confirmado, suspender novas escritas na contingência e reconciliar o intervalo antes de retomar a origem anterior. -- conservar evidência por fonte e versão. Transacionar efeitos locais, auditoria e eventual intenção outbox juntos. HTTP somente após commit.
- [ ] `tests/Feature/ConduzirViradaTest.php` [novo] -- criar fixtures sintéticas da matriz e dos quatro ACs, testar sucesso, recusa, sessão dormente, rollback e repetição -- conferir ausência de PII em erros e logs. Nas cargas, variar lote, mapa, hash e ordem com duas conexões PostgreSQL e verificar efeito único e preservação de correções.
- [ ] `CHANGELOG.md` -- resumir a capacidade quando implementada -- distinguir entrega de homologação operacional.

**Acceptance Criteria:**
- **AC-01.** **Given** fonte/rotina com equivalência, backup, paridade e aceite específico; **When** autorizar cutover de escopo; **Then** registrar responsável, data, versão, checklist e reversão; somente então desabilitar gatilho legado correspondente.
- **AC-02.** **Given** reprocessamento, webhook duplicado ou execução simultânea antiga/nova; **When** realizar janela de virada; **Then** garantir um efeito por identidade de negócio e detectar duplicidade sem processar silenciosamente em duas fontes.
- **AC-03.** **Given** divergência, indisponibilidade ou recuperação falha após cutover; **When** acionar contingência; **Then** reverter escopo com procedimento ensaiado, registro de decisão e preservação da trilha sem perda de dados.
- **AC-04.** **Given** parte do acervo ainda não inventariada ou ativo desconhecido; **When** tentar declarar migração integral concluída; **Then** negar aceite global até classificar toda fonte ativa/aplicável ou descontinuá-la formalmente.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo ConduzirViradaTest e recusas da matriz.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de integridade, concorrência ou repetição no escopo testado.
- `git diff --check` -- saída vazia e código zero.

Nas projeções afetadas, verificar celular, teclado, leitor de tela e indisponibilidade. Exigir prova real autorizada para homologar provedor externo.
