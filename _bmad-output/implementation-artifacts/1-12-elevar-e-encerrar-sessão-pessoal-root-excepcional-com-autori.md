---
title: 'Elevar e encerrar sessão pessoal root excepcional com autoria integral'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O fluxo precisa permitir a quem atua como usuário pessoal autorizado para contingência, inclusive sem encargo vigente elevar temporariamente a própria sessão mediante segunda autenticação forte e encerrá-la com segurança para recuperar/configurar o serviço com poderes integrais excepcionais sem perder identidade ou perpetuar privilégio.

**Approach:** Um ciclo completo de elevação pessoal, uso e encerramento automático/explícito/admin; `sessoes_elevadas` e vínculo opcional de auditoria só agora, constraints estritamente necessárias. Reutilizar verificação de fatores preparada em 1.11 e contratos de 1.10; não reconstruir cofre, login ou módulos. Poder integral nas operações existentes e contrato testado para Kit/Tesouraria/segredo Zoom; integração real exige consumidores posteriores, sem criá-los aqui.

## Boundaries & Constraints

**Always:** Em backlog. A implementação depende de autorização expressa do responsável. O status ready-for-dev descreve somente o arquivo. **Dependências diretas:** 1.11 (custódia/MFA/política), 1.10 (consulta/trilha/leituras), 1.6 (resolução ordinária temporal); autenticação/invalidação pessoal de 1.2/1.3/1.4 transitivas. Encerramentos de 1.7 ampliam regressões quando disponíveis, não são requisito para o ciclo de elevação.

