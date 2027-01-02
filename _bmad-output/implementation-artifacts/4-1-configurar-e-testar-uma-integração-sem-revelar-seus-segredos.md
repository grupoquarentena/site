---
title: 'Configurar e testar uma integração sem revelar seus segredos'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Falta garantir que eu possa manter conectividade institucional sem expor segredos ou acessar dados privados de outros serviços.

**Approach:** CG ou SG vigente precisa configurar endpoint, credencial protegida e estado de uma integração. Implementar ValidarIntegracao sob Policy explícita.

## Boundaries & Constraints

**Always:** [Story 4.1](../planning-artifacts/epics/epic-04.md#story-4-1). **Dependência direta:** 1.6 (gestão/autoria transitivas); root opcional só após 1.12. **RF:** RF-ADMINISTRACAO-005/008, parcela RF-AUTOMACOES-022. **RNF:** 01/03–05/09/15/17; **RB:** 05/17/18/23; **CA:** 23 parcial; **UX:** DR5/13–14/18–19/42/49/51–52. **Fatia:** uma integração inicial de saída homologada, configuração web/teste técnico sem mensagem de negócio; adaptadores adicionais pelos donos, não todos provedores de uma vez.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36).

Planejamento condicionado em backlog. Só 1.1 foi autorizada na Issue #36. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 4.1).

- CL-01 — Revalidar pessoa, conta, mandato, recurso e ação em HTTP, CLI e job. Root excepcional somente após 1.12 com motivo, modo, autoria e TTL.
- CL-02 — Comparar revisão atomicamente. Confirmar negócio, trilha redigida e intenção aplicável juntos. Registrar ator, origem, módulo, entidade/ID, ação, correlação, UTC, IP/agente disponíveis e motivo aplicável. Eventos próprios para negação, segurança e leitura sensível, sem recursão. Se auditoria obrigatória falhar, reverter ou negar leitura.
- CL-03 — Cifrar referências sensíveis, minimizar projeções, preservar versões e separar exclusão lógica de expurgo conforme política por classe decidida na #36.
- CL-04 — Mobile-first, coluna única, estados vazio/carregando/erro e sucesso só após commit. Instrução curta, foco, rótulos e erros anunciados.
- CL-05 — Efeito após commit com autoridade institucional, flag, versão, segredo e destino revalidados. Limitar tentativas, correlacionar e reconciliar incerteza sem retry cego.

Gate: allowlist, cofre e contrato vigente — permanece aberto (aplica-se antes de aceitar conexão real).

Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais, com prova de chaves, expurgo e restore isolado).

Gate: homologação operacional — permanece aberto (aplica-se antes de envio real, com contrato autenticado, canal, autoridade, contatos, consentimento, flags, parâmetros 03/08/13, worker, scheduler e locks comprovados).

**Never:** Criar usuário técnico fictício, expor conteúdo privado em log, cache, navegador persistente ou exportação comum, inferir entrega por HTTP 200 ou antecipar módulos privados e editor visual.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|---|---|---|---|
| Fluxo autorizado | endpoint permitido e chave sintética | testar conexão e mascarar retorno | Falha de trilha impede confirmação |
| Exceção | redirect para loopback ou rotação concorrente | bloquear conexão ou manter versão íntegra | Orientar sem expor dados |
| Acesso revogado | Mandato expirado | Negar sem efeito | Registrar evento próprio |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão pessoal e vínculo com pessoa.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Estrutura proposta abaixo.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de teste da fundação. Caminhos futuros propostos na execução.

| RF principal | Story / AC | Limite de aceite |
|---|---|---|
| RF-ADMINISTRACAO-005 | 4.1 AC-01–05 | Segredo protegido e estado de integração. |
| RF-ADMINISTRACAO-008 | 4.1 AC-01–05; 4.7 AC-01/04 | Configuração/teste auditados e root condicional. |
| RF-AUTOMACOES-022 | 4.1 AC-05; 4.2 AC-02; 4.7 AC-01–05 | Separação por ação/encargo, consumidores privados completam. |

