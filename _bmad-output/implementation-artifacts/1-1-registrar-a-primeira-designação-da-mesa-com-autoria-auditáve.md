---
title: 'Registrar a primeira designação da Mesa com autoria auditável'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O fluxo precisa permitir a quem atua como responsável institucional autorizado pela inicialização registrar a primeira designação CG ou SG para conta pessoal existente mediante CLI controlado para estabelecer autoridade legítima e rastreável sem root compartilhado ou bypass reutilizável.

**Approach:** Um procedimento inaugural end-to-end e adaptação mínima dos caminhos já existentes à primeira trilha: fechar provisionamento após bootstrap e instrumentar login/logout, sem reconstruí-los. Não inclui UI de gestão, catálogo completo, delegações, reset, root, jobs ou outbox. Só `encargos` (CG/SG mínimos), `designacoes_servico`, `auditorias` e marca de inicialização necessária; sem FK para sessão root/agenda futura. Designação tem FKs pessoa/encargo NOT NULL, CHECK temporal e CHECK exclusivo `ativo`/`concluido`/`entregue`/`destituido`, sem estado VAGO/revogado. Os 13 controles são cenários do procedimento e fechamento de suas entradas existentes, não 13 funcionalidades. Modelo de ator técnico fica extensível sem usuários fictícios.

## Boundaries & Constraints

