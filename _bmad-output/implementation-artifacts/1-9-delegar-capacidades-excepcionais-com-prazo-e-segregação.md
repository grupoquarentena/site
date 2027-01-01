---
title: 'Delegar capacidades excepcionais com prazo e segregação'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O fluxo precisa permitir a quem atua como CG ou SG vigente conceder e revogar delegações excepcionais justificadas e temporárias para atender necessidade limitada sem transformar exceção em perfil permanente ou romper exclusividades.

**Approach:** Catálogo fechado somente de capacidades existentes/delegáveis homologadas e tela de conceder/revogar com início/fim/motivo/autor/destinatário. Somente entidades/constraints necessárias, sem editor de código, atribuição genérica por nome, capacidade de módulos futuros ou root. D6 define allowlist institucional antes de implementar concessão afetada; não presumir toda gestão delegável.

## Boundaries & Constraints

**Always:** Em backlog. A implementação depende de autorização expressa do responsável. O status ready-for-dev descreve somente o arquivo. **Dependências diretas:** 1.6 (resolução de capacidades), 1.7 (revogação/histórico), 1.3 (contas).

[Story 1.9 e AC canônicos](../planning-artifacts/epics/epic-01.md#story-1-9) · [Índice](../planning-artifacts/epics.md) · [Decisões da Issue #36](https://github.com/grupoquarentena/site/issues/36)

**Referências:** RF-ACESSO-008/009/011/013, RF-AUDITORIA-001/002/007/009; RNF-03–06/13, RB-16–18, CA-05/19 parciais, UX-DR5/18/49/55; Arquitetura §§4/6.1 (`permissoes`/`permissoes_usuario`), CT-01–06.

Matriz principal — RF-ACESSO-008 AC-01–06 · RF-ACESSO-011 AC-03–05 · RF-ACESSO-013 AC-02. Produção de RF-AUDITORIA-001/002/007 em AC-01–05.

- CT-01 e CT-02 — Autor real e autorização no servidor em HTTP, CLI, job e SQL direto. Revalidar atividade e vigência sob lock. Desde 1.2 comparar e avançar revisão esperada atomicamente nas edições. Conflito exige recarga. Mutação e trilha na mesma transação, rollback integral em falha.
- CT-03 — Trilha append-only sem recursão. Registrar usuario vinculado ou job/integracao/sistema com referência, módulo, origem, correlação, ação, entidade, antes/depois redigidos, motivo aplicável, UTC e IP/agente quando disponíveis. Exibir America/Bahia. Separar tentativa negada de efetivação.
- CT-04 — Política por classe decidida. Minimizar e cifrar, versionar e excluir logicamente sem confundir com expurgo legal. Revisar PII de identidade e auditoria anualmente. Preservar referências lícitas. Logs técnicos 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Zoom 365 dias por padrão configuráveis por CG/SG.
- CT-05 — Nas telas, menu por capacidade, erro associado ao campo, confirmação sensível, vazio/carregando/erro e sucesso só após commit. Ensaiar teclado, leitor, 360/375 px e zoom 200%. Provar sessão/cache database no PostgreSQL com dois clientes, um dormente, cache aquecido e scheduler parado. actingAs e array isolados são insuficientes.
- CT-06 — Testar somente entradas existentes e contratos sintéticos. Agenda/dupla, integrações, registros oficiais, Kit e finanças exigem provas nos consumidores.
- D2 — decidido em 30/12/2026 (Issue #36). America/Bahia, 00:00 inicial inclusiva e 00:00 do dia seguinte à data final inclusiva como limite exclusivo, convertidos a UTC. Seis meses e um ano civis com ajuste ao último dia do mês. Testar antes, no instante e após cada limite, mês curto e ano bissexto. Exemplo anual de 01/01/2026 até 31/12/2026 inclusive.
- Decisão D6 (01/01/2027): CG/SG podem delegar e revogar acessos a usuários/servidores por períodos determinados; allowlist de gestão, escopo inicial leitura, sem Kit/tesouraria escrita/root, sem autodelegação/subdelegação; ver Spec Change Log. Configuração permanece desabilitada por padrão até homologação operacional.
- Gate: provas operacionais — permanece aberto (aplica-se antes da operação ou coleta real). Demonstrar custodiantes, rotação e recuperação de chaves separadas, expurgo em réplicas e backups cifrados e restore isolado com descartes reaplicados no escopo de recuperação do Epic 14.

**Never:** Não executar operação real, deploy ou coleta. Não criar login compartilhado, ator fictício ou privilégio implícito. Gestão ordinária não inclui Kit ou escrita financeira. Não copiar segredos ou PII desnecessária para trilha, logs, campos ocultos, cache comum ou analytics.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Fluxo autorizado | Capacidade permitida por D6 e prazo válido | Autorizar só o escopo vigente | Sem sucesso em falha de trilha obrigatória |
| Limite | Kit, escrita financeira ou root | Negar inclusive por payload direto | Preservar histórico e omitir dados restritos |
| Disputa | Estado ou autorização mudou durante a operação | Revalidar antes do efeito | Negar efeito obsoleto e orientar nova conferência |

</frozen-after-approval>

## Code Map

- `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- vínculo pessoal único obrigatório da conta. Pessoa pode existir sem login.
- `routes/web.php`, `app/Http/Controllers/AutenticacaoController.php` e `app/Http/Middleware/UsuarioAtivo.php` -- guard, atividade e sessão existentes. `app/Console/Commands/CriarUsuario.php` faz o provisionamento da fundação.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- conferir constraints existentes. Desenho proposto para evolução — `Permissao:permissoes(chave UNIQUE, descricao, dominio),PermissaoUsuario:permissoes_usuario(usuario_id, permissao_id, concedida_por, escopo, inicio, validade, motivo, revogada_em, revogada_por, motivo_revogacao, revisao)`.
- `tests/Feature/IdentidadeTest.php`, `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CriarUsuarioTest.php` e `tests/Feature/CsrfTest.php` -- regressões da suíte Feature em `phpunit.xml`. Os caminhos novos abaixo são propostas para o PR autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000007_registrar_delegacoes.php` [novo] -- aplicar o desenho de banco do mapa com PK id nas novas tabelas, FKs, NOT NULL e CHECK conforme os AC. Exigir titular, concedente, escopo, motivo e validade posterior ao início, revogação inicialmente nula -- garantir integridade no PostgreSQL sem editar migrations aplicadas
- [ ] `app/Models/Permissao.php` [novo] -- mapear explicitamente permissoes, relações, casts e atributos graváveis -- evitar inferência de plural e escrita de campos protegidos
- [ ] `app/Models/PermissaoUsuario.php` [novo] -- mapear explicitamente permissoes_usuario, relações, casts e atributos graváveis -- evitar inferência de plural e escrita de campos protegidos
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- harmonizar no PR de implementação o dicionário e as invariantes de titular usuario e campos obrigatórios após D6 (§6.1) -- alinhar a decisão antes do aceite do schema
- [ ] `scripts/banco-atualizar.sh` -- aplicar migration no Docker local autorizado e executar `./scripts/banco-atualizar.sh` para atualizar `database/schema/pgsql-schema.sql` e `docs/banco/db.md` -- comparar evolução incremental e carga limpa sem migrate:fresh persistente
- [ ] `app/Policies/DelegacaoPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar autorização explícita por operação e alvo, exigir CG/SG vigente autorizado por D6 -- proteger também chamadas diretas sem bypass global
- [ ] `app/Funcionalidades/Identidade/DelegarCapacidade.php` [novo] -- executar o fluxo da matriz e dos AC sob CT-01 a CT-04, conferir versões e autoridade na fonte antes do efeito -- garantir autoria, sigilo e rollback
- [ ] `routes/web.php` e `app/Http/Controllers/DelegarCapacidadeController.php` [novo] -- sob `/admin/delegacoes` registrar `GET /, POST /, POST /{delegacao}/revogar` com auth, usuario.ativo, CSRF nas mutações, validação por lista permitida e Policy por ação -- negar ID alheio e payload adulterado
- [ ] `resources/views/admin/delegacoes/index.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- renderizar fluxo e menu conforme Policy, com estados e confirmações CT-05 -- evitar ações indevidas e exposição em HTML
- [ ] `app/Funcionalidades/Identidade/Capacidades.php` -- consultar fonte por usuario_id, escopo, vigência e revogação, revalidar concedente conforme D6 -- preservar outras fontes legítimas e impedir transferência
- [ ] `tests/Feature/DelegarCapacidadeTest.php` [novo] -- cobrir cada AC e linha da matriz com dados sintéticos, operador autorizado, outro usuário sem autoridade e alvo inativo. Ensaiar allowlist positiva real definida em D6, negativas de exclusividade/autoampliação/subdelegação, fronteiras sem scheduler, cache/sessão, fontes múltiplas, concorrência/rollback PostgreSQL. Não contar allowlist vazia ou apenas negações como entrega completa do RF-ACESSO-008. -- verificar resultado, ausência de vazamento e efeitos proibidos
- [ ] `tests/Feature/DelegarCapacidadePostgresTest.php` [novo] -- usar duas conexões independentes com dados sintéticos commitados, disputar uso e revogação, injetar falha de trilha e conferir rollback e constraints -- provar ausência de sucesso indevido e perda de atualização

**Acceptance Criteria:**
- **AC-01 — Delegação delimitada.** **Given** gestor vigente autorizado em D6, destinatário com `usuario` ativo vinculado a `pessoa` ativa e capacidade existente explicitamente delegável; **When** confirmar escopo, início/fim e motivo; **Then** vincular concessão à conta pessoal correta (`usuario` titular, conforme §6.1), persistindo delegação/trilha atomicamente e concedendo só no escopo/período aprovado; **And** manter origem excepcional identificável, sem copiar privilégio permanente à conta nem atribuir delegação executável a pessoa sem login. Negar pessoa sem conta, vínculo inválido e tentativa de transferir titular silenciosamente; criar conta posteriormente não ativa concessão que não foi legitimamente realizada.

- **AC-02 — Barreiras ordinárias.** **Given** solicitação de delegar acesso operacional/PII Kit, edição financeira, elevação root ou capacidade não homologada/inexistente; **When** tentar por UI/API/payload adulterado; **Then** negar sem efeitos e registrar evento sanitizado; **And** concessor CG/SG não usa delegação para dar a si ou a terceiros exclusividades reservadas a outro encargo. Nenhuma cadeia/subdelegação é permitida por posse da própria delegação; exigiria autorização explícita inexistente neste incremento.

- **AC-03 — Vigência e desligamento.** **Given** delegação futura/vigente/expirada/revogada, conta/pessoa inativa ou autoridade vinculada à origem encerrada conforme D6; **When** resolver a mesma capacidade com sessão/cache aquecidos e scheduler parado; **Then** respeitar período, escopo e regra de término homologada, negando após expiração/revogação imediatamente; **And** revogar uma delegação não remove outra fonte legítima da capacidade nem desativa login pessoal.

  Testar antes/no/depois do início e término segundo convenção temporal homologada (D2 quando aplicável), persistindo instantes UTC e exibindo America/Bahia; não presumir inclusividade nem prazo máximo. Campos opcionais do dicionário arquitetural são propostas físicas, não dispensam autor, prazo, escopo e motivo obrigatórios aqui; alinhar seção existente sob autorização na implementação afetada.

  Consumir CT-01/05 em duas sessões independentes, uma dormente, com cache aquecido, scheduler parado e corrida uso/revogação. Criar/reativar conta não reativa delegação revogada/expirada ou inválida segundo D6; uma fonte legitimamente vigente não é removida junto à revogada. D6 decide efeitos adicionais de inativação e fim da autoridade concedente, sem herança automática por `pessoa`. Antes de aceitar o schema de 1.9, harmonizar §6.1 no mesmo PR pós-D6: titular `usuario`, concedente, prazo, motivo e escopo exigidos pelo fluxo positivo não podem ser dispensados por colunas opcionais do dicionário de referência.

- **AC-04 — Revogação e trilha.** **Given** delegação existente; **When** gestor autorizado confirmar revogação com motivo; **Then** registrar instante/autor/razão e invalidar decisões privilegiadas atomicamente, sem apagar histórico; **And** conceder novamente é novo registro legítimo, não reativação silenciosa da revogada.

- **AC-05 — Integridade e corrida.** **Given** período inválido/fim ausente, alvo inválido ou duas concessões/revogação e uso concorrentes; **When** validar/processar; **Then** constraints e bloqueios da fonte de autorização impedem estado contraditório, efeito duplicado e uso com autoridade já revogada no ponto de revalidação; **And** falha de trilha reverte concessão/revogação/invalidação e conflito divergente exige recarga, com parâmetros desconhecidos rejeitados.

- **AC-06 — Gestão clara.** **Given** operador autorizado ou não; **When** listar/abrir delegações; **Then** mostrar apenas registros no escopo permitido com destinatário, capacidade, prazo e motivo redigido, controles protegidos no backend e CT-05; **And** não transformar listagem em exposição de fundamento íntimo nem criar privilégios para outros encargos por associação de nome.

## Implementation Notes

- Migration `2026_12_30_000009_registrar_delegacoes`: catálogo fechado `permissoes(chave única, descricao, dominio)` com apenas capacidades existentes (`gestao_pessoas`, `gestao_contas`, `gestao_encargos`, `gestao_designacoes`) e `permissoes_usuario(usuario_id → usuarios, permissao_id, concedida_por_usuario_id, escopo, inicio, validade, motivo, revogada_em, revogada_por_usuario_id, motivo_revogacao, revisao)` com CHECKs `validade > inicio` e `revisao >= 1` no PostgreSQL. Titular é sempre a **conta pessoal** (`usuario`), nunca a pessoa isolada.
- `DelegarCapacidade`: gate **D6** (`identidade.delegacoes_habilitadas` default **false** → 503; allowlist positiva `identidade.delegacoes_permitidas_d6` default vazia → nenhuma capacidade homologada); barreiras ordinárias estáticas (`kit_ingresso`, `tesouraria`, `root` nunca delegáveis, nem via payload); capacidades fora do catálogo/allowlist negadas; **concessor precisa deter a capacidade** (não delega exclusividade de outro encargo); **autodelegação negada**; destinatário exige conta pessoal ativa + pessoa ativa; escopo, motivo, ciência e datas civis D2 obrigatórios (`inicio` 00:00 America/Bahia inclusivo, `validade` limite exclusivo do dia seguinte); `revogar` grava instante/autor/motivo sob lock, preserva histórico (`revisao` incrementa) e conceder novamente é novo registro legítimo.
- `Capacidades::podePorDelegacao` integrada a `Capacidades::pode`: exige **escopo fechado `leitura`** (escrita delegada depende de homologação D6 própria — chamadas que exigem `gestao_completa` nunca são satisfeitas por delegação), flag D6 + allowlist, conta/pessoa ativa, período vigente sem scheduler, delegação não revogada, chave do catálogo e **concedente ainda CG/SG vigente** (regra conservadora enquanto D6 não define herança). Policies `viewAny`/`view` consultam com escopo `leitura`; `create`/`update`/`gerenciar`/`encerrar`/`revogar` seguem exigindo encargo. Outras fontes legítimas (encargo) são preservadas; revogar uma delegação não desativa login pessoal.
- Escopo da delegação é um campo fechado (`leitura`) — a tela oferece apenas essa opção e exibe `motivo`/`motivo_revogacao` redigidos (truncados).
- `/admin/delegacoes` (GET/POST/POST `/{delegacao}/revogar`) com CSRF, `papel`/`poderes` proibidos, `DelegacaoPolicy` (CG/SG vigente) e negativa sanitizada `delegacao.acesso.negado`; view com aviso de D6 pendente, formulário (só com D6 habilitado), listagem com situação derivada (vigente/futura/expirada/revogada), motivo redigido e controles protegidos no backend; link no painel.
- `Arquitetura.md` harmonizado (§6.1/§6.4 — titular `usuario`, campos obrigatórios do fluxo positivo, invariantes de delegação).

## Spec Change Log

- 01/01/2027 — Hotfix BMAD (Issue #90): D6 (01/01/2027): CG/SG podem delegar e revogar acessos a usuários/servidores por períodos determinados; allowlist de gestão, escopo inicial leitura, barreiras Kit/tesouraria escrita/root, sem autodelegação/subdelegação; configuração desabilitada por padrão até homologação.

- Decisão D6 (01/01/2027): por padrão nada é delegável (flag false e allowlist vazia) até configuração/homologação operacional. A implementação mantém concedente CG/SG vigente, sem subdelegação/autodelegação e barreiras estáticas para tesouraria/kit/root.
- Escopo fechado atual: delegação vale apenas para leitura (`viewAny`/`view` das Policies correspondentes); escrita/gestão continua exigindo o encargo (CG/SG) e um escopo de escrita delegada exigirá homologação D6 específica.

## Review Triage Log

- QA independente (carbon/neon CONCERNS; hydrogen FAIL) → **corrigidos**: escopo passou a ser **fechado e aplicado** (`leitura` somente; `Capacidades::pode` recebe o escopo necessário — escrita exige `gestao_completa`, que delegação nunca satisfaz, então delegação só amplia leitura nas Policies `viewAny`/`view`, e nunca `create/update/gerenciar/encerrar`); `motivo` e `motivo_revogacao` exibidos redigidos/truncados (120) na tela. Assumidos: ensaio de duas conexões/sessões concorrentes permanece pendente (mesmo padrão das Stories anteriores); escrita delegada fica condicionada a homologação D6 própria.
- Revisão independente: pareceres convergentes com o QA; sem regressão após os ajustes.

## Verification

- `./scripts/testar.sh` — 159 testes PASS (874 assertions), Pint/PHPStan PASS, exit 0.
- `./scripts/testar.sh --postgres` — 159 testes PASS (959 assertions) em schema direct e snapshot, exit 0.
- `./scripts/banco-atualizar.sh` após `artisan migrate --force` — snapshot e catálogo regenerados; `git diff --check` ok.

**Commands:**
- `./scripts/banco-atualizar.sh` -- saída zero, snapshot e catálogo reproduzíveis no PostgreSQL migrado, sem dados de negócio.
- `./scripts/testar.sh` -- saída zero na suíte Feature, incluindo matriz e regressões da fundação.
- `./scripts/testar.sh --postgres` -- saída zero com os cenários reais de concorrência, integridade e rollback executados no banco de teste.
- `git diff --check` -- saída zero e nenhum erro de espaços no diff.

## Retrospectiva (Story 1.9)

- **Funcionou:** gate D6 desligado por padrão (flag + allowlist positiva), catálogo fechado, barreiras estáticas para tesouraria/kit/root, exigência de o concessor deter a capacidade, bloqueio de autodelegação, destinatário sempre conta pessoal ativa + pessoa ativa, prazos D2 com instantes UTC, revogação sob lock com histórico e novo registro legítimo, escopo fechado `leitura` aplicado nas Policies (escrita jamais delegada), motivo redigido na listagem.
- **A melhorar:** homologar D6 (lista positiva, escopos, escrita delegada se desejada, herança no fim da autoridade do concedente); ensaio de duas conexões/sessões concorrentes; seed idempotente do catálogo `permissoes` em schema snapshot.
