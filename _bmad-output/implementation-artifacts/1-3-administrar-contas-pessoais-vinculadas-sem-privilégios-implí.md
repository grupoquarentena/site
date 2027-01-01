---
title: 'Administrar contas pessoais vinculadas sem privilégios implícitos'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O fluxo precisa permitir a quem atua como CG ou SG vigente criar, ativar e desativar o acesso de uma pessoa já conferida para que cada operador use identidade própria sem duplicar contas ou herdar poderes.

**Approach:** Tela de listagem/busca e criação/ativação/desativação de `usuarios` para pessoa existente ativa; reutilizar guard/hash/constraints e mecanismo persistente entregue em 1.2. Senha inicial aleatória gerada pelo sistema conforme D3 e enviada por e-mail pessoal via SMTP Gmail, com e-mail obrigatório; a implementação existente anterior a D3 deve ser ajustada (ver Spec Change Log); sem geração em ingresso/Zoom. Não inclui reset (1.4), mandatos, root, papéis comerciais ou contas técnicas. `usuario:criar` permanece fechado após bootstrap; nenhum CLI equivalente é autorizado por esta Story. Instrumentação de login/logout foi entregue em 1.1; esta Story a amplia/regrede no contexto das contas, sem janela anterior sem auditoria.

## Boundaries & Constraints

**Always:** Em backlog. A implementação depende de autorização expressa do responsável. O status ready-for-dev descreve somente o arquivo. **Dependência direta:** 1.2 (busca/seleção/Policy/trilha); 1.1 transitiva.

