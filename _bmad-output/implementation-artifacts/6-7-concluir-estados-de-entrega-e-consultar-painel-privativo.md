---
title: 'Concluir estados de entrega e consultar painel privativo'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O Coordenador Kit vigente precisa ver pendências, responsáveis e eventos de entrega para encerrar o ciclo do Kit com prestação interna sigilosa.

**Approach:** Bloquear remessa e Kit, correlacionar evidência manual ou evento de 6.6 e aplicar recebido/devolvido via 6.4 uma vez. Usar historico_kit, remessas e outbox de 6.5 para notificar Coordenador e ingressante, com unicidade por conclusão e papel.

## Boundaries & Constraints

**Always:** Aplicar os [contratos CL-01–05](../planning-artifacts/epics.md) e a [Story 6.7](../planning-artifacts/epics/epic-06.md#story-6-7). RNF-03–06/09/17, RB-07/17, CA-16/22/36, UX-DR21/34–36.

**Never:** Não desenvolver dashboard geral nem tornar relatórios do Kit públicos. Não inferir identidade pelo Zoom, unir homônimos ou expor PII em grupo, navegador persistente, logs, cache, analytics ou export comum.

**Dependências diretas/capacidades:** 6.2/6.4/6.5 para consulta e conclusão manuais próprias; 6.6 somente para eventos automáticos, 4.2 somente para disparo de avisos. **RF principais:** `RF-KIT-011`, `RF-KIT-017`, `RF-RELATORIOS-013`.

**Matriz de cobertura:** RF-KIT-003 AC-02, RF-KIT-011 AC-01–04, RF-KIT-017 AC-01–04, RF-RELATORIOS-013 AC-01–04.

- Revalidar pessoa, conta e mandato exclusivo do Coordenador Kit antes do commit e da entrega. Rotina exige autoridade institucional própria. Root somente via 1.12 com elevação pessoal, MFA, motivo, TTL e auditoria reforçada.
- Auditar leitura sensível antes de liberar dados e negar se falhar. Comparar versão atomicamente. Gravar alteração, trilha sem conteúdo privado (autor, ação, origem, recurso, correlação, motivo e instante UTC), evento e intenção aplicáveis na mesma transação. Preservar histórico e NULL distinto de zero.
- HTTP externo só após commit. Revalidar flag, segredo, canal e destino, limitar tentativas e distinguir solicitação, aceite, entrega comprovada, falha e incerteza. Reconciliar resultado incerto sem retry cego.

Parecer CONCERNS aceito. Só 1.1 autorizada. Esta Story continua em backlog e depende de autorização expressa do responsável e dos produtores reais da capacidade.

D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Usar America/Bahia de 00:00 inicial inclusivo a 00:00 exclusivo do dia seguinte ao fim inclusivo, converter a UTC e contar seis meses ou um ano no calendário civil. Política por classe definida, com Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.

Gate: parâmetros 03/06/13 pertinentes e recuperação isolada E14-recuperacao — permanece aberto (aplica-se antes de produção, com prova de custódia, chaves, expurgo e restore antes de dados reais). Usar somente dados sintéticos até a comprovação.

Gate: D7 — permanece aberto (aplica-se antes de habilitar intervenção root). Manter exceção desabilitada até 1.12.

Gate: prova de revogação em sessão dormente, expurgo e restore — permanece aberto (aplica-se antes de uso real).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Confirmação manual | Sem Correios | Histórico e avisos privados | Manter intenção se offline |
| Evento final repetido | Remessa concluída | Uma transição | Não repetir aviso |

</frozen-after-approval>

## Code Map

- `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade da fundação em `routes/web.php`. Acrescentar Policy ao controle de atividade.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- vínculo pessoal existente. Confirmar estruturas predecessoras antes de implementar.
- `resources/views/layouts/base.blade.php` e `tests/Feature/AutenticacaoTest.php` -- layout e referência para sessão na suíte Feature.
- `app/Funcionalidades/KitIngresso/ConcluirKit.php` [novo] -- operação prevista. Os caminhos novos abaixo são propostas de implementação.

## Tasks & Acceptance

**Execution:**

- [ ] `app/Funcionalidades/KitIngresso/ConcluirKit.php` -- [novo] Bloquear remessa e Kit, correlacionar evidência manual ou evento de 6.6 e aplicar recebido/devolvido via 6.4 uma vez. Usar historico_kit, remessas e outbox de 6.5 para notificar Coordenador e ingressante, com unicidade por conclusão e papel -- cumprir a matriz sem efeitos duplicados.
- [ ] `app/Funcionalidades/KitIngresso/ConsultarPainelKit.php` -- [novo] filtrar por estado, período civil e responsável antes de contar. Projetar fila e histórico manual mesmo sem eventos_rastreio, testar CSV negado e cidade ausente -- isolar a integração da operação principal.
- [ ] `app/Policies/KitIngressoPolicy.php` -- Aplicar consultarPainel e concluir por recurso, inclusive chamadas diretas -- impedir acesso por herança.
- [ ] `routes/web.php` -- GET /admin/kits/painel e POST /admin/kits/{kit}/conclusao sob auth e usuario.ativo, com CSRF nas mutações e rotas literais antes das dinâmicas -- proteger entradas web.
- [ ] `app/Http/Controllers/ConcluirKitController.php` -- [novo] Validar entrada, autorizar, chamar domínio e responder sem cache -- evitar exposição em erros e sessão.
- [ ] `resources/views/kit/painel.blade.php` -- [novo] Usar layout base e Policy, mostrar estados da matriz e instrução curta -- orientar com foco e erros anunciados.
- [ ] `tests/Feature/ConcluirKitTest.php` -- [novo] Cobrir cada linha da matriz e os quatro AC com fixtures sintéticas, Coordenador vigente, anônimo, CG/SG, ID trocado, sessão dormente e cache aquecido. Simular falha de auditoria, rollback, replay, fila parada e revogação concorrente em duas conexões PG -- verificar ausência de PII, efeitos parciais e duplicação.

**Acceptance Criteria:**

- **AC-01.** **Given** evento normalizado entregue/devolvido ou confirmação manual autorizada; **When** atualizar a remessa; **Then** aplicar transição consistente uma vez, registrar evidência e criar avisos privados permitidos com efeito único.
- **AC-02.** **Given** relatório privativo com filtros por estado/período/responsável; **When** consultar fila e histórico; **Then** exibir status, pendências, responsáveis, rastreio e eventos com data/hora/cidade/UF/estado quando disponíveis somente ao Coordenador vigente ou root elevado, sem depender do Epic 11 ou da consulta automática Correios. Campo externo ausente permanece desconhecido.
- **AC-03.** **Given** repetição de evento final ou falha de mensageria; **When** reprocessar a entrega; **Then** não alterar duas vezes o estado nem duplicar aviso; falha de aviso não desfaz evento persistido.
- **AC-04.** **Given** CG/SG ou visitante solicita relatório, CSV, rota ou dashboard Kit; **When** tentar consultar/exportar; **Then** negar detalhe e identificadores por backend; somente agregado anonimizado quando houver previsão explícita.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e negativas.
- `./scripts/testar.sh --postgres` -- constraints, concorrência e rollback comprovados no banco real.
- `git diff --check` -- saída vazia e código zero.

Ensaiar coluna única, teclado, leitor de tela, contraste AA, movimento reduzido, zoom 200% e 360/375/768/1024/1440 px com servidor leigo. Conferir vazio, carregamento, erro e sucesso pós-commit. Para integrações, comprovar autenticação e limites reais antes do aceite. Mocks não bastam.
