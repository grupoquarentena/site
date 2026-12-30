---
title: 'Conferir e enviar oficialmente uma ata com recibo único'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** **Como** moderador com competência de envio da ocorrência, **quero** conferir a ata e efetivar seu envio oficial uma única vez, **para** tornar o registro válido sem disparos acidentais ou perda de autoria.

**Approach:** Reler autoridade e totais sob lock, congelar snapshot, usar ID da revisão oficial como recibo e deduplicar evento por ata/versão/tipo.

## Boundaries & Constraints

**Always:** Seguir a [Story 5.5 e sua matriz](../planning-artifacts/epics/epic-05.md#story-5-5) e os [contratos globais](../planning-artifacts/epics.md).

**Dependências:** 5.1–5.4 e contrato de trilha/Policy do Epic 1; não depende de transporte de mensagens nem de consumidor Kit. **RF:** RF-ATA-001/003/007/009/011/012/028; contribuição RF-AUTOMACOES-020; **RNF:** 03–09/13/15; **RB:** 01/03/04/13/16; **CA:** 02/06/13/20 parciais; **UX:** DR18/20/26–30/49/51–53. **Fatia:** revisão/recibo e evento oficial atômico, sem envio externo.

**Matriz RF → AC:** RF-ATA-001 AC-01–03, RF-ATA-003 AC-01, RF-ATA-007 AC-01/07, RF-ATA-009 AC-02–05, RF-ATA-011 AC-02/06, RF-ATA-012 AC-01/02, RF-ATA-028 AC-01.

Planejamento condicionado em backlog. O parecer CONCERNS foi aceito e só 1.1 foi autorizada. Esta Story depende de autorização expressa do responsável, independentemente do frontmatter.

- CL-01 — Identificar ator pessoal, conta e pessoa ativas. Revalidar escopo e vigência por recurso em HTTP, CLI e job. Preservar direito próprio do remetente na retificação. Root excepcional exige motivo, modo, TTL e autoria.
- CL-02 — Uma ata por ocorrência. Comparar revisão atomicamente. Mutação, trilha redigida e intenções cabíveis confirmam ou revertem juntas. Registrar ator, origem, módulo, ação, entidade/ID, correlação, UTC, motivo aplicável e IP/agente disponíveis. Separar negações e leituras sensíveis sem recursão. Negar leitura obrigatoriamente auditada se falhar a trilha.
- CL-03 — Cifrar conteúdo privado, preservar versões e distinguir exclusão lógica de expurgo. Aplicar política decidida por classe para finalidade, acesso, guarda, custódia, chaves, descarte e restauração. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- CL-04 — Coluna única, teclado, leitor, contraste AA, movimento reduzido e estados vazio, carregando, erro e sucesso confirmado.
- CL-05 — Envio oficial, correção e anulação persistem evento mesmo sem consumidor ativo. Limitar dados a `ata_id`, `ocorrencia_id`, `versao`, `tipo`, `evento_id` e `correlacao`. Após commit revalidar versão, autoridade, flags, credenciais e destino. Distinguir solicitação, aceite, entrega comprovada, falha e incerteza. Aplicar limites e backoff seguro, reconciliar incerteza sem retry cego.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Usar America/Bahia, início inclusivo 00:00 e fim exclusivo 00:00 do dia seguinte à data final inclusiva, converter para UTC e calcular seis meses ou um ano no calendário civil.

- Gate: E14-recuperacao e provas operacionais de escala, autoridade e acessibilidade — permanece aberto (aplica-se antes de usar dados reais).
- Gate: D4, janela da dupla e regra de registro tardio e contingência CG/SG — permanece aberto (aplica-se antes de implementar a parcela dependente de escala ou habilitar apoio e envio excepcionais).
- Gate: tratamento de PII e ensaio de conteúdo misto na ata — permanece aberto (aplica-se antes de habilitar texto livre real, inclusive em correções).
- Gate: liberação editorial por classe, nomes históricos e opt-out — permanece aberto (aplica-se antes de divulgar conteúdo).
- Gate: definição de consumidor crítico, se exigido institucionalmente — permanece aberto (aplica-se antes de operar em produção).
- Gate: D7 e elevação de 1.12 — permanece aberto (aplica-se antes de habilitar o ramo root).

D3, D5, D6, continuidade administrativa e E2-K seguem nos consumidores de credenciais, destituição, delegação, continuidade e pedidos mistos, sem autorizar essas capacidades aqui.

**Never:** Produzir indicadores, Kit, resumo ou envio por rascunho. Somar detalhe novamente ao total declarado, converter ausência em zero, lançar finanças, fundir pessoas automaticamente ou alterar nomes históricos. Expor dados de Kit ou Zoom, persistir ata no navegador, publicar pelo mero envio oficial ou fazer HTTP externo na transação.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Fluxo autorizado | Recurso vigente e ator legitimado | duplo toque retorna recibo único | Sem confirmação se a operação falhar |
| Exceção | outbox falha ou revisão mudou | Preservar último estado comprovado | Reverter gravação e exigir nova leitura |
| Acesso indevido | ID de outra ocorrência sem competência | Nenhum dado ou efeito | Negar e registrar evento mínimo |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` e `app/Models/Pessoa.php` fornecem autenticação e identidade. A Policy complementa o middleware.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base sem atas. Conferir entregas predecessoras antes de aplicar os caminhos previstos abaixo.
- `resources/views/layouts/base.blade.php` fornece a estrutura visual. Seguir `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` na suíte Feature de `phpunit.xml`.

## Tasks & Acceptance

**Execution:**

- [ ] `routes/web.php` -- GET /admin/atas/{ata}/conferencia e POST /admin/atas/{ata}/enviar ou /admin/atas/{ata}/revisar no grupo auth e usuario.ativo, com CSRF nas mutações -- proteger também chamadas diretas.
- [ ] `app/Policies/AtaPolicy.php` -- OficializarAta — separar envio pela dupla ou contingência da revisão por remetente, CG, SG ou elevação válida consultando o recurso no servidor -- evitar autorização por ID, sessão antiga ou cargo genérico.
- [ ] `app/Http/Controllers/OficializarAtaController.php` -- [novo] validar entrada por lista permitida, chamar authorize e delegar ao domínio -- responder sem eco de conteúdo privado.
- [ ] `app/Funcionalidades/Reunioes/OficializarAta.php` -- [novo] reler autoridade e totais sob lock, congelar snapshot, usar ID da revisão oficial como recibo e deduplicar evento por ata/versão/tipo -- cumprir a matriz e os ACs abaixo.
- [ ] `database/migrations/2026_12_30_000005_oficializarata.php` -- [novo] alterar atas com enviada_por_usuario_id FK usuarios, enviada_em UTC, obrigatórios no oficial junto aos três totais. Usar eventos_outbox compartilhada com chave única de efeito. Se ausente, criar eventos_outbox(tipo, chave_evento UNIQUE, ocorrido_em, correlacao, intencoes, estado, ata_id, versao). Se existente, adaptar a origem para aceitar ata sem solicitação fictícia e preservar constraints por tipo. Usar id bigint PK, FKs, NOT NULL nos obrigatórios e UTC. Reutilizar estruturas já entregues -- garantir integridade também via SQL.
- [ ] `app/Models/Ata.php` -- mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `app/Models/EventoOutbox.php` -- [novo] reutilizar se existente, senão criar e mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `scripts/banco-atualizar.sh` -- executar `./scripts/banco-atualizar.sh` após aplicar migrations no PostgreSQL local, conferir `database/schema/pgsql-schema.sql` e `docs/banco/db.md` e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se mudar o contrato -- versionar o esquema comprovado.
- [ ] `resources/views/admin/atas/oficializarata.blade.php` -- [novo] estender layouts.base, exibir ação, resultado e recuperação da matriz com erros associados e foco anunciado -- permitir operação móvel e por teclado.
- [ ] `tests/Feature/OficializarAtaTest.php` -- [novo] usar duas pessoas e contas sintéticas, dupla escalada, terceira conta sem competência e duas ocorrências. Testar cada AC e linha da matriz, incluindo duplo toque retorna recibo único, outbox falha ou revisão mudou, anônimo, ID trocado, conta inativa, revogação concorrente com cache quente e scheduler parado, falha da trilha e ausência de PII nas respostas indevidas -- provar resultado e ausência de efeitos proibidos.
- [ ] `tests/Feature/OficializarAtaTest.php` -- exercitar duas conexões PostgreSQL com revisão concorrente, conferir rollback e constraints FK, NOT NULL, UNIQUE e CHECK aplicáveis -- validar atomicidade fora do SQLite.

**Acceptance Criteria:**

- **AC-01.** **Given** rascunho salvo com versão conhecida; **When** abrir a etapa de conferência; **Then** mostrar todos os campos aplicáveis, total declarado versus detalhe, origem de sugestões, papel/remetente e avisos de incoerência; **And** não confirmar automaticamente ausência de dados, números incompatíveis nem declaração de autoria por outro operador.

- **AC-02.** **Given** moderador legitimado, sessão/escala vigentes e confirmação explícita, ou CG/SG vigente legitimado para envio pela contingência justificada de 5.1 AC-04; **When** enviar oficialmente; **Then** revalidar transacionalmente todos os totais obrigatórios como inteiros não negativos e os demais campos exigidos, rejeitando total nulo/inválido sem inventar zero, e criar revisão oficial no estado `enviada`, remetente pessoal, instante UTC, recibo/ID e trilha transacional, desabilitando edição livre da versão enviada; **And** zero explicitamente informado é válido, campos realmente opcionais preservam sua nulidade e nenhum caso de autoria/total histórico desconhecido autoriza novo envio incompleto. Nenhuma mensagem/Kit/indicador nasce de mero salvamento de rascunho. Testar ausência de cada total obrigatório, valores negativos/fracionários e zero declarado.

- **AC-03.** **Given** confirmação duplicada, duas pessoas enviando simultaneamente, requisição repetida após perda de resposta ou sessão com capacidade encerrada; **When** repetir o envio; **Then** transação/constraints/revisão esperada garantem único envio oficial/mesmo recibo ou conflito explícito sem dupla oficialização; **And** a expiração da escala bloqueia operações novas independentemente do scheduler/cache.

- **AC-04.** **Given** saída oficial que exige futuros consumidores; **When** persistir ata/enviar; **Then** gravar na mesma transação evento institucional/outbox único por ata/versão/tipo com payload mínimo, correlação e política de leitura; **And** falha da trilha/outbox reverte oficialização e impede sucesso falso; chamadas externas e integração Kit/relatórios só após commit quando os respectivos consumidores existirem.

- **AC-05.** **Given** falha do Zoom, mensageria, IA ou produtor de Kit ausente; **When** enviar ata manual completa; **Then** permitir conclusão oficial local com intents duráveis para consumidores futuros, sem forçar integração; **And** não declarar entrega de aviso/Kit/resumo nem liberar dados nominalmente por isso. Se política exigir um consumidor crítico antes do uso real, registre gate sem transformar serviço externo em pré-requisito de teste local.

- **AC-06.** **Given** ata já oficialmente `enviada` e operador autorizado à conferência pela matriz remetente/CG/SG/root elevado quando disponível; **When** concluir conferência formal sem alterar o conteúdo oficial, com motivo e versão esperada; **Then** registrar transição `enviada → revisada`, autoria/instante/motivo e trilha atômica, preservando conteúdo e remetente originais, sem novo envio oficial ou efeitos Kit/mensagem; **And** negar `rascunho → revisada`, inclusive rascunho vazio ou ocorrência sem participação. Zero declarado segue as validações normais de envio, não é condição de revisão; alteração de conteúdo é `corrigida` pelo fluxo 5.7 quando disponível, não pré-requisito desta conferência.

- **AC-07.** **Given** celular, perda de conexão e sessão expirada; **When** revisar/confirmar/retomar; **Then** mostrar confirmação ou falha real, ID/horário do recibo só após commit e possibilidade de consultar oficial anterior; **And** nenhuma confirmação falsa, submit oculto ou duplicate por duplo toque. Ensaio observado e WCAG pertencem à homologação futura.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` — saída zero, snapshot e catálogo refletem a migration sem mudanças alheias.
- `./scripts/testar.sh` — suíte Feature verde, incluindo OficializarAtaTest e negativas de acesso.
- `./scripts/testar.sh --postgres` — integridade, concorrência e falhas transacionais passam no PostgreSQL.
- `git diff --check` — saída zero sem erros de espaços.

Validar em 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Observar a tarefa com servidor leigo, conferir foco, leitor e recuperação. Incluir instrução curta no material existente.
