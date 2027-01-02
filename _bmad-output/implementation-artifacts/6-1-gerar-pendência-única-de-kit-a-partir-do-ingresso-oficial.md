---
title: 'Gerar pendência única de Kit a partir do ingresso oficial'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O Coordenador Kit vigente precisa receber uma pendência por ingresso oficial e acompanhar sua origem para nenhum ingresso elegível desaparecer ou produzir duas remessas.

**Approach:** Consumir outbox de 5.5/5.7 por evento_id e versão, conferir situação oficial sob bloqueio e fazer replay após parada. Separar identidade do ingresso da identidade do evento. Mostrar espera, origem e versões, registrar decisão motivada e alerta privado por 4.2 quando disponível.

## Boundaries & Constraints

**Always:** Aplicar os [contratos CL-01–05](../planning-artifacts/epics.md) e a [Story 6.1](../planning-artifacts/epics/epic-06.md#story-6-1). RNF-03–05/08/09, RB-01/04/07/17, CA-07/36, UX-DR33.

**Never:** Não editar a ata nem criar usuário para ingressante. Não inferir identidade pelo Zoom, unir homônimos ou expor PII em grupo, navegador persistente, logs, cache, analytics ou export comum.

**Dependências diretas/capacidades:** 5.5/5.7 envio e revisão oficial; 1.6 Policy Kit. **RF principais:** `RF-ATA-018`, `RF-KIT-001`, `RF-KIT-002`, `RF-AUTOMACOES-003`.

**Matriz de cobertura:** RF-ATA-018 AC-01–04, RF-KIT-001 AC-01–04, RF-KIT-002 AC-01–04, RF-AUTOMACOES-003 AC-01–04.

- Revalidar pessoa, conta e mandato exclusivo do Coordenador Kit antes do commit e da entrega. Rotina exige autoridade institucional própria. Root somente via 1.12 com elevação pessoal, MFA, motivo, TTL e auditoria reforçada.
- Auditar leitura sensível antes de liberar dados e negar se falhar. Comparar versão atomicamente. Gravar alteração, trilha sem conteúdo privado (autor, ação, origem, recurso, correlação, motivo e instante UTC), evento e intenção aplicáveis na mesma transação. Preservar histórico e NULL distinto de zero.
- HTTP externo só após commit. Revalidar flag, segredo, canal e destino, limitar tentativas e distinguir solicitação, aceite, entrega comprovada, falha e incerteza. Reconciliar resultado incerto sem retry cego.

Parecer CONCERNS aceito. Só 1.1 autorizada. Esta Story continua em backlog e depende de autorização expressa do responsável e dos produtores reais da capacidade.

D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Usar America/Bahia de 00:00 inicial inclusivo a 00:00 exclusivo do dia seguinte ao fim inclusivo, converter a UTC e contar seis meses ou um ano no calendário civil. Política por classe definida, com Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.

Gate: parâmetros 03/06/13 pertinentes e recuperação isolada E14-recuperacao — permanece aberto (aplica-se antes de produção, com prova de custódia, chaves, expurgo e restore antes de dados reais). Usar somente dados sintéticos até a comprovação.

Gate: D7 — permanece aberto (aplica-se antes de habilitar intervenção root). Manter exceção desabilitada até 1.12.

Gate: escopo dos eventos e prova de recuperação — permanece aberto (aplica-se antes de dados reais).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Ingresso oficial | Evento inédito | Uma pendência e origem visível | Reverter se faltar trilha |
| Anulação antecipada | Original atrasado | Revisão e alerta duráveis | Barrar versão superada |

</frozen-after-approval>

## Code Map

- `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade da fundação em `routes/web.php`. Acrescentar Policy ao controle de atividade.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- vínculo pessoal existente. Confirmar estruturas predecessoras antes de implementar.
- `resources/views/layouts/base.blade.php` e `tests/Feature/AutenticacaoTest.php` -- layout e referência para sessão na suíte Feature.
- `app/Funcionalidades/KitIngresso/ConsumirIngresso.php` [novo] -- operação prevista. Os caminhos novos abaixo são propostas de implementação.

## Tasks & Acceptance

**Execution:**

- [ ] `database/migrations/2026_12_30_000001_criar_kits_ingresso.php` -- [novo] Implementar kits_ingresso(id PK, ingresso_id FK UNIQUE, status, criado_em, versao) e revisoes_kit(id PK, ingresso_id FK, ata_id FK, evento_id, versao_ata, decisao_cipher, decidido_por FK, decidido_em, UNIQUE(evento_id, versao_ata)). Aceitar revisão sem Kit criado. Reusar registro durável do produtor para origem e deduplicação dos demais eventos -- garantir integridade no PostgreSQL.
- [ ] `app/Models/KitIngresso.php` -- [novo] Mapear tabela, FKs, casts e campos ocultos -- restringir a projeção de dados.
- [ ] `app/Models/RevisaoKit.php` -- [novo] Mapear tabela, FKs, casts e campos ocultos -- restringir a projeção de dados.
- [ ] `database/schema/pgsql-schema.sql` -- Executar `./scripts/banco-atualizar.sh` e conferir snapshot -- validar DDL real.
- [ ] `docs/banco/db.md` -- Atualizar catálogo e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se a decisão alterar o modelo -- documentar restrições e classificação.
- [ ] `app/Funcionalidades/KitIngresso/ConsumirIngresso.php` -- [novo] Consumir outbox de 5.5/5.7 por evento_id e versão, conferir situação oficial sob bloqueio e fazer replay após parada. Separar identidade do ingresso da identidade do evento. Mostrar espera, origem e versões, registrar decisão motivada e alerta privado por 4.2 quando disponível -- cumprir a matriz sem efeitos duplicados.
- [ ] `app/Jobs/ProcessarIngressoKit.php` -- [novo] reconciliar entrega repetida e alerta pendente -- isolar a integração da operação principal.
- [ ] `app/Policies/KitIngressoPolicy.php` -- [novo] Aplicar viewAny e decidirRevisao por recurso, inclusive chamadas diretas -- impedir acesso por herança.
- [ ] `routes/web.php` -- GET /admin/kits e POST /admin/kits/revisoes/{evento} sob auth e usuario.ativo, com CSRF nas mutações e rotas literais antes das dinâmicas -- proteger entradas web.
- [ ] `app/Http/Controllers/ConsumirIngressoController.php` -- [novo] Validar entrada, autorizar, chamar domínio e responder sem cache -- evitar exposição em erros e sessão.
- [ ] `resources/views/kit/fila.blade.php` -- [novo] Usar layout base e Policy, mostrar estados da matriz e instrução curta -- orientar com foco e erros anunciados.
- [ ] `tests/Feature/ConsumirIngressoTest.php` -- [novo] Cobrir cada linha da matriz e os quatro AC com fixtures sintéticas, Coordenador vigente, anônimo, CG/SG, ID trocado, sessão dormente e cache aquecido. Simular falha de auditoria, rollback, replay, fila parada e revogação concorrente em duas conexões PG -- verificar ausência de PII, efeitos parciais e duplicação.

**Acceptance Criteria:**

- **AC-01.** **Given** ata oficialmente enviada com ingresso elegível e evento persistido; **When** o consumidor processar evento_id e versão; **Then** criar uma única pendência vinculada ao ingresso e preservar origem/ata/versão; disponibilizar fila mínima somente ao Coordenador Kit vigente, com Policy/trilha já neste incremento e sem exigir conta do ingressante. A identidade única do Kit é o ingresso, não cada revisão da ata; revisão identifica o evento, nunca autoriza segundo Kit para o mesmo ingresso.
- **AC-02.** **Given** evento repetido, worker concorrente ou mesma origem reprocessada; **When** entregar duas vezes ou reiniciar; **Then** restrição UNIQUE da identidade do efeito conserva apenas uma pendência e uma trilha; não ocorre segundo contato.
- **AC-03.** **Given** rascunho, ata não oficial ou anulação/retificação posterior; **When** consumir evento correspondente, inclusive antes do evento original atrasado; **Then** não criar pendência por rascunho nem aplicar versão superada como atual; registrar revisão humana restrita e obrigação durável de alerta privado ao Coordenador Kit. A fila mínima permite ao Coordenador vigente conferir origem/versões e registrar decisão/providência justificada e auditada, sem cancelar remessa expedida ou apagar histórico. O envio efetivo do alerta usa 4.2 quando disponível; falta de autoridade/canal deixa pendência verificável, nunca aviso concluído. RF-ATA-018 só se completa com esse aviso e tratamento real, sem tornar Kit predecessor da correção local em 5.7.
- **AC-04.** **Given** consumidor ainda desabilitado quando a ata é enviada; **When** habilitar processamento posteriormente; **Then** reprocessar intenção durável sem perda, sob política de retenção, reconciliando efeitos anteriores.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` -- migration aplicada sem erro e snapshot coerente com o catálogo.
- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e negativas.
- `./scripts/testar.sh --postgres` -- constraints, concorrência e rollback comprovados no banco real.
- `git diff --check` -- saída vazia e código zero.

Ensaiar coluna única, teclado, leitor de tela, contraste AA, movimento reduzido, zoom 200% e 360/375/768/1024/1440 px com servidor leigo. Conferir vazio, carregamento, erro e sucesso pós-commit. Para integrações, comprovar autenticação e limites reais antes do aceite. Mocks não bastam.
