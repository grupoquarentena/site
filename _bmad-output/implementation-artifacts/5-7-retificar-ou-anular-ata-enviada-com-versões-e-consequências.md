---
title: 'Retificar ou anular ata enviada com versões e consequências rastreáveis'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** **Como** remetente do envio oficial, CG ou SG vigente — ou root pessoalmente elevado quando disponível, **quero** corrigir ou anular uma ata já enviada mediante justificativa, **para** preservar a verdade histórica e sinalizar a revisão aos consumidores sem apagar o passado.

**Approach:** Comparar snapshots sob lock, anexar revisão e intenções únicas de revisão humana por consumidor, manter remetente e reutilizar revisão formal sem mudança.

## Boundaries & Constraints

**Always:** Seguir a [Story 5.7 e sua matriz](../planning-artifacts/epics/epic-05.md#story-5-7) e os [contratos globais](../planning-artifacts/epics.md).

**Dependências:** 5.5 e contrato institucional de correção do Epic 1; não exige Kit/relatórios existentes. **RF:** RF-ATA-010/011/024, contribuição RF-AUTOMACOES-020 e RF-IDENTIDADE-003; **RNF:** 03–09/13–15; **RB:** 01/04/05/13/20; **CA:** 06/36 parciais; **UX:** DR18/20/32–33/49/51–52. **Fatia:** versão nova/justificativa/efeitos pendentes, sem alterar remessas e dashboards de outros módulos.

**Matriz RF → AC:** RF-ATA-010 AC-01–06, RF-ATA-011 AC-01/05, RF-ATA-024 AC-05, RF-AUTOMACOES-020 AC-04, RF-IDENTIDADE-003 AC-06.

Planejamento condicionado em backlog. O parecer CONCERNS foi aceito e só 1.1 foi autorizada. Esta Story depende de autorização expressa do responsável, independentemente do frontmatter.

- CL-01 — Identificar ator pessoal, conta e pessoa ativas. Revalidar escopo e vigência por recurso em HTTP, CLI e job. Preservar direito próprio do remetente na retificação. Root excepcional exige motivo, modo, TTL e autoria.
- CL-02 — Uma ata por ocorrência. Comparar revisão atomicamente. Mutação, trilha redigida e intenções cabíveis confirmam ou revertem juntas. Registrar ator, origem, módulo, ação, entidade/ID, correlação, UTC, motivo aplicável e IP/agente disponíveis. Separar negações e leituras sensíveis sem recursão. Negar leitura obrigatoriamente auditada se falhar a trilha.
- CL-03 — Cifrar conteúdo privado, preservar versões e distinguir exclusão lógica de expurgo. Aplicar política decidida por classe para finalidade, acesso, guarda, custódia, chaves, descarte e restauração. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- CL-04 — Coluna única, teclado, leitor, contraste AA, movimento reduzido e estados vazio, carregando, erro e sucesso confirmado.
- CL-05 — Envio oficial, correção e anulação persistem evento mesmo sem consumidor ativo. Limitar dados a `ata_id`, `ocorrencia_id`, `versao`, `tipo`, `evento_id` e `correlacao`. Após commit revalidar versão, autoridade, flags, credenciais e destino. Distinguir solicitação, aceite, entrega comprovada, falha e incerteza. Aplicar limites e backoff seguro, reconciliar incerteza sem retry cego.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Usar America/Bahia, início inclusivo 00:00 e fim exclusivo 00:00 do dia seguinte à data final inclusiva, converter para UTC e calcular seis meses ou um ano no calendário civil.

- Gate: E14-recuperacao e provas operacionais de escala, autoridade e acessibilidade — permanece aberto (aplica-se antes de usar dados reais).
- Gate: tratamento de PII e ensaio de conteúdo misto na ata — permanece aberto (aplica-se antes de habilitar texto livre real, inclusive em correções).
- Gate: liberação editorial por classe, nomes históricos e opt-out — permanece aberto (aplica-se antes de divulgar conteúdo).
- Gate: D7 e elevação de 1.12 — permanece aberto (aplica-se antes de habilitar o ramo root).

D3, D5, D6, continuidade administrativa e E2-K seguem nos consumidores de credenciais, destituição, delegação, continuidade e pedidos mistos, sem autorizar essas capacidades aqui.

**Never:** Produzir indicadores, Kit, resumo ou envio por rascunho. Somar detalhe novamente ao total declarado, converter ausência em zero, lançar finanças, fundir pessoas automaticamente ou alterar nomes históricos. Expor dados de Kit ou Zoom, persistir ata no navegador, publicar pelo mero envio oficial ou fazer HTTP externo na transação.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Fluxo autorizado | Recurso vigente e ator legitimado | remetente fora da escala corrige com motivo | Sem confirmação se a operação falhar |
| Exceção | ex-CG não remetente ou versão antiga | Preservar último estado comprovado | Negar ou exigir nova comparação |
| Acesso indevido | ID de outra ocorrência sem competência | Nenhum dado ou efeito | Negar e registrar evento mínimo |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` e `app/Models/Pessoa.php` fornecem autenticação e identidade. A Policy complementa o middleware.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base sem atas. Conferir entregas predecessoras antes de aplicar os caminhos previstos abaixo.
- `resources/views/layouts/base.blade.php` fornece a estrutura visual. Seguir `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` na suíte Feature de `phpunit.xml`.

## Tasks & Acceptance

**Execution:**

- [ ] `routes/web.php` -- GET /admin/atas/{ata}/comparar e POST /admin/atas/{ata}/retificar ou /admin/atas/{ata}/anular no grupo auth e usuario.ativo, com CSRF nas mutações -- proteger também chamadas diretas.
- [ ] `app/Policies/AtaPolicy.php` -- RetificarAta — avaliar separadamente remetente original ativo, CG/SG vigente e elevação pessoal válida consultando o recurso no servidor -- evitar autorização por ID, sessão antiga ou cargo genérico.
- [ ] `app/Http/Controllers/RetificarAtaController.php` -- [novo] validar entrada por lista permitida, chamar authorize e delegar ao domínio -- responder sem eco de conteúdo privado.
- [ ] `app/Funcionalidades/Reunioes/RetificarAta.php` -- [novo] comparar snapshots sob lock, anexar revisão e intenções únicas de revisão humana por consumidor, manter remetente e reutilizar revisão formal sem mudança -- cumprir a matriz e os ACs abaixo.
- [ ] `app/Funcionalidades/Reunioes/RetificarAta.php` -- reutilizar atas, revisoes_ata e eventos_outbox por ata_id, revisao, tipo e consumidor -- evitar duplicação de estado.
- [ ] `resources/views/admin/atas/retificarata.blade.php` -- [novo] estender layouts.base, exibir ação, resultado e recuperação da matriz com erros associados e foco anunciado -- permitir operação móvel e por teclado.
- [ ] `tests/Feature/RetificarAtaTest.php` -- [novo] usar duas pessoas e contas sintéticas, dupla escalada, terceira conta sem competência e duas ocorrências. Testar cada AC e linha da matriz, incluindo remetente fora da escala corrige com motivo, ex-CG não remetente ou versão antiga, anônimo, ID trocado, conta inativa, revogação concorrente com cache quente e scheduler parado, falha da trilha e ausência de PII nas respostas indevidas -- provar resultado e ausência de efeitos proibidos.
- [ ] `tests/Feature/RetificarAtaTest.php` -- exercitar duas conexões PostgreSQL com revisão concorrente, conferir rollback e constraints FK, NOT NULL, UNIQUE e CHECK aplicáveis -- validar atomicidade fora do SQLite.

**Acceptance Criteria:**

- **AC-01.** **Given** ata oficialmente enviada e autor com permissão da matriz (remetente identificado, CG/SG vigente ou root elevado); **When** solicitar `corrigir` ou `anular`; **Then** exigir motivo e comparar versão atual, criar revisão com autor/instante/antes/depois redigidos e estado canônico `corrigida` ou `anulada`, preservando versões anteriores e autoria original; **And** não autorizar qualquer outro moderador por ter editado um rascunho anterior. Aplicar as transições de `enviada`/`revisada`/`corrigida` previstas no PRD/UX; conferência sem alteração de uma ata `corrigida` usa o contrato de 5.5 AC-06 e produz `corrigida → revisada`, sem nova retificação ou envio externo. Testar esse caminho e rejeitar uso de `revisada` para mascarar alteração material.

- **AC-02.** **Given** conta/pessoa inativa, ID/autor manipulados, motivo ausente ou nenhuma fonte válida de autorização; **When** enviar correção por tela ou endpoint; **Then** negar sem alteração nem disclosure, inclusive com sessão/cache antigos; **And** avaliar separadamente remetente pessoal do envio, CG/SG vigente e root elevado válido: mandato expirado nega o ramo por encargo, e ausência de elevação nega o ramo root, sem retirar o direito próprio do remetente com conta/pessoa ativas. Testar remetente com moderação encerrada permitido, ex-CG/SG não remetente negado e outro ex-moderador negado; essa regra específica de RF-ATA-010 prevalece sobre exigir mandato/escala em CL-01. Status `revisada` não é sinônimo de correção.

- **AC-03.** **Given** duas retificações concorrentes, retry duplicado ou falha da auditoria/outbox; **When** persistir; **Then** exigir versão esperada, garantir uma revisão consistente e registrar evento mínimo por versão/tipo atomicamente, revertendo tudo se falhar; **And** requisição duplicada com mesma chave/efeito não gera revisão nem aviso duplicado.

- **AC-04.** **Given** efeitos de envio/Kit/resumo/publicação anteriormente solicitados; **When** corrigir ou anular; **Then** publicar intenção durável de **revisão humana** por consumidor atingido (inclusive Coordenador Kit quando ele existir), com versão/correlação, sem apagar remessa já expedida, sem contato/destino sensível e sem mutação cruzada direta; **And** ausência do consumidor mantém pendência verificável, não sucesso fictício ou necessidade de concluir todos os módulos antes de corrigir localmente.

- **AC-05.** **Given** relatórios/versões derivadas existentes; **When** consultar após retificação; **Then** exibir revisão corrente autorizada, separar histórico oficial e eventos de compensação/reprocessamento ainda pendentes, nunca duplicar indicadores ou usar versão anulada como atual; **And** integração real com Kit/publicação/indicadores será ensaiada nos respectivos módulos.

- **AC-06.** **Given** operador móvel/leitor e alteração material; **When** comparar e confirmar; **Then** mostrar diferenças legíveis, justificativa, efeitos esperados e recibo após commit conforme CL-04; **And** textos/nomes históricos da ocorrência não mudam por atualização de `pessoas` sem ação humana própria.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` — suíte Feature verde, incluindo RetificarAtaTest e negativas de acesso.
- `./scripts/testar.sh --postgres` — integridade, concorrência e falhas transacionais passam no PostgreSQL.
- `git diff --check` — saída zero sem erros de espaços.

Validar em 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Observar a tarefa com servidor leigo, conferir foco, leitor e recuperação. Incluir instrução curta no material existente.
