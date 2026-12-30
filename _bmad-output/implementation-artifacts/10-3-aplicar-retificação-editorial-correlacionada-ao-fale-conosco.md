---
title: 'Aplicar retificação editorial correlacionada ao Fale Conosco'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Uma decisão no atendimento pode ficar desconectada da fonte ou ampliar o acesso a conteúdo privado.

**Approach:** Executar a decisão pelo responsável da fonte na caixa existente e confirmar a propagação antes de concluir.

## Boundaries & Constraints

**Always:** Aplicar a Policy vigente no backend e na tela. Reservar root a sessão pessoal elevada, temporal, justificada e auditada. Gravar alteração, evento, auditoria e intenção outbox aplicáveis na mesma transação. HTTP externo somente após commit. Preservar NULL distinto de zero e valores monetários decimais.

**Never:** Não criar outra caixa, inferir alvo, aceitar UPDATE genérico ou liberar original privado do Kit a CG/SG. Não inferir identidade pelo Zoom, fundir homônimos ou incluir PII em logs, analytics, avisos ou export comum.

[Story 10.3 e matriz canônica](../planning-artifacts/epics/epic-10.md#story-10-3) — Contribui sem nova titularidade para RF-RELATORIOS-020 e RF-COMUNICACAO-001 nos AC-01–04 e RF-RELATORIOS-016 nos AC-01/03/04. Consome RF-ATENDIMENTO-002 de 2. RNF-03–05/09/17, RB-07/10/17/20, CA-30/37, UX-DR57/58.

Dependências de 1 (autorização e trilha) e 2 (atendimento e correlação), além de 2.5/2.6, 10.1/10.2 e revisão da fonte por 5.7 para atas. Conferir produtores entregues. Adiar apenas o consumidor ausente, sem rotas fictícias.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 10.3). Backlog apesar do frontmatter. Parecer CONCERNS aceito, somente 1.1 autorizada na Issue #36.
- Gate: E2-K e matriz de responsabilidades dos dados — permanece aberto (aplica-se antes de habilitar fluxo real de encaminhamento e correção).
- Gate: parâmetros 03/05/12 aplicáveis e homologação da fonte — permanece aberto (aplica-se antes de divulgar dados reais). Comprovar opt-out, correção e invalidação de cache e export.
- Gate: aceite humano do lote em 15 — permanece aberto (aplica-se antes de publicar histórico).
- Gate: D3–D7 e continuidade administrativa — permanece aberto (aplica-se antes de habilitar as respectivas capacidades consumidoras).
- Gate: provas operacionais e homologação de canais e fornecedores — permanece aberto (aplica-se antes de ativar integrações reais). Validar segurança, finalidade e documentação com o provedor.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia usar início inclusivo à meia-noite e fim exclusivo à meia-noite seguinte ao último dia, converter a UTC e contar seis meses ou um ano no calendário civil.

Política por classe definida para finalidade, acesso, retenção, custódia, chaves, expurgo e backup/restore. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos à homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|---|---|---|---|
| Triagem | Sem alvo confirmado | Manter pendente | Não procurar por homônimo |
| Kit | Conteúdo privado | Encaminhar resumo ao Coordenador Kit | Bloquear original e percurso misto indefinido |
| Execução | Decisão justificada e versão atual | Revisar fonte e correlacionar | Conflito exige releitura |
| Falha | Cache antigo | Manter pendência | Repetir efeito sem segunda revisão |

</frozen-after-approval>

## Code Map