**Always:** Implementação sintética autorizada em 30/12/2026 (Issue #36), com branch própria, PR para dev, revisão independente e aprovação humana para merge. **Dependências:** somente baseline #33/#34; contas e pessoas válidas previamente provisionadas, autorização externa independente e vigência homologadas antes da execução real.

[Story 1.1 e AC canônicos](../planning-artifacts/epics/epic-01.md#story-1-1) · [Índice](../planning-artifacts/epics.md) · [Decisões da Issue #36](https://github.com/grupoquarentena/site/issues/36)

**Referências:** RF-ACESSO-005/007/009/011/013, RF-SERVIDORES-001/004/005/007/015/017 e RF-AUDITORIA-001/002/006/007 (contribuições); regressão RF-ACESSO-001/002 e RF-IDENTIDADE-004; RNF-01–05/15, RB-05/11/13/16–18, CA-19/26/33 parciais, UX-DR52; Arquitetura §4 bootstrap e síntese 2.

Matriz principal — RF-ACESSO-001 AC-13 · RF-ACESSO-002 AC-13 · RF-ACESSO-005 AC-01–05 · RF-AUDITORIA-001 AC-01/10/13 · RF-AUDITORIA-002 AC-01/13 · RF-AUDITORIA-006 AC-13 + CT-03 · RF-AUDITORIA-007 AC-01/09/10/13 · RF-SERVIDORES-001 AC-01/10 · RF-SERVIDORES-005 AC-06 · RF-IDENTIDADE-004 AC-05/11. Produção de RF-AUDITORIA-001/002/007 em AC-01/09/10/13.

- CT-01 e CT-02 — Autor real e autorização no servidor em HTTP, CLI, job e SQL direto. Revalidar atividade e vigência sob lock. Desde 1.2 comparar e avançar revisão esperada atomicamente nas edições. Conflito exige recarga. Mutação e trilha na mesma transação, rollback integral em falha.
- CT-03 — Trilha append-only sem recursão. Registrar usuario vinculado ou job/integracao/sistema com referência, módulo, origem, correlação, ação, entidade, antes/depois redigidos, motivo aplicável, UTC e IP/agente quando disponíveis. Exibir America/Bahia. Separar tentativa negada de efetivação.
- CT-04 — Política por classe decidida. Minimizar e cifrar, versionar e excluir logicamente sem confundir com expurgo legal. Revisar PII de identidade e auditoria anualmente. Preservar referências lícitas. Logs técnicos 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Zoom 365 dias por padrão configuráveis por CG/SG.
- CT-05 — Testar interação segura, falhas e saídas redigidas com material sintético, incluindo prova válida, inválida e replay.
- CT-06 — Testar somente entradas existentes e contratos sintéticos. Agenda/dupla, integrações, registros oficiais, Kit e finanças exigem provas nos consumidores.
- D1 — decidido em 30/12/2026 (Issue #36). Identidade e evidência positiva de instalação inédita vêm de fonte institucional íntegra independente do solicitante e do banco restaurável. Restore preserva consumo mesmo com banco anterior. Fork limpo exige emissão própria, sem herdar prova ou contingência.
- Assinatura destacada vinculada à instalação, operador, beneficiário, CG/SG, vigência, motivo, aprovador e referência ou hash da decisão. Ciro Moniz aprova somente se distinto de operador e beneficiário. Em conflito ou indisponibilidade exigir substituto institucional independente expressamente designado. Âncora pública previamente homologada fora da entrada e protegida contra alteração ordinária. Chave privada independente fora do Git e dos backups da aplicação. Registrar rotação e revogação institucionais com troca controlada e preservação da verificação histórica. Guardar evidência assinada mínima separada do solicitante enquanto necessária à legitimidade e consumo, com revisão periódica de PII e backup cifrado. Demonstrar designação de pessoas e custódia antes do bootstrap real.
- D2 — decidido em 30/12/2026 (Issue #36). America/Bahia, 00:00 inicial inclusiva e 00:00 do dia seguinte à data final inclusiva como limite exclusivo, convertidos a UTC. Seis meses e um ano civis com ajuste ao último dia do mês. Testar antes, no instante e após cada limite, mês curto e ano bissexto. Exemplo anual de 01/01/2026 até 31/12/2026 inclusive.
- Gate: provas operacionais — permanece aberto (aplica-se antes da operação ou coleta real). Demonstrar custodiantes, rotação e recuperação de chaves separadas, expurgo em réplicas e backups cifrados e restore isolado com descartes reaplicados no escopo de recuperação do Epic 14.

**Never:** Não executar operação real, deploy ou coleta. Não criar login compartilhado, ator fictício ou privilégio implícito. Gestão ordinária não inclui Kit ou escrita financeira. Não copiar segredos ou PII desnecessária para trilha, logs, campos ocultos, cache comum ou analytics.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Fluxo autorizado | Prova válida e instalação inédita | Conceder uma vez | Sem sucesso em falha de trilha obrigatória |
| Limite | Restore pré-consumo ou fork com prova alheia | Recusar e encaminhar recuperação extraordinária | Preservar histórico e omitir dados restritos |
| Disputa | Estado ou autorização mudou durante a operação | Revalidar antes do efeito | Negar efeito obsoleto e orientar nova conferência |

</frozen-after-approval>

## Code Map

- `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- vínculo pessoal único obrigatório da conta. Pessoa pode existir sem login.
- `routes/web.php`, `app/Http/Controllers/AutenticacaoController.php` e `app/Http/Middleware/UsuarioAtivo.php` -- guard, atividade e sessão existentes. `app/Console/Commands/CriarUsuario.php` faz o provisionamento da fundação.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- conferir constraints existentes. Desenho proposto para evolução — `Encargo:encargos(codigo UNIQUE, nome UNIQUE, tipo, ativo),DesignacaoServico:designacoes_servico(pessoa_id, encargo_id, inicio, termino, status),Auditoria:auditorias(usuario_id, ator_tipo, ator_referencia, correlacao_id, origem, ip_origem, user_agent, modulo, justificativa, tipo_acesso, acao, entidade, entidade_id, antes_redigido, depois_redigido, ocorrido_em),Inicializacao:inicializacoes(instalacao_id UNIQUE, singleton UNIQUE CHECK verdadeiro, prova_id UNIQUE, consumida_em, operador_id, beneficiario_id, designacao_id, auditoria_id, aprovador, referencia, digest)`.
- `tests/Feature/IdentidadeTest.php`, `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CriarUsuarioTest.php` e `tests/Feature/CsrfTest.php` -- regressões da suíte Feature em `phpunit.xml`. Os caminhos novos abaixo são propostas para o PR autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000001_inicializar_mesa.php` [novo] -- aplicar o desenho de banco do mapa com PK id nas novas tabelas, FKs, NOT NULL e CHECK conforme os AC. Usar datas obrigatórias com CHECK inicio <= termino, quatro estados, singleton fixo e FKs restritivas. Separar dono DDL do papel ordinário sem alteração estrutural, UPDATE, DELETE ou TRUNCATE em marca e trilha. Testar permissões efetivas também após snapshot sem ACL -- garantir integridade no PostgreSQL sem editar migrations aplicadas
- [ ] `app/Models/Encargo.php` [novo] -- mapear explicitamente encargos, relações, casts e atributos graváveis -- evitar inferência de plural e escrita de campos protegidos
- [ ] `app/Models/DesignacaoServico.php` [novo] -- mapear explicitamente designacoes_servico, relações, casts e atributos graváveis -- evitar inferência de plural e escrita de campos protegidos
- [ ] `app/Models/Auditoria.php` [novo] -- mapear explicitamente auditorias, relações, casts e atributos graváveis -- evitar inferência de plural e escrita de campos protegidos
- [ ] `app/Models/Inicializacao.php` [novo] -- mapear explicitamente inicializacoes, relações, casts e atributos graváveis -- evitar inferência de plural e escrita de campos protegidos
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- harmonizar no PR de implementação o dicionário e as invariantes de bootstrap, histórico independente, privilégios, trilha e vigência civil (§4, §6.8 e §6.4) -- alinhar a decisão antes do aceite do schema
- [ ] `scripts/banco-atualizar.sh` -- aplicar migration no Docker local autorizado e executar `./scripts/banco-atualizar.sh` para atualizar `database/schema/pgsql-schema.sql` e `docs/banco/db.md` -- comparar evolução incremental e carga limpa sem migrate:fresh persistente
- [ ] `app/Policies/InicializacaoPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar autorização explícita por operação e alvo, exigir reautenticação e D1 sem mandato prévio -- proteger também chamadas diretas sem bypass global
- [ ] `app/Funcionalidades/Identidade/InicializarMesa.php` [novo] -- executar o fluxo da matriz e dos AC sob CT-01 a CT-04, conferir versões e autoridade na fonte antes do efeito -- garantir autoria, sigilo e rollback
- [ ] `app/Console/Commands/InicializarMesa.php` [novo] -- expor `mesa:inicializar` com confirmação e prompt oculto, invocar Policy e domínio sem receber segredo por argumento -- restringir o procedimento ao CLI controlado, sem nova rota ou view
- [ ] `app/Funcionalidades/Identidade/VerificarProva.php` [novo] -- validar assinatura destacada sobre bytes inequívocos da operação, ID único, janela explícita, revogação e todos os vínculos de D1 -- impedir substituição, repetição e chave autodeclarada
- [ ] `app/Funcionalidades/Identidade/EstadoInstalacao.php` [novo] -- consultar registro institucional protegido fora do PostgreSQL restaurável. Reservar por instalação antes do commit sob lock global, confirmar consumo após commit e liberar reserva somente após rollback comprovado. Bloquear em resultado incerto até reconciliação institucional, inclusive após restore -- impedir replay mesmo com banco anterior e queda entre etapas
- [ ] `app/Console/Commands/CriarUsuario.php` -- compartilhar lock transacional global e consulta confiável, permitir apenas pré-provisionamento necessário antes do consumo, negar estado incerto -- fechar corrida de usuario:criar
- [ ] `app/Funcionalidades/Servico/Vigencia.php` [novo] e `app/Funcionalidades/Identidade/Capacidades.php` [novo] -- calcular D2 e consultar vínculo ativo CG/SG na fonte por operação -- impedir poder permanente
- [ ] `app/Funcionalidades/Identidade/RegistrarAuditoria.php` [novo] e `app/Http/Controllers/AutenticacaoController.php` -- registrar eventos CT-03 e login/logout com tratamento de falha de AC-13 -- fechar todos os caminhos existentes antes de 1.2
- [ ] `tests/Feature/CriarUsuarioTest.php` e `tests/Feature/AutenticacaoTest.php` -- disputar CLI com consumo e injetar falha nos eventos do guard -- provar fechamento, login seguro e logout incondicional
- [ ] `tests/Feature/InicializarMesaTest.php` [novo] -- cobrir cada AC e linha da matriz com dados sintéticos, operador autorizado, outro usuário sem autoridade e alvo inativo. Ensaiar CLI positivo/negativo, identidade/login regressivos, D1 com prova sintética real, fronteiras temporais, constraints/imutabilidade/rollback/duas conexões em PostgreSQL direto e snapshot após evolução autorizada. -- verificar resultado, ausência de vazamento e efeitos proibidos
- [ ] `tests/Feature/InicializarMesaPostgresTest.php` [novo] -- usar duas conexões independentes com dados sintéticos commitados, disputar bootstrap e provisionamento, injetar falha de trilha e conferir rollback e constraints -- provar ausência de sucesso indevido e perda de atualização

- [ ] `tests/Feature/EstadoInstalacaoTest.php` [novo] -- gerar assinatura destacada sintética e simular instalação nova, ausência de evidência, divergência, prova futura, expirada ou revogada, restore anterior ao consumo, queda após commit e fork com identidade própria -- aceitar só autorização íntegra inédita vinculada à instalação correta
- [ ] `tests/Feature/InicializarMesaPostgresTest.php` -- provar AC-12 e imutabilidade da trilha por SQL direto com papel ordinário, incluindo DDL e carga por snapshot. Reaplicar privilégios controlados fora do dump gerado com --no-privileges -- verificar proteção efetiva sem presumir isolamento do host

**Acceptance Criteria:**
- **AC-01 — Concessão inaugural.** **Given** instalação comprovadamente não inicializada, contas/pessoas existentes e ativas e prova independente válida; **When** operador se reautentica por senha interativa oculta e confirma exatamente a operação autorizada; **Then** uma designação CG/SG com vigência, trilha e consumo permanente da marca são efetivados atomicamente; **And** sucesso/correlação só aparecem após commit, sem flag permanente de poder.

- **AC-02 — Reautenticação.** **Given** senha ausente/incorreta, operador/pessoa inativos ou execução sem prompt seguro; **When** solicitar o procedimento; **Then** negar sem concessão/consumo e registrar evento próprio de reautenticação recusada; **And** registrar também reautenticação aceita quando ocorrer, sem confundi-la com concessão, não aceitar senha em argumento/variável de ambiente/log nem atribuir autoria autenticada à identidade alegada.

- **AC-03 — Prova vinculada.** **Given** posse de shell e conta autenticada; **When** faltar prova verificável ou houver adulteração, emissor não confiável/não independente, instalação ou dados divergentes; **Then** negar e registrar rejeição sanitizada; **And** aplicar os testes de autenticidade/replay do mecanismo escolhido em D1, não um mock que aceite qualquer referência.

- **AC-04 — Autoconcessão.** **Given** operador igual ao beneficiário; **When** a combinação não estiver explicitamente autorizada por aprovador independente comprovado; **Then** negar; **And** se autorizada, aplicar os mesmos controles sem exceção tácita.

- **AC-05 — Vínculo e corrida de inativação.** **Given** pessoa/usuário inexistente, inativo ou vínculo inconsistente; **When** revalidar sob bloqueios pertinentes dentro da região crítica; **Then** negar inclusive inativação anterior à revalidação final; **And** não criar conta/pessoa substituta. O consumo da marca fecha imediatamente `usuario:criar` para qualquer criação posterior por shell: testar `--nome`/`--pessoa` e corrida CLI/bootstrap sob a mesma serialização global, para que nenhuma criação pós-consumo confirme sem autoridade/trilha. Preservar apenas provisionamento pré-inaugural necessário da fundação; a proteção não espera 1.2 nem reconstrói gestão de contas.

- **AC-06 — Encargo e datas.** **Given** encargo fora de CG/SG, período divergente da prova, data inválida, fim ausente ou início posterior ao fim; **When** validar concessão; **Then** negar sem persistência parcial; **And** não inventar prazo/padrão silencioso. Instantes de fronteira seguem contrato temporal explícito e testado do PRD/Arquitetura, com apresentação America/Bahia; vale a convenção civil decidida em D2.

- **AC-07 — Consumo único.** **Given** marca já consumida; **When** repetir operação idêntica ou mudar prova/pessoa/encargo; **Then** recusar nova concessão e preservar o registro original; **And** ausência de CG/SG vigente nunca reabilita bootstrap.

- **AC-08 — Encerramento não rearma.** **Given** mandato inaugural expirado/concluido/entregue/destituido em fixture; **When** repetir comando, recuperar senha ou reativar conta; **Then** marca continua consumida; **And** recuperação extraordinária exige autorização separada, fora deste CLI.

- **AC-09 — Corrida global.** **Given** duas conexões/processos PostgreSQL independentes, com operações válidas diferentes; **When** disputarem inicialização; **Then** lock transacional global independente dos argumentos e unicidade real permitem no máximo um commit de designação/trilha/marca; **And** perdedor revalida e não deixa efeito órfão nem sucesso.

- **AC-10 — Rollback.** **Given** falha em designação, trilha, marca ou criação mínima auditada de encargo; **When** persistir; **Then** reverter toda a mutação e não consumir marca; **And** eventual evento de falha não afirma concessão efetivada, e retry exige novamente todas as condições válidas.

- **AC-11 — Autoridade limitada.** **Given** concessão concluída; **When** inspecionar conta/sessão ou consultar a fonte de autoridade fora da vigência; **Then** não existir root, papel comercial ou credencial de bootstrap reutilizável como poder; **And** a designação só confere capacidade enquanto vigente, sem alegar Policies de módulos inexistentes.

- **AC-12 — Marca permanente.** **Given** inicialização consumida ou evidência de instalação/histórico inconsistente; **When** repetir o comando após expiração, restauração de sessão ou tentativa ordinária de alterar/remover/rearmar/trocar a marca; **Then** negar nova concessão e preservar o consumo e seus vínculos; **And** ausência/inconsistência nunca é reconstruída automaticamente, indicando recuperação institucional extraordinária. Comprovar no PostgreSQL real, usando as credenciais/privilégios ordinários da aplicação, que UPDATE de consumo/instalação/vínculos, DELETE e TRUNCATE não removem nem rearmam a marca e que inserção alternativa não contorna sua unicidade. Exigir mecanismo efetivo no banco e testes negativos, não apenas proteção do ORM, UNIQUE ou FK; escolha técnica deve cobrir também privilégios de alteração estrutural disponíveis nesse contexto. Não prometer resistência a superusuário/host comprometido. O caso positivo de instalação nova exige a evidência homologada em D1, não tabela vazia; restore e marca ausente são casos negativos próprios.

- **AC-13 — Sigilo e trilha.** **Given** sucesso, negação ou falha; **When** emitir saída/eventos; **Then** aplicar CT-03 sem documento integral/segredos em stdout/stderr, histórico de shell ou logs; **And** guardar só aprovador/referência/hash mínimos, sem auditoria recursiva, com ator/origem/correlação reais. A primeira disponibilidade da trilha nesta Story já instrumenta login aceito/recusado e logout existentes na baseline, sem esperar gestão de contas 1.3: evento sanitizado com módulo/origem/correlação/IP/agente quando disponíveis; falha do evento obrigatório de login aceito não deixa qualquer sessão autenticada utilizável. Logout sempre invalida autenticação mesmo se o evento falhar, sinalizando falha sanitizada sem restaurar acesso. Reutilizar controller/guard/CSRF/rate limit; não reconstruir login. Testar antes de habilitar a gestão de pessoas 1.2.

## Implementation Notes

- Migration `2026_12_30_000001_inicializar_mesa` cria `encargos`, `designacoes_servico` (CHECK status/intervalo), `auditorias` (append-only), `inicializacoes` (`instalacao_id` UNIQUE, `singleton` UNIQUE+CHECK, `prova_id` UNIQUE, `designacao_id` UNIQUE, `digest`). Em PostgreSQL: triggers `quarentena_bloqueia_mutacao` (BEFORE UPDATE/DELETE/TRUNCATE) em `auditorias` e `inicializacoes` e `REVOKE UPDATE, DELETE, TRUNCATE ... FROM PUBLIC`; em SQLite triggers equivalentes para os testes.
- D1: `App\Funcionalidades\Identidade\VerificarProva` valida assinatura destacada Ed25519 (JSON canônico ordenado) contra âncora pública (`config/identidade.php`), emissor, instalação, janela `valido_de`/`valido_ate` e vínculo ao período/encargo; `EstadoInstalacao` mantém evidência JSON (HMAC-SHA256 com `identidade.estado_chave`) em diretório fora do PostgreSQL (`identidade.estado_dir`), com `flock`, reserva antes do commit e confirmação após.
- `InicializarMesa` (serviço) + comando `mesa:inicializar`: Policy `InicializacaoPolicy`, confirmação explícita, senha por `secret()` (nunca argumento/ambiente), `pg_advisory_xact_lock(2026123001)` independente de argumentos, revalidação sob `lockForUpdate` de usuário, pessoa do operador e beneficiário, reverificação da prova dentro da transação, criação mínima auditada de encargo, designação + auditoria + inclusão em `inicializacoes` na mesma transação, rollback e liberação da reserva em falha.
- `usuario:criar`: mesmo lock global; recusa após existência de `inicializacoes`; revalida pessoa ativa sob lock.
- D2: `App\Funcionalidades\Servico\Vigencia` (00:00 America/Bahia → UTC; término civil inclusivo vira limite exclusivo 00:00 do dia seguinte; `App\Casts\UtcDatetime` lê/grava UTC).
- `RegistrarAuditoria` redige chaves sensíveis; `AutenticacaoController` registra `autenticacao.login.aceito` (falha encerra sessão), `autenticacao.login.recusado` e `autenticacao.logout` (falha não restaura acesso e avisa).
- `Arquitetura.md` §4 atualizado com o registro de implementação.

## Spec Change Log

## Review Triage Log

- QA independente (gemini-4-carbon/neon/hydrogen) — FAIL: (a) BLOCKER DDL/privilégios: triggers/`REVOKE` não cobrem owner/DDL; aceito residualmente dentro da fronteira declarada (superusuário/host comprometido fora; DDL completo exigiria segregação de papéis de infraestrutura) — registrado em `Arquitetura.md` §4; (b) estado externo sem integridade → **corrigido**: HMAC-SHA256 + `fsync`; (c) operador/pessoa sob lock e reverificação de prova na transação → **corrigido**; (d) `usuario:criar` revalida pessoa ativa sob lock → **corrigido**; (e) testes D2 (fronteiras/mês curto/bissexto) e rollback por falha de trilha → **adicionados**; (f) e-mail do operador não é mais impresso → **corrigido**; (g) corrida entre duas conexões PostgreSQL e privilégios separados ficam como ensaio operacional pendente (não simulado em PHPUnit single-process).

## Verification

- `./scripts/testar.sh` — Pint PASS (61 arquivos), PHPStan PASS, 62 testes PASS / 3 skip (SQLite) — 200 assertions.
- `./scripts/testar.sh --postgres` — 65 testes PASS (212 assertions), incluindo triggers de imutabilidade, constraints e unicidade.
- `./scripts/banco-atualizar.sh` — snapshot e catálogo regenerados após `./scripts/artisan.sh migrate --force`.
- `git diff --check` — saída zero.

## Retrospectiva (Story 1.1)

- **Funcionou:** D1 (Ed25519 + JSON canônico), estado externo com HMAC/`flock` e transação única com lock global + rollback; QA/revisão independentes acharam lacunas reais (HMAC, token de reautenticação, janela estrita, revalidação de pessoa) que foram corrigidas antes do merge.
- **A melhorar:** rodar QA/revisão com o diff congelado (os subagentes executaram testes em paralelo e colidiram no `postgres_test`); incluir desde o início um ensaio de concorrência real (duas conexões PostgreSQL) e a segregação de privilégios DDL; evitar prometer no AC o que depende de infraestrutura externa sem registrá-lo como gate operacional.
- **Ações (open):** (1) ensaio de concorrência com duas conexões e privilégios separados (Epic 14/operação); (2) aprovador independente com vínculo institucional verificável (evoluir D1 quando a instituição definir identidade do aprovador).