## Tasks & Acceptance

**Execution:**

- [ ] `database/migrations/2026_12_30_000001_criar_integracoes.php` [novo] -- criar com id bigint PK, instantes timestamptz, NOT NULL nos obrigatórios e CHECK de domínio `configuracoes` (chave UNIQUE, valor jsonb sem segredo (endpoint, versão API, webhook, ativo), editavel_por, escopo, modificado_por FK, revisao), `credenciais_integracao` (provedor, segredo_ref, rotacionado_em, configuracao_id FK, versao, UNIQUE(configuracao_id,versao)) -- garantir integridade inclusive em concorrência.
- [ ] `app/Models/Configuracao.php` [novo] -- mapear configuracoes com casts tipados e atributos sensíveis ocultos -- restringir gravação e serialização.
- [ ] `app/Models/CredencialIntegracao.php` [novo] -- mapear credenciais_integracao com casts tipados e atributos sensíveis ocultos -- restringir gravação e serialização.
- [ ] `database/schema/pgsql-schema.sql` -- executar `./scripts/banco-atualizar.sh` e conferir também `docs/banco/db.md`. Harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se a decisão estrutural alterar o contrato -- manter snapshot e catálogo coerentes.
- [ ] `app/Policies/IntegracaoPolicy.php` [novo] -- verificar separadamente configurar, rotacionar, testar por dono, recurso e vigência via 1.6. Registrar Policy explicitamente em `app/Providers/AppServiceProvider.php` quando sem descoberta automática -- negar por padrão inclusive IDs adulterados.
- [ ] `app/Funcionalidades/Integracoes/ValidarIntegracao.php` [novo] -- testar conexão e mascarar retorno. Validar resolução a cada salto e comparar revisão antes de promover referência confirmada -- evitar efeitos indevidos.
- [ ] `routes/web.php` -- adicionar GET /admin/integracoes e POST /admin/integracoes/{acao} limitado às mutações listadas na Policy, com CSRF no grupo auth e usuario.ativo -- proteger entrada.
- [ ] `app/Http/Controllers/IntegracaoController.php` [novo] -- autorizar ação na Policy, validar escopo e devolver projeção mínima com no-store -- evitar vazamento.
- [ ] `resources/views/admin/integracoes.blade.php` [novo] -- usar layouts.base e apresentar estado autorizado de integracoes e orientação para redirect para loopback ou rotação concorrente -- distinguir pendência de sucesso.
- [ ] `tests/Feature/IntegracaoTest.php` [novo] -- usar pessoa e conta sintéticas, relógio fixo e provedor fake. Cobrir cada AC e matriz, inclusive redirect para loopback ou rotação concorrente, anônimo, outro encargo, expiração com scheduler parado, cache aquecido, revogação concorrente e falha de auditoria. No PostgreSQL usar duas conexões, verificar constraints, rollback e retomada após parada -- provar permissões e integridade.

**Acceptance Criteria:**

