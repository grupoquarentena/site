---
title: 'Consultar a trilha institucional sem revelar conteúdo de outros serviços'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O fluxo precisa permitir a quem atua como CG ou SG vigente consultar ações institucionais e suas versões/correlações para reconstruir responsabilidades sem editar evidências ou acessar conteúdo reservado ao Kit e à Tesouraria.

**Approach:** Tela restrita de consulta/paginação/filtros por período/ator/origem/entidade/ação/correlação sobre eventos reais já produzidos; detalhe redigido e versões de registros institucionais existentes. Contratos reutilizáveis de justificativa para registro oficial enviado e de leitura/revelação sensível com testes sintéticos, sem atas, Kit, segredo Zoom, livro financeiro, exportação ou root futuros. Não gerar falso registro oficial só para demonstrar tela.

## Boundaries & Constraints

**Always:** Em backlog. A implementação depende de autorização expressa do responsável. O status ready-for-dev descreve somente o arquivo. **Dependência direta:** 1.3 (gestão protegida e eventos de identidade; trilha/leitura privada transitivas de 1.1/1.2). Eventos de 1.7/1.8/1.9 ampliam filtros/regressões quando disponíveis, não bloqueiam consulta nem custódia/root por D5/D6.

[Story 1.10 e AC canônicos](../planning-artifacts/epics/epic-01.md#story-1-10) · [Índice](../planning-artifacts/epics.md) · [Decisões da Issue #36](https://github.com/grupoquarentena/site/issues/36)

**Referências:** RF-AUDITORIA-001–009, RF-ACESSO-009/013; RNF-03–06/13/15, RB-05/11/17, CA-05/06/19/23/33 parciais, UX-DR5/17/49/51–52/55; Arquitetura §§6.8/síntese 2 e matriz 6.1, CT-01–06.

Matriz principal — RF-ACESSO-009 AC-02/06 · RF-ACESSO-013 AC-02 · RF-AUDITORIA-001 AC-06 · RF-AUDITORIA-002 AC-01/06 · RF-AUDITORIA-003 AC-04 · RF-AUDITORIA-004 AC-01/02/05 · RF-AUDITORIA-005 AC-01/06 · RF-AUDITORIA-006 AC-03 · RF-AUDITORIA-007 AC-01/06 · RF-AUDITORIA-008 AC-05 · RF-AUDITORIA-009 AC-03/04/07. Produção de RF-AUDITORIA-001/002/007 em AC-03–07.

- CT-01 e CT-02 — Autor real e autorização no servidor em HTTP, CLI, job e SQL direto. Revalidar atividade e vigência sob lock. Desde 1.2 comparar e avançar revisão esperada atomicamente nas edições. Conflito exige recarga. Mutação e trilha na mesma transação, rollback integral em falha.
- CT-03 — Trilha append-only sem recursão. Registrar usuario vinculado ou job/integracao/sistema com referência, módulo, origem, correlação, ação, entidade, antes/depois redigidos, motivo aplicável, UTC e IP/agente quando disponíveis. Exibir America/Bahia. Separar tentativa negada de efetivação.
- CT-04 — Política por classe decidida. Minimizar e cifrar, versionar e excluir logicamente sem confundir com expurgo legal. Revisar PII de identidade e auditoria anualmente. Preservar referências lícitas. Logs técnicos 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Zoom 365 dias por padrão configuráveis por CG/SG.
- CT-05 — Nas telas, menu por capacidade, erro associado ao campo, confirmação sensível, vazio/carregando/erro e sucesso só após commit. Ensaiar teclado, leitor, 360/375 px e zoom 200%. Provar sessão/cache database no PostgreSQL com dois clientes, um dormente, cache aquecido e scheduler parado. actingAs e array isolados são insuficientes.
- CT-06 — Testar somente entradas existentes e contratos sintéticos. Agenda/dupla, integrações, registros oficiais, Kit e finanças exigem provas nos consumidores.
- Gate: E2-K — permanece aberto (aplica-se antes de implementar liberação em 2.5/2.6 e de qualquer recepção real). Homologar autoridade, casos mistos, quarentena, projeção sanitizada, guarda e ensaios. Não ampliar acesso de CG/SG.
- Gate: provas operacionais — permanece aberto (aplica-se antes da operação ou coleta real). Demonstrar custodiantes, rotação e recuperação de chaves separadas, expurgo em réplicas e backups cifrados e restore isolado com descartes reaplicados no escopo de recuperação do Epic 14.

**Never:** Não executar operação real, deploy ou coleta. Não criar login compartilhado, ator fictício ou privilégio implícito. Gestão ordinária não inclui Kit ou escrita financeira. Não copiar segredos ou PII desnecessária para trilha, logs, campos ocultos, cache comum ou analytics.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Fluxo autorizado | Gestor vigente com filtro válido | Paginar projeção redigida | Sem sucesso em falha de trilha obrigatória |
| Limite | ID de conteúdo restrito | Negar conteúdo e evitar vazamento por metadados | Preservar histórico e omitir dados restritos |
| Disputa | Estado ou autorização mudou durante a operação | Revalidar antes do efeito | Negar efeito obsoleto e orientar nova conferência |

</frozen-after-approval>

## Code Map

- `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- vínculo pessoal único obrigatório da conta. Pessoa pode existir sem login.
- `routes/web.php`, `app/Http/Controllers/AutenticacaoController.php` e `app/Http/Middleware/UsuarioAtivo.php` -- guard, atividade e sessão existentes. `app/Console/Commands/CriarUsuario.php` faz o provisionamento da fundação.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- conferir constraints existentes. Reuso sem migration prevista — `auditorias(ocorrido_em, correlacao_id, entidade, entidade_id, origem, acao, ator_tipo, usuario_id)`.
- `tests/Feature/IdentidadeTest.php`, `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CriarUsuarioTest.php` e `tests/Feature/CsrfTest.php` -- regressões da suíte Feature em `phpunit.xml`. Os caminhos novos abaixo são propostas para o PR autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/AuditoriaPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar autorização explícita por operação e alvo, exigir CG/SG vigente para gestão e negar demais contas ordinárias -- proteger também chamadas diretas sem bypass global
- [ ] `app/Funcionalidades/Identidade/ConsultarTrilha.php` [novo] -- executar o fluxo da matriz e dos AC sob CT-01 a CT-04, conferir versões e autoridade na fonte antes do efeito -- garantir autoria, sigilo e rollback
- [ ] `routes/web.php` e `app/Http/Controllers/ConsultarTrilhaController.php` [novo] -- sob `/admin/trilha` registrar `GET /, GET /{auditoria}` com auth, usuario.ativo, CSRF nas mutações, validação por lista permitida e Policy por ação -- negar ID alheio e payload adulterado
- [ ] `resources/views/admin/trilha/index.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- renderizar fluxo e menu conforme Policy, com estados e confirmações CT-05 -- evitar ações indevidas e exposição em HTML
- [ ] `app/Funcionalidades/Identidade/LeituraSensivel.php` e `app/Funcionalidades/Identidade/RetificarRegistro.php` [novo] -- reutilizar registro prévio à entrega e exigir justificativa versionada para alteração oficial -- provar contratos com fontes sintéticas
- [ ] `app/Models/Auditoria.php` -- projetar somente campos permitidos por finalidade antes da serialização -- impedir exposição por filtro ou detalhe
- [ ] `tests/Feature/ConsultarTrilhaTest.php` [novo] -- cobrir cada AC e linha da matriz com dados sintéticos, operador autorizado, outro usuário sem autoridade e alvo inativo. Ensaiar filtros/cross-user e IDs diretos, matriz sintética de projeções, ausência de endpoints de edição, leituras fail-closed, retificação justificada com rollback, enumeração de entradas reais e prova de ausência de recursão. Consumidores precisam de ensaios próprios; mocks de Kit/Zoom/finanças não completam seus RF/CA. -- verificar resultado, ausência de vazamento e efeitos proibidos
- [ ] `tests/Feature/ConsultarTrilhaPostgresTest.php` [novo] -- usar duas conexões independentes com dados sintéticos commitados, disputar leitura e revogação, injetar falha de trilha e conferir rollback e constraints -- provar ausência de sucesso indevido e perda de atualização

**Acceptance Criteria:**
- **AC-01 — Consulta institucional.** **Given** CG/SG vigente; **When** filtrar/listar/detalhar eventos institucionais de pessoas/contas/encargos/designações/delegações/jobs; **Then** mostrar ator humano ou técnico real, origem, instante UTC com exibição local, entidade/ID, ação, correlação, motivo aplicável e antes/depois redigidos; **And** filtros/paginação não escapam do escopo e dados indisponíveis não são inventados, nem IP obrigatório para CLI/job.

  CT-03 inclui módulo e captura de IP/user-agent quando disponíveis e pertinentes, sem inventar IP de CLI/job nem exibir metadados além do escopo autorizado. Produtores adicionais integram a consulta quando entregues, sem impedir listar eventos já existentes.

- **AC-02 — Consulta segregada.** **Given** anônimo, conta sem consulta institucional ou operador de outro serviço; **When** manipular IDs/filtros/URLs; **Then** negar escopo não autorizado sem revelar presença de dados sensíveis; **And** CG/SG não recebe PII Kit ou conteúdo financeiro reservado pela consulta de auditoria. Contrato de projeções distingue institucional CG/SG, financeiro pertinente Tesoureiro, Kit privativo e integral somente root elevado quando 1.12 existir; testar matriz com fixtures sintéticas, sem criar tabelas dos domínios futuros.

- **AC-03 — Imutabilidade normal.** **Given** qualquer usuário do fluxo comum, inclusive administrador institucional; **When** tentar editar/excluir log por endpoint/payload; **Then** não haver rota normal de mutação da trilha e tentativa não altera evidência; **And** testar proteção de escrita pelo contexto da aplicação, sem prometer imutabilidade contra superusuário de banco ou host comprometido. Registros institucionais retificados/excluídos logicamente preservam versões/razão/autor consultáveis no escopo permitido.

  A proteção append-only nasce com a trilha em 1.1 e é regredida aqui: testar SQL direto UPDATE/DELETE/TRUNCATE no PostgreSQL real com privilégios ordinários da aplicação, inclusive caminhos fora do ORM e alteração estrutural disponível nesse contexto; as tentativas não podem alterar/remover evidência. A solução deve demonstrar proteção efetiva, não apenas callback Eloquent ou rota ausente; não se prescreve trigger/role específica. Processo legal extraordinário de anonimização/expurgo não é edição normal: requer política por classe, autoridade e mecanismo separado auditável, sem afirmar esse processo operacional entregue neste incremento.

- **AC-04 — Contrato de retificação oficial.** **Given** estado sintético de registro oficial enviado e ator autorizado pelo dono da fonte; **When** aplicar retificação pelo contrato reutilizável; **Then** motivo vazio é rejeitado e motivo válido produz versão/antes/depois redigidos e trilha atômicos, revertendo junto se falhar; **And** não conceder autorização genérica para editar atas e não declarar RF-AUDITORIA-003 ponta a ponta concluído antes dos Epics 5/8 e demais fontes oficiais.

- **AC-05 — Contrato de leitura sensível.** **Given** fonte sensível sintética e Policy autorizando escopo; **When** revelar/ler pelo contrato; **Then** registrar ator/referência/tipo de acesso/origem/correlação sem valor secreto antes de entregar resposta; **And** falha no registro impede revelação, negativa não copia conteúdo e acessar detalhe privado da própria trilha é também leitura sensível auditável sem cascata recursiva. Gravação do evento não gera outro evento de si mesma.

- **AC-06 — Cobertura de entradas.** **Given** mutações reais existentes por HTTP/CLI/job e eventual escrita fora do ORM; **When** executar testes de cobertura de auditoria; **Then** toda entrada entregue possui ator/contexto/redação/transação, ou escrita direta proibida pelo contexto da aplicação; **And** confirmar insert/update/exclusão lógica/permissão/configuração e eventos relevantes de login/negação/contato/término com dados sintéticos, sem auditar por linha sessão/cache/fila ou afirmar integrações externas ainda inexistentes.

  Enumerar leitura de contato privado, encerramento de designação, login aceito/recusado, logout e eventos pertinentes de autorização/negação. É conferência/regressão da instrumentação já entregue, reutilizando o mecanismo de leitura de 1.2, não sua reconstrução. Cobertura de job/delegação/encerramento incorpora-se quando esses produtores estiverem disponíveis, sem torná-los pré-requisitos funcionais da consulta inicial.

- **AC-07 — Privacidade/UX e ciclo de vida.** **Given** resultado vazio, erro ou consulta móvel/teclado; **When** usar filtros/detalhe; **Then** aplicar CT-05 e não persistir conteúdo privado em cache público/analytics/toast/export oculto; **And** guarda/anonimização de PII na trilha depende de política por classe (parâmetro 03), sem expurgo destrutivo do histórico institucional no fluxo comum nem prazo novo. **Given** política legal por classe homologada e fonte sintética; **When** testar contrato de descarte autorizado; **Then** distinguir anonimização/expurgo real de exclusão lógica, selecionar só dados abrangidos, preservar autoria/referências institucionais mínimas lícitas e emitir evidência redigida do resultado sem reter a própria PII descartada. A execução real é responsabilidade de cada módulo sobre sua PII e da capacidade existente `E14-recuperacao` para trilhas, retenção/rotação de backups/chaves e restauração sem ressuscitar dado sujeito a descarte. Esse aceite futuro exige inventário por classe, autoridade/fundamento legal, execução verificável também em réplicas/caches/logs e manejo dos backups conforme política, e teste de restore/consulta que não reintroduza PII expurgada. Sem esse mecanismo operacional homologado, RF-AUDITORIA-009 fica parcial; política aprovada e soft delete sozinhos não o completam. Não criar Story de outro Epic agora nem condicionar a consulta desta Story à implementação futura do descarte.

  No AC-07, ensaiar também navegação: **Given** CG/SG vigente e usuário sem consulta institucional; **When** renderizar menu e acessar URL direta da trilha; **Then** exibir somente ações pertinentes e negar backend não autorizado; **And** expiração/desativação perde acesso na próxima operação apesar de menu antigo. 1.12 adiciona elevação/deselevação ao mesmo teste quando existir, não é dependência desta consulta.

## Implementation Notes

- **Migration `2026_12_31_000010_trilha_append_only`**: função/trigger PostgreSQL `auditorias_append_only` bloqueia `UPDATE`, `DELETE` e `TRUNCATE` em `auditorias` (inclusive SQL direto com privilégios ordinários da aplicação); inserção continua livre (append-only). Sem migration de novas tabelas — reuso de `auditorias`.
- **`ConsultarTrilha`**: filtros de período civil D2 (`de`/`ate` convertidos a UTC por `Vigencia::inicioCivil`/`terminoExclusivo`), `usuario_id`, `origem`, `entidade`, `acao`, `correlacao_id`, paginação (25). Projeção via `Auditoria::projetar($perfil)` (whitelist antes da serialização; consulta institucional exclui módulos reservados `kit`/`financeiro` e não recebe `ip_origem`/`user_agent`, reservados ao perfil `integral`): ator humano real ou técnico (`job`/referência), origem, instante UTC + America/Bahia, módulo, entidade/ID, ação, correlação, motivo e antes/depois já redigidos; sem inventar IP de CLI/job. Detalhe registra `trilha.detalhe.lido` (`tipo_acesso=leitura_sensivel`, sem conteúdo, sem cascata recursiva) via `LeituraSensivel::registrarLeituraTrilha` **antes** de entregar.
- **`AuditoriaPolicy`** (viewAny/view) exige CG/SG vigente pela matriz (`gestao_designacoes` escopo leitura); `ConsultarTrilhaController` em `/admin/trilha` (GET índice e GET `/{auditoria}` numérico; parâmetro de consulta desconhecido → 400; sem rotas de mutação) com negativa sanitizada `auditoria.acesso.negado`; views `admin/trilha/index` (filtros com lista de ações, estado vazio) e `show`, link no painel.
- **Contratos reutilizáveis**: `RetificarRegistro::retificar(entidade, id, antes, depois, motivo, ator)` — motivo obrigatório, grava versão/antes/depois/razão/autor/trilha (`registro.retificado`) na mesma transação, rollback em falha, sem autorização genérica para editar atas; `DescarteAutorizado::executar(classe, dados, callback, fundamentoRef, ator)` — exige classe homologada (`auditoria.descarte_classes_homologadas`, default vazio) e fundamento, executa descarte em fonte concreta e emite evidência redigida (`descarte.autorizado`) sem reter a PII descartada.
- Regressão de cobertura (AC-06): login aceito/recusado, logout, leitura de contato privado, encerramento de designação com ator real.

## Spec Change Log

- D5/D6/E2-K permanecem abertos: nenhuma tabela de domínio futuro (Kit, finanças, atas, Zoom) foi criada; os contratos de retificação/descarte são provados com fontes sintéticas e não declaram RF-AUDITORIA-003 nem descarte legal ponta a ponta.
- A proteção append-only é via trigger no banco (não apenas callback/rota), sem prometer imunidade contra superusuário/host comprometido.

## Review Triage Log

- QA independente (3 CONCERNS) → **corrigidos**: (1) paginação funcional com `page` (validado na lista permitida; `pagina` rejeitada 400) e teste da página 2; (2) enumeração por ID: `show` autoriza antes de buscar (quem não tem consulta institucional recebe 403 para existente ou inexistente; gestor mantém 404 para inexistente); (3) projeção segregada por finalidade: `Auditoria::visivelPara`/`projetar($perfil)` — consulta institucional exclui módulos reservados `kit`/`financeiro` (lista, filtros e detalhe 404; nomes de ação também filtrados), metadados de rede (`ip_origem`/`user_agent`) só no perfil `integral` (elevado, 1.12); perfil próprio `financeiro`/`kit` previsto no contrato; (4) `RetificarRegistro` aceita callback que aplica/versiona a fonte concreta na mesma transação — teste com fonte sintética prova versão aplicada e rollback da fonte quando a trilha falha. Assumidos: trigger append-only é a proteção real contra DML no banco (dropar trigger exige privilégio de DDL/host comprometido, fora do escopo); retificação oficial ponta a ponta segue dependendo dos Epics 5/8.
- Revisão independente: pareceres convergentes com o QA; sem regressão após ajustes.

## Verification

- `./scripts/testar.sh` — 168 testes PASS (952 assertions), Pint/PHPStan PASS, exit 0.
- `./scripts/testar.sh --postgres` — 168 testes PASS (1041 assertions) em schema direct e snapshot, exit 0.
- `./scripts/banco-atualizar.sh` após `artisan migrate --force` — snapshot e catálogo regenerados; `git diff --check` ok.

**Commands:**
- `./scripts/testar.sh` -- saída zero na suíte Feature, incluindo matriz e regressões da fundação.
- `./scripts/testar.sh --postgres` -- saída zero com os cenários reais de concorrência, integridade e rollback executados no banco de teste.
- `git diff --check` -- saída zero e nenhum erro de espaços no diff.

## Retrospectiva (Story 1.10)

- **Funcionou:** append-only real via trigger PostgreSQL (UPDATE/DELETE/TRUNCATE bloqueados inclusive SQL direto), projeção whitelist `Auditoria::projetar($perfil)` com segregação de módulos reservados (kit/financeiro) e metadados de rede só no perfil integral, autorização antes de buscar (sem enumeração por ID), detalhe auditado como leitura sensível sem conteúdo e sem cascata, filtros D2 com paginação `page`, contratos `RetificarRegistro` (aplica/versiona fonte na mesma transação) e `DescarteAutorizado` (classe homologada + evidência sem PII).
- **A melhorar:** validar formato UUID de `correlacao_id` no filtro; provar privilégios DDL/role no runtime (hoje trigger é a barreira efetiva); ampliar segregação quando os domínios Kit/financeiro/root existirem (1.12/E2-K); retificação ponta a ponta nos consumidores oficiais (Epics 5/8).