[Story 1.12 e AC canônicos](../planning-artifacts/epics/epic-01.md#story-1-12) · [Índice](../planning-artifacts/epics.md) · [Decisões da Issue #36](https://github.com/grupoquarentena/site/issues/36)

**Referências:** RF-ROOT-001/002/003, RF-ACESSO-005/006/007/008/009/011/012/013, RF-AUDITORIA-001/002/004/007/008; RNF-01–06/13/15, RB-06/17/18, CA-05/23/27 e CA-26/33 parciais, UX-DR4–5/18/45/49/52; Arquitetura §§4/6.1/síntese 1–2, CT-01–06.

Matriz principal — RF-ACESSO-002 AC-04/07 · RF-ACESSO-005 AC-01 · RF-ACESSO-006 AC-01/04–08 · RF-ACESSO-007 AC-01/02/05 · RF-ACESSO-008 AC-02/03 · RF-ACESSO-009 AC-02/03 · RF-ACESSO-011 AC-04–07 · RF-ACESSO-012 AC-01–08 · RF-ACESSO-013 AC-03 · RF-AUDITORIA-004 AC-02/03 · RF-AUDITORIA-006 AC-02 · RF-AUDITORIA-008 AC-01–03/06 · RF-ROOT-001 AC-01/06/07 · RF-ROOT-002 AC-02/03/07/08 · RF-ROOT-003 AC-04–08. Produção de RF-AUDITORIA-001/002/007 em AC-01–07.

- CT-01 e CT-02 — Autor real e autorização no servidor em HTTP, CLI, job e SQL direto. Revalidar atividade e vigência sob lock. Desde 1.2 comparar e avançar revisão esperada atomicamente nas edições. Conflito exige recarga. Mutação e trilha na mesma transação, rollback integral em falha.
- CT-03 — Trilha append-only sem recursão. Registrar usuario vinculado ou job/integracao/sistema com referência, módulo, origem, correlação, ação, entidade, antes/depois redigidos, motivo aplicável, UTC e IP/agente quando disponíveis. Exibir America/Bahia. Separar tentativa negada de efetivação.
- CT-04 — Política por classe decidida. Minimizar e cifrar, versionar e excluir logicamente sem confundir com expurgo legal. Revisar PII de identidade e auditoria anualmente. Preservar referências lícitas. Logs técnicos 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Zoom 365 dias por padrão configuráveis por CG/SG.
- CT-05 — Nas telas, menu por capacidade, erro associado ao campo, confirmação sensível, vazio/carregando/erro e sucesso só após commit. Ensaiar teclado, leitor, 360/375 px e zoom 200%. Provar sessão/cache database no PostgreSQL com dois clientes, um dormente, cache aquecido e scheduler parado. actingAs e array isolados são insuficientes.
- CT-06 — Testar somente entradas existentes e contratos sintéticos. Agenda/dupla, integrações, registros oficiais, Kit e finanças exigem provas nos consumidores.
- Decisão D7 (01/01/2027): CG/SG responsáveis pela Mesa; recuperação por e-mail; TTL/limites/revogação/rotação/recuperação/expiração devem ser configurados e testados; CLI/elevação permanecem desabilitadas por padrão até homologação operacional; ver Spec Change Log.
- Gate: provas operacionais — permanece aberto (aplica-se antes da operação ou coleta real). Demonstrar custodiantes, rotação e recuperação de chaves separadas, expurgo em réplicas e backups cifrados e restore isolado com descartes reaplicados no escopo de recuperação do Epic 14.

**Never:** Não executar operação real, deploy ou coleta. Não criar login compartilhado, ator fictício ou privilégio implícito. Gestão ordinária não inclui Kit ou escrita financeira. Não copiar segredos ou PII desnecessária para trilha, logs, campos ocultos, cache comum ou analytics.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Fluxo autorizado | Segunda autenticação e motivo válidos | Elevar só o novo ID | Sem sucesso em falha de trilha obrigatória |
| Limite | Cookie antigo, TTL ou revogação | Negar elevação e preservar apenas login válido | Preservar histórico e omitir dados restritos |
| Disputa | Estado ou autorização mudou durante a operação | Revalidar antes do efeito | Negar efeito obsoleto e orientar nova conferência |

</frozen-after-approval>

## Code Map

- `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- vínculo pessoal único obrigatório da conta. Pessoa pode existir sem login.
- `routes/web.php`, `app/Http/Controllers/AutenticacaoController.php` e `app/Http/Middleware/UsuarioAtivo.php` -- guard, atividade e sessão existentes. `app/Console/Commands/CriarUsuario.php` faz o provisionamento da fundação.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- conferir constraints existentes. Desenho proposto para evolução — `SessaoElevada:sessoes_elevadas(usuario_id, sessao_id UNIQUE, verificado_em, mfa_metodo, aberto_em, expira_em, ultima_atividade_em, justificativa, versao_custodia, encerrado_em, revisao) e auditorias(sessao_elevada_id FK opcional)`.
- `tests/Feature/IdentidadeTest.php`, `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CriarUsuarioTest.php` e `tests/Feature/CsrfTest.php` -- regressões da suíte Feature em `phpunit.xml`. Os caminhos novos abaixo são propostas para o PR autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000009_vincular_elevacao.php` [novo] -- aplicar o desenho de banco do mapa com PK id nas novas tabelas, FKs, NOT NULL e CHECK conforme os AC. Incluir versão de política, limite de inatividade e razão de encerramento. Vincular somente ID pós-rotação e exigir expiração posterior à abertura -- garantir integridade no PostgreSQL sem editar migrations aplicadas
- [ ] `app/Models/SessaoElevada.php` [novo] -- mapear explicitamente sessoes_elevadas, relações, casts e atributos graváveis -- evitar inferência de plural e escrita de campos protegidos
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- harmonizar no PR de implementação o dicionário e as invariantes de vínculo exclusivo ao ID rotacionado (§6.1) e trilha -- alinhar a decisão antes do aceite do schema
- [ ] `scripts/banco-atualizar.sh` -- aplicar migration no Docker local autorizado e executar `./scripts/banco-atualizar.sh` para atualizar `database/schema/pgsql-schema.sql` e `docs/banco/db.md` -- comparar evolução incremental e carga limpa sem migrate:fresh persistente
- [ ] `app/Policies/SessaoElevadaPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar autorização explícita por operação e alvo, validar elegibilidade D7 mesmo sem mandato e autoridade específica para revogar -- proteger também chamadas diretas sem bypass global
- [ ] `app/Funcionalidades/Identidade/ElevarSessao.php` [novo] -- executar o fluxo da matriz e dos AC sob CT-01 a CT-04, conferir versões e autoridade na fonte antes do efeito -- garantir autoria, sigilo e rollback
- [ ] `routes/web.php` e `app/Http/Controllers/ElevarSessaoController.php` [novo] -- sob `/admin/contingencia` registrar `GET /, POST /elevar, POST /sair, POST /{elevacao}/revogar` com auth, usuario.ativo, CSRF nas mutações, validação por lista permitida e Policy por ação -- negar ID alheio e payload adulterado
- [ ] `resources/views/admin/contingencia/index.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- renderizar fluxo e menu conforme Policy, com estados e confirmações CT-05 -- evitar ações indevidas e exposição em HTML e manter aviso e saída globais em `resources/views/layouts/base.blade.php`
- [ ] `app/Funcionalidades/Identidade/Capacidades.php` e `app/Funcionalidades/Identidade/VerificarFatores.php` -- validar sessão resultante, versão, MFA, prazo e inatividade em cada operação usando relógio servidor -- impedir transferência por usuário ou cache
- [ ] `app/Http/Controllers/AutenticacaoController.php` e `app/Http/Middleware/UsuarioAtivo.php` -- encerrar vínculo no logout e negar versões antigas após reset ou desativação -- impedir ressurreição
- [ ] `app/Models/Auditoria.php` e `app/Funcionalidades/Identidade/RegistrarAuditoria.php` -- ligar cada uso excepcional à elevação e ao usuário -- preservar autoria sem gravar cookie
- [ ] `tests/Feature/ElevarSessaoTest.php` [novo] -- cobrir cada AC e linha da matriz com dados sintéticos, operador autorizado, outro usuário sem autoridade e alvo inativo. Ensaiar autenticação dupla/MFA do método homologado, permissão positiva/negativa de conta sem mandato/CGSG, TTL/inatividade exatos, logout/saída/revogação/reset/rotação, duas sessões/usuários e desafios concorrentes, cache/histórico do navegador, rollback PostgreSQL e logs sem segredo. CA-27/ROOT-002 integrais nos dados Kit/Tesouraria só se concluem com Epics 6/7; contratos sintéticos não substituem essa evidência. -- verificar resultado, ausência de vazamento e efeitos proibidos
- [ ] `tests/Feature/ElevarSessaoPostgresTest.php` [novo] -- usar duas conexões independentes com dados sintéticos commitados, disputar elevação e replay, injetar falha de trilha e conferir rollback e constraints -- provar ausência de sucesso indevido e perda de atualização

**Acceptance Criteria:**
- **AC-01 — Segunda autenticação pessoal.** **Given** sessão pessoal ativa, conta/pessoa ativa, contingência habilitada e elegibilidade conforme D7; **When** operador confirmar identidade individual, reautenticar com segredo institucional protegido, comprovar MFA pessoal e informar justificativa não vazia; **Then** criar elevação vinculada exclusivamente àquela sessão/usuário e política/versão, com início/expiração/inatividade finitos e trilha; **And** conta sem mandato pode elevar se elegível, mas não há login root direto nem nova identidade/papel permanente. Senha pessoal isolada não é segredo root/MFA.

- **AC-02 — Poder excepcional e aviso.** **Given** elevação válida; **When** usar qualquer operação existente; **Then** resolver poder integral excepcional, mostrando aviso persistente de identidade, poderes, motivo/tempo restante e saída explícita; **And** registrar identidade pessoal, modo elevado, justificativa e sessão/correlação em alterações/leituras sensíveis. O poder excepcional não altera matriz ordinária nem permite editar a trilha pelo fluxo comum; constraints de integridade continuam obrigatórias.

- **AC-03 — Segregação e projeções.** **Given** mesma conta CG/SG ou sem encargo, com e sem elevação; **When** testar capacidades e projeções institucional/financeira/Kit; **Then** sem elevação manter negações ordinárias e com elevação válida permitir exceção integral identificada; **And** exercitar telas reais existentes e contratos sintéticos de leitura/alteração restrita, sem afirmar endpoints Kit/Tesouraria/Zoom entregues. Consulta integral da auditoria só ocorre durante elevação válida; leitura sensível falha se sua trilha falhar, sem segredo copiado.

- **AC-04 — Expiração, inatividade e saída.** **Given** sessão elevada com cache aquecido, inclusive scheduler parado; **When** atingir TTL ou limite de inatividade homologados, sair da elevação, fazer logout ou perder atividade de conta/pessoa; **Then** encerrar capacidade elevada no servidor antes da próxima autorização, registrar razão/instante e invalidar cache/contexto elevado; **And** sair da elevação preserva só o login pessoal válido, logout elimina ambos, nenhum dado elevado volta via cache/navegador/restauração de sessão. Atividade não estende TTL absoluto silenciosamente.

  Homologar em D7 os eventos que contam como atividade usando relógio do servidor; polling/requests automáticos não renovam indevidamente inatividade. Testar inativação/reativação da pessoa, não apenas da conta, com duas sessões dormentes: a invalidação persistente pessoal entregue em 1.2 deve impedir ressurgimento de qualquer elevação antiga.

- **AC-05 — Revogação administrativa e rotação.** **Given** elevação ativa; **When** autoridade de revogação definida em D7 revogar sessão ou credencial/fator/política de origem for revogado/rotacionado; **Then** negar elevação antiga imediatamente e registrar autoria/razão, sem esperar job; **And** reset de senha/desativação pessoal também a invalidam, reativar/novo login nunca a restauram. Encerramento do mandato ordinário não é elevação permanente nem decisão automática sobre elegibilidade D7; revalidar a política vigente.

- **AC-06 — Replay e compartilhamento.** **Given** tentativa anônima, conta inativa, motivo ausente, segredo/MFA inválidos, desafio usado/expirado ou credencial de outra sessão/pessoa; **When** elevar ou reutilizar contexto elevado; **Then** negar com evento sanitizado e limites de tentativas homologados, sem transferir elevação entre sessões; **And** renovar identificador de sessão na elevação/saída conforme proteção contra fixação, consumir desafio de forma única/atômica e não aceitar replay de token/contexto após logout/rotação. Sessão emprestada sem confirmação individual/fatores não eleva; não prometer impedir roubo integral de host/dispositivo comprometido apenas por cookie.

  Após regenerar o ID contra fixation, o vínculo persistido de elevação deve corresponder exclusivamente à sessão pessoal válida resultante; nunca resolver elevação apenas por `usuario_id`. O ID anterior não reutiliza nem transfere poder. Na saída, revogar o vínculo elevado anterior e renovar o ID, retornando somente ao login pessoal ainda válido; outra sessão do mesmo usuário não herda elevação. Testar IDs/cookies anteriores após entrada e saída, duas sessões, abas/requisições concorrentes e falha entre rotação, persistência, auditoria e entrega de cookie: nenhuma falha parcial deixa elevação utilizável sem vínculo/trilha válidos, nem regravação tardia ressuscita o anterior. Não pressupor atomicidade distribuída de cookie e banco; a propriedade exigida é falhar sem poder utilizável.

- **AC-07 — Corridas e rollback.** **Given** duas tentativas de elevação com mesmo desafio ou uso elevado concorrente com revogação/rotação; **When** disputar no PostgreSQL; **Then** no máximo um consumo válido e nenhuma mutação privilegiada confirma após perder autoridade no ponto de revalidação sob bloqueio; **And** criação de elevação/trilha/vínculo e mutação de negócio/trilha falham atomicamente, sem sessão elevada utilizável após falha. Encerrar/logout deve sempre retirar poder mesmo se registro de segurança de saída falhar, sinalizando falha sanitizada sem restaurar acesso.

  Testar leitura sensível concorrente com revogação/rotação/expiração: revalidar antes da entrega e negar se a autoridade tiver sido perdida antes desse ponto. Não prometer recolher informação já entregue nem impedir toda exfiltração em dispositivo comprometido.

- **AC-08 — Experiência e recuperação.** **Given** interrupção, erro de fator/cofre ou falha da trilha; **When** solicitar/usar/encerrar elevação; **Then** estado de elevação é inequívoco conforme CT-05, sem sucesso falso, segredo/código em HTML de retorno/log/analytics/localStorage ou consulta privilegiada em cache comum; **And** contingência indisponível não vira login compartilhado/bypass e usa recuperação homologada de 1.11, com instrução protegida de uso excepcional/revisão posterior. Não habilitar root real sem D7 e ensaio dos consumidores aplicáveis.

  Ampliar testes de menu de 1.3 AC-06/1.10 AC-07: elevação válida mostra temporariamente ações disponíveis nas operações existentes; saída/TTL/revogação as retiram na próxima renderização, mantendo verificação independente no backend mesmo com UI obsoleta. Revogar somente a elevação preserva login pessoal válido e outra fonte ordinária vigente; desativação/reset pessoal usa a invalidação persistente comum e nunca restaura a elevação após reativação.

## Implementation Notes

- **Migration `2026_12_31_000012_vincular_elevacao`**: `sessoes_elevadas(usuario_id FK, sessao_id UNIQUE = hash do token aleatório da sessão resultante, verificado_em, mfa_metodo, aberto_em, expira_em, ultima_atividade_em, limite_inatividade_minutos, justificativa, politica_versao, versao_custodia, versao_autenticacao, encerrado_em, encerrado_motivo, revisao)` com CHECKs (`expira_em > aberto_em`, `revisao >= 1`, motivos `ttl|inatividade|saida|logout|revogacao|reset|inativacao`) e `auditorias.sessao_elevada_id` FK opcional.
- **`ElevarSessao`**: gate **D7** (`custodia_habilitada`, política versão, TTL, inatividade em minutos, hash do segredo institucional — senão `CustodiaIndisponivelException`); elegível por lista homologada (independe de mandato); **segunda autenticação** (segredo institucional por hash + **MFA pessoal** verificado contra custódia ativa e sua versão via `VerificarFatores`); confirmação de identidade + justificativa; **limite de tentativas** por cache; rotaciona ID da sessão e cria token aleatório (`elevacao_token`) na sessão resultante — vínculo nunca por `usuario_id`; trilha `elevacao.aberta` com `sessao_elevada_id` e sem segredos.
- **`contextoElevado`** revalida em cada operação (relógio do servidor, scheduler parado): D7 ainda homologado, conta/pessoa ativas, `versao_autenticacao` (reset), custódia ativa na mesma versão, TTL (`ttl`) e inatividade (`inatividade`); encerra preguiçosamente com motivo e auditoria `elevacao.encerrada`. `sair` preserva o login pessoal; logout (`AutenticacaoController::sair`) encerra a elevação antes de invalidar a sessão; `revogar` administrativo por CG/SG vigente ou próprio usuário com motivo obrigatório.
- **`ElevarSessaoController`** em `/admin/contingencia` (GET, POST `elevar`, POST `sair`, POST `{elevacao}/revogar`) com CSRF, campos proibidos, `SessaoElevadaPolicy` (viewAny autenticado; create = elegível D7; update = próprio ou CG/SG vigente) e negativa sanitizada `elevacao.acesso.negado`; view com formulário/estado/revogação e **banner persistente no layout** (identidade, poderes, motivo, expira em America/Bahia, saída).
- **Poder excepcional**: com elevação válida a consulta `/admin/trilha` usa perfil `integral` (vê módulos reservados `kit`/`financeiro` e metadados de rede) e `trilha.detalhe.lido` registra `sessao_elevada_id`; sem elevação as negações ordinárias permanecem (conta sem mandato continua 403). `ConsultarTrilha::filtrar/detalhar/acoesDisponiveis` aceitam perfil; `Auditoria::projetar($perfil)` já segregava.
- `AutenticacaoController::sair` fecha elevação da sessão mesmo se o registro falhar; reset de senha/`InvalidarAutenticacao` e inativação da pessoa invalidam pela versão/estado sem ressuscitar elevação antiga.
- **`ContextoElevacao`** (singleton por requisição) resolvido no middleware `UsuarioAtivo` a partir do token da sessão: `Capacidades::pode`/`travarEConfirmarVigencia` e `DelegacaoPolicy` passam a conceder poder integral excepcional às operações existentes somente durante elevação válida (a mesma pessoa), sem alterar a matriz ordinária nem persistir em cache comum.
- `Arquitetura.md` harmonizado; CHANGELOG; `sprint-status` (1-12 done; epic-1 done); snapshot/`docs/banco/db.md`.

## Spec Change Log

- 01/01/2027 — Hotfix BMAD (Issue #90): D7 (01/01/2027): TTL/limites/revogação/rotação/recuperação/expiração devem ser configurados e testados antes da habilitação operacional (pendente); manter CLI/elevação desabilitadas por padrão até homologação.

- Decisão D7 (01/01/2027): elevação desabilitada por padrão (mesmas flags da custódia + `elevacao_segredo_institucional_hash`/`elevacao_inatividade_minutos`) até configuração/testes/homologação operacional. O fluxo positivo foi provado com dados sintéticos, custódia preparada e segredo institucional simulado em configuração.
- **Contrato sintético Kit/Tesouraria/Zoom**: não há endpoints desses domínios neste epic; a exceção integral foi provada com eventos sintéticos (módulos `financeiro`/`kit`) na trilha e no contrato de projeção; prova ponta a ponta fica para os Epics 6/7.

## Review Triage Log

- QA independente (3 CONCERNS/FAIL) → **corrigidos**: **poder integral transversal** via `ContextoElevacao` resolvido pelo middleware `UsuarioAtivo` na sessão elevada válida, consumido por `Capacidades::pode`/`travarEConfirmarVigencia` (e `DelegacaoPolicy`) — operações existentes passam a funcionar sob elevação (teste cria encargo sob elevação e volta a negar após sair); `contextoElevado` compara `politica_versao` vigente e a instalação da custódia ativa (mudança de política invalida com motivo `revogacao`); atividade só renova a cada 60 s (polling não estende inatividade indefinidamente); validação da elevação sem flash de `segredo_institucional`/`fator_mfa` (input antigo filtrado; erro de domínio sem `withInput`); listagem de elevações restrita: operador comum vê só as próprias, CG/SG vê todas e pode revogar. Assumidos: ensaio real de duas conexões concorrentes e troca de segredo institucional/rotação de política em runtime ficam para operação; Kit/Tesouraria/Zoom seguem contratos sintéticos (Epics 6/7).
- Revisão independente: pareceres convergentes com o QA; sem regressão após ajustes.

## Verification

- `./scripts/testar.sh` — 191 testes PASS (1152 assertions), Pint/PHPStan PASS, exit 0.
- `./scripts/testar.sh --postgres` — 191 testes PASS (1260 assertions) em schema direct e snapshot, exit 0.
- `./scripts/banco-atualizar.sh` após `artisan migrate --force` — snapshot e catálogo regenerados; `git diff --check` ok.

**Commands:**
- `./scripts/banco-atualizar.sh` -- saída zero, snapshot e catálogo reproduzíveis no PostgreSQL migrado, sem dados de negócio.
- `./scripts/testar.sh` -- saída zero na suíte Feature, incluindo matriz e regressões da fundação.
- `./scripts/testar.sh --postgres` -- saída zero com os cenários reais de concorrência, integridade e rollback executados no banco de teste.
- `git diff --check` -- saída zero e nenhum erro de espaços no diff.

## Retrospectiva (Story 1.12)

- **Funcionou:** elevação ligada ao token aleatório da sessão pós-`regenerate()` (nunca por `usuario_id`), segunda autenticação com segredo institucional (hash) + MFA pessoal contra custódia ativa/versão, D7 default off com limite de tentativas, revalidação preguiçosa em cada operação sem scheduler (TTL, inatividade com janela de 60 s, reset por `versao_autenticacao`, inativação de pessoa, custódia/versão/instalação e política D7), saída preservando login pessoal, logout encerrando elevação antes de invalidar a sessão, revogação administrativa (CG/SG) ou própria, banner persistente no layout, poder integral transversal via `ContextoElevacao` sem alterar a matriz ordinária, trilha integral + `sessao_elevada_id` e segredos fora de HTML/log/flash.
- **A melhorar:** ensaio real com duas conexões/sessões concorrentes; rotação de política/segredo em runtime e prova ponta a ponta Kit/Tesouraria/Zoom (Epics 6/7); homologar D7 (elegíveis, segredo institucional, TTL/inatividade) no ambiente operacional.