- **AC-01.** **Given** gestor com capacidade explícita de configurar integração; **When** manter URL/API/versão/webhook/parâmetros e referência de credencial/estado; **Then** validar contrato tipado e persistir mudança/trilha sem valores secretos, com segredo cifrado ou referência a secret protegido; **And** leitura/lista/edição nunca devolvem segredo existente em claro, HTML/JSON/flash/export/log. Campo vazio não apaga segredo por engano.
- **AC-02.** **Given** endpoint alterado ou teste solicitado; **When** validar/conectar pelo servidor; **Then** restringir esquema/hosts/portas/destinos segundo allowlist homologada, inclusive redirects/resolução de endereço e serviços privados explicitamente autorizados; **And** negar SSRF a metadados/loopback/outros serviços, sem tornar indiscriminadamente permitido todo host privado. Não aceitar URL arbitrária de visitante nem executável editável no painel.
- **AC-03.** **Given** credencial válida, inválida, revogada ou serviço fora; **When** executar teste técnico autorizado com timeout e resposta minimizada; **Then** mostrar sucesso/falha/indisponibilidade reais sem mensagem de negócio, registrar operador/correlação/teste sanitizado e não afirmar conectividade antes da resposta; **And** sem segredo/versão válida integração fica desabilitada para envio. Contrato do provedor vigente e credenciais/destinos reais são homologação futura, não presumida.
- **AC-04.** **Given** rotação/configuração concorrente ou resultado do cofre desconhecido; **When** confirmar; **Then** comparar versão/revalidar autoridade e manter versão anterior comprovadamente íntegra ou integração desabilitada, sem mistura de versões ou sucesso falso; **And** falha de trilha reverte metadados e impede usar segredo não confirmado, sem alegar transação distribuída com cofre. Testar chaves sintéticas/rotação/decifragem e recuperação antes de dados reais.
- **AC-05.** **Given** operador sem gestão, mandato expirado, payload de escopo financeiro/Kit ou URL/segredo manipulado; **When** configurar/testar; **Then** negar por Policy/evento próprio e CL-01/02; **And** gerir conectividade não permite consultar payload/dados privados, editar template ou disparar negócio sem capacidade separada. UI aplica CL-04 e mascara erros/segredos.

## Implementation Notes

- `credenciais_integracao.endpoint_confirmado` vincula a confirmação ao endpoint efetivamente testado; ativação exige a última versão confirmada para o endpoint atual. Teste 2xx exige JSON array e `Content-Type application/json` no `verify_path` autenticado (default `/instance/fetchInstances`); 401/403 desativa a integração e limpa a confirmação.
- Reconciliada a colisão de nome: `configuracoes` já é a tabela versionada de textos institucionais da Story 2.1; a configuração de conectividade foi criada em `integracoes` (chave única, endpoint https, versão API, webhook, parâmetros tipados, ativo, `editavel_por`, `escopo`, `modificado_por`, `revisao`) e credenciais versionadas em `credenciais_integracao` (`segredo_cifrado` com cast `encrypted`, `hidden`, nunca serializado; `confirmada_em` separa versão testada da pendente).
- `ValidarIntegracao`: validação de endpoint https com allowlist de hosts, resolução DNS injetável (`ResolverEnderecos`), bloqueio de loopback/metadados/faixas privadas sem autorização explícita (`servicos_privados_autorizados`), sem userinfo/query/fragment; teste técnico usa `Http` sem seguir redirect, headers `apikey`/`Authorization`, timeout configurável e resposta classificada sem corpo/segredo; trilha `integracao.testada` sanitizada; confirmação da credencial e trilha na mesma transação (falha de trilha reverte).
- Revisão otimista em `salvar` e `rotacionar`; rotação cria versão não confirmada e preserva a versão anterior confirmada; ativação exige endpoint + credencial confirmada e endpoint alterado precisa novo teste; campo de segredo em branco preserva credencial. `IntegracaoPolicy` exige `gestao_configuracao` (leitura para ver, gestão completa para configurar/rotacionar/testar) e nega por padrão.
- UI `admin.integracoes` com `Cache-Control: no-store`, estados explícitos e sem exibir segredo; link no painel.
- Testes `IntegracaoTest` (5 testes/81 assertions) e `IntegracaoPostgresTest` (constraints/duplicidade/lock concorrente com duas conexões).

## Spec Change Log

## Review Triage Log

