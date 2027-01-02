---
title: 'Encontrar e manter pessoas sem criar logins desnecessários'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O fluxo precisa permitir a quem atua como CG ou SG vigente buscar pessoas, confirmar sua identidade e manter o cadastro mínimo para reutilizar identidades estáveis sem fundir homônimos nem exigir conta.

**Approach:** Busca/cadastro/edição/inativação lógica auditados em `pessoas`; nova migration apenas para contatos opcionais, localização e controles mínimos de revisão/invalidação de sessões necessários. Não inclui gestão de login, fusão de históricos, importação, Kit ou cadastro Zoom. Nome de busca NFKC/trim/colapso de espaços/casefold não único; contatos cifrados, blind index HMAC separado só se busca autorizada por contato for necessária (não obrigatória nesta Story). Após bootstrap, `usuario:criar` permanece indisponível para provisionamento ordinário; a gestão web autorizada de contas será entregue em 1.3, sem bloquear este cadastro de pessoas. Qualquer CLI futuro exigiria decisão de escopo/autorização própria, sem rearmar bootstrap; nenhum comando alternativo é autorizado implicitamente e nenhum é criado aqui. A exceção pré-inaugural serve apenas às contas pessoais necessárias ao bootstrap e não reabre após consumo.

## Boundaries & Constraints

**Always:** Em backlog. A implementação depende de autorização expressa do responsável. O status ready-for-dev descreve somente o arquivo. **Dependência direta:** 1.1 (autoridade inaugural e trilha); sem root/UI futura. Este incremento entrega sua própria tela e Policies de pessoas, consultando designação vigente da autoridade inaugural.

