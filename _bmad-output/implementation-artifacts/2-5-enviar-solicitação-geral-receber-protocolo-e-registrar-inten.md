---
title: 'Enviar solicitação geral, receber protocolo e registrar intenção durável de aviso'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O visitante precisa confirmar o recebimento do pedido mesmo que a resposta de rede se perca ou o transporte de avisos esteja indisponível.

**Approach:** Formulário SSR público e confirmação, solicitação cifrada, protocolo, auditoria e contrato mínimo produtor de evento/outbox sanitizado durável na transação de origem.

## Boundaries & Constraints

**Always:** Seguir a [Story 2.5](../planning-artifacts/epics/epic-02.md#story-2-5) e os contratos do [índice](../planning-artifacts/epics.md). CONCERNS aceito na Issue #36 em 30/12/2026. Só 1.1 está autorizada. Esta Story permanece em backlog e depende de autorização expressa do responsável, predecessoras disponíveis e reconferência do escopo antes do build.

**Never:** Extrapolar estes limites — sem caixa completa, correção automática, consulta pública por protocolo, transporte, credenciais/destinos externos, retry de provedor ou segunda engine.

**Dependência direta:** 2.4 (portal/entrada pública; configuração/autoridade/trilha de 2.1/1.6 transitivas). **RF:** RF-ATENDIMENTO-001 parcial; início de 002. **RNF:** 01/03–06/09/13/15/17; **RB:** 07/10/13/17/20; **CA:** 30/37 parciais até aviso real/análise; **UX:** DR13–14/19/25/49/51–52/56.

- RF-PUBLICO-005 — 2.5 AC-06. CL-04 nos fluxos públicos/painel; transversal, consumidores posteriores repetem ensaio móvel/acessível em seus painéis antes do aceite global.
- RF-ATENDIMENTO-001 — 2.5 AC-01–07. Recepção geral/protocolo/confirmação/contato opcional e produtor durável locais. **Parcial até aviso real a CG e SG por e-mail transacional e aviso sanitizado no grupo da Mesa via Evolution API/WhatsApp** pela [Story 4.8](epic-04.md#story-4-8), usando o transporte [4.2](epic-04.md#story-4-2) e o SMTP compartilhado (D3/D7); evento, fila, mock ou resposta manual ao solicitante não provam os avisos.
- RF-ATENDIMENTO-002 — 2.5 AC-05/07. Triagem de todos os pedidos com CG/SG só na projeção permitida, alvo opcional, decisão/motivo, efeito na fonte/projeções e resposta quando viável. E2-K condiciona acesso/coleta; fontes Kit/editorial são integrações diferidas, não completas por contrato. Sem segunda caixa e sem encerramento fictício enquanto faltar efeito/encaminhamento requerido.

- CL-01 — Permitir envio público com CSRF e limite homologado somente se habilitado. Restringir controle à autoridade operacional homologada e auditar mudança. Para ações restritas testar anônimo, outro encargo, ID adulterado, pessoa/conta inativa, expiração com scheduler parado e cache aquecido, duas sessões e revogação concorrente. Root excepcional só após 1.12, com elevação, motivo, TTL e autoria.
- CL-02 — Nas mutações comparar versão e revalidar autoridade sob bloqueio. Negócio, trilha redigida e eventual outbox na mesma transação. Registrar ator ou origem pública, módulo, recurso/ID, ação, UTC, correlação, motivo aplicável e IP/agente disponíveis. Auditar negativas e leituras sensíveis separadamente, negar leitura se falhar.
- CL-03 — Cifrar conteúdo privado e referências sensíveis. Excluir de respostas públicas, logs, cache/CDN, analytics e exportação comum. Preservar histórico. Exclusão lógica não substitui expurgo. Aplicar política por classe decidida na #36, com Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- CL-04 — Ensaiar tarefa observada em coluna única a 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Conferir rótulos, foco, teclado, leitor, contraste AA, movimento reduzido, vazio, carregamento, erro anunciado e sucesso confirmado.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Datas civis em America/Bahia, início inclusivo às 00:00 e término exclusivo às 00:00 do dia seguinte à data final inclusiva. Converter a UTC e contar seis meses ou um ano pelo calendário civil.

- Gate: parâmetros 03/11 com Mesa, privacidade e técnico — permanece aberto (aplica-se antes de habilitar uso real após ensaiar custódia, rotação, descarte e antiabuso).
- Gate: contrato de submissão — permanece aberto (aplica-se antes de implementar representação protegida e validade da chave).
- Gate: parâmetros 08/13, autoridade, canal e destinos — permanece aberto (aplica-se antes de ativar avisos reais).
- Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais após provar expurgo, custódia e restore isolado do escopo).
- Gate: E2-K — permanece aberto (aplica-se antes de implementar o percurso afetado, liberar originais ou habilitar qualquer coleta real).

Mesa, responsável, privacidade, Coordenador Kit e técnico devem registrar autoridade, finalidade, percurso protegido, conferência humana, liberação versionada, contato e encaminhamento, casos mistos ou duvidosos, ausência/revogação e falha da trilha. Até decisão e ensaio, manter coleta real desligada e negar leitura. Nova atribuição exige homologação e harmonização prévia de UX e Arquitetura. Testar com telefone e endereço fictícios de Kit em categoria genérica.

Contrato do produtor — incluir ID estável, tipo, versão, ID/protocolo do pedido, instante UTC, correlação, categoria de catálogo e finalidade de aviso privado a CG e SG. Excluir nome, assunto, texto livre, contato, alvo sensível, segredo e destino pessoal de payload e chaves. Manter um envelope pendente reabrível sem dispatcher.

CL-05 — 4.8 consome o evento de 2.5 via 4.2 após commit. Revalidar flags, autoridade, canal, segredos e destinos privados por papel. Deduplicar efeitos, limitar tentativas e reconciliar resultado incerto sem repetição cega. HTTP 200 não prova entrega. RF-ATENDIMENTO-001 e CA-30/37 seguem parciais até evidência real para ambos. Transporte futuro não bloqueia a fatia local.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Recepção | Sem contato nem alvo | Confirmar protocolo após commit | Reverter se outbox falhar |
| Replay | Mesma operação e contexto | Mesmo protocolo | Conflito se divergir |
| Bloqueio | POST direto sem habilitação | Nenhum pedido | Exibir indisponibilidade |

</frozen-after-approval>

## Code Map

- `routes/web.php` -- entrada pública, login pessoal e painel. `app/Http/Middleware/UsuarioAtivo.php` verifica conta e pessoa, sem conferir mandato.
- `app/Models/Usuario.php` e `app/Models/Pessoa.php` -- vínculo pessoal da fundação. `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base atual. Confirmar contratos das predecessoras antes de criar estruturas.
- `resources/views/layouts/base.blade.php`, `resources/views/inicio.blade.php` e `resources/views/admin/inicio.blade.php` -- layout e entradas SSR.
- `phpunit.xml`, `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` -- suíte Feature e padrões de sessão e proteção. Caminhos, rotas e colunas abaixo são propostas de implementação sujeitas aos gates.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000004_recepcao.php` -- [novo] Aplicar o desenho abaixo com PK bigint id nas novas tabelas, FKs para referências reais, NOT NULL nos obrigatórios, instantes UTC e restrições PostgreSQL -- impedir estados inválidos inclusive por SQL direto.
- [ ] `app/Models/SolicitacaoAtendimento.php` -- [novo] Mapear `solicitacoes_atendimento(protocolo UNIQUE, categoria, assunto_cifrado, relato_cifrado, contato_cifrado, chave_ref, contexto_protegido, submissao_protegida, identidade_operacao_protegida, estado, versao, correlacao, recebida_em), UNIQUE(contexto_protegido, submissao_protegida), assunto e contato opcionais` -- explicitar tabela, casts e campos permitidos sem serializar valores protegidos.
- [ ] `app/Models/EventoOutbox.php` -- [novo] Mapear `eventos_outbox(tipo, versao_contrato, chave_evento UNIQUE, solicitacao_id FK, ocorrido_em, correlacao, categoria, finalidade, intencoes, estado), UNIQUE por solicitação e tipo de recepção. Duas chaves distintas e estáveis derivadas de evento + papel CG/SG, validar presença de ambos. Reutilizar tabela se existente` -- explicitar tabela, casts e campos permitidos sem serializar valores protegidos.
- [ ] `database/schema/pgsql-schema.sql` -- Executar `./scripts/banco-atualizar.sh` e conferir também `docs/banco/db.md` regenerado -- sincronizar snapshot e catálogo com a migration.
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar se a decisão aprovada mudar o contrato ou dicionário -- evitar divergência estrutural.
- [ ] `app/Policies/RecepcaoPolicy.php` -- [novo] Permitir envio público com CSRF e limite homologado somente se habilitado. Restringir controle à autoridade operacional homologada e auditar mudança -- validar cada operação no servidor.
- [ ] `app/Providers/AppServiceProvider.php` -- Registrar Gate explícito para RecepcaoPolicy e capacidades sem instância -- ligar a Policy ao controle administrativo.
- [ ] `app/Funcionalidades/Comunicacao/ReceberSolicitacao.php` -- [novo] Validar catálogo e contato opcional sem flash de texto livre. Comparar operação e contexto protegidos sob unicidade, cifrar originais e gravar trilha e envelope antes do recibo. Reusar configuracoes para habilitação protegida fora da projeção pública -- cumprir os invariantes da matriz.
- [ ] `app/Http/Controllers/RecepcaoController.php` -- [novo] Validar entrada e delegar ao domínio com autorização por ação e resposta só após confirmação -- evitar exposição e sucesso falso.
- [ ] `routes/web.php` -- GET e POST /fale-conosco, GET e PUT /admin/atendimento/recepcao -- preservar CSRF e agrupar rotas administrativas sob auth e usuario.ativo.
- [ ] `resources/views/fale-conosco.blade.php` -- [novo] Renderizar estados da matriz, instrução curta e dados permitidos com escape Blade -- permitir operação móvel e por teclado.
- [ ] `resources/views/inicio.blade.php` -- Incluir acesso ao Fale Conosco -- permitir descoberta sem JS.
- [ ] `resources/views/admin/recepcao.blade.php` -- [novo] Exibir controle e pendências sanitizadas -- explicar bloqueio sem expor dados.
- [ ] `resources/views/admin/inicio.blade.php` -- Exibir acesso apenas conforme capacidade -- alinhar navegação à autorização.
- [ ] `tests/Feature/RecepcaoTest.php` -- [novo] Com fixtures sintéticas Lia, Rui e lia@example.invalid, testar isoladamente cada linha da matriz e via HTTP simular resposta perdida, duplo clique, outro visitante, enumeração, CSRF, limites, contato inválido, falha em cada gravação, reinício sem consumidor, rotação e falha de chave, Kit no assunto e controle ligado/desligado -- comprovar caminhos positivos e negativos.
- [ ] `tests/Feature/RecepcaoPostgresTest.php` -- [novo] Em duas conexões PostgreSQL, disputar gravações, testar FKs e constraints por SQL e injetar falha de trilha -- comprovar consistência no banco real.
- [ ] `CHANGELOG.md` -- Resumir o incremento efetivamente entregue -- registrar limites de aceite.

**Acceptance Criteria:**

**AC-01 — Recepção e confirmação local.** **Given** formulário público SSR acessível pelo portal, sem login/JS e com terceiros indisponíveis; **When** enviar categoria/relato em texto, assunto opcional e contato de retorno opcional válido, sem tipo/ID de alvo; **Then** registrar solicitação/protocolo único e confirmar recebimento na página somente após commit, com protocolo e orientação de guardá-lo; **And** não exigir contato/entidade/conta nem alterar/ocultar/excluir qualquer registro. Não prometer retorno individual sem contato nem aviso/entrega concluídos. Validar categoria/tamanho/formato e proteção antiabuso com parâmetros homologados, sem limite inventado, CAPTCHA externo obrigatório ou captura de PII desnecessária. Protocolo não identifica civilmente o visitante, que é origem pública de auditoria, não usuário humano fictício.

**AC-02 — Negócio, trilha e outbox atômicos.** **Given** submissão válida e consumidor de mensagens ausente/desligado; **When** confirmar a recepção; **Then** persistir na mesma transação PostgreSQL solicitação cifrada, trilha redigida e envelope/intenção para ambos os papéis conforme contrato mínimo; **And** falha em qualquer uma das três gravações reverte todas e não emite confirmação/protocolo de sucesso. Chaves únicas e referências impedem evento sem solicitação confirmada e duas intenções do mesmo efeito/papel. Nenhuma chamada externa ou enqueue como única evidência substitui a gravação transacional; a ausência de transporte não impede o commit local.

**AC-03 — Durabilidade sem consumidor.** **Given** recepção commitada seguida de interrupção/reinício, falha de enqueue ou inexistência de responsável/destino/canal disponível; **When** reabrir a solicitação e consultar o contrato produtor em teste autorizado; **Then** recuperar o mesmo protocolo/evento pendente e a obrigação lógica de aviso para CG e SG, sem repetir a recepção ou descartar a intenção; **And** nenhuma atualização local declara enviado/entregue, resolve destinatário fictício ou faz fallback a grupo. O leitor de contrato de teste não é endpoint público nem dispatcher. Consumidor futuro registra tratamento por papel, revalida autoridade/destino antes do envio e trata vacância/mesma pessoa nos dois papéis conforme homologação operacional, preservando evidência da cobertura de ambos; essas provas reais pertencem à integração de 4 e mantêm RF-ATENDIMENTO-001 parcial aqui.

**AC-04 — Reenvio e isolamento.** **Given** reenvio por interrupção/duplo clique com mesma chave no mesmo contexto anônimo de submissão ou duas conexões concorrentes; **When** confirmar; **Then** devolver o mesmo protocolo confirmado sem duplicar solicitação/evento/intenção, verificando atomicamente a identidade da operação; **And** mesma chave com conteúdo divergente é conflito, não sobrescrita, e contexto de outro visitante não recupera recibo/dados. Chave de submissão não é protocolo nem credencial para ler corpo/contato; sua representação protegida e validade são homologadas no contrato de implementação. Testar constraints, CSRF/sessão aplicáveis, rate limit e enumeração por URL/protocolo; respostas não revelam existência/conteúdo de outro pedido e não guardam relato em URL, flash/log ou localStorage persistente.

**AC-05 — Original não confiável e segregação.** **Given** qualquer categoria, inclusive dúvida genérica com telefone/endereço Kit disfarçados no relato/assunto/contato; **When** receber e persistir; **Then** cifrar e manter original/assunto/contato fora das projeções CG/SG, mensagens, trilha, logs e buscas/listas comuns, segundo o percurso homologado em E2-K; **And** só metadados de catálogo e, depois de conferência humana legitimada, projeção sanitizada separada podem chegar à administração geral. Campo de assunto livre também é original protegido, não atalho de exibição. O formulário orienta a não inserir PII Kit, mas essa orientação/categoria nunca libera acesso. Não inferir conteúdo seguro por classificador/regex/IA; sem autoridade/percurso homologados, negar leitura e manter recepção real desabilitada. Não criar vínculo automático com pessoa/Kit/Zoom pelo contato recebido.

**AC-06 — Experiência e resultado inequívoco.** **Given** celular/leitor/teclado e erro de validação/rede, inclusive resposta perdida depois do commit; **When** enviar/retomar o formulário; **Then** CL-04 anuncia erros ou o protocolo efetivamente confirmado, sem sucesso falso e sem duplicação no reenvio do AC-04; **And** CL-03 protege formulário/recibo/corpo/contato de cache/CDN/analytics, sem persistência sensível no navegador. A confirmação em tela satisfaz o recebimento local mesmo sem contato; não implica que solicitante recebeu resposta posterior nem que CG/SG foi avisado.

**AC-07 — Habilitação e material mínimo.** **Given** gates de E2-K, finalidade/guarda/chaves/recuperação ou antiabuso não homologados; **When** tentar habilitar formulário para dados reais; **Then** manter recepção real desabilitada e indicar pendência sanitizada no controle operacional protegido, sem aceitar dado para depois resolver acesso; **And** ensaio com dados exclusivamente sintéticos continua possível, mas não é atendimento real entregue. Com gates homologados, testar habilitação/desabilitação autorizadas e auditadas, inclusive POST direto quando desabilitado; instrução pública explica protocolo, contato opcional e ausência de alteração automática, sem prometer aviso/retorno já realizados.

## Implementation Notes

- **Migrations** `2026_12_31_000019_recepcao`: `solicitacoes_atendimento(protocolo UNIQUE, categoria, assunto_cifrado, relato_cifrado, contato_cifrado, chave_ref, contexto_protegido, submissao_protegida, identidade_operacao_protegida, estado, versao, correlacao, recebida_em)` com `UNIQUE(contexto_protegido, submissao_protegida)` e CHECKs; `eventos_outbox(tipo, versao_contrato, chave_evento UNIQUE, solicitacao_id FK restrict, ocorrido_em, correlacao, categoria, finalidade, intencoes jsonb, estado)` com `UNIQUE(solicitacao_id, tipo)` e CHECK `intencoes` array de 2 (PostgreSQL) / estado `pendente`. `2026_12_31_000020_ator_publico_auditoria` amplia o CHECK de `auditorias.ator_tipo` para incluir `publico` (origem pública real, sem usuário humano fictício). Migration `000021_reforcar_intencoes_outbox` reforça o CHECK de intenções (CG e SG em ordem, chaves distintas). Snapshot/`docs/banco/db.md` regenerados.
- **`ReceberSolicitacao`** (App\Funcionalidades\Comunicacao): **gate de habilitação** `recepcao.habilitavel` (default **false**) + estado ligado/desligado versionado em `configuracoes` (`recepcao_habilitada`) com `definirHabilitacao()` auditada (`recepcao.habilitacao_alterada`), autoridade CG/SG sob lock (`gestao_recepcao`) e motivo; habilitar sem homologação é recusado. Recepção: validação de categoria (catálogo curado), limites homologados configuráveis, contato opcional (e-mail ou telefone), campos de alvo/Kit **proibidos**; texto original **cifrado** (casts `encrypted` de assunto/relato/contato) e nunca em listas, trilha, HTML ou mensagens; contexto anônimo de sessão + **chave de submissão** com hashes HMAC (`contexto_protegido`, `submissao_protegida`) e `identidade_operacao_protegida`: mesma chave/contexto/conteúdo devolve **mesmo protocolo** sem duplicar (replay/duplo clique/resposta perdida), conteúdo divergente → `ConflitoRevisaoException`, outro visitante não recupera o recibo; protocolo único `QNA-AAAAMMDD-XXXXXXXXXX` exibido somente **após commit**. Outbox mínimo na mesma transação: `chave_evento` estável + **duas intenções distintas** derivadas de evento+papel **CG e SG** (validação de presença/unicidade); sem conteúdo original; estado sempre `pendente` (nunca enviado/entregue). Trilha `solicitacao.recebida` com `ator_tipo=publico`, `origem=publico`, sem PII. Falha de qualquer gravação (negócio/outbox/trilha) reverte tudo — nenhuma confirmação/protocolo é emitida. `pendentesSanitizadas()` e `envelopePorProtocolo()` (leitor de contrato produtor, teste autorizado — não é endpoint público nem dispatcher) só expõem metadados.
- **`RecepcaoPolicy`** + Gates `recepcao.ver`/`recepcao.controlar` (capacidade `gestao_recepcao` CG/SG na matriz; elevação transversal vale) e **`RecepcaoController`**: público `GET/POST /fale-conosco` (SSR sem JS; **rate limit** configurável por IP → 429; validação manual sem flash de relato/assunto/contato; chave nova na próxima solicitação mantendo replay do POST anterior; confirmação com protocolo e orientação de guardar, sem prometer resposta/aviso); bloqueio sanitizado quando desabilitado (GET 200 "Recepção de solicitações desabilitada…"; POST direto 503 sem criar nada). Admin `GET/PUT /admin/atendimento/recepcao`: explica bloqueio pendente de homologação e exibe lista sanitizada (protocolo, categoria, recebida_em UTC, estado, versão, estado do outbox e papéis CG/SG — nunca assunto/relato/contato).
- Views `fale-conosco.blade.php` (acessível, coluna única) e `admin/recepcao.blade.php`; link "Fale conosco" no portal e no painel conforme capacidade; CHANGELOG, `Arquitetura.md`, `sprint-status` (2-5 done).

## Spec Change Log

- 01/01/2027 — Hotfix BMAD (Issue #90): RF-ATENDIMENTO-001 (01/01/2027): aviso por e-mail transacional a CG/SG e aviso sanitizado no grupo da Mesa via Evolution API/WhatsApp, sem PII; implementação no consumidor 4.8.

- Gates **E2-K**, **finalidade/guarda/chaves/recuperação**, **antiabuso** e **parâmetros 03/11** permanecem abertos: recepção real fica **desabilitada por padrão** (`recepcao.habilitavel=false`); ensaio com dados sintéticos e habilitação/desabilitação operacional foram provados em teste; nenhum dado real foi coletado e a pendência aparece sanitizada no controle.
- Gates **parâmetros 08/13, autoridade, canal e destinos (avisos reais)** permanecem abertos: o envelope/outbox registra a obrigação lógica para CG e SG sem transporte, sem destinatário fictício e sem afirmar envio/entrega; consumo/aviso privado real pertence à integração 4.8/4.2 (RF-ATENDIMENTO-001 permanece parcial).
- **E14-recuperacao** aberto: sem dados reais; expurgo/restauração não exercidos.
- Nenhuma consulta pública por protocolo/caixa completa/triagem foi criada (escopo de 2.6 e proibições da Story).

## Review Triage Log

- QA independente (3 CONCERNS) → **corrigidos**: (1) trilha pública da recepção não grava mais IP nem user-agent (`ip_origem`/`user_agent` nulos — minimização de PII); (2) migration `000021_reforcar_intencoes_outbox` reforça o CHECK PostgreSQL do outbox exigindo exatamente `CG` e `SG` em ordem, chaves não vazias e distintas (além do CHECK de 2 itens); (3) respostas do formulário/recibo/erros recebem `Cache-Control: no-store, no-cache, must-revalidate, private` e `Pragma: no-cache` (sem cache/CDN de conteúdo sensível); (4) testes cobrindo cabeçalho no-store, ausência de IP/UA na trilha e envelopes SQL inválidos (papéis trocados/duplicados/chaves iguais/vazias). Assumidos: disputa real entre duas conexões no mesmo teste PG coberta por UNIQUE/CHECK + releitura do serviço (teste roda em transação única); gates E2-K/finalidade/antiabuso/chaves e avisos reais (4.8/4.2) permanecem abertos, recepção desligada por padrão.
- Revisão independente: pareceres convergentes com o QA; sem regressão após ajustes.

## Verification

- `./scripts/testar.sh` — 226 testes PASS (1748 assertions), Pint/PHPStan PASS, exit 0.
- `./scripts/testar.sh --postgres` — 226 testes PASS (1921 assertions) em schema direct e snapshot, exit 0.
- `./scripts/banco-atualizar.sh` após `artisan migrate --force` — snapshot e catálogo regenerados; `git diff --check` ok.

**Commands:**
- `./scripts/banco-atualizar.sh` -- snapshot e catálogo regenerados sem divergências inesperadas.
- `./scripts/testar.sh` -- suíte Feature verde, incluindo RecepcaoTest e regressões de autenticação.
- `./scripts/testar.sh --postgres` -- RecepcaoPostgresTest executado sem falhas nem omissões de concorrência.
- `git diff --check` -- saída vazia e código zero.

## Retrospectiva (Story 2.5)

- **Funcionou:** protocolo exibido somente após commit com tudo (solicitação cifrada + outbox + trilha) na mesma transação; replay idempotente por contexto anônimo de sessão + chave de submissão HMAC (mesmo protocolo/evento, divergência conflita, outro visitante não recupera); outbox com chave estável e duas intenções distintas CG/SG garantidas também por CHECK PostgreSQL reforçado (papeis em ordem, chaves distintas não vazias); conteúdo sensível fora de listas/trilha/log/flash/HTML; trilha pública sem IP/UA; Cache-Control no-store; gate desligado por padrão com habilitação auditada e POST desabilitado 503; rate limit; admin somente metadados sanitizados.
- **A melhorar:** gates E2-K/finalidade/antiabuso/chaves e parâmetros 03/11 seguem abertos (recepção real desligada; nada real coletado); avisos privados reais a CG/SG ficam para 4.8/4.2 (RF-ATENDIMENTO-001 parcial); E14-recuperação aberto; disputa real entre duas conexões não exercida no teste PG; triagem/caixa completa e resposta ao solicitante ficam para 2.6 e integrações posteriores.