- Revisão final Herdr (GPT-6.3-Astra low, rodada 3): `json_decode(..., false)` preserva objetos e só aceita lista JSON real (rejeita `{}`, `{"0":{}}`, objeto de erro com 200); callback de teste tipado corretamente.
- Revisão final Herdr (GPT-6.3-Astra low, rodada 2): contrato JSON exige lista (`array_is_list`) — objeto `{"ok":false}`/erro com 200 não confirma; `integracoes.teste_seq` versiona resultados de teste e rejeita resultado concorrente obsoleto sob lock; testes negativos adicionados.
- Revisão final Herdr (GPT-6.3-Astra low, rodada 1): achados procedentes corrigidos — confirmação vinculada ao endpoint testado (`credenciais_integracao.endpoint_confirmado`) e exigência de que a **última** versão esteja confirmada para ativação; resposta 2xx só confirma com `Content-Type` JSON e corpo JSON array (contrato autenticado `verify_path`); URL rejeitada não vai para old input (allowlist positiva de campos no flash); falha 401/403 limpa confirmação e desativa a integração. Testes adicionados para troca de endpoint, rotação rejeitada, 2xx HTML e ausência de URL sensível no flash.
- Revisão independente (16 modelos): achados recorrentes procedentes corrigidos — pinning falha fechado sem `CURLOPT_RESOLVE`/cURL, `verify_path` autenticado (default `/instance/fetchInstances`), revalidação de autoridade na transação final do teste, negativa auditada também na revalidação do serviço, rotação desativa integração ativa, IPv4 mapeado em IPv6 hexadecimal normalizado, porta privada exige `host:porta` (443 aceita host explícito).
- QA independente (carbon/neon/hydrogen): bloqueios procedentes corrigidos — pinning de IP validado com `CURLOPT_RESOLVE` e resolução única (anti-rebinding), bloqueio absoluto de loopback/link-local/metadados mesmo em serviço privado autorizado e allowlist específica de IPs privados (`ips_privados_autorizados`), exclusão de `segredo` de todo `withInput`, e negativa de acesso com falha de trilha retorna 503 sanitizado. MINOR de timeout por integração corrigido (`timeoutEfetivo` usa parâmetro validado com limite 1–30 s); verificação manual de acessibilidade mobile/zoom/teclado/leitor permanece pendente de validação humana, sem alegar execução.

## Verification

- Testes automatizados: `IntegracaoTest` 11 testes/142 assertions; `IntegracaoPostgresTest` 1/5 (constraints, unicidade, lock concorrente com duas conexões). Suíte completa: SQLite **311 passed (2697 assertions)**; PostgreSQL direct+snapshot **311 passed (2893 assertions)**; Pint/PHPStan OK; `git diff --check` vazio.
- Acessibilidade visual 360/375/768/1024/1440 px, zoom 200%, teclado/leitor: **não executada** (pendente de validação humana; UI segue padrão Blade/CL-04 existente).

**Commands:**

- `./scripts/testar.sh` — 5 testes de integração + suíte completa.
- `./scripts/testar.sh --postgres` — direct + snapshot.
- `./scripts/banco-atualizar.sh` (equivalente via stack) — snapshot e catálogo.

- `./scripts/banco-atualizar.sh` -- migrations aplicadas, snapshot e catálogo sincronizados.
- `./scripts/testar.sh` -- suíte Feature verde incluindo IntegracaoTest e negativas sem chamadas reais.
- `./scripts/testar.sh --postgres` -- duas conexões sem perda de revisão, duplicação ou commit parcial.
- `git diff --check` -- saída vazia e código zero.

Observar servidor leigo a 360/375/768/1024/1440 px e zoom 200%, teclado e leitor, contraste AA, movimento reduzido e ausência de rolagem horizontal essencial.

## Retrospectiva (Story 4.1)

- **Funcionou:** arquitetura de allowlist/pinning, segredo cifrado versionado, revisão otimista, trilha transacional e testes SQLite/PostgreSQL direct+snapshot; rodada de QA/revisão independente capturou SSRF/rebinding, flash de segredo, JSON semanticamente inválido e corrida de teste.
- **A melhorar:** manter validação de contrato JSON/lista e vínculo endpoint-credencial desde a primeira implementação; próxima Story reutiliza estes padrões.
- Review independente (correções #102): leitura de integrações registra evento redigido `integracao.listada` após autorização e nega com 503 se a trilha falhar.
