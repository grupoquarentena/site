# Histórico de alterações — Site do Grupo QuarenteNA

Histórico sintético do projeto. Registrar mudanças relevantes na versão corrente; detalhes e evidências permanecem nas Issues, PRs e commits. **Não** criar changelogs por Story.

## Não lançado — Implementação da plataforma v2 (Epic 1+)

- **Story 1.12 (#68):** elevação pessoal excepcional (root) em `/admin/contingencia` (elevar/sair/revogar) com `ElevarSessao`/`SessaoElevadaPolicy`: migration `sessoes_elevadas` (token de sessão pós-rotação, TTL/inatividade, versão de custódia/autenticação, motivo de encerramento; CHECKs) e `auditorias.sessao_elevada_id`; segunda autenticação (segredo institucional + MFA pessoal contra custódia ativa), limite de tentativas, revalidação em cada operação sem scheduler, encerramento por ttl/inatividade/saída/logout/reset/inativação/revogação, banner persistente no layout, trilha integral sob elevação e negações ordinárias preservadas sem elevação.
- **Story 1.11 (#66):** custódia da contingência (D7) via CLI `contingencia:preparar` + `PrepararCustodia`: migration `custodias` (vínculo à instalação homologada, versão, método MFA, verificador HMAC, estado, revisão; índice único parcial de ativa), gate D7 default off, elegíveis por lista, reautenticação por prompt oculto, fator/prova nunca expostos nem em argumentos/trilha, preparar/rotacionar/recuperar (prova independente; revoga material comprometido invalidando verificador)/prontidao, `CustodiaPolicy`, trilhas atômicas redigidas, `docs/operacao-contingencia.md`; prontidão/exigência D7 incluem TTL/inatividade/prova/ensaio e fatores reutilizados são rejeitados.
- **Story 1.10 (#64):** consulta da trilha institucional em `/admin/trilha` (filtros D2/ator/origem/entidade/ação/correlação, pagina redigida por finalidade, detalhe auditado como leitura sensível sem cascata), `AuditoriaPolicy` (CG/SG), negativa sanitizada; **append-only real no PostgreSQL** (trigger bloqueia UPDATE/DELETE/TRUNCATE, inclusive SQL direto) e sem rotas de mutação; contratos `RetificarRegistro` (motivo obrigatório, atômico) e `DescarteAutorizado` (classe homologada, evidência sem PII); regressão de cobertura de eventos.
- **Story 1.9 (#62):** delegações excepcionais em `/admin/delegacoes` (conceder/revogar) com gate D6 (desabilitado por padrão, allowlist positiva), catálogo fechado de capacidades, barreiras para tesouraria/kit/root, sem autodelegação/subdelegação, prazo civil D2, revogação versionada e `Capacidades::podePorDelegacao` integrada às Policies (conta/pessoa ativa, concedente CG/SG vigente, fontes legítimas preservadas), escopo fechado `leitura` aplicado nas Policies de leitura (escrita delegada depende de D6) e motivo redigido na listagem.
- **Story 1.8 (#60):** manutenção de mandatos em `/admin/manutencao` (regras, confirmações D5, executar, cancelar, reprocessar) com `ConciliarMandatos` + job agendado: conclusão de vencidos por término (D2) com ator `job` sem usuário fictício, confirmação institucional vinculada à designação/versão da regra, autoridade homologada distinta do registrador, aplicação idempotente sob lock, obsoletas canceladas sem efeito, rollback em falha de trilha, recuperação sem dispatch, índice único parcial de efeito aplicado.
- **Story 1.7 (#58):** encerramento de mandatos em `/admin/encerramentos/{designacao}` (concluido/entregue/destituido) com motivo/ciência obrigatórios, conclusão só após o fim previsto (D2), entrega/destituição com revogação imediata e `efetivo_em`/`registrado_em` separados, destituição atrás do gate D5 (default off) com fundamento restrito, repetição idempotente, Policy CG/SG e trilha `mandato.encerrado`; PATCH de designações não transita mais estado.
- **Story 1.6 (#56):** designações versionadas em `/admin/designacoes` (GET/POST/PATCH + `/vagas`) com vigência civil D2, motivo/referência obrigatórios, revisão sob lock, autoridade revalidada (`FOR UPDATE`), sobreposição negada (D4), substituição explícita via `substitui_id`, encerramento antecipado preservando período na trilha, vagas derivadas sem linha VAGO, matriz normativa de capacidades por código (`Capacidades::MATRIZ`) e Policy CG/SG; encerramento antecipado preserva o término previsto com `encerrada_em` próprio.
- **Story 1.5 (#54):** catálogo institucional de encargos versionado (seis cargos da Mesa + função única de moderação) com responsabilidades, duração civil D2 (quantidade + unidade `mes`/`ano`), decisão registrada, revisão otimista e autoridade revalidada sob lock; `/admin/encargos` (GET/POST/PATCH) com CSRF, negativa sanitizada e trilha redigida; inativação de encargo em uso negada; `Arquitetura.md` §6.4 harmonizado.
- **Story 1.4 (#52):** recuperação administrativa de senha em `/admin/recuperacao/{usuario}` (Policy CG/SG vigente revalidada sob lock, gate D3 default-off, motivo/destinatário confirmado, senha 12+/≤72 bytes diferente da atual, revisão otimista, troca de hash + invalidação de sessões/`remember_token`/`password_reset_tokens`, autorredefinição encerra a sessão, trilha sem segredos, negativa sanitizada).
- **Story 1.3 (#50):** gestão de contas pessoais em `/admin/contas` — criação vinculada sem poderes (senha 12+/≤72 bytes, e-mail case-insensitive, trilha sem credenciais) atrás do gate D3 (default indisponível), ativar/desativar com motivo, revisão sob lock e invalidação de sessões (`versao_autenticacao`/`remember_token`), Policy CG/SG revalidada com designações sob `FOR UPDATE`, negativa sanitizada e e-mail mascarado na lista.
- **Story 1.2 (#48):** busca normalizada de pessoas sem expor contatos; cadastro sem login com confirmação de busca emitida pelo servidor (token vinculado a termo/lista/operador), revisão otimista sob lock, inativação com motivo e confirmação de perda (própria pessoa/última autoridade CG/SG), invalidação de sessões por `versao_autenticacao`/`remember_token` com middleware fail-closed, Policy CG/SG revalidada na transação, leitura de contato auditada sem valores (falha → 503), contatos cifrados e `notas_restritas` proibida no payload.
- **Story 1.1 (#46):** implementa `mesa:inicializar` (prova independente Ed25519 D1, reautenticação por senha oculta + token de uso único, Policy, confirmação), tabelas `encargos`, `designacoes_servico`, `auditorias` (append-only) e `inicializacoes` com CHECKs/UNIQUEs e triggers anti-mutação; estado da instalação fora do PostgreSQL com HMAC; D2 (`Vigencia`/`UtcDatetime`); trilha de login/logout; fechamento de `usuario:criar` após o consumo e lock global.
- Testes: 63 SQLite (3 skip) e 66 PostgreSQL; Pint/PHPStan PASS; snapshot e `docs/banco/db.md` regenerados. QA e revisão independentes (gemini-web2api-go + herdr GPT-6.3-Astra) triados no Review Triage Log da Story (riscos residuais registrados: proteção DDL/owner e independência do aprovador).

## Não lançado — Identidade visual: logo oficial e preservação dos CDR (Issue #30)

- **Decisão (30/12/2026, Issue #30):** a logo oficial do Grupo QuarenteNA é a **variante amarela** (`Logo do QuarenteNA final amarelo.cdr`), padrão aprovado em reunião de serviço desde 2020 — preservar a identidade oficial original, sem mudanças. As variantes `azul e branco` e `final BA` e as conversões/raster não são aprovadas para uso.
- Os três CDR originais foram versionados em `assets/brand/source/` no commit `8e806b9` (branch `docs/issue-30-logo-oficial`) e removidos do estado atual no commit seguinte; recuperar por `git show 8e806b9:"assets/brand/source/<arquivo>"` — o commit está preservado pela tag **`acervo/marca-cdr`**. Referência registrada em `UX-Design.md` §3, `epics.md` e Issue #30.
- Versionados em `assets/brand/` (Issue #30): `logo-oficial-old.png` (prévia oficial do CDR, 256×181 — histórico), `logo-oficial-old.svg` (conversão bruta do CDR pelo tracedraw-cli — histórico) e `logo.svg` (logo oficial homologada em 30/12/2026, ex-`logo-oficial-new.svg`: letreiro em curvas com placa/halo e rabicho, IDs únicos, viewBox 272×218 mm com margem; ainda híbrido por conter 3 bitmaps do CDR).
- Logo homologada em 30/12/2026 (decisão: **SVG híbrido aceito** — 3 bitmaps do CDR; limitação registrada) e integrada ao app: `public/img/logo.svg`, `public/img/logo-512.png`, `public/img/og-image.png` (1200×630) e pacote de favicons em `public/` (gerado com `favicongen`: `favicon.ico`, PNG 16–512, `apple-touch-icon.png`, `icon-maskable-512.png`, `site.webmanifest`); `<head>`/header/rodapé em `resources/views/layouts/base.blade.php` e `public/css/site.css`; PNGs 2048→16 em `tmp/marca/final/png/` (não versionados).

## Não lançado — Arquivos de Story e contexto de implementação (Issue #43)

- Gerados os 101 arquivos de Story (`_bmad-output/implementation-artifacts/<story_key>.md`) e os 15 `epic-N-context.md` a partir dos detalhes canônicos `epics/epic-01..15.md` com o codex `gpt-6.3-astra` (low): formato `spec-template` (`route: dispatch`, Intent/Boundaries/I-O/Code Map/Tasks & Acceptance com todos os ACs canônicos/Verification/Implementation Notes), endereço `app/Funcionalidades/` + `app/Models/`, `./scripts/banco-atualizar.sh` + `docs/banco/db.md`, compatibilidade com `phpunit.xml`; decisões D1/D2 e política por classe da #36 refletidas e gates abertos preservados.
- Revisão independente: agy `gemini-4-carbon-low` nos Epics 1–6 (CONCERNS, sem BLOCKER) e fallback agy `claude-sonnet-5-5-low` nos Epics 7–15 (quota Gemini esgotada; PASS/CONCERNS, sem BLOCKER); achados de detalhe registrados na #43.
- `sprint-status.yaml` regenerado: 101 Stories em `ready-for-dev`, 15 Epics em `backlog`, 15 retrospectivas em `optional`; `sprint_plan.py validate` PASS. `ready-for-dev` é rastreamento documental; a autorização de implementação segue restrita à Story 1.1 (#36).

## Não lançado — Readiness, política por classe e sprint (Issue #36)

- Registradas a política de dados por classe e as decisões D1/D2 do primeiro incremento (gates futuros permanecem nos consumidores indicados); Zoom com default 365 dias, configurável por CG/SG.
- Aceito o parecer de readiness CONCERNS e validado o tracking `_bmad-output/implementation-artifacts/sprint-status.yaml` (15 Epics e 101 Stories em backlog, 15 retrospectivas em optional; `validate` PASS; 32 warnings de headings auxiliares classificados).
- Autorizada a implementação sintética da Story 1.1 do Epic 1 em branch própria com PR para `dev` e revisão independente; demais Stories permanecem backlog; sem deploy nem operação real.

## Não lançado — Migração do ambiente para o node hermes (Issue #36)

- Runtime revalidado no node hermes (Linux) a partir do clone canônico `~/github/grupoquarentena/site` em `dev`: imagem de desenvolvimento construída, PostgreSQL 17 e volumes criados (`--inicializar`), `testar.sh` e `testar.sh --postgres` com 32 testes aprovados em ambas as bases e MCP do Laravel Boost respondendo (10 ferramentas).
- `instalar.sh --preparar` interrompe em `composer audit --locked` por avisos publicados após o lockfile (novembro/dezembro de 2026, 16 pacotes); lockfile não alterado — correção feita na Issue #40. A APP_KEY inicial foi gerada pelo comando equivalente do script.
- GitHub Pages legacy (`main:/`) desativado em 30/12/2026 pela conta administradora do repositório (origem do branch definida como `None`): a API `repos/grupoquarentena/site/pages` e a URL pública retornam 404; a promoção #38 fica destravada. A tentativa anterior via API, com a conta `cirinho` (permissão de escrita), havia retornado 404 por falta de administração.
- Documentação de continuidade atualizada (README e Issue #36) para o node hermes; limpeza das branches obsoletas `chore/issue-33-fundacao-laravel` e `bmad/issue-35-epics-stories-sprint` (local e remota) e dos worktrees órfãos do nó Windows; `opencode.json` local criado com o MCP `laravel-boost`.

## Não lançado — Atualização de dependências do Composer (Issue #40)

- `composer update` no container alterou 67 entradas do lockfile (62 pacotes atualizados, 3 adicionados e 2 removidos; Laravel 13.38→13.50, Symfony 8.1→8.2, Guzzle 8.3→8.9, PHPUnit 12.5.40→12.5.52, Boost 2.10.3→2.11.2, entre outros) e zerou o `composer audit --locked`, que falhava por 16 pacotes com avisos publicados após o lock de outubro/2026.
- Gates locais reexecutados com o novo lock: `testar.sh` (SQLite, 32 testes/103 asserções) e `testar.sh --postgres` (32 testes/104 asserções) aprovados.

## Não lançado — Planejamento pós-fundação (Issue #35)

- Encerrada a elaboração documental: responsável aprovou os Epics 6–15 em 24/10/2026, totalizando 15 Epics/101 Stories/483 AC/236 RF com planejamento condicionado. Conciliados PRD/Arquitetura e avisos vigentes, sem alterar corpos das Stories; validação formal permanece CONCERNS/draft pelos gates abertos, sem sprint, build, runtime homologado ou deploy. Integração por PR para dev e promoção específica para main autorizadas separadamente, sem mudança permanente da governança.

- Conferência cruzada final de 24/10/2026: conciliado o estado dos Epics 6–15 já detalhados, mas sem aceite humano, entre índice, Arquitetura e governança B; ressalvada a publicação de nome mínimo/opt-out no resumo, sem autorizar exposição de Zoom/Kit/contatos. Preservados integralmente os 101 corpos de Story, 483 AC, 236 RF e as aprovações condicionadas dos Epics 1–5. Esta conferência externa não executou o BMAD/Boost instalado nem revalidou o runtime; revisão humana continua pendente.
- Auditados os 15 Epics com revisores independentes e revalidação focal/global; corrigidas matrizes, cobertura funcional, dependências incrementais, privacidade e recuperação, preservando 101 Stories/483 AC/236 RF e o aceite condicionado de 1–5. Epics 6–15 aguardam aprovação humana; passo 03 mantido, sem sprint/build ou homologação de runtime.
- Restaurado o preflight B: normalização mecânica dos dez detalhes novos, proteção de finalização por elaboração/revisão/aprovações e fixture YAML seletiva, com regressões documentais positivas/negativas; pacote BMAD distribuído preservado.
- Harmonizada a estrutura B: índice global e detalhes por Epic, overrides de equipe por fatos persistentes, adaptador local explícito `quarentena-backlog` e regressões documentais somente leitura. BMAD distribuído preservado; sem novas Stories reais, sprint ou implementação, com compatibilidade nativa e adaptação local distinguidas.
- Iniciada a extração rastreável de requisitos em `epics.md`: 236 RF/22 famílias, 18 RNFs, 23 regras e 38 casos de aceite, com contratos UX e distinção entre baseline e trabalho futuro; decomposição e aprovação ainda pendentes.
- Confirmado o inventário pelo responsável e apresentada proposta de 15 Epics por resultado funcional, com mapa individual dos 236 RF, dependências e contratos transversais; estrutura aguarda aprovação, sem Stories ou sprint planning.
- Revisada a proposta após avaliação humana: atendimento antecipado ao Epic 2, pré-preenchimento local coordenado por 5, editor básico em 12 e recuperação inicial em 14 desde a baseline; dependências por capacidade substituem barreiras de conclusão de módulos inteiros, sem antecipar aceite integral dos RFs.
- Aprovada definitivamente a revisão 2 dos 15 Epics pelo responsável; iniciado o passo 03 pelo Epic 1, com alcance de auditoria e autorização da primeira designação em discussão antes de finalizar a primeira Story. Nenhuma Story foi marcada implementada ou homologada.
- Aprovadas as diretrizes de auditoria não recursiva/atômica e bootstrap CLI inaugural pessoal com autorização institucional independente, consumo permanente e concorrência PostgreSQL; conciliados PRD/Arquitetura preservando IDs. A Story 1.1 e seu mecanismo de prova continuam sujeitos a aprovação específica, sem execução em produção.
- Conciliadas referências temporais do Brief, PRD e Arquitetura com a fundação integrada pela #33 / PR #34, sem declarar os módulos de negócio implementados nem reexecutar seus testes históricos.
- Registradas dependências operacionais, identidade visual #30 e validação futura do checkout Windows/WSL escolhido, sem alterar código funcional ou infraestrutura.
- Consolidadas e revisadas documentalmente as 39 propostas dos Epics 1–5 (235 AC/103 RF principais), com correções de estados, autorização, PII, persistência e eventos; preservados os 15 Epics/236 RF, gates humanos e passo 03 em draft, sem aprovação de Stories, testes de runtime ou sprint.

## Não lançado — Fundação Laravel (Issue #33)

- Gerado e validado o lockfile real no Docker: Laravel 13.38.0, PHP 8.5 e Boost 2.10.3 apenas em desenvolvimento; auditoria Composer sem avisos de vulnerabilidade.
- Corrigidos build do PHP 8.5 (OPcache integrado), bootstrap de proxies, tipagem das relações e isolamento do cache Larastan na verificação Pint.
- Homologados SQLite e PostgreSQL 17, login case-insensitive, constraints de identidade, HTTP com CSRF e persistência de sessão após restart.
- Adicionado ambiente `.env.dev` por link local protegido, integração MCP OpenCode v2/WSL e stack de homologação interna isolada no CIRO, sem portas ou redes públicas.
- Gerados snapshot e catálogo reais; incluídos histórico técnico de migrations e cliente PostgreSQL 17 para restauração Laravel, também na CI.
- Configurado o repositório oficial PGDG com assinatura na CI descartável após falha real de disponibilidade do cliente PostgreSQL 17 no Ubuntu do runner.
- Preparado `.env` descartável e restrito na CI para eliminar warnings reais do Dotenv; PHPUnit configurado para falhar em todos os issues, sem suprimi-los.
- Endurecidos os gates após review independente: preflight antes de migrations destrutivas, cache de testes isolado (validado com sentinela persistente), variantes PostgreSQL direta/snapshot, credenciais dotenv citadas, CSRF negativo e limite bcrypt em bytes; PHPUnit falha também em warnings/risky.
- Preparada a aplicação mínima Laravel 13 / PHP 8.5 / PostgreSQL 17, com Docker Compose, configuração inicial do Swarm, testes e CI.
- Introduzido o vínculo obrigatório `usuarios.pessoa_id` com `pessoas`, permitindo pessoas sem conta; sem cadastro público ou permissões comerciais.
- Integrados os pontos de entrada do Laravel Boost; instalação BMAD já existente preservada.
- Auditoria estática independente inicial e revisão de scripts, identidade, segurança, ambiente e documentação; evidências da homologação técnica e do review final permanecem na Issue/PR, sujeitos ao aceite humano.
- Documentação técnica conciliada com o planejamento aprovado, sem multiplicar artefatos.

## 2026-10-20 — Planejamento homologado e governança Git

- Homologados e versionados os cinco documentos canônicos: `QuarenteNA.md` (inventário histórico), `ProductBrief.md`, `PRD.md`, `UX-Design.md` e `Arquitetura.md` (`c7ca269`).
- Aprovadas as regras em `docs/git-workflow-bmad.md`, com `AGENTS.md`, README e templates de Issue/PR (`c55a1cc`).
- Definido o trabalho em branches derivadas de `dev`, com Issue, revisão independente, testes, PR, aprovação humana e squash; `main` continua padrão e estável.

## 2026-10-18 — Preservação do legado e preparação do planejamento

- Preservado o rascunho de 2025 em `legado/rascunho-2025`, com referência histórica `site-2025-rascunho`.
- Preservado o MVP anterior de 2026 em `legado/site-2026`, com referência histórica `site-2026-legado` (não implantado em produção).
- Separados os históricos legados do desenvolvimento do novo site, preservando `main` e estabelecendo `dev` como linha de integração.
- Preparada a base do BMAD e OpenCode para o planejamento da plataforma v2.

> Datas e referências identificam marcos de desenvolvimento, não releases ou implantações do novo Laravel. Não reescrever entradas históricas; acrescentar notas concisas por alteração relevante.