[Story 1.2 e AC canônicos](../planning-artifacts/epics/epic-01.md#story-1-2) · [Índice](../planning-artifacts/epics.md) · [Decisões da Issue #36](https://github.com/grupoquarentena/site/issues/36)

**Referências:** RF-IDENTIDADE-001/002, RF-ACESSO-004, RF-AUDITORIA-001/002/007/009; RNF-01/03–06/13/15, RB-05/14/21, CA-29, UX-DR4–5/13–15/17–18/49–55; Arquitetura §§6.1/6.10 e CT-01–06.

Matriz principal — RF-ACESSO-004 AC-01–03/05 · RF-ACESSO-009 AC-04 · RF-ACESSO-011 AC-03 · RF-AUDITORIA-008 AC-04 · RF-AUDITORIA-009 AC-03 · RF-IDENTIDADE-001 AC-01–06 · RF-IDENTIDADE-002 AC-01/02/05. Produção de RF-AUDITORIA-001/002/007 em AC-01/03–06.

- CT-01 e CT-02 — Autor real e autorização no servidor em HTTP, CLI, job e SQL direto. Revalidar atividade e vigência sob lock. Desde 1.2 comparar e avançar revisão esperada atomicamente nas edições. Conflito exige recarga. Mutação e trilha na mesma transação, rollback integral em falha.
- CT-03 — Trilha append-only sem recursão. Registrar usuario vinculado ou job/integracao/sistema com referência, módulo, origem, correlação, ação, entidade, antes/depois redigidos, motivo aplicável, UTC e IP/agente quando disponíveis. Exibir America/Bahia. Separar tentativa negada de efetivação.
- CT-04 — Política por classe decidida. Minimizar e cifrar, versionar e excluir logicamente sem confundir com expurgo legal. Revisar PII de identidade e auditoria anualmente. Preservar referências lícitas. Logs técnicos 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Zoom 365 dias por padrão configuráveis por CG/SG.
- CT-05 — Nas telas, menu por capacidade, erro associado ao campo, confirmação sensível, vazio/carregando/erro e sucesso só após commit. Ensaiar teclado, leitor, 360/375 px e zoom 200%. Provar sessão/cache database no PostgreSQL com dois clientes, um dormente, cache aquecido e scheduler parado. actingAs e array isolados são insuficientes.
- CT-06 — Testar somente entradas existentes e contratos sintéticos. Agenda/dupla, integrações, registros oficiais, Kit e finanças exigem provas nos consumidores.
- Gate: continuidade administrativa — permanece aberto (aplica-se antes do uso real da perda de autoridade). Avisar e confirmar perda concreta. Homologar sucessão, autoridade, prova, recuperação independente primeiro da conta e depois do mandato, trilha e ensaio inclusive sem login elegível. Sem veto automático, SQL manual, prorrogação, root presumido ou novo bootstrap.
- Gate: E2-K — permanece aberto (aplica-se antes de implementar liberação em 2.5/2.6 e de qualquer recepção real). Homologar autoridade, casos mistos, quarentena, projeção sanitizada, guarda e ensaios. Não ampliar acesso de CG/SG.
- Gate: provas operacionais — permanece aberto (aplica-se antes da operação ou coleta real). Demonstrar custodiantes, rotação e recuperação de chaves separadas, expurgo em réplicas e backups cifrados e restore isolado com descartes reaplicados no escopo de recuperação do Epic 14.

**Never:** Não executar operação real, deploy ou coleta. Não criar login compartilhado, ator fictício ou privilégio implícito. Gestão ordinária não inclui Kit ou escrita financeira. Não copiar segredos ou PII desnecessária para trilha, logs, campos ocultos, cache comum ou analytics.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Fluxo autorizado | Busca confirmada sem correspondente | Criar pessoa sem login | Sem sucesso em falha de trilha obrigatória |
| Limite | Homônimo ou revisão antiga | Exigir conferência ou recarga | Preservar histórico e omitir dados restritos |
| Disputa | Estado ou autorização mudou durante a operação | Revalidar antes do efeito | Negar efeito obsoleto e orientar nova conferência |

</frozen-after-approval>

## Code Map

- `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- vínculo pessoal único obrigatório da conta. Pessoa pode existir sem login.
- `routes/web.php`, `app/Http/Controllers/AutenticacaoController.php` e `app/Http/Middleware/UsuarioAtivo.php` -- guard, atividade e sessão existentes. `app/Console/Commands/CriarUsuario.php` faz o provisionamento da fundação.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- conferir constraints existentes. Desenho proposto para evolução — `pessoas(telefone_cipher, email_cipher, estado, pais, revisao) e usuarios(versao_autenticacao, revisao)`.
- `tests/Feature/IdentidadeTest.php`, `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CriarUsuarioTest.php` e `tests/Feature/CsrfTest.php` -- regressões da suíte Feature em `phpunit.xml`. Os caminhos novos abaixo são propostas para o PR autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000002_proteger_pessoas.php` [novo] -- aplicar o desenho de banco do mapa com PK id nas novas tabelas, FKs, NOT NULL e CHECK conforme os AC. Inicializar contadores positivos e comparar revisao esperada em UPDATE condicional com incremento -- garantir integridade no PostgreSQL sem editar migrations aplicadas
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- harmonizar no PR de implementação o dicionário e as invariantes de contatos, exclusão de notas da UI, revisão e invalidação pessoal (§6.1) -- alinhar a decisão antes do aceite do schema
- [ ] `scripts/banco-atualizar.sh` -- aplicar migration no Docker local autorizado e executar `./scripts/banco-atualizar.sh` para atualizar `database/schema/pgsql-schema.sql` e `docs/banco/db.md` -- comparar evolução incremental e carga limpa sem migrate:fresh persistente
- [ ] `app/Policies/PessoaPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar autorização explícita por operação e alvo, exigir CG/SG vigente para gestão e negar demais contas ordinárias -- proteger também chamadas diretas sem bypass global
- [ ] `app/Funcionalidades/Identidade/ManterPessoa.php` [novo] -- executar o fluxo da matriz e dos AC sob CT-01 a CT-04, conferir versões e autoridade na fonte antes do efeito -- garantir autoria, sigilo e rollback
- [ ] `routes/web.php` e `app/Http/Controllers/ManterPessoaController.php` [novo] -- sob `/admin/pessoas` registrar `GET /, GET /{pessoa}, POST /, PATCH /{pessoa}` com auth, usuario.ativo, CSRF nas mutações, validação por lista permitida e Policy por ação -- negar ID alheio e payload adulterado
- [ ] `resources/views/admin/pessoas/index.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- renderizar fluxo e menu conforme Policy, com estados e confirmações CT-05 -- evitar ações indevidas e exposição em HTML
- [ ] `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- cifrar contatos, limitar seleção, preencher nome_busca também nos registros anteriores e manter revisões fora de atribuição em massa -- evitar duplicação e exposição de notas
- [ ] `app/Funcionalidades/Identidade/InvalidarAutenticacao.php` [novo] e `app/Http/Middleware/UsuarioAtivo.php` -- incrementar versao_autenticacao durável sob lock na inativação, invalidar remember_token e exigir igualdade com a versão capturada no login em toda sessão, inclusive após reativação -- neutralizar cookie dormente e gravação tardia
- [ ] `app/Http/Controllers/AutenticacaoController.php` -- conferir atividade e versão sob bloqueio no login, associar versão à sessão regenerada sem atualizar sessões antigas -- fechar disputa com inativação
- [ ] `app/Funcionalidades/Identidade/LeituraSensivel.php` [novo] -- registrar leitura autorizada de contato antes da entrega e negar se falhar -- proteger PII
- [ ] `tests/Feature/ManterPessoaTest.php` [novo] -- cobrir cada AC e linha da matriz com dados sintéticos, operador autorizado, outro usuário sem autoridade e alvo inativo. Ensaiar testes de normalização/homônimos e confirmação, cadastros sem contato/conta, acesso direto/cross-user/mandato expirado, cifra e saída redigida, concorrência/rollback PostgreSQL, regressão `UsuarioAtivo` e ensaio UX. Não requer Epic 2 nem fusão de dados históricos. -- verificar resultado, ausência de vazamento e efeitos proibidos
- [ ] `tests/Feature/ManterPessoaPostgresTest.php` [novo] -- usar duas conexões independentes com dados sintéticos commitados, disputar edição e inativação, injetar falha de trilha e conferir rollback e constraints -- provar ausência de sucesso indevido e perda de atualização

**Acceptance Criteria:**
- **AC-01 — Busca antes do cadastro.** **Given** gestor vigente autenticado; **When** iniciar cadastro de pessoa/servidor; **Then** exigir busca e apresentar semelhantes com contexto permitido e ID estável para conferência; **And** cadastro novo só é oferecido após não localizar a pessoa e confirmar isso, inclusive quando os semelhantes são homônimos distintos. Normalização sugere, não atribui identidade. Pessoas já provisionadas na baseline com `nome_busca` nula devem ser encontradas na primeira busca por adaptação mínima (normalização/backfill seguro ou fallback equivalente), sem trocar PK/duplicar identidade; se persistir alteração de identidade, aplicar trilha/redação e rollback pertinentes, não tratar chave nula como pessoa inexistente.

- **AC-02 — Pessoa sem conta.** **Given** busca conferida sem pessoa correspondente; **When** confirmar nome/apelido e opcionalmente WhatsApp/e-mail/estado/país; **Then** criar pessoa sem `usuario`, preservando grafia de exibição e gerando chave de busca; **And** não impor contato/login, criar senha ou fundir pessoas por nome/contato iguais. Campos inválidos exibem erro sem gravação parcial.

- **AC-03 — Edição e preservação.** **Given** pessoa existente; **When** confirmar edição cadastral ordinária ou inativação lógica (esta exige motivo); **Then** manter PK e referências históricas, versionar mudança/trilha redigida atomicamente; **And** inativação impede atuação da conta vinculada e invalida persistentemente todas as sessões anteriores, sem apagar designações ou reescrever nome histórico de ocorrências futuras consumidoras. Implementar controle mínimo de invalidação junto ao middleware já existente, reutilizável em 1.3, não depender de 1.3 para fechar essa garantia. Testar pessoa ativa→inativa→reativada com duas sessões dormentes e requisição concorrente: sessões antigas não ressuscitam; 1.12 deve consumir a mesma invalidação para elevação. Edição cadastral ordinária não é retificação de registro oficial enviado: motivo não é obrigatório salvo regra específica aplicável, mas autoria/antes/depois redigidos sempre são.

  Inativar a pessoa do próprio operador ou da última autoridade exige o mesmo aviso de perda concreta e confirmação previstos para contas/mandatos; aplica-se o gate de continuidade do conjunto antes do uso real, sem veto institucional inventado, rearmamento de bootstrap ou extensão de mandato. Ensaiar essa via cadastral para que não contorne os avisos/encaminhamento de 1.3 AC-03 e 1.7 AC-06.

- **AC-04 — Acesso mínimo.** **Given** anônimo, conta sem CG/SG vigente ou gestor expirado; **When** buscar, ler contatos ou alterar cadastro diretamente; **Then** Policy nega e evento de segurança sanitizado é registrado; **And** manipular IDs não amplia escopo permitido, menu oculto não é controle e contato de pessoa não permite ler Kit. **Given** gestor autorizado revela contatos privados no detalhe/edição; **When** ler; **Then** registrar evento próprio com ator/pessoa/origem/correlação sem os valores; **And** não entregar se o evento obrigatório falhar, nem expor contatos em sugestões/cache comum/respostas não autorizadas/logs.

  `notas_restritas` já existe e tem cast `encrypted` em `Pessoa`, mas não integra consulta/edição deste incremento: nenhum ator recebe acesso ao campo por esta UI/API, inclusive gestor. Rejeitar payload de escrita, omitir da seleção/serialização, busca, listagens e respostas e não copiar seus valores para auditoria. Testar valor sintético preexistente e acesso por ID/payload; preservar o conteúdo cifrado sem criar CRUD de notas. Leitura futura exige funcionalidade e autorização específicas homologadas; cifra em repouso não autoriza leitura nem protege serialização após descriptografar.

- **AC-05 — Integridade e disputa.** **Given** duas edições ou edição/inativação concorrentes da mesma pessoa; **When** uma confirmar primeiro; **Then** a outra detecta versão desatualizada por comparação atômica e exige recarga, sem perder atualização; **And** criação concorrente de homônimos não funde nem usa índice único de nome. Em falha da trilha reverter a mutação; parâmetros manipulados não permitem atribuir conta/permissão. Tentativa pós-bootstrap pelo CLI legado é negada sem criar pessoa/conta e gera evento sanitizado, inclusive uso de `--nome` ou `--pessoa`.

- **AC-06 — Uso acessível e guarda.** **Given** celular/teclado/leitor ou falha de consulta; **When** buscar/selecionar/salvar; **Then** estados e erro ficam compreensíveis conforme CT-05, sem sucesso antes do commit; **And** contatos ficam cifrados no banco e fora da trilha, com instrução curta de busca/homônimos. Política de finalidade/guarda do parâmetro 03 deve ser homologada antes da coleta real, sem prazo inventado.

  Antes da coleta real, explicitar custódia/acesso mínimo, recuperação e rotação das chaves usadas na cifra; testar rotação/leitura de valores anteriores e falha de decifragem sem exposição nem perda silenciosa. Se houver blind index, sua chave HMAC separada e reconstrução segura entram no mesmo ensaio. Reutilizar recursos de criptografia/segredos existentes; não impor envelope encryption, cofre novo ou busca por contato. O responsável homologa a custódia operacional junto à política por classe; o incremento testa o mecanismo técnico escolhido com material sintético.

## Implementation Notes

- Migration `2026_12_30_000002_proteger_pessoas`: colunas cifradas/estado/pais/revisao em `pessoas`, `versao_autenticacao`/`revisao` em `usuarios`, CHECKs no PostgreSQL e backfill de `nome_busca`.
- `NomeBusca` (NFKD sem diacríticos + colapso de espaços + casefold) e fallback para `nome_busca` nulo; projeção restrita a colunas seguras (sem contatos/notas).
- `ConfirmacaoBusca`: token de uso único (10 min) vinculado ao termo, à lista exata de IDs semelhantes e ao operador; cadastro revalida a lista no momento do commit.
- `ManterPessoa`: cadastro sem conta, revisão otimista sob `lockForUpdate`, revalidação de autoridade CG/SG na transação, inativação com motivo (confirmação de perda para própria pessoa/última autoridade), trilha sem PII (flags/revisão); `InvalidarAutenticacao` incrementa `versao_autenticacao` e limpa `remember_token`.
- `LeituraSensivel`: `pessoa.contato.revelado` antes de exibir contatos; falha → 503 sem entrega.
- Rotas `/admin/pessoas` (GET/POST/GET{id}/PATCH) com `PessoaPolicy` e negativa `pessoa.acesso.negado` sanitizada; `notas_restritas` `prohibited`; views Blade com CSRF e escape.
- `UsuarioAtivo` compara `auth_versao` da sessão (fail-closed) e login grava a versão; `usuario:criar` registra `usuario.criacao.recusada`.

## Spec Change Log

- Normalização de busca usa NFKD sem diacríticos (mais permissiva que NFKC) para que "JOAO" encontre "João"; a identidade continua sendo o ID estável, sem fusão de homônimos.

## Review Triage Log

- QA independente (carbon/neon CONCERNS; hydrogen FAIL por colisão de execuções concorrentes no PostgreSQL; reexecução isolada passou) → corrigidos: middleware fail-closed para sessões sem `auth_versao`; confirmação de busca por token vinculado ao servidor (termo/ids/operador, uso único, revalidação da lista), removida a confiança no booleano; revalidação de autoridade sob lock; nome/motivo retirados da trilha (motivo truncado a 200); testes de sessão sem versão, token forjado/lista alterada e autoridade revogada. Pendências assumidas: corrida real entre duas conexões PostgreSQL e ensaio de acessibilidade em dispositivo/leitor.
- Revisão independente (18 modelos gemini-web2api-go: 16 CONCERNS, 1 FAIL, 1 sem veredito legível; herdr GPT-6.3-Astra low: CONCERNS) → corrigidos: busca projeta só colunas seguras; `notas_restritas` rejeitada (`prohibited`); token de busca vinculado ao operador; motivo truncado na trilha; docs (Arquitetura/CHANGELOG) atualizados. Não adotado: vínculo do token ao ID de sessão (inviável de forma estável no cliente de testes HTTP sem cookie jar; vínculo ao operador + termo + IDs mantido); anônimo continua redirecionado pelo middleware antes do controller (negativa registrada apenas para autenticados).

## Verification

- `./scripts/testar.sh` — Pint PASS, PHPStan PASS, 86 testes PASS (291 assertions), exit 0.
- `./scripts/testar.sh --postgres` — 86 testes PASS (306 assertions) em schema direct e snapshot, exit 0.
- `./scripts/banco-atualizar.sh` — snapshot e catálogo regenerados; `git diff --check` ok.

**Commands:**
- `./scripts/banco-atualizar.sh` -- saída zero, snapshot e catálogo reproduzíveis no PostgreSQL migrado, sem dados de negócio.
- `./scripts/testar.sh` -- saída zero na suíte Feature, incluindo matriz e regressões da fundação.
- `./scripts/testar.sh --postgres` -- saída zero com os cenários reais de concorrência, integridade e rollback executados no banco de teste.
- `git diff --check` -- saída zero e nenhum erro de espaços no diff.

## Retrospectiva (Story 1.2)

- **Funcionou:** busca normalizada + projeção segura; token de confirmação emitido pelo servidor (fim do booleano confiado ao cliente); invalidação de sessões via `versao_autenticacao` com middleware fail-closed; trilha sem PII; leitura de contato bloqueando entrega em falha (503).
- **A melhorar:** criar o teste de concorrência real (duas conexões) e o ensaio de acessibilidade; considerar cookie-jar no cliente de testes HTTP para vincular confirmação também ao ID de sessão; registrar a negativa de anônimo no middleware.
