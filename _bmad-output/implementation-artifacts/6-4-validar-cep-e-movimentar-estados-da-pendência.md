---
title: 'Validar CEP e movimentar estados da pendência'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O Coordenador Kit vigente precisa conferir dados de entrega e atualizar o estado do Kit para separar endereço pendente, preparado e entregue sem perder histórico.

**Approach:** Normalizar CEP, validar formato e sugerir somente sob confirmação. Validar origem e destino em uma única rotina reutilizável por expedição e conclusão. Recusar transições sem regra aprovada ou evidência exigida, sem permitir atalhos pela API.

## Boundaries & Constraints

**Always:** Aplicar os [contratos CL-01–05](../planning-artifacts/epics.md) e a [Story 6.4](../planning-artifacts/epics/epic-06.md#story-6-4). RNF-03–06/09, RB-07/17, CA-07/16, UX-DR21/34/36.

**Never:** Não inferir entrega por entrada de formulário; não antecipar rastreador. Não inferir identidade pelo Zoom, unir homônimos ou expor PII em grupo, navegador persistente, logs, cache, analytics ou export comum.

**Dependências diretas/capacidades:** 6.2; consulta externa CEP somente quando habilitada. **RF principais:** `RF-KIT-004`, `RF-KIT-005`, `RF-AUTOMACOES-005`.

**Matriz de cobertura:** RF-KIT-003 AC-01–04, RF-KIT-004 AC-01–04, RF-KIT-005 AC-01–04, RF-AUTOMACOES-005 AC-01–04.

- Revalidar pessoa, conta e mandato exclusivo do Coordenador Kit antes do commit e da entrega. Rotina exige autoridade institucional própria. Root somente via 1.12 com elevação pessoal, MFA, motivo, TTL e auditoria reforçada.
- Auditar leitura sensível antes de liberar dados e negar se falhar. Comparar versão atomicamente. Gravar alteração, trilha sem conteúdo privado (autor, ação, origem, recurso, correlação, motivo e instante UTC), evento e intenção aplicáveis na mesma transação. Preservar histórico e NULL distinto de zero.
- HTTP externo só após commit. Revalidar flag, segredo, canal e destino, limitar tentativas e distinguir solicitação, aceite, entrega comprovada, falha e incerteza. Reconciliar resultado incerto sem retry cego.

Parecer CONCERNS aceito. Só 1.1 autorizada. Esta Story continua em backlog e depende de autorização expressa do responsável e dos produtores reais da capacidade.

D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Usar America/Bahia de 00:00 inicial inclusivo a 00:00 exclusivo do dia seguinte ao fim inclusivo, converter a UTC e contar seis meses ou um ano no calendário civil. Política por classe definida, com Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.

Gate: parâmetros 03/06/13 pertinentes e recuperação isolada E14-recuperacao — permanece aberto (aplica-se antes de produção, com prova de custódia, chaves, expurgo e restore antes de dados reais). Usar somente dados sintéticos até a comprovação.

Gate: D7 — permanece aberto (aplica-se antes de habilitar intervenção root). Manter exceção desabilitada até 1.12.

Gate: parâmetro 03 e regra institucional de cancelamento e guarda — permanece aberto (aplica-se antes de dados reais).

Gate: homologação do fornecedor CEP — permanece aberto (aplica-se antes de habilitar consulta externa).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| CEP válido | Consulta ambígua | Manter entrada manual | Sinalizar indisponibilidade |
| Mudança inválida | Revisão antiga | Sem escrita | Recusar sem endereço |

</frozen-after-approval>

## Code Map

- `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade da fundação em `routes/web.php`. Acrescentar Policy ao controle de atividade.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- vínculo pessoal existente. Confirmar estruturas predecessoras antes de implementar.
- `resources/views/layouts/base.blade.php` e `tests/Feature/AutenticacaoTest.php` -- layout e referência para sessão na suíte Feature.
- `app/Funcionalidades/KitIngresso/MovimentarKit.php` [novo] -- operação prevista. Os caminhos novos abaixo são propostas de implementação.

## Tasks & Acceptance

**Execution:**

- [ ] `database/migrations/2026_12_30_000003_criar_historico_kit.php` -- [novo] Implementar historico_kit(id PK, kit_id FK, estado_anterior, estado_novo, alterado_por FK opcional, origem, instante, motivo_cipher). Aplicar CHECK em estados para verificar, falta_endereco, falta_enviar, enviado, recebido, devolvido e cancelado -- garantir integridade no PostgreSQL.
- [ ] `app/Models/HistoricoKit.php` -- [novo] Mapear tabela, FKs, casts e campos ocultos -- restringir a projeção de dados.
- [ ] `database/schema/pgsql-schema.sql` -- Executar `./scripts/banco-atualizar.sh` e conferir snapshot -- validar DDL real.
- [ ] `docs/banco/db.md` -- Atualizar catálogo e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se a decisão alterar o modelo -- documentar restrições e classificação.
- [ ] `app/Funcionalidades/KitIngresso/MovimentarKit.php` -- [novo] Normalizar CEP, validar formato e sugerir somente sob confirmação. Validar origem e destino em uma única rotina reutilizável por expedição e conclusão. Recusar transições sem regra aprovada ou evidência exigida, sem permitir atalhos pela API -- cumprir a matriz sem efeitos duplicados.
- [ ] `app/Funcionalidades/Integracoes/ConsultarCep.php` -- [novo] enviar só CEP ao serviço habilitado e testar timeout, ambiguidade e preservação manual -- isolar a integração da operação principal.
- [ ] `app/Policies/KitIngressoPolicy.php` -- Aplicar validarCep e transicionar por recurso, inclusive chamadas diretas -- impedir acesso por herança.
- [ ] `routes/web.php` -- POST /admin/kits/{kit}/cep e PATCH /admin/kits/{kit}/estado sob auth e usuario.ativo, com CSRF nas mutações e rotas literais antes das dinâmicas -- proteger entradas web.
- [ ] `app/Http/Controllers/MovimentarKitController.php` -- [novo] Validar entrada, autorizar, chamar domínio e responder sem cache -- evitar exposição em erros e sessão.
- [ ] `resources/views/kit/estado.blade.php` -- [novo] Usar layout base e Policy, mostrar estados da matriz e instrução curta -- orientar com foco e erros anunciados.
- [ ] `tests/Feature/MovimentarKitTest.php` -- [novo] Cobrir cada linha da matriz e os quatro AC com fixtures sintéticas, Coordenador vigente, anônimo, CG/SG, ID trocado, sessão dormente e cache aquecido. Simular falha de auditoria, rollback, replay, fila parada e revogação concorrente em duas conexões PG -- verificar ausência de PII, efeitos parciais e duplicação.

**Acceptance Criteria:**

- **AC-01.** **Given** CEP informado em campo protegido; **When** validar e, opcionalmente, consultar serviço de CEP; **Then** normalizar formato e oferecer sugestão conferível sem substituir endereço manual nem enviar dados além do necessário.
- **AC-02.** **Given** pendência nas etapas verificar/falta endereço/falta enviar/enviado/recebido/devolvido/cancelado; **When** confirmar transição permitida; **Then** preservar estado anterior, instante, autor e motivo quando aplicável; não inventar estado extra.
- **AC-03.** **Given** CEP externo indisponível ou retorna ambiguidade; **When** salvar endereço manual conferido; **Then** preservar fluxo manual e indicar indisponibilidade, sem interpretar ausência como endereço inválido.
- **AC-04.** **Given** transição concorrente, código inválido ou solicitante sem encargo vigente; **When** tentar atualizar por API; **Then** rejeitar estado impossível e revisão obsoleta atomicamente, sem divulgar endereço.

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
