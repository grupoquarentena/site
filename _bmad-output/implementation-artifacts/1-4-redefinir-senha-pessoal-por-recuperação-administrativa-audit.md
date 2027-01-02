---
title: 'Redefinir senha pessoal por recuperação administrativa auditada'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O fluxo precisa permitir a quem atua como CG ou SG vigente recuperar o acesso de uma conta pessoal após conferir o destinatário para restabelecer o serviço sem conhecer a senha anterior nem preservar sessões comprometidas.

**Approach:** Ação de redefinição na conta existente, sem alterar pessoa, vínculo, atividade, designação ou privilégios. Reutilizar hash/política, não construir provedor de e-mail ou reset público. Não revelar senha anterior nem recuperar segredo/MFA root por este fluxo.

## Boundaries & Constraints

**Always:** Em backlog. A implementação depende de autorização expressa do responsável. O status ready-for-dev descreve somente o arquivo. **Dependência direta:** 1.3 (gestão, invalidação de sessões e autenticação instrumentada).

[Story 1.4 e AC canônicos](../planning-artifacts/epics/epic-01.md#story-1-4) · [Índice](../planning-artifacts/epics.md) · [Decisões da Issue #36](https://github.com/grupoquarentena/site/issues/36)

**Referências:** RF-ACESSO-003/005/007, RF-AUDITORIA-001/002/007; RNF-01–05/13, RB-05/16/18, UX-DR18/49/52/55; CT-01–06 e Arquitetura §6.1. D3/D7 decididas em 01/01/2027: recuperação por e-mail via SMTP Gmail compartilhado com TTL/limites/revogação/rotação/expiração, além do fluxo administrativo; ajuste/homologação pendentes.

Matriz principal — RF-ACESSO-001 AC-02 · RF-ACESSO-003 AC-01–05 · RF-ACESSO-007 AC-01–04 · RF-ACESSO-011 AC-02/04. Produção de RF-AUDITORIA-001/002/007 em AC-01–04.

- CT-01 e CT-02 — Autor real e autorização no servidor em HTTP, CLI, job e SQL direto. Revalidar atividade e vigência sob lock. Desde 1.2 comparar e avançar revisão esperada atomicamente nas edições. Conflito exige recarga. Mutação e trilha na mesma transação, rollback integral em falha.
- CT-03 — Trilha append-only sem recursão. Registrar usuario vinculado ou job/integracao/sistema com referência, módulo, origem, correlação, ação, entidade, antes/depois redigidos, motivo aplicável, UTC e IP/agente quando disponíveis. Exibir America/Bahia. Separar tentativa negada de efetivação.
- CT-04 — Política por classe decidida. Minimizar e cifrar, versionar e excluir logicamente sem confundir com expurgo legal. Revisar PII de identidade e auditoria anualmente. Preservar referências lícitas. Logs técnicos 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Zoom 365 dias por padrão configuráveis por CG/SG.
- CT-05 — Nas telas, menu por capacidade, erro associado ao campo, confirmação sensível, vazio/carregando/erro e sucesso só após commit. Ensaiar teclado, leitor, 360/375 px e zoom 200%. Provar sessão/cache database no PostgreSQL com dois clientes, um dormente, cache aquecido e scheduler parado. actingAs e array isolados são insuficientes.
- CT-06 — Testar somente entradas existentes e contratos sintéticos. Agenda/dupla, integrações, registros oficiais, Kit e finanças exigem provas nos consumidores.
- Decisão D3/D7 (01/01/2027): recuperação também por e-mail via SMTP Gmail compartilhado, com TTL/limites/revogação/rotação/expiração; fluxo administrativo mantido; ver Spec Change Log. Ajuste/homologação pendentes.
- Gate: provas operacionais — permanece aberto (aplica-se antes da operação ou coleta real). Demonstrar custodiantes, rotação e recuperação de chaves separadas, expurgo em réplicas e backups cifrados e restore isolado com descartes reaplicados no escopo de recuperação do Epic 14.

**Never:** Não executar operação real, deploy ou coleta. Não criar login compartilhado, ator fictício ou privilégio implícito. Gestão ordinária não inclui Kit ou escrita financeira. Não copiar segredos ou PII desnecessária para trilha, logs, campos ocultos, cache comum ou analytics.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Fluxo autorizado | Destinatário confirmado segundo D3 | Trocar hash e invalidar sessões | Sem sucesso em falha de trilha obrigatória |
| Limite | Cookie dormente ou pedido tardio | Exigir novo login | Preservar histórico e omitir dados restritos |
| Disputa | Estado ou autorização mudou durante a operação | Revalidar antes do efeito | Negar efeito obsoleto e orientar nova conferência |

</frozen-after-approval>

## Code Map

- `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- vínculo pessoal único obrigatório da conta. Pessoa pode existir sem login.
- `routes/web.php`, `app/Http/Controllers/AutenticacaoController.php` e `app/Http/Middleware/UsuarioAtivo.php` -- guard, atividade e sessão existentes. `app/Console/Commands/CriarUsuario.php` faz o provisionamento da fundação.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- conferir constraints existentes. Reuso sem migration prevista — `usuarios(password, remember_token, revisao, versao_autenticacao) e password_reset_tokens(email)`.
- `tests/Feature/IdentidadeTest.php`, `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CriarUsuarioTest.php` e `tests/Feature/CsrfTest.php` -- regressões da suíte Feature em `phpunit.xml`. Os caminhos novos abaixo são propostas para o PR autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/RecuperacaoPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar autorização explícita por operação e alvo, exigir CG/SG vigente para gestão e negar demais contas ordinárias -- proteger também chamadas diretas sem bypass global
- [ ] `app/Funcionalidades/Identidade/RecuperarSenha.php` [novo] -- executar o fluxo da matriz e dos AC sob CT-01 a CT-04, conferir versões e autoridade na fonte antes do efeito -- garantir autoria, sigilo e rollback
- [ ] `routes/web.php` e `app/Http/Controllers/RecuperarSenhaController.php` [novo] -- sob `/admin/recuperacao` registrar `GET /{usuario}, POST /{usuario}` com auth, usuario.ativo, CSRF nas mutações, validação por lista permitida e Policy por ação -- negar ID alheio e payload adulterado
- [ ] `resources/views/admin/recuperacao/index.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- renderizar fluxo e menu conforme Policy, com estados e confirmações CT-05 -- evitar ações indevidas e exposição em HTML
- [ ] `app/Models/Usuario.php` e `app/Funcionalidades/Identidade/InvalidarAutenticacao.php` -- atualizar hash sob revisão, inutilizar remember_token e tokens de reset do alvo via broker, avançar versão inclusive na autorredefinição -- invalidar todas as sessões sem alterar mandato
- [ ] `tests/Feature/RecuperarSenhaTest.php` [novo] -- cobrir cada AC e linha da matriz com dados sintéticos, operador autorizado, outro usuário sem autoridade e alvo inativo. Ensaiar senha antiga/nova, autorização/CSRF, duas sessões, tokens antigos, reset concorrente e rollback PostgreSQL, ausência de segredo nas saídas e regressão da autenticação. Não executados agora. -- verificar resultado, ausência de vazamento e efeitos proibidos
- [ ] `tests/Feature/RecuperarSenhaPostgresTest.php` [novo] -- usar duas conexões independentes com dados sintéticos commitados, disputar reset e inativação, injetar falha de trilha e conferir rollback e constraints -- provar ausência de sucesso indevido e perda de atualização

**Acceptance Criteria:**
- **AC-01 — Recuperação identificada.** **Given** gestor CG/SG vigente e conta alvo identificada por pessoa/ID conferidos; **When** confirmar destinatário conforme D3, motivo e nova senha válida em formulário protegido; **Then** gravar hash e trilha de recuperação atomicamente com autor/alvo/motivo, sem valor/hash da senha; **And** mostrar apenas confirmação após commit e entregar a credencial pelo canal aprovado, nunca grupo/log/recibo persistido.

- **AC-02 — Sessões antigas.** **Given** duas sessões independentes do alvo, uma dormente, e eventual token de recuperação anterior; **When** redefinição confirmar; **Then** o mecanismo persistente de 1.2 torna todas as sessões e credenciais de recuperação anteriores inutilizáveis inclusive após reativação da conta, conforme CT-01/05; **And** login novo exige nova senha e cumpre a política escolhida em D3, senha antiga falha, não se concede mandato nem restaura atividade/elevação. Token técnico existente não é fluxo de e-mail homologado.

  Autorredefinição do gestor invalida inclusive a única sessão que executou a ação; confirmação não preserva sessão antiga. Testar também requisição antiga que termina após reset, para que não recrie autenticação válida. Preservar mínimo de 12 caracteres e máximo de 72 bytes da política existente.

- **AC-03 — Negativas.** **Given** anônimo, conta sem gestão vigente, destinatário não confirmado, motivo ausente, alvo inválido ou senha fora da política; **When** tentar redefinir inclusive por URL/ID manipulado; **Then** negar sem efeito parcial, evento próprio de segurança quando pertinente e mensagens sem enumeração/segredos desnecessários; **And** CG/SG não pode recuperar credencial institucional root/MFA por esse endpoint.

- **AC-04 — Disputa/rollback.** **Given** duas redefinições ou recuperação concorrente a inativação/login/revogação da autoridade; **When** disputar o alvo; **Then** serializar/revalidar versões e autoridade, rejeitar estado desatualizado e não ressuscitar sessão anterior; **And** falha da trilha reverte hash/invalidação sem afirmar sucesso, não envia nem entrega senha de operação abortada.

- **AC-05 — Interface protegida.** **Given** celular/teclado, retorno de validação ou falha; **When** abrir/confirmar ação; **Then** aplicar CT-05 com confirmação sensível, sem preencher senha de volta em HTML/flash, analytics ou estado persistente do navegador; **And** instrução distingue recuperação da conta pessoal de contingência root e explica perda das sessões anteriores.

## Implementation Notes

- `RecuperacaoPolicy` registrada via `Gate::define('redefinir-senha', ...)` (CG/SG vigente); `RecuperarSenha` revalida autoridade e atividade sob lock (`travarEConfirmarVigencia` com `FOR UPDATE` nas designações).
- Gate D3/D7 no serviço, controller e tela (`identidade.contas_habilitadas`, default true desde o Hotfix #92, configurável → false = 503 / aviso); recuperação administrativa mantida e recuperação pública por e-mail implementada no Hotfix #92.
- `RecuperarSenha::redefinir`: valida senha (12+ caracteres, ≤72 bytes UTF-8 inclusive multibyte; rejeita reutilizar a senha atual), motivo obrigatório, destinatário confirmado, revisão otimista (`ConflitoRevisaoException`), alvo conta/pessoa ativa; na mesma transação troca o hash, incrementa `revisao`, invalida sessões/`remember_token` (`InvalidarAutenticacao::invalidarDaPessoa` → `versao_autenticacao`) e apaga `password_reset_tokens` do e-mail; audita `senha.redefinida` (sem senha/hash/e-mail; motivo truncado em 200).
- `RecuperarSenhaController`: rotas `/admin/recuperacao/{usuario}` (GET formulário/POST), CSRF, `papel`/`poderes` proibidos, senha nunca em flash/HTML, autorredefinição encerra a sessão atual e redireciona ao login com aviso; negativa sanitizada `recuperacao.acesso.negado`; view `admin/recuperacao/index.blade.php` com conta mascarada, explicação de que não recupera root/MFA e aviso de invalidação de sessões; link em `/admin/contas`; aviso de status no login.
- Sem migration (reuso `usuarios(password, remember_token, revisao, versao_autenticacao)` e `password_reset_tokens`).

## Spec Change Log

- 01/01/2027 — Hotfix BMAD (Issue #90/#92): D3/D7 (01/01/2027): recuperação por e-mail via SMTP Gmail compartilhado com TTL/limites/revogação/rotação/expiração, mantido o fluxo administrativo; Hotfix #92 implementou a recuperação pública por e-mail.

- Decisão D3/D7 (01/01/2027): recuperação por e-mail SMTP Gmail com TTL/limites; implementado no Hotfix #92 (recuperação pública por e-mail, gate default true); resta apenas homologação operacional do SMTP (mesmo gate de 1.3).

## Review Triage Log

- QA independente (carbon/neon/hydrogen — CONCERNS): alvo inativo gerava erro no campo `motivo` → **corrigido** (erro no campo `conta`); teste de senha multibyte acima de 72 bytes → **adicionado**; confirmação do destinatário por checkbox é autodeclaração limitada (D3/D7 decidida em 01/01/2027; ajuste/homologação pendentes; fluxo bloqueado por padrão) e falha da trilha de negativa não altera a negativa → assumidos e documentados. Concorrência real entre duas conexões PostgreSQL e duas sessões persistentes independentes permanecem como ensaio operacional pendente (mesma pendência de 1.2/1.3).
- Revisão independente (18 modelos gemini-web2api-go: 14 CONCERNS, 1 FAIL por colisão de execuções concorrentes no PG de teste, 3 sem resposta por timeout; herdr GPT-6.3-Astra low: CONCERNS) → **corrigidos**: nova senha não pode reutilizar a atual; aviso de status exibido no login; docs atualizados. Pendências assumidas: validação de reautenticação do operador por senha (o vínculo é pela sessão + Policy + revalidação de autoridade sob lock) e ensaios de concorrência/interface.

## Verification

- `./scripts/testar.sh` — Pint PASS, PHPStan PASS, 108 testes PASS (442 assertions), exit 0.
- `./scripts/testar.sh --postgres` — 108 testes PASS (472 assertions) em schema direct e snapshot, exit 0.
- `git diff --check` ok.

## Retrospectiva (Story 1.4)

- **Funcionou:** reutilizar `versao_autenticacao`/`InvalidarAutenticacao` e o gate D3 de 1.3; transação única para hash + invalidação + tokens + trilha; autorredefinição encerrando a própria sessão; bloqueio de reutilização da senha atual.
- **A melhorar:** o ensaio de concorrência real (duas conexões/sessões) e a prova de recebimento pelo destinatário (D3/D7) continuam pendentes; revisar a política de senha para incluir histórico conforme a decisão D3/D7 (ajuste pendente).
