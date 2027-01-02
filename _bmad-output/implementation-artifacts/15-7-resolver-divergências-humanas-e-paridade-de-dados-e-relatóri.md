---
title: 'Resolver divergências humanas e paridade de dados e relatórios'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Sugestões ambíguas e totais incompatíveis podem virar vínculos e números públicos.

**Approach:** Listar conflitos_importacao por lote na CLI. Registrar decisão, autor, motivo e versão na trilha. Comparar projeções existentes com a fonte e revalidar bloqueios, versão e opt-out sob trava na liberação editorial.

## Boundaries & Constraints

**Always:** 15.1, carga/equivalência pertinente ao lote ou rotina em avaliação dentre 15.2–15.6 e mapa/decisões de 3.3/3.4; não todas as cargas em conjunto. **RF principais:** `RF-MIGRACAO-011`, `RF-MIGRACAO-016`. Aplicar os contratos de [15.7](../planning-artifacts/epics/epic-15.md#story-15-7) e do [índice](../planning-artifacts/epics.md) aos quatro ACs. RNF-03–05/09/12/17, RB-10/12–14/20/21, CA-09/14/18/22/30/37, UX-DR50/54/58/63.

**Never:** Nunca aceitar colapsar homônimos apenas por nome ou deixar entrada sem origem rastreável. Não inferir identidade por nome ou Zoom, substituir NULL por zero, publicar automaticamente ou simular produtor ausente. IA é opcional. Não presumir Telegram ou IA ativos.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog mantido após CONCERNS aceito na Issue #36. Só 1.1 foi autorizada.
- Gate: 05/09, tolerâncias, paridade, autoridade editorial por classe e E2-K quando houver texto misto — permanece aberto (aplica-se antes de aceitar diferenças ou liberar histórico).
- Gate: E3-A/F/P/T/N/H — permanece aberto (aplica-se antes de consumir a parcela real afetada). Validar autoridade por fonte/classe/ação, formatos e limites, custódia operacional, cadeia de versões, revisão humana e compatibilidade do pacote.
- Gate: D3–D7 e continuidade administrativa nos respectivos consumidores — permanece aberto (aplica-se antes de habilitar a capacidade afetada de credenciais, escala, destituição, delegação, elevação ou recuperação administrativa).
- D1 (prova independente e identidade da instalação) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Em America/Bahia usar início inclusivo às 00:00 e fim exclusivo às 00:00 do dia seguinte à data final inclusiva, converter para UTC e contar seis meses ou um ano pelo calendário.
- Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias como valores iniciais sujeitos a homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Conferência | Homônimos com confirmação documentada de apenas um vínculo | Reaplicar somente o efeito confirmado | Decisão vencida ou adiada impede liberação dependente |
| Acesso | Mandato expirado ou shell sem prova | Negar sem revelar conteúdo | Registrar recusa sanitizada |
| Retomada | Interrupção e replay concorrente | Preservar decisões e efeitos únicos | Reverter transação incompleta e sinalizar conflito |

</frozen-after-approval>

## Code Map

- `app/Console/Commands/CriarUsuario.php`, `tests/Feature/CriarUsuarioTest.php` -- referências de comando Artisan e teste da saída.
- `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade pessoal. Conferir vínculo e atividade de ambos.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php`, `database/schema/pgsql-schema.sql` -- baseline de identidade e runtime. Confirmar destinos entregues antes de integrar.
- `routes/console.php`, `routes/web.php`, `resources/views/admin/inicio.blade.php` -- manter sem agendamento, rota HTTP ou tela de migração. Usar CLI privada.
- `app/Funcionalidades/Integracoes/ReconciliarAcervo.php` [novo] -- operação prevista para o escopo autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/ReconciliarAcervoPolicy.php` [novo] -- verificar capacidade por ação, classe, fonte e vigência para equipe de servidores antigos e responsáveis de domínio. Reaplicar a Policy em filtros e exports -- separar execução técnica, decisão e leitura. Root somente em sessão pessoal elevada, justificada, temporária e auditada.
- [ ] `app/Console/Commands/ReconciliarAcervoCommand.php` [novo] -- implementar comando Artisan com escopo explícito e saída sanitizada e invocar a Policy via Gate com ator verificado -- recusar autorização ausente antes de ler dados e revalidar antes de gravar.
- [ ] `app/Funcionalidades/Integracoes/ReconciliarAcervo.php` [novo] -- Listar conflitos_importacao por lote na CLI. Registrar decisão, autor, motivo e versão na trilha. Comparar projeções existentes com a fonte e revalidar bloqueios, versão e opt-out sob trava na liberação editorial. -- conservar evidência por fonte e versão. Transacionar efeitos locais, auditoria e eventual intenção outbox juntos. HTTP somente após commit.
- [ ] `tests/Feature/ReconciliarAcervoTest.php` [novo] -- criar fixtures sintéticas da matriz e dos quatro ACs, testar sucesso, recusa, sessão dormente, rollback e repetição -- conferir ausência de PII em erros e logs. Nas cargas, variar lote, mapa, hash e ordem com duas conexões PostgreSQL e verificar efeito único e preservação de correções.
- [ ] `CHANGELOG.md` -- resumir a capacidade quando implementada -- distinguir entrega de homologação operacional.

**Acceptance Criteria:**
- **AC-01.** **Given** nomes/ingressos/fichas/serviço com grafia semelhante; **When** abrir revisão; **Then** apresentar sugestões com contexto/evidência e permitir confirmar/rejeitar/adiar com justificativa humana.
- **AC-02.** **Given** planilha/Looker e destino no mesmo período/definição; **When** comparar totais; **Then** documentar fonte, fórmula, campos excluídos, diferenças e aceitação pelo dono do dado.
- **AC-03.** **Given** fusão rejeitada, dado desconhecido ou divergência ainda aberta; **When** tentar liberar lote; **Then** não consolidar vínculo nem publicar número que depende da decisão pendente.
- **AC-04.** **Given** reprocessamento depois de nova decisão humana; **When** executar novamente; **Then** preservar decisão/autor/versão e atualizar somente efeitos vinculados, sem alterar acervo original. Após saneamento editorial humano do escopo, a CLI permite liberação explícita `em_triagem → liberado` por autoridade editorial homologada, com motivo, versão esperada, trilha e ausência de bloqueios; aceite técnico/financeiro não a substitui. Negar autoridade ausente/decisão obsoleta/pendência e preservar opt-out no replay/recarga, sem consentimento individual novo por linha ou publicação de Kit/Zoom/pagador.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo ReconciliarAcervoTest e recusas da matriz.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de integridade, concorrência ou repetição no escopo testado.
- `git diff --check` -- saída vazia e código zero.

Nas projeções afetadas, verificar celular, teclado, leitor de tela e indisponibilidade. Exigir prova real autorizada para homologar provedor externo.