- `routes/web.php` -- entrada pública e grupo auth com usuario.ativo. `resources/views/inicio.blade.php` usa `resources/views/layouts/base.blade.php`.
- `app/Models/Usuario.php` e `app/Models/Pessoa.php` -- identidade existente. `tests/Feature/CsrfTest.php` -- referência de proteção dos formulários.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` -- baseline de runtime sem tabelas editoriais. Sem migration prevista. Os caminhos de domínio sem [novo] abaixo são entregas esperadas dos predecessores, a conferir antes de editar.

## Tasks & Acceptance

**Execution:**

- [ ] `app/Policies/SolicitacaoAtendimentoPolicy.php` e `app/Policies/AtaPolicy.php` -- Exigir competência de execução e autorização de retificação do alvo separadamente. Conferir vínculo protocolo/alvo no servidor. CG/SG encaminha apenas projeção sanitizada ao Coordenador Kit -- evitar herança de acesso.
- [ ] `routes/web.php` e `app/Http/Controllers/TriagemController.php` -- Reusar POST /admin/pedidos/{id}/executar e /encaminhar de 2.6. Validar decisão, motivo, versão e ação permitida. Rejeitar tabela ou coluna enviada pelo cliente -- manter uma triagem.
- [ ] `app/Funcionalidades/Comunicacao/RetificacaoEditorial.php` -- [novo] Bloquear solicitação e revisão, validar alvo_tipo e alvo_id de solicitacoes_atendimento, chamar app/Funcionalidades/Reunioes/RetificarAta.php para ingresso ou conquista. Alterar somente ocultação ou forma mínima pela revisão formal -- manter fonte única.
- [ ] `app/Models/TratamentoAtendimento.php` -- Usar tratamentos_atendimento por solicitacao_id e versao para registrar decisão, autor_id, instante_utc e pendência. Correlacionar revisoes_ata e auditoria com antes/depois redigidos. Deduplicar eventos_outbox por ata, revisão, tipo e consumidor. Confirmar saídas antes de concluir, retomando só efeitos faltantes -- evitar sucesso falso.
- [ ] `resources/views/admin/pedidos.blade.php` -- No detalhe autorizado mostrar alvo sanitizado, motivo, confirmação, conflito e pendência de propagação. Ocultar ações sem competência -- permitir recuperação segura.
- [ ] `tests/Feature/RetificacaoEditorialTest.php` -- [novo] Cobrir cada AC e linha da matriz com fixtures sintéticas de protocolo com e sem alvo, solicitante homônimo, CG sem acesso Kit, coordenador competente e decisão duplicada. Simular falha da fonte e do cache separadamente Testar acesso permitido, anônimo, conta inativa e sessão dormente após perda do mandato -- verificar saída e ausência de efeitos indevidos.
- [ ] `tests/Feature/RetificacaoEditorialTest.php` -- Usar duas conexões PostgreSQL para disputar revisão e revogação, repetir operação e simular rollback por falha de auditoria -- provar atomicidade e ausência de versão obsoleta.

**Acceptance Criteria:**

- **AC-01.** **Given** protocolo existente, alvo permitido e decisão humana justificada; **When** corrigir/ocultar na fonte por sua Policy; **Then** registrar correlação, antes/depois redigidos e autor; atualizar projeções públicas a partir da fonte correta.
- **AC-02.** **Given** pedido genérico sem alvo ou só com suspeita; **When** receber atendimento; **Then** manter triagem humana e não editar tabela arbitrária nem inferir registro.
- **AC-03.** **Given** pedido relativo a dados privados Kit; **When** CG/SG encaminhar; **Then** usar percurso sanitizado e delegar ao Coordenador Kit sem revelar original privado aos administradores.
- **AC-04.** **Given** corrigir fonte falha ou cache fica desatualizado; **When** processar revisão; **Then** não declarar pedido concluído até confirmar atualização/reconciliação, com retry idempotente.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde, incluindo RetificacaoEditorialTest e negativas de autorização.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de concorrência, repetição ou rollback.
- `git diff --check` -- saída vazia e código zero.

Conferir em tela móvel, teclado e leitor de tela o foco, os estados degradados e a ausência de dados restritos. Revisar diff integral, arquivos novos e CI antes da revisão independente. Manter review até aprovação e merge.
