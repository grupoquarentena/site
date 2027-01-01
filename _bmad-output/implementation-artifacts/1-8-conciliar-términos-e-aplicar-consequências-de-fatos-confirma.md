---
title: 'Conciliar términos e aplicar consequências de fatos confirmados sem duplicação'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** CG ou SG vigente precisa que a manutenção conclua mandatos vencidos e aplique regras institucionais habilitadas a fatos já confirmados para manter histórico e vagas coerentes sem scheduler prolongar poderes ou automatizar julgamentos pessoais.

**Approach:** Job Laravel complementar de conclusão por término e aplicação idempotente de regra aprovada após confirmação humana autorizada, com tela/ação mínima de confirmação e habilitação da regra própria deste fluxo. Não depende de editor/engine do Epic 12, mensageria/n8n/Zoom ou ata de serviço futura. Não constrói cadastro de saúde/frequência: guarda somente referência restrita da decisão/fato confirmado e correlação, sem detalhes íntimos. Flags/regras começam sem efeitos de destituição até habilitação institucional explícita; conclusão temporal segue regra aprovada, não depende de decisão de destituição.

## Boundaries & Constraints

**Always:** Em backlog. A implementação depende de autorização expressa do responsável. O status ready-for-dev descreve somente o arquivo. **Dependência direta:** 1.7 (transições auditadas/revogação).

