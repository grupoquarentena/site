---
title: 'Manter informações institucionais e referências públicas seguras'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** CG e SG precisam atualizar informações oficiais sem edição técnica nem divulgação acidental de contatos privados.

**Approach:** CG/SG precisa manter conteúdo publicável sem código; tela de configuração com prévia mínima própria, materializando apenas configuração usada e consumível pelo portal.

## Boundaries & Constraints

**Always:** Seguir a [Story 2.1](../planning-artifacts/epics/epic-02.md#story-2-1) e os contratos do [índice](../planning-artifacts/epics.md). CONCERNS aceito na Issue #36 em 30/12/2026. Só 1.1 está autorizada. Esta Story permanece em backlog e depende de autorização expressa do responsável, predecessoras disponíveis e reconferência do escopo antes do build.

**Never:** Extrapolar estes limites — não é landing completa, editor de código, agenda paralela, gestão de segredo de integração, CRUD de Kit ou relatório novo.

**Dependência direta:** 1.6 (autoridade institucional; conta pessoal/trilha transitivas). **RF:** RF-ADMINISTRACAO-001; contribuição RF-PUBLICO-003/005. **RNF:** 01/03–07/13/17/18; **RB:** 10/16/17; **CA:** 01 parcial; **UX:** DR1–3/6–14/25/49–53.

- RF-PUBLICO-003 — 2.1 AC-02. Links apenas de relatórios/dashboard realmente existentes e classificados públicos; RF pendente sem produtor/ensaio real. Nenhum link vazio ou promessa conclui o RF.
- RF-PUBLICO-005 — 2.1 AC-04. CL-04 nos fluxos públicos/painel; transversal, consumidores posteriores repetem ensaio móvel/acessível em seus painéis antes do aceite global.
- RF-ADMINISTRACAO-001 — 2.1 AC-01–04. Configuração institucional e agenda como fonte única.

- CL-01 — CG/SG vigente consulta, edita e visualiza a prévia. Revalidar gestão ao bloquear a versão. Para ações restritas testar anônimo, outro encargo, ID adulterado, pessoa/conta inativa, expiração com scheduler parado e cache aquecido, duas sessões e revogação concorrente. Root excepcional só após 1.12, com elevação, motivo, TTL e autoria.
- CL-02 — Nas mutações comparar versão e revalidar autoridade sob bloqueio. Negócio, trilha redigida e eventual outbox na mesma transação. Registrar ator ou origem pública, módulo, recurso/ID, ação, UTC, correlação, motivo aplicável e IP/agente disponíveis. Auditar negativas e leituras sensíveis separadamente, negar leitura se falhar.
- CL-03 — Cifrar conteúdo privado e referências sensíveis. Excluir de respostas públicas, logs, cache/CDN, analytics e exportação comum. Preservar histórico. Exclusão lógica não substitui expurgo. Aplicar política por classe decidida na #36, com Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- CL-04 — Ensaiar tarefa observada em coluna única a 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Conferir rótulos, foco, teclado, leitor, contraste AA, movimento reduzido, vazio, carregamento, erro anunciado e sucesso confirmado.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Datas civis em America/Bahia, início inclusivo às 00:00 e término exclusivo às 00:00 do dia seguinte à data final inclusiva. Converter a UTC e contar seis meses ou um ano pelo calendário civil.

- Gate: editorial, contatos e hosts — permanece aberto (aplica-se antes de publicar conteúdo real com conferência registrada).
- Gate: #30 — permanece aberto (aplica-se antes de usar arte final ou derivados homologados).
- Gate: produtor de relatório — permanece aberto (aplica-se antes de aceitar RF-PUBLICO-003 com projeção pública real).
- Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais após provar expurgo, custódia e restore isolado do escopo).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Prévia | Texto oficial válido | Mostrar revisão confirmada | Manter anterior se falhar |
| Referência | Host indevido ou script | Bloquear conteúdo ativo | Indicar campo sem eco inseguro |
| Disputa | Mesma versão em duas sessões | Uma gravação | Recarregar revisão atual |

</frozen-after-approval>

## Code Map