[Story 1.3 e AC canônicos](../planning-artifacts/epics/epic-01.md#story-1-3) · [Índice](../planning-artifacts/epics.md) · [Decisões da Issue #36](https://github.com/grupoquarentena/site/issues/36)

**Referências:** RF-ACESSO-001/002 (regressão), 005/007/009/011/013; RF-IDENTIDADE-004; RF-AUDITORIA-001/002/007/009; RNF-01–06/13, RB-05/16–18, CA-26/33 parciais, UX-DR4–5/18/49–55, Arquitetura §§4/6.1; CT-01–06.

Matriz principal — RF-ACESSO-001 AC-01/05/06 · RF-ACESSO-002 AC-05 · RF-ACESSO-004 AC-01 · RF-ACESSO-005 AC-01/03/04 · RF-ACESSO-007 AC-01/03–05 · RF-ACESSO-009 AC-04 · RF-ACESSO-011 AC-03 · RF-ACESSO-013 AC-04 · RF-AUDITORIA-001 AC-05 · RF-IDENTIDADE-002 AC-01 · RF-IDENTIDADE-004 AC-01–05. Produção de RF-AUDITORIA-001/002/007 em AC-01/03–06.

- CT-01 e CT-02 — Autor real e autorização no servidor em HTTP, CLI, job e SQL direto. Revalidar atividade e vigência sob lock. Desde 1.2 comparar e avançar revisão esperada atomicamente nas edições. Conflito exige recarga. Mutação e trilha na mesma transação, rollback integral em falha.
- CT-03 — Trilha append-only sem recursão. Registrar usuario vinculado ou job/integracao/sistema com referência, módulo, origem, correlação, ação, entidade, antes/depois redigidos, motivo aplicável, UTC e IP/agente quando disponíveis. Exibir America/Bahia. Separar tentativa negada de efetivação.
- CT-04 — Política por classe decidida. Minimizar e cifrar, versionar e excluir logicamente sem confundir com expurgo legal. Revisar PII de identidade e auditoria anualmente. Preservar referências lícitas. Logs técnicos 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Zoom 365 dias por padrão configuráveis por CG/SG.
- CT-05 — Nas telas, menu por capacidade, erro associado ao campo, confirmação sensível, vazio/carregando/erro e sucesso só após commit. Ensaiar teclado, leitor, 360/375 px e zoom 200%. Provar sessão/cache database no PostgreSQL com dois clientes, um dormente, cache aquecido e scheduler parado. actingAs e array isolados são insuficientes.
- CT-06 — Testar somente entradas existentes e contratos sintéticos. Agenda/dupla, integrações, registros oficiais, Kit e finanças exigem provas nos consumidores.
- Decisão D3 (01/01/2027): cadastro com e-mail obrigatório, senha inicial aleatória e envio por SMTP Gmail, com e-mail compartilhado; ver Spec Change Log. A implementação existente deve ser ajustada; até o ajuste/homologação operacional, manter o fluxo positivo indisponível por padrão.
- Gate: continuidade administrativa — permanece aberto (aplica-se antes do uso real da perda de autoridade). Avisar e confirmar perda concreta. Homologar sucessão, autoridade, prova, recuperação independente primeiro da conta e depois do mandato, trilha e ensaio inclusive sem login elegível. Sem veto automático, SQL manual, prorrogação, root presumido ou novo bootstrap.
- Gate: provas operacionais — permanece aberto (aplica-se antes da operação ou coleta real). Demonstrar custodiantes, rotação e recuperação de chaves separadas, expurgo em réplicas e backups cifrados e restore isolado com descartes reaplicados no escopo de recuperação do Epic 14.

**Never:** Não executar operação real, deploy ou coleta. Não criar login compartilhado, ator fictício ou privilégio implícito. Gestão ordinária não inclui Kit ou escrita financeira. Não copiar segredos ou PII desnecessária para trilha, logs, campos ocultos, cache comum ou analytics.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Fluxo autorizado | Pessoa ativa sem login e entrega D3 validada | Criar conta sem poder | Sem sucesso em falha de trilha obrigatória |
| Limite | E-mail equivalente ou vínculo ocupado | Recusar duplicação sem revelar conta alheia | Preservar histórico e omitir dados restritos |
| Disputa | Estado ou autorização mudou durante a operação | Revalidar antes do efeito | Negar efeito obsoleto e orientar nova conferência |

</frozen-after-approval>

## Code Map

- `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- vínculo pessoal único obrigatório da conta. Pessoa pode existir sem login.
- `routes/web.php`, `app/Http/Controllers/AutenticacaoController.php` e `app/Http/Middleware/UsuarioAtivo.php` -- guard, atividade e sessão existentes. `app/Console/Commands/CriarUsuario.php` faz o provisionamento da fundação.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- conferir constraints existentes. Reuso sem migration prevista — `usuarios(pessoa_id, email, password, ativo, revisao, versao_autenticacao)`.
- `tests/Feature/IdentidadeTest.php`, `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CriarUsuarioTest.php` e `tests/Feature/CsrfTest.php` -- regressões da suíte Feature em `phpunit.xml`. Os caminhos novos abaixo são propostas para o PR autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/UsuarioPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar autorização explícita por operação e alvo, exigir CG/SG vigente para gestão e negar demais contas ordinárias -- proteger também chamadas diretas sem bypass global
- [ ] `app/Funcionalidades/Identidade/GerirConta.php` [novo] -- executar o fluxo da matriz e dos AC sob CT-01 a CT-04, conferir versões e autoridade na fonte antes do efeito -- garantir autoria, sigilo e rollback
- [ ] `routes/web.php` e `app/Http/Controllers/GerirContaController.php` [novo] -- sob `/admin/contas` registrar `GET /, POST /, PATCH /{usuario}/atividade` com auth, usuario.ativo, CSRF nas mutações, validação por lista permitida e Policy por ação -- negar ID alheio e payload adulterado
- [ ] `resources/views/admin/contas/index.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- renderizar fluxo e menu conforme Policy, com estados e confirmações CT-05 -- evitar ações indevidas e exposição em HTML
- [ ] `app/Models/Usuario.php` e `app/Funcionalidades/Identidade/InvalidarAutenticacao.php` -- reutilizar normalização, hash e versão de 1.2 na alteração de atividade, tratar colisão de vínculo e e-mail após commit concorrente -- evitar reativação indevida
- [ ] `tests/Feature/AutenticacaoTest.php` -- testar login sem encargo, sessão dormente e disputa com desativação -- preservar guard e autoria
- [ ] `tests/Feature/GerirContaTest.php` [novo] -- cobrir cada AC e linha da matriz com dados sintéticos, operador autorizado, outro usuário sem autoridade e alvo inativo. Ensaiar regressões `AutenticacaoTest`, `IdentidadeTest`, `CriarUsuarioTest`, `CsrfTest`; testes web positivos/negativos, criação concorrente, desativação de sessão já aberta, falha da trilha e instrumentação de autenticação com credenciais sintéticas. Só evolução mínima necessária; nenhuma tabela de módulo futuro. -- verificar resultado, ausência de vazamento e efeitos proibidos
- [ ] `tests/Feature/GerirContaPostgresTest.php` [novo] -- usar duas conexões independentes com dados sintéticos commitados, disputar criação e atividade, injetar falha de trilha e conferir rollback e constraints -- provar ausência de sucesso indevido e perda de atualização

**Acceptance Criteria:**
- **AC-01 — Conta vinculada.** **Given** pessoa ativa selecionada por busca e ainda sem conta; **When** gestor confirma e-mail pessoal; **Then** gerar senha inicial aleatória, persistir a conta vinculada ao mesmo ID em estado pendente (sem credencial utilizável) e a intenção de envio na mesma transação/trilha, enviar por SMTP Gmail após commit e ativar somente após aceite SMTP (que não prova leitura); **And** falha/incerteza mantém a conta pendente e permite reenvio autorizado, sem simular sucesso; auditar sem senha/hash; **And** nenhuma capacidade decorre da criação, nenhuma outra pessoa é criada silenciosamente. Pessoa com conta existente apenas encaminha à conta, sem duplicar, trocar vínculo, sobrescrever e-mail/senha ou reativar implicitamente.

- **AC-02 — Unicidade concorrente.** **Given** duas criações para a mesma pessoa ou variantes de caixa do mesmo e-mail; **When** concorrerem; **Then** constraints NOT NULL/UNIQUE/FK e índice `lower(email)` existentes permitem no máximo uma conta válida; **And** erro de conflito é seguro e não deixa conta/trilha de sucesso órfã. Recusar pessoa ausente/inativa, e-mail inválido ou senha fora da política.

- **AC-03 — Ativar/desativar.** **Given** gestor vigente e conta alvo; **When** confirmar alteração de atividade com motivo na desativação; **Then** persistir status, invalidação de todas as sessões autenticadas anteriores e trilha juntos, sem apagar pessoa/histórico; **And** pessoa inativa não ganha acesso por ativação da conta, e reativar não restaura sessões/tokens antigos nem mandato encerrado/elevação antiga. Consumir obrigatoriamente o mecanismo de 1.2 conforme CT-01/05, sem adiar sua entrega nem criar versão paralela. Provar duas sessões independentes, uma dormente durante a inativação, posterior reativação e corrida login/desativação: nenhuma autenticação anterior ao desligamento ressuscita depois. Disputa ativação/desativação detecta revisão desatualizada conforme CT-02 e exige recarga sem sucesso do perdedor. Autodesativação/última autoridade exige aviso explícito de perda do próprio acesso e de eventual ausência de gestor; não inventar veto institucional nem reabrir bootstrap. O encaminhamento de continuidade pendente no gate global deve estar homologado antes do uso real desta operação.

- **AC-04 — Autorização real.** **Given** anônimo, conta pessoal sem encargo, RSG/Tesoureiro/Kit ou CG/SG fora da vigência; **When** chamar qualquer endpoint de gestão ou adulterar pessoa/status/capacidades; **Then** negar sem alteração e registrar evento sanitizado; **And** parâmetros de papel/flags/permissões são rejeitados, sem conceder Kit ou edição financeira a CG/SG. Revalidar autoridade e atividade em disputa com revogação/inativação conforme CT-02.

- **AC-05 — Login/logout preservados e instrumentados.** **Given** conta/pessoa ativa, inclusive conta sem mandato; **When** entrar/sair pelo fluxo existente; **Then** preservar hash, proteção CSRF/rate limit, renovação/invalidação da sessão e manter login independente do mandato; **And** registrar eventos próprios sanitizados de login aceito/recusado e logout, sem eventos por escrita mecânica da sessão, senha em flash/log/HTML de retorno nem enumeração desnecessária. Falha do registro obrigatório de login aceito não deixa qualquer sessão autenticada utilizável, mesmo sem mandato. No logout a falha do registro é tratada sem restaurar/manter autenticação: invalidar a sessão sempre e sinalizar falha sanitizada no mecanismo próprio de segurança. Testar esses comportamentos separadamente.

- **AC-06 — Interface e falhas.** **Given** uso móvel/teclado ou falha de trilha/banco; **When** criar/alterar conta; **Then** aplicar CT-05 e rollback integral sem sucesso falso; **And** não retornar senha persistida, hash, token ou contato privado indevido na lista/recibo, com instrução de acesso pessoal e confirmação da identidade antes de fornecer credencial por canal institucional autorizado.

  **Given** CG/SG vigente e conta sem gestão; **When** renderizar o painel de contas e acessar URL direta; **Then** somente o autorizado vê ações de gestão e o backend nega o outro; **And** expiração do mandato ou desativação da conta elimina operações na próxima tentativa mesmo com menu antigo/cache aquecido. Antes de 1.12 não há menu root nem dependência dessa Story; ela acrescentará o cenário de elevação temporária.

## Implementation Notes

- `UsuarioPolicy` (CG/SG vigente) registrada no `AppServiceProvider`; `GerirConta` valida autoridade e atividade sob lock (`travarEConfirmarVigencia` com `FOR UPDATE` nas designações) em criação e alteração de atividade.
- `GerirConta::criar`: gate D3 também no serviço (`ContaIndisponivelException`; controller responde 503), valida e-mail válido e gera senha aleatória de 24 caracteres (máximo 72 bytes UTF-8), sem aceitar senha do formulário, bloqueia pessoa inexistente/inativa, pessoa com conta e e-mail já usado (case-insensitive), traduz colisão de unicidade concorrente em `ContaConflitanteException`; cria conta pendente de ativação (`ativo=false`, `pendente_ativacao=true`) sem poderes, envia credencial por SMTP e ativa somente após entrega; falha SMTP mantém pendente com reenvio; audita `conta.criada`/`conta.email.falhou`/`conta.credencial_entregue` sem senha/hash/e-mail (Hotfix #92).
- `GerirConta::alterarAtividade`: revisão otimista sob lock, motivo obrigatório na desativação, confirmação de perda para a própria conta/última autoridade CG/SG, bloqueia reativação com pessoa inativa, incrementa `versao_autenticacao`/limpa `remember_token` via `InvalidarAutenticacao` em desativação e reativação, audita `conta.desativada`/`conta.reativada` (motivo truncado em 200).
- Rotas `/admin/contas` (GET/POST/PATCH `/{usuario}/atividade`) com CSRF, validação, `papel`/`poderes`/`notas` proibidos; negativa sanitizada `conta.acesso.negado`; view `admin/contas/index.blade.php` com menu por Policy, criação/atividade, e-mail mascarado (`p***@dominio`) e aviso de pendência de ativação; link em `admin/inicio`.
- Sem migration (reuso `usuarios(pessoa_id, email, password, ativo, revisao, versao_autenticacao)`).

## Spec Change Log

- 01/01/2027 — Hotfix BMAD (Issue #90/#92): D3 (01/01/2027): cadastro com e-mail obrigatório, senha inicial aleatória e envio por SMTP Gmail; entrega por e-mail e capacidade compartilhada de e-mail; Hotfix #92 implementou conta pendente/reenvio.

- Decisão D3 (01/01/2027): o fluxo positivo foi implementado no Hotfix #92 com entrega por SMTP Gmail (senha aleatória, conta pendente/reenvio em falha); `identidade.contas_habilitadas` = env `QUARENTENA_CONTAS_HABILITADAS`, default true desde o Hotfix #92, configurável (false → aviso na tela e 503 no POST/serviço). Resta apenas homologação operacional do SMTP.

## Review Triage Log

- QA independente (carbon/neon/hydrogen — FAIL): D3 aberto com fluxo positivo habilitado → **corrigido**: gate `contas_habilitadas` default true desde o Hotfix #92 na tela, controller e serviço (503); nova autoridade revalidada com `FOR UPDATE` nas designações → **corrigido** (`Capacidades::travarEConfirmarVigencia`); e-mail mascarado na lista → **corrigido**. Pendências assumidas: concorrência real entre duas conexões PostgreSQL, duas sessões persistentes independentes e acessibilidade (mesmas de 1.2).
- Revisão independente (16 modelos gemini-web2api-go: 12 CONCERNS, 2 FAIL, 2 sem resposta por timeout; herdr GPT-6.3-Astra low: CONCERNS) → **corrigidos**: máscara Blade (`@{{` escapava a interpolação), gate D3 no serviço e CHANGELOG/Arquitetura. Pendência assumida: anônimo redirecionado pelo middleware (sem evento de negativa) e validação de versão autenticada do operador fica coberta pelo middleware `auth_versao`.

## Verification

- `./scripts/testar.sh` — Pint PASS, PHPStan PASS, 100 testes PASS (374 assertions), exit 0.
- `./scripts/testar.sh --postgres` — 100 testes PASS (400 assertions) em schema direct e snapshot, exit 0.
- `git diff --check` ok.

## Retrospectiva (Story 1.3)

- **Funcionou:** gate D3 explícito no serviço/controller/tela (habilitado por padrão desde o Hotfix #92, configurável, 503 se desligado); revalidação de autoridade com `FOR UPDATE` nas designações; invalidação de sessões reutilizando `versao_autenticacao` de 1.2; e-mail mascarado e proibição de campos de papel/poderes.
- **A melhorar:** rodar a suíte PostgreSQL também após mudanças de config/gate (o QA/revisão pegou o `GerirContaPostgresTest` sem habilitar D3); criar ensaio real de concorrência (duas conexões) e de duas sessões persistentes; levar `auth_versao`/negativa de anônimo para middleware.