[Story 1.8 e AC canônicos](../planning-artifacts/epics/epic-01.md#story-1-8) · [Índice](../planning-artifacts/epics.md) · [Decisões da Issue #36](https://github.com/grupoquarentena/site/issues/36)

**Referências:** RF-AUTOMACOES-008, RF-SERVIDORES-006/007/008/012/017, RF-ACESSO-011, RF-AUDITORIA-001/002/005/007/009; RNF-03–05/09/15, RB-11/13/16/23, CA-19/26/33 e CA-08 parcial; UX-DR49/52/55, Arquitetura §4 e designações/síntese 2, CT-01–06.

Matriz principal — RF-ACESSO-011 AC-01/02 · RF-AUDITORIA-001 AC-01/03–06 · RF-AUDITORIA-002 AC-04 · RF-AUDITORIA-005 AC-01/03–05 · RF-AUDITORIA-007 AC-01/04/05 · RF-SERVIDORES-006 AC-03–06 · RF-SERVIDORES-007 AC-01/02 · RF-SERVIDORES-008 AC-01/02 · RF-SERVIDORES-012 AC-01/03–05 · RF-SERVIDORES-017 AC-01/02/04 · RF-AUTOMACOES-008 AC-01–07 · RF-IDENTIDADE-004 AC-04. Produção de RF-AUDITORIA-001/002/007 em AC-01/03–06.

- CT-01 e CT-02 — Autor real e autorização no servidor em HTTP, CLI, job e SQL direto. Revalidar atividade e vigência sob lock. Desde 1.2 comparar e avançar revisão esperada atomicamente nas edições. Conflito exige recarga. Mutação e trilha na mesma transação, rollback integral em falha.
- CT-03 — Trilha append-only sem recursão. Registrar usuario vinculado ou job/integracao/sistema com referência, módulo, origem, correlação, ação, entidade, antes/depois redigidos, motivo aplicável, UTC e IP/agente quando disponíveis. Exibir America/Bahia. Separar tentativa negada de efetivação.
- CT-04 — Política por classe decidida. Minimizar e cifrar, versionar e excluir logicamente sem confundir com expurgo legal. Revisar PII de identidade e auditoria anualmente. Preservar referências lícitas. Logs técnicos 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Zoom 365 dias por padrão configuráveis por CG/SG.
- CT-05 — Nas telas, menu por capacidade, erro associado ao campo, confirmação sensível, vazio/carregando/erro e sucesso só após commit. Ensaiar teclado, leitor, 360/375 px e zoom 200%. Provar sessão/cache database no PostgreSQL com dois clientes, um dormente, cache aquecido e scheduler parado. actingAs e array isolados são insuficientes.
- CT-06 — Testar somente entradas existentes e contratos sintéticos. Agenda/dupla, integrações, registros oficiais, Kit e finanças exigem provas nos consumidores.
- D2 — decidido em 30/12/2026 (Issue #36). America/Bahia, 00:00 inicial inclusiva e 00:00 do dia seguinte à data final inclusiva como limite exclusivo, convertidos a UTC. Seis meses e um ano civis com ajuste ao último dia do mês. Testar antes, no instante e após cada limite, mês curto e ano bissexto. Exemplo anual de 01/01/2026 até 31/12/2026 inclusive.
- Decisão D5 (01/01/2027): CG e SG vigentes têm autoridade para confirmação/lançamento, sem exigir segundo aprovador distinto do registrador; conclusão temporal automática; referência mínima restrita e trilha mantidas; ver Spec Change Log.
- Gate: worker e scheduler — permanece aberto (aplica-se antes dos efeitos reais). Demonstrar execução e retomada no runtime autorizado.
- Gate: provas operacionais — permanece aberto (aplica-se antes da operação ou coleta real). Demonstrar custodiantes, rotação e recuperação de chaves separadas, expurgo em réplicas e backups cifrados e restore isolado com descartes reaplicados no escopo de recuperação do Epic 14.

**Never:** Não executar operação real, deploy ou coleta. Não criar login compartilhado, ator fictício ou privilégio implícito. Gestão ordinária não inclui Kit ou escrita financeira. Não copiar segredos ou PII desnecessária para trilha, logs, campos ocultos, cache comum ou analytics.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Fluxo autorizado | Confirmação válida e regra habilitada | Aplicar consequência uma vez | Sem sucesso em falha de trilha obrigatória |
| Limite | Cancelamento ou versão superada | Revalidar e impedir efeito obsoleto | Preservar histórico e omitir dados restritos |
| Disputa | Estado ou autorização mudou durante a operação | Revalidar antes do efeito | Negar efeito obsoleto e orientar nova conferência |

</frozen-after-approval>

## Code Map

- `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- vínculo pessoal único obrigatório da conta. Pessoa pode existir sem login.
- `routes/web.php`, `app/Http/Controllers/AutenticacaoController.php` e `app/Http/Middleware/UsuarioAtivo.php` -- guard, atividade e sessão existentes. `app/Console/Commands/CriarUsuario.php` faz o provisionamento da fundação.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- conferir constraints existentes. Desenho proposto para evolução — `RegraServico:regras_servico(chave, habilitada, revisao, autor_id),ConfirmacaoServico:confirmacoes_servico(designacao_id, regra_id, versao_regra, confirmador_ref, registrado_por_usuario_id, motivo, referencia, correlacao_id, estado, revisao, processado_em)`.
- `tests/Feature/IdentidadeTest.php`, `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CriarUsuarioTest.php` e `tests/Feature/CsrfTest.php` -- regressões da suíte Feature em `phpunit.xml`. Os caminhos novos abaixo são propostas para o PR autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000006_registrar_confirmacoes.php` [novo] -- aplicar o desenho de banco do mapa com PK id nas novas tabelas, FKs, NOT NULL e CHECK conforme os AC. Iniciar regra desabilitada e garantir unicidade da confirmação processada por operação e versão. Guardar referência mínima do confirmador conforme D5 sem exigir login fictício -- garantir integridade no PostgreSQL sem editar migrations aplicadas
- [ ] `app/Models/RegraServico.php` [novo] -- mapear explicitamente regras_servico, relações, casts e atributos graváveis -- evitar inferência de plural e escrita de campos protegidos
- [ ] `app/Models/ConfirmacaoServico.php` [novo] -- mapear explicitamente confirmacoes_servico, relações, casts e atributos graváveis -- evitar inferência de plural e escrita de campos protegidos
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- harmonizar no PR de implementação o dicionário e as invariantes de confirmação e processamento tardio -- alinhar a decisão antes do aceite do schema
- [ ] `scripts/banco-atualizar.sh` -- aplicar migration no Docker local autorizado e executar `./scripts/banco-atualizar.sh` para atualizar `database/schema/pgsql-schema.sql` e `docs/banco/db.md` -- comparar evolução incremental e carga limpa sem migrate:fresh persistente
- [ ] `app/Policies/ManutencaoPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar autorização explícita por operação e alvo, exigir gestão vigente no HTTP e autoridade D5 na confirmação, conferir origem e regra no worker -- proteger também chamadas diretas sem bypass global
- [ ] `app/Funcionalidades/Servico/ConciliarMandatos.php` [novo] -- executar o fluxo da matriz e dos AC sob CT-01 a CT-04, conferir versões e autoridade na fonte antes do efeito -- garantir autoria, sigilo e rollback
- [ ] `routes/web.php` e `app/Http/Controllers/ConciliarMandatosController.php` [novo] -- sob `/admin/manutencao` registrar `GET /, POST /confirmacoes, PATCH /regras/{regra}, POST /{confirmacao}/cancelar, POST /{confirmacao}/reprocessar` com auth, usuario.ativo, CSRF nas mutações, validação por lista permitida e Policy por ação -- negar ID alheio e payload adulterado
- [ ] `resources/views/admin/manutencao/index.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- renderizar fluxo e menu conforme Policy, com estados e confirmações CT-05 -- evitar ações indevidas e exposição em HTML
- [ ] `app/Jobs/ConciliarMandatos.php` [novo] e `routes/console.php` -- agendar varredura de vencidos e pendências inclusive após commit sem despacho, passar apenas IDs e correlação, reconsultar confirmação e versão sob lock -- recuperar interrupção sem duplicar efeitos
- [ ] `app/Funcionalidades/Servico/EncerrarMandato.php` -- reutilizar transição com ator job e separar operador, comprovante do confirmador e executor -- evitar usuário técnico fictício
- [ ] `tests/Feature/ConciliarMandatosTest.php` [novo] -- cobrir cada AC e linha da matriz com dados sintéticos, operador autorizado, outro usuário sem autoridade e alvo inativo. Ensaiar relógio com scheduler desligado, jobs duplicados e duas conexões, disputa com transição/extensão/cancelamento, flags/regra/versão, rollback/retry e atores distintos. Nenhum evento externo ou módulo futuro necessário; RF-AUDITORIA-005 é exercitado com job real de serviço, integração só se comprova nos consumidores. -- verificar resultado, ausência de vazamento e efeitos proibidos
- [ ] `tests/Feature/ConciliarMandatosPostgresTest.php` [novo] -- usar duas conexões independentes com dados sintéticos commitados, disputar workers e cancelamento, injetar falha de trilha e conferir rollback e constraints -- provar ausência de sucesso indevido e perda de atualização

**Acceptance Criteria:**
- **AC-01 — Manutenção de término.** **Given** mandato vencido e ainda marcado ativo; **When** job executar; **Then** revalidar período e transicionar uma única vez para concluido com motivo de término/ator técnico/origem/correlação, trilha e limpeza complementar atômicas; **And** manter histórico e VAGO derivado, sem criar designação/linha extra ou inventar usuário humano executor.

- **AC-02 — Scheduler não autoriza.** **Given** scheduler parado, fila atrasada ou job falhando; **When** mandato expirar; **Then** Policy já nega por data em cada operação e cache não concede poder; **And** histórico distingue término efetivo da execução tardia, reprocessamento retoma sem duplicar efeito nem confundir ausência de job com mandato vigente.

- **AC-03 — Confirmação e regra.** **Given** hipótese de duas faltas injustificadas ou recaída abrangida por regra institucional aprovada/habilitada e confirmação emitida pela autoridade legitimada em D5; **When** CG/SG vigente autorizado registrar essa confirmação, referência verificável mínima restrita e motivo; **Then** preservar confirmação auditada vinculada à designação e versão da regra e aplicar consequência idempotente por job; **And** distinguir autoridade confirmadora, operador que registrou e executor técnico, sem presumir autoridade de confirmação pelo acesso administrativo. Conforme D5 (01/01/2027), CG e SG têm autoridade para confirmar e registrar sem exigir segundo aprovador distinto; registrar a coincidência na trilha. Zoom, silêncio de webhook, IA/heurística ou declaração não confirmada nunca disparam destituição. Sem regra habilitada não há destituição automática; 1.7 mantém seu fluxo manual sujeito à parcela pertinente de D5.

- **AC-04 — Revalidação e revogação.** **Given** consequência pendente; **When** worker iniciar transação; **Then** revalidar regra habilitada, confirmação válida e autoridade legitimada conforme D5, versão/estado da designação e elegibilidade, invalidando capacidades junto à destituição; **And** preservar separadamente confirmador institucional, operador pessoal registrador e `job` executor com origem/correlação, sem atribuir execução ao login de qualquer dos humanos. Instantes de fato efetivo, registro e processamento seguem 1.6 AC-02/1.7 AC-01 e não alteram o período previsto.

- **AC-05 — Concorrência/retomada.** **Given** dois workers ou job concorrente a encerramento manual, extensão autorizada de término ou cancelamento da confirmação antes da aplicação; **When** disputarem; **Then** bloqueios e chave de efeito/versão asseguram no máximo uma transição compatível e não aplicam consequência cancelada/obsoleta; **And** retry após falha da trilha reverte toda a tentativa e pode retomar sem duplicar, preservando transição já confirmada.

  Confirmação commitada sem despacho de job (falha/reinício entre commit e enfileiramento) permanece identificável/recuperável por manutenção/reprocessamento autorizado de AC-07, com as mesmas revalidações. Testar recuperação única e cancelamento antes dela, sem impor outbox/infraestrutura adicional como solução obrigatória.

- **AC-06 — Controle e sigilo.** **Given** operador sem gestão vigente ou payload manipulando fato/regra; **When** confirmar/habilitar/cancelar pendência ou consultar fundamento; **Then** negar via Policy e registrar segurança pertinente, sem dados íntimos na resposta; **And** gestor só vê referência mínima necessária, leitura sensível é auditada sem conteúdo e fail-closed, alterações de regra/confirmação são versionadas/auditadas. Cancelamento antes da aplicação não restaura mandato já encerrado.

- **AC-07 — Operação verificável.** **Given** falha/atraso de manutenção; **When** gestor consultar a designação; **Then** mostrar estado efetivo, registro técnico sanitizado e possibilidade de reprocessar pelo mecanismo autorizado sem duplicação, conforme CT-05; **And** homologar worker/scheduler/locks no runtime existente antes de habilitar efeitos reais, sem exigir Redis ou alterar infraestrutura neste planejamento.

## Implementation Notes

- Migration `2026_12_30_000008_registrar_confirmacoes`: `regras_servico` (`chave` única, `habilitada` default false, `revisao`, `autor_id`) e `confirmacoes_servico` (`designacao_id`, `regra_id`, `versao_regra`, `confirmador_ref`, `registrado_por_usuario_id`, `motivo`, `referencia`, `correlacao_id`, `estado`, `revisao`, `processado_em`), CHECKs de estado/revisão/versão e **índice único parcial** `(designacao_id, regra_id, versao_regra) WHERE estado='aplicada'` no PostgreSQL; regra `destituicao_duas_faltas_recaida` criada **desabilitada**.
- `ConciliarMandatos` (serviço): conclusão de vencidos por término (D2) via `EncerrarMandato::encerrarPorSistema` (ator técnico `job`/`job:conciliar-mandatos`, sem usuário fictício; `efetivo_em` = fronteira prevista e `registrado_em` = execução tardia); confirmações vinculadas à designação e versão da regra, exigindo regra habilitada com decisão registrada, **autoridade confirmadora D5 homologada** (`identidade.confirmadores_d5`, default vazio ⇒ nenhuma aceita) e conforme D5 de 01/01/2027 (CG/SG; sem exigir segundo aprovador distinto; ajuste de implementação pendente) (**autoconfirmação negada**), referência restrita mínima e motivo; aplicação idempotente com revalidação sob lock (regra habilitada/revisão = versão da confirmação, designação ativa e não vencida), obsoletas canceladas sem efeito, cancelamento só de pendentes; falha de trilha reverte tentativa e retomada aplica uma única vez.
- `EncerrarMandato::encerrarPorSistema` reutiliza a transição com ator `job`, mantendo separados confirmador institucional, operador registrador e executor; `ConciliarMandatosJob` (ShouldQueue, 3 tentativas) chama `concluirVencidos` + `processarPendentes` e está agendado a cada 5 min em `routes/console.php` (`withoutOverlapping`); após registrar confirmação o job é despachado com `afterCommit` e confirmações sem dispatch são recuperáveis por `POST /admin/manutencao/executar` ou `/{confirmacao}/reprocessar`.
- `ManutencaoPolicy` (gate `manutencao`, CG/SG vigente) com negativa sanitizada `manutencao.acesso.negado`; `ConciliarMandatosController` em `/admin/manutencao` (GET, POST `confirmacoes`, PATCH `regras/{regra}`, POST `executar`, POST `{confirmacao}/cancelar`, POST `{confirmacao}/reprocessar`) com CSRF, `papel`/`poderes` proibidos, erros por campo; view `admin/manutencao/index.blade.php` e link no painel. Capacidades negam por data em cada operação mesmo com scheduler parado (cache não concede poder).
- `Arquitetura.md` §6.4 harmonizado com o dicionário/invariantes de confirmação e processamento tardio.

## Spec Change Log

- 01/01/2027 — Hotfix BMAD (Issue #90): D5 (01/01/2027): CG e SG são autoridade para confirmação/lançamento; conclusão temporal automática; habilitação operacional da consequência automática condicionada a teste/homologação.

- Decisão D5 (01/01/2027): CG/SG são a autoridade de confirmação; a lista/default e a regra permanecem desabilitados por padrão até configuração/homologação operacional, exigindo decisão registrada e ciência para habilitar.
- Worker/scheduler permanecem a homologar no runtime antes de efeitos reais; a solução usa o scheduler Laravel existente, sem Redis nem outbox obrigatório — confirmação sem dispatch é recuperável pelo mecanismo autorizado (AC-05/AC-07).

## Review Triage Log

- QA independente (carbon/hydrogen/neon — 3 CONCERNS) → **corrigidos**: autoridade D5 é revalidada na aplicação (`autoridadeConfirmadoraValida`: ainda homologada e conforme D5 de 01/01/2027 (CG/SG; sem exigir segundo aprovador distinto; ajuste de implementação pendente); senão confirmação obsoleta é cancelada sem efeito), leitura das referências restritas na tela é auditada sem conteúdo (`manutencao.leitura_sensivel`), referência restrita não vai ao payload da trilha (`[restrita]`), contagem de pendências processadas só conta aplicações efetivas. Assumidos: ensaio com dois workers/conexões simultâneas permanece pendente (mesmo padrão das Stories anteriores; locks `FOR UPDATE` + índice único parcial no PostgreSQL).
- Revisão independente: pareceres convergentes com o QA; sem regressão após ajustes.

## Verification

- `./scripts/testar.sh` — 151 testes PASS (791 assertions), Pint/PHPStan PASS, exit 0.
- `./scripts/testar.sh --postgres` — 151 testes PASS (865 assertions) em schema direct e snapshot, exit 0.
- `./scripts/banco-atualizar.sh` após `artisan migrate --force` — snapshot e catálogo regenerados; `git diff --check` ok.

## Retrospectiva (Story 1.8)

- **Funcionou:** conclusão temporal por término com ator `job` (sem usuário fictício) e efetivo/registro separados; confirmação D5 com lista homologada vazia por padrão, autoridade conforme D5 de 01/01/2027 (CG/SG; sem exigir segundo aprovador distinto; ajuste de implementação pendente) e revalidação também na aplicação; aplicação idempotente sob lock com obsoletas canceladas sem efeito; rollback em falha de trilha; recuperação de confirmação sem dispatch por `executar`/`reprocessar`; índice único parcial de efeito aplicado no PostgreSQL; leitura sensível auditada sem conteúdo e referência restrita mascarada na trilha.
- **A melhorar:** ensaio com dois workers/conexões simultâneas; homologar worker/scheduler no runtime antes de efeitos reais; definir D5 (autoridades confirmadoras) e revisar o texto de referência restrita na tela (mínimo necessário).

**Commands:**
- `./scripts/banco-atualizar.sh` -- saída zero, snapshot e catálogo reproduzíveis no PostgreSQL migrado, sem dados de negócio.
- `./scripts/testar.sh` -- saída zero na suíte Feature, incluindo matriz e regressões da fundação.
- `./scripts/testar.sh --postgres` -- saída zero com os cenários reais de concorrência, integridade e rollback executados no banco de teste.
- `git diff --check` -- saída zero e nenhum erro de espaços no diff.