- `routes/web.php` -- entrada pública, login pessoal e painel. `app/Http/Middleware/UsuarioAtivo.php` verifica conta e pessoa, sem conferir mandato.
- `app/Models/Usuario.php` e `app/Models/Pessoa.php` -- vínculo pessoal da fundação. `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base atual. Confirmar contratos das predecessoras antes de criar estruturas.
- `resources/views/layouts/base.blade.php`, `resources/views/inicio.blade.php` e `resources/views/admin/inicio.blade.php` -- layout e entradas SSR.
- `phpunit.xml`, `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` -- suíte Feature e padrões de sessão e proteção. Caminhos, rotas e colunas abaixo são propostas de implementação sujeitas aos gates.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000001_configuracao.php` -- [novo] Aplicar o desenho abaixo com PK bigint id nas novas tabelas, FKs para referências reais, NOT NULL nos obrigatórios, instantes UTC e restrições PostgreSQL -- impedir estados inválidos inclusive por SQL direto.
- [ ] `app/Models/Configuracao.php` -- [novo] Mapear `configuracoes(chave, versao, valor_publicavel, autor_id, criado_em), UNIQUE(chave, versao). Gravar conjunto institucional coerente por revisão, sem segredos` -- explicitar tabela, casts e campos permitidos sem serializar valores protegidos.
- [ ] `database/schema/pgsql-schema.sql` -- Executar `./scripts/banco-atualizar.sh` e conferir também `docs/banco/db.md` regenerado -- sincronizar snapshot e catálogo com a migration.
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar se a decisão aprovada mudar o contrato ou dicionário -- evitar divergência estrutural.
- [ ] `app/Policies/ConfiguracaoPolicy.php` -- [novo] CG/SG vigente consulta, edita e visualiza a prévia. Revalidar gestão ao bloquear a versão -- validar cada operação no servidor.
- [ ] `app/Funcionalidades/Comunicacao/ManterConfiguracao.php` -- [novo] Validar textos escapados e referências por esquema e host sem requisição remota. Resolver a classificação atual ao renderizar e salvar revisão com autor -- cumprir os invariantes da matriz.
- [ ] `app/Http/Controllers/ConfiguracaoController.php` -- [novo] Validar entrada e delegar ao domínio com autorização por ação e resposta só após confirmação -- evitar exposição e sucesso falso.
- [ ] `routes/web.php` -- GET e PUT /admin/configuracao -- preservar CSRF e agrupar rotas administrativas sob auth e usuario.ativo.
- [ ] `resources/views/admin/configuracao.blade.php` -- [novo] Renderizar estados da matriz, instrução curta e dados permitidos com escape Blade -- permitir operação móvel e por teclado.
- [ ] `resources/views/admin/inicio.blade.php` -- Exibir acesso apenas conforme capacidade -- alinhar navegação à autorização.
- [ ] `tests/Feature/ConfiguracaoTest.php` -- [novo] Com fixtures sintéticas Lia, Rui e lia@example.invalid, testar isoladamente cada linha da matriz e via HTTP salvar e revogar referência pública, rejeitar javascript, redirect, SSRF e contato indevido, simular edição simultânea e falha de auditoria -- comprovar caminhos positivos e negativos.
- [ ] `tests/Feature/ConfiguracaoPostgresTest.php` -- [novo] Em duas conexões PostgreSQL, disputar gravações, testar FKs e constraints por SQL e injetar falha de trilha -- comprovar consistência no banco real.
- [ ] `CHANGELOG.md` -- Resumir o incremento efetivamente entregue -- registrar limites de aceite.

**Acceptance Criteria:**

**AC-01.** **Given** gestor vigente; **When** salvar nome do grupo, conteúdo NA/história, textos padrão, contatos institucionais autorizados e links; **Then** persistir versão/trilha e exibir prévia sanitizada após commit; **And** não publicar contato pessoal/Kit por preencher campo administrativo. Agenda é configurada por 2.2, não texto concorrente autoritativo.

**AC-02.** **Given** URL com esquema inseguro, host não autorizado, redirecionamento aberto ou texto com HTML/script ativo; **When** validar configuração/prévia; **Then** rejeitar URL e impedir execução/injeção de conteúdo; **And** nenhum parâmetro do visitante escolhe destino arbitrário. Não buscar URL arbitrária no servidor para montar prévia/testar link; validar a referência sem introduzir SSRF. Relatório só pode receber link quando existir e sua projeção tiver classificação pública comprovada; mudança de classificação/inativação retira a referência da próxima renderização, sem depender só de cópia antiga em configuração/cache. Nunca criar endpoint vazio para alegar RF-PUBLICO-003 atendido.

**AC-03.** **Given** duas edições da mesma versão, falha da trilha ou usuário sem gestão; **When** salvar por tela/endpoint direto; **Then** aplicar CL-01/02, rejeitar revisão obsoleta e preservar versão anterior sem sucesso falso; **And** menu/permissão não concedem acesso Kit/financeiro.

**AC-04.** **Given** celular, teclado/leitor ou configuração incompleta; **When** consultar/editar; **Then** aplicar CL-04 com rótulos/instrução e ausência explícita de informação, sem dados reais inventados; **And** usar identidade existente sem rebranding, #30 condiciona arte final e seus derivados homologados, não esta funcionalidade.

## Implementation Notes

