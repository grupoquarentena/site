---
title: 'Garantir propagação, histórico e revogação de publicação'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Interrupção ou restore pode reintroduzir versões revogadas e induzir resposta prematura ao visitante.

**Approach:** Reconciliar por fonte e versão, registrar pendências por efeito e permitir retorno privado fiel ao resultado.

## Boundaries & Constraints

**Always:** Aplicar a Policy vigente no backend e na tela. Reservar root a sessão pessoal elevada, temporal, justificada e auditada. Gravar alteração, evento, auditoria e intenção outbox aplicáveis na mesma transação. HTTP externo somente após commit. Preservar NULL distinto de zero e valores monetários decimais.

**Never:** Não prometer revogação de cópias externas, criar consulta pública por protocolo ou adiar proteção básica até esta Story. Não inferir identidade pelo Zoom, fundir homônimos ou incluir PII em logs, analytics, avisos ou export comum.

[Story 10.4 e matriz canônica](../planning-artifacts/epics/epic-10.md#story-10-4) — Contribui sem nova titularidade para RF-RELATORIOS-016 nos AC-01–03 e RF-RELATORIOS-020 e RF-COMUNICACAO-001 nos AC-01–04. Respeitar RF-ATENDIMENTO-001/002 de 2. RNF-03–05/09/17, RB-10/20, CA-30/37, UX-DR58.

Dependências de 1 (autorização e trilha) e 2 (atendimento e correlação), além de 10.1–10.3, resposta privada de 2.6 e aceite histórico de 15 para o lote correspondente. Conferir produtores entregues. Adiar apenas o consumidor ausente, sem rotas fictícias.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 10.4). Backlog apesar do frontmatter. Parecer CONCERNS aceito, somente 1.1 autorizada na Issue #36.
- Gate: homologação operacional de retenção, publicação, notificação e recuperação — permanece aberto (aplica-se antes de reativar saídas reais após restore ou notificar).
- Gate: parâmetros 03/05/12 aplicáveis e homologação da fonte — permanece aberto (aplica-se antes de divulgar dados reais). Comprovar opt-out, correção e invalidação de cache e export.
- Gate: aceite humano do lote em 15 — permanece aberto (aplica-se antes de publicar histórico).
- Gate: D3–D7 e continuidade administrativa — permanece aberto (aplica-se antes de habilitar as respectivas capacidades consumidoras).
- Gate: provas operacionais e homologação de canais e fornecedores — permanece aberto (aplica-se antes de ativar integrações reais). Validar segurança, finalidade e documentação com o provedor.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia usar início inclusivo à meia-noite e fim exclusivo à meia-noite seguinte ao último dia, converter a UTC e contar seis meses ou um ano no calendário civil.

Política por classe definida para finalidade, acesso, retenção, custódia, chaves, expurgo e backup/restore. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos à homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|---|---|---|---|
| Restore | Fonte sem confirmação atual | Manter saída indisponível | Exigir conferência antes de reabrir |
| Concorrência | Revisão mais nova | Descartar efeito antigo | Retomar pela atual |
| Reconstrução | Histórico em triagem | Excluir do índice | Não alterar liberação |
| Resposta | Revisão pendente | Comunicar estado privado real | Recibo não autentica |

</frozen-after-approval>

## Code Map