- **Migration `2026_12_31_000013_configuracao`**: `configuracoes(id, chave, versao, valor_publicavel jsonb, autor_id FK, criado_em)` com `UNIQUE(chave, versao)` e CHECKs (`versao >= 1`, chave não vazia); `referencias_publicas(id, rotulo, url, classificacao, ativa, revisao, autor_id FK, timestamps)` com CHECKs de classificação (`publica|restrita|privada`), `revisao >= 1`, `url LIKE 'https://%'` e rótulo não vazio. Snapshot/`docs/banco/db.md` regenerados.
- **`ManterConfiguracao`** (App\Funcionalidades\Comunicacao): catálogo fechado de chaves (`nome_grupo`, `conteudo_na`, `historia`, `texto_boas_vindas`, `contato_institucional`); texto em puro (rejeita `<`/`>`, `javascript:`/`data:`, >2000 chars); **validação estática de URL** (`https://`, sem credenciais/IP/localhost/porta não padrão, host exato em `comunicacao.hosts_permitidos` = `na.org.br`, `www.na.org.br`, sem redirecionadores abertos; nenhuma requisição ao host — sem SSRF); URL armazenada **cifrada** (migration `000014`, coluna TEXT sem CHECK textual); trilha não guarda texto nem URL; **versão otimista** por chave sob `lockForUpdate` (`ConflitoRevisaoException`); autoridade revalidada sob lock (`gestao_configuracao` CG/SG via matriz, elevação excepcional transversal vale); trilha redigida `configuracao.salva`/`referencia_publica.criada`/`referencia_publica.revogada` na mesma transação (falha de trilha reverte).
- **`ConfiguracaoPolicy`** (gate por ação: viewAny leitura; update/createReferencia/revogarReferencia gestão) + **`ConfiguracaoController`** em `/admin/configuracao` (GET, PUT, POST `referencias`, POST `referencias/{id}/revogar`) com CSRF, `papel`/`poderes` proibidos e negativa sanitizada `configuracao.acesso.negado`; view com **prévia sanitizada escapada**, edição versionada por chave, lista/registro/revogação de referências e ausência explícita ("Informação ainda não publicada"); link no painel só conforme capacidade.
- **Portal público** (`/`) consome os textos atuais e somente referências **ativas e classificadas pública** resolvidas na renderização (revogação/classificação retiram da próxima renderização; `restrita`/`privada` nunca aparecem); sem login de visitante e sem agenda concorrente (2.2).
- Capacidade `gestao_configuracao` adicionada à `Capacidades::MATRIZ` (CG/SG); CHANGELOG e `sprint-status` (2-1 done).

## Spec Change Log

- Gate editorial/contatos/hosts e gate #30 permanecem abertos: nenhum texto real, contato real ou arte final homologada foi publicado; a home usa fallback explícito quando não há configuração publicada.
- RF-PUBLICO-003 (relatórios) permanece pendente de produtor/classificação pública: nenhum endpoint vazio foi criado; referências públicas existem apenas como links registrados por CG/SG com classificação.

## Review Triage Log

- QA independente (3 CONCERNS) → **corrigidos**: (1) autoridade revalidada sob bloqueio real das designações (`Capacidades::travarEConfirmarVigencia` após lock de usuário/pessoa); (2) trilha não guarda mais o texto integral nem a URL — só chave/versão/caracteres e rótulo/classificação/estado/revisão; (3) URL de referência **cifrada** no banco (cast `encrypted`; migration `000014` amplia coluna para TEXT e remove CHECK textual de URL no PostgreSQL), decriptada só na renderização; (4) allowlist de hosts exata (sem subdomínios) e bloqueio estático de redirecionadores abertos (`/redirect`, parâmetros `redirect|url|next|return|dest|target`). Assumidos: diagnóstico de redirecionamento é estático (sem requisição ao host, por design anti-SSRF); gate editorial/contatos/hosts e #30 permanecem abertos.
- Revisão independente: pareceres convergentes com o QA; sem regressão após ajustes.

## Verification

- `./scripts/testar.sh` — 197 testes PASS (1253 assertions), Pint/PHPStan PASS, exit 0.
- `./scripts/testar.sh --postgres` — 197 testes PASS (1370 assertions) em schema direct e snapshot, exit 0.
- `./scripts/banco-atualizar.sh` após `artisan migrate --force` — snapshot e catálogo regenerados; `git diff --check` ok.

**Commands:**
- `./scripts/banco-atualizar.sh` -- snapshot e catálogo regenerados sem divergências inesperadas.
- `./scripts/testar.sh` -- suíte Feature verde, incluindo ConfiguracaoTest e regressões de autenticação.
- `./scripts/testar.sh --postgres` -- ConfiguracaoPostgresTest executado sem falhas nem omissões de concorrência.
- `git diff --check` -- saída vazia e código zero.

## Retrospectiva (Story 2.1)

- **Funcionou:** separação entre textos versionados (puro, sem HTML) e referências públicas com classificação; URL https validada estaticamente (host exato, sem credenciais/IP/porta, bloqueio de redirecionador) sem requisição ao host; URL cifrada em repouso; versão otimista sob lock; autoridade CG/SG revalidada sob lock das designações; trilha redigida sem texto/URL e atômica; revogação de referência retirando da home na próxima renderização; prévia sanitizada escapada.
- **A melhorar:** gates editorial/contatos/hosts e #30 (publicar conteúdo/arte real), RF-PUBLICO-003 aguardando produtor/classificação; acessibilidade fina (CT-05) repetida nos próximos painéis; considerar histórico de referências (hoje revisão/ativa) quando 2.2/2.5 exigirem trilha pública.