- `routes/web.php` -- entrada pública e grupo auth com usuario.ativo. `resources/views/inicio.blade.php` usa `resources/views/layouts/base.blade.php`.
- `app/Models/Usuario.php` e `app/Models/Pessoa.php` -- identidade existente. `tests/Feature/CsrfTest.php` -- referência de proteção dos formulários.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` -- baseline de runtime sem tabelas editoriais. Sem migration prevista. Os caminhos de domínio sem [novo] abaixo são entregas esperadas dos predecessores, a conferir antes de editar.

## Tasks & Acceptance

**Execution:**

- [ ] `app/Policies/PublicacaoPolicy.php` -- Autorizar reconciliar por fonte e mandato vigente, validar de novo na execução. Separar autorização de responder de 2.6 -- impedir reprocessamento por visitante.
- [ ] `routes/web.php` e `app/Http/Controllers/ProjecaoPublicaController.php` -- Adicionar POST /admin/publicacoes/{tipo}/reconciliar com versão esperada, auth, usuario.ativo e CSRF. Restringir tipos ao registro de 10.1 -- não aceitar caminhos ou consultas arbitrárias.
- [ ] `app/Funcionalidades/Relatorios/ReconciliarPublicacao.php` -- [novo] Conferir fonte e revogações após restore, bloquear saídas incertas, comparar revisão sob lock e reutilizar eventos_outbox e trilha por entidade, versão e efeito. Registrar resultado ou pendência por saída sem payload nominal -- retomar sem duplicar.
- [ ] `app/Jobs/RecomporPublicacao.php` -- [novo] Após commit, recompor HTML, JSON, CSV autorizados e índice controlado com a seleção de 10.1/10.2. Verificar versão novamente antes da troca, descartar trabalho vencido e manter falha indisponível -- não ressuscitar revogações.
- [ ] `resources/views/admin/pedidos.blade.php` e `app/Http/Controllers/TriagemController.php` -- Mostrar resultado e repetição protegida para alvo autorizado. Em POST /admin/pedidos/{id}/responder conferir pendências no servidor e permitir apenas retorno privado compatível com estado real -- evitar confirmação prematura.
- [ ] `tests/Feature/ReconciliarPublicacaoTest.php` -- [novo] Cobrir cada AC e linha da matriz com fixtures sintéticas de restore sintético com cache antigo, legado em triagem, job duplicado e versão concorrente. Interromper cada saída, retomar e negar consulta com recibo e resposta falsa Testar acesso permitido, anônimo, conta inativa e sessão dormente após perda do mandato -- verificar saída e ausência de efeitos indevidos.
- [ ] `tests/Feature/ReconciliarPublicacaoTest.php` -- Usar duas conexões PostgreSQL para disputar revisão e revogação, repetir operação e simular rollback por falha de auditoria -- provar atomicidade e ausência de versão obsoleta.

**Acceptance Criteria:**

- **AC-01.** **Given** ocultação/correção autorizada e interrupção/reconstrução deixa projeção pendente; **When** operador autorizado executar reconciliação por fonte/versão; **Then** recompor HTML/JSON/CSV e índice de pesquisa controlados pela plataforma, registrar resultado/pendências e garantir que toda leitura pública revalide a fonte/visibilidade antes de servir. Nunca expor versão revogada enquanto a recomposição estiver pendente; falha mantém saída afetada indisponível, não pública obsoleta.
- **AC-02.** **Given** evento repetido ou alteração concorrente da fonte; **When** reprocessar projeção; **Then** deduplicar por entidade/versão/efeito e impedir publicação de versão anterior.
- **AC-03.** **Given** dados históricos aguardando avaliação; **When** consultar relatório ou reconstruir cache; **Then** nenhuma reconstrução libera automaticamente material em_triagem.
- **AC-04.** **Given** visitante solicita ocultação e revisão ainda não concluída; **When** operador competente preparar retorno privado autorizado pelo atendimento 2.6; **Then** informar somente o estado real permitido, sem alegar resolução antecipada. Não criar consulta pública por protocolo, segredo de acompanhamento ou nova caixa; protocolo/recibo não concedem leitura do pedido.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde, incluindo ReconciliarPublicacaoTest e negativas de autorização.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de concorrência, repetição ou rollback.
- `git diff --check` -- saída vazia e código zero.

Conferir em tela móvel, teclado e leitor de tela o foco, os estados degradados e a ausência de dados restritos. Revisar diff integral, arquivos novos e CI antes da revisão independente. Manter review até aprovação e merge.
