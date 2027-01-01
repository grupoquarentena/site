---
title: 'Enviar uma mensagem autorizada com resultado rastreável e falhas seguras'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Falta garantir que os avisos possam funcionar sem duplicação acidental ou exposição de dados.

**Approach:** responsável autorizado por uma comunicação institucional precisa enviar uma mensagem mínima a destino permitido e acompanhar seu resultado. Implementar EnviarMensagem sob Policy explícita.

## Boundaries & Constraints

**Always:** [Story 4.2](../planning-artifacts/epics/epic-04.md#story-4-2). **Dependências diretas:** 4.1 e 1.6. **RF:** RF-WHATSAPP-009/010; parcelas RF-AUTOMACOES-011/018/022. **RNF:** 01/03–05/08–10/15/17; **RB:** 05/07/09/17/23; **CA:** 23/25 parciais; **UX:** DR13/18–19/42–44/49/51–52. **Fatia:** transporte inicial Evolution autenticado, destino autorizado, modelo mínimo fixo/versionado de teste institucional sanitizado e ação manual restrita para comprovar entrega técnica; outbox/worker mínimo com estados/falhas. 4.3 ampliará edição de modelos, sem bloquear esse primeiro envio. Nenhum parser/webhook de comandos ou engine visual.

Planejamento condicionado em backlog. Só 1.1 foi autorizada na Issue #36. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 4.2).

- CL-01 — Revalidar pessoa, conta, mandato, recurso e ação em HTTP, CLI e job. Root excepcional somente após 1.12 com motivo, modo, autoria e TTL.
- CL-02 — Comparar revisão atomicamente. Confirmar negócio, trilha redigida e intenção aplicável juntos. Registrar ator, origem, módulo, entidade/ID, ação, correlação, UTC, IP/agente disponíveis e motivo aplicável. Eventos próprios para negação, segurança e leitura sensível, sem recursão. Se auditoria obrigatória falhar, reverter ou negar leitura.
- CL-03 — Cifrar referências sensíveis, minimizar projeções, preservar versões e separar exclusão lógica de expurgo conforme política por classe decidida na #36.
- CL-04 — Mobile-first, coluna única, estados vazio/carregando/erro e sucesso só após commit. Instrução curta, foco, rótulos e erros anunciados.
- CL-05 — Efeito após commit com autoridade institucional, flag, versão, segredo e destino revalidados. Limitar tentativas, correlacionar e reconciliar incerteza sem retry cego.

Gate: parâmetros 03/08/13, limites e retry Evolution — permanece aberto (aplica-se antes de habilitar transporte).

Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais, com prova de chaves, expurgo e restore isolado).

Gate: homologação operacional — permanece aberto (aplica-se antes de envio real, com contrato autenticado, canal, autoridade, contatos, consentimento, flags, parâmetros 03/08/13, worker, scheduler e locks comprovados).

**Never:** Criar usuário técnico fictício, expor conteúdo privado em log, cache, navegador persistente ou exportação comum, inferir entrega por HTTP 200 ou antecipar módulos privados e editor visual.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|---|---|---|---|
| Fluxo autorizado | grupo de serviço ativo e modelo fixo v1 | gravar intenção única e despachar após commit | Falha de trilha impede confirmação |
| Exceção | timeout após aceite possível | marcar desconhecido e reconciliar | Orientar sem expor dados |
| Acesso revogado | Mandato expirado | Negar sem efeito | Registrar evento próprio |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão pessoal e vínculo com pessoa.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Estrutura proposta abaixo.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de teste da fundação. Caminhos futuros propostos na execução.

| RF principal | Story / AC | Limite de aceite |
|---|---|---|
| RF-SERVIDORES-011 | 4.4 AC-02/03/05; 4.2 AC-02/05 | Privado autorizado, grupo sem contato; revalidar desligamento. |
| RF-WHATSAPP-009 | 4.2 AC-01/03/04; 4.6 AC-01/02 | Log mínimo de envios, não corpo integral. |
| RF-WHATSAPP-010 | 4.2 AC-03/04; 4.6 AC-03 | Rate limit, falha/retry/incerteza explícitos. |
| RF-AUTOMACOES-011 | 4.2 AC-01–05; 4.4 AC-02; 4.7 AC-01/02 | Mensagens individuais/grupo autorizadas, consentimento/limites/histórico. |
| RF-AUTOMACOES-022 | 4.1 AC-05; 4.2 AC-02; 4.7 AC-01–05 | Separação por ação/encargo, consumidores privados completam. |

## Tasks & Acceptance

**Execution:**

- [ ] `database/migrations/2026_12_30_000002_criar_mensagens.php` [novo] -- criar com id bigint PK, instantes timestamptz, NOT NULL nos obrigatórios e CHECK de domínio `grupos_mensagem` (nome, identificador_cipher, identificador_hash, finalidade, ativo), `mensagens_saida` (grupo_id FK opcional, destinatario_ref protegida, modelo_chave, modelo_versao, dono_modulo, origem, correlacao, status, chave_idempotencia UNIQUE, externo_id, tentativas, agendada_em, atualizado_em, rotina_id FK opcional, origem_versao, evento_id, papel), `rotinas_programadas` (chave UNIQUE, ativo default false, agenda jsonb, dono_modulo, proxima_execucao, versao, modelo_chave, destino_ref protegida), `execucoes_rotinas` (rotina, iniciada_em, terminada_em, status, correlacao, erro_redigido, heartbeat_em). Usar mensagens_saida como outbox específica, reservar rotina para a ação institucional com flag e registrar execução do transporte. Vincular evento_id e papel somente ao consumir envelope existente, sem criar atendimento -- garantir integridade inclusive em concorrência.
- [ ] `app/Models/GrupoMensagem.php` [novo] -- mapear grupos_mensagem com casts tipados e atributos sensíveis ocultos -- restringir gravação e serialização.
- [ ] `app/Models/MensagemSaida.php` [novo] -- mapear mensagens_saida com casts tipados e atributos sensíveis ocultos -- restringir gravação e serialização.
- [ ] `app/Models/RotinaProgramada.php` [novo] -- mapear rotinas_programadas com casts tipados e atributos sensíveis ocultos -- restringir gravação e serialização.
- [ ] `app/Models/ExecucaoRotina.php` [novo] -- mapear execucoes_rotinas com casts tipados e atributos sensíveis ocultos -- restringir gravação e serialização.
- [ ] `database/schema/pgsql-schema.sql` -- executar `./scripts/banco-atualizar.sh` e conferir também `docs/banco/db.md`. Harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se a decisão estrutural alterar o contrato -- manter snapshot e catálogo coerentes.
- [ ] `app/Policies/MensagemSaidaPolicy.php` [novo] -- verificar separadamente enviar, consultar por dono, recurso e vigência via 1.6. Registrar Policy explicitamente em `app/Providers/AppServiceProvider.php` quando sem descoberta automática -- negar por padrão inclusive IDs adulterados.
- [ ] `app/Funcionalidades/Comunicacao/EnviarMensagem.php` [novo] -- gravar intenção única e despachar após commit. Usar chave estável por consequência e destino. Revalidar consentimento e flag antes do adaptador. Persistir tentativas redigidas na trilha -- evitar efeitos indevidos.
- [ ] `app/Funcionalidades/Integracoes/Evolution.php` [novo] -- usar referência validada em 4.1 com timeout, limite, backoff e circuit breaker -- classificar resposta sem registrar payload.
- [ ] `app/Jobs/EnviarMensagem.php` [novo] -- receber só ID após commit, reclamar intenção atomicamente e chamar EnviarMensagem -- conter replay e falha entre envio e confirmação.
- [ ] `app/Console/Commands/EnviarMensagem.php` [novo] -- registrar comando `comunicacao:mensagens` em `routes/console.php` para varrer intenções elegíveis e enfileirar IDs após commit -- retomar com lock e revalidação institucional.
- [ ] `routes/web.php` -- adicionar GET /admin/mensagens e POST /admin/mensagens/{acao} limitado às mutações listadas na Policy, com CSRF no grupo auth e usuario.ativo -- proteger entrada.
- [ ] `app/Http/Controllers/MensagemSaidaController.php` [novo] -- autorizar ação na Policy, validar escopo e devolver projeção mínima com no-store -- evitar vazamento.
- [ ] `resources/views/admin/mensagens.blade.php` [novo] -- usar layouts.base e apresentar estado autorizado de mensagens e orientação para timeout após aceite possível -- distinguir pendência de sucesso.
- [ ] `tests/Feature/MensagemSaidaTest.php` [novo] -- usar pessoa e conta sintéticas, relógio fixo e provedor fake. Cobrir cada AC e matriz, inclusive timeout após aceite possível, anônimo, outro encargo, expiração com scheduler parado, cache aquecido, revogação concorrente e falha de auditoria. No PostgreSQL usar duas conexões, verificar constraints, rollback e retomada após parada -- provar permissões e integridade.

**Acceptance Criteria:**

- **AC-01.** **Given** integração homologada ativa, dono/capacidade de envio e destino/canal autorizados; **When** confirmar uma mensagem institucional mínima pela ação protegida; **Then** persistir intenção/outbox mínima e trilha na mesma transação com chave única de efeito, dono, origem e correlação; **And** worker só chama provedor após commit, sem contato/corpo privado desnecessários no job/log. Rota de teste não aceita texto/destino livre para contornar sanitização/permissão.
- **AC-02.** **Given** intenção pendente e edição/revogação/desativação do remetente, rotina, integração ou destino antes do disparo; **When** worker revalidar; **Then** negar/suspender efeito inelegível, aplicar versão/autoridade de origem e destino válidos e flag persistida; **And** teste de permissão separa editar URL/segredo/template de enviar, não usa usuario fictício para job. Comunicações automáticas usam autorização institucional da rotina vigente, não prolongam poder de um usuário expirado por snapshot de sessão.
- **AC-03.** **Given** timeout, 429, erro transitório/permanente ou reinício após envio antes do registro da resposta; **When** processar/retomar; **Then** registrar falha/pendência/resultado desconhecido com rate limit, backoff e política de retry homologados; **And** deduplicar efeito no PostgreSQL entre dois workers/replays. Quando provedor não garantir dedup/consulta do resultado, incerteza exige reconciliação/intervenção sem retry cego ou promessa de exactly-once externo; erro permanente não roda indefinidamente.
- **AC-04.** **Given** resposta do provedor; **When** registrar resultado; **Then** distinguir aceitação técnica de entrega confirmada quando houver suporte real, com ID externo mínimo e estado/instantes/tentativas/correlação; **And** logs de envio automatizado não guardam mensagem integral, segredo ou contato em claro, sucesso técnico não afirma leitura/recebimento humano. Falha externa nunca reverte negócio de origem já confirmado.
- **AC-05.** **Given** destinatário privado de servidor autorizado ou grupo permitido; **When** enviar/testar; **Then** exigir autorização/consentimento aplicável e manter grupo sem contatos pessoais/PII Kit/identidade Zoom, com negativos de destino indevido/mandato expirado/ID manipulado; **And** CL-04 mostra pendência/falha/sucesso com instrução de intervenção, sem expor dado privado na lista. Parâmetros 03/08/13, worker/locks/contrato real precedem habilitação.

## Implementation Notes

- Migration `2027_01_02_000026_criar_mensagens`: `grupos_mensagem` (identificador cifrado/hidden + hash HMAC), `mensagens_saida` (outbox com chave idempotente única, estados CHECK, contexto cifrado, vínculo opcional a rotina/evento/papel), `rotinas_programadas` e `execucoes_rotinas`; timestamps UTC com `UtcDatetime`.
- `EnviarMensagem`: autoriza destino (sem expor identificador), registra intenção + trilha na mesma transação com modelo fixo `teste_institucional_v1`, sem texto/destino livre na rota; job `App\Jobs\EnviarMensagem` carrega só ID e é enfileirado após commit; claim atômico, revalidação de flag/integração/credencial/destino/modelo/autoridade do remetente ou rotina, rate limit por minuto, circuit breaker, backoff configurável, estados `pendente/processando/aceito_tecnico/falha/desconhecido/suspenso`; timeout/queda após possível aceite vira `desconhecido` sem retry cego; reinício antigo em `processando` vira `desconhecido`; reprocessamento só de `falha`, reaproveitando a mesma intenção/chave.
- `Evolution`: adaptador autenticado com endpoint validado/pinning, sem log de payload/contato, contrato JSON e ID externo mínimo; aceite técnico não afirma entrega humana. `MensagemSaidaPolicy` usa `gestao_comunicacao` (CG/SG; nova capacidade na matriz) separada de `gestao_configuracao`; controller/view no-store com allowlist positiva de old input e negativa auditada com 503 em falha de trilha.
- Testes `MensagemSaidaTest` (9/80) e `MensagemSaidaPostgresTest` (constraints de status/origem/papel/idempotência).

## Spec Change Log

- 01/01/2027 — Hotfix BMAD (Issue #90): a Story 4.2 permanece transporte Evolution API/WhatsApp; o e-mail transacional SMTP Gmail é serviço compartilhado D3/D7 (segredo em variável de ambiente), consumido pela Story 4.8 para os avisos de RF-ATENDIMENTO-001.

## Review Triage Log



- QA independente (carbon/neon/hydrogen): bloqueios procedentes corrigidos — identificador de destino restrito a JID de grupo WhatsApp (`@g.us`, rejeita número pessoal/`@c.us`) e finalidade restrita à allowlist institucional; revalidação de origem de rotina compara versão, modelo e destino vinculado, e origem evento exige evento/papel com intenção correspondente; rate limit/circuit breaker passam por lock consultivo PostgreSQL e contabilizam `processando` de outros workers antes de chamar o provedor; resposta 2xx sem `key.id` vira `desconhecido` (sem retry cego); testes negativos e recuperação de `processando` antigo adicionados. Acessibilidade manual permanece pendente.

- `./scripts/testar.sh` e `./scripts/testar.sh --postgres` (direct + snapshot) verdes; Pint/PHPStan OK; snapshot atualizado.
- Acessibilidade visual manual 360–1440 px/zoom 200% pendente de validação humana (UI segue padrão CL-04).

**Commands:**

- `./scripts/banco-atualizar.sh` -- migrations aplicadas, snapshot e catálogo sincronizados.
- `./scripts/testar.sh` -- suíte Feature verde incluindo MensagemSaidaTest e negativas sem chamadas reais.
- `./scripts/testar.sh --postgres` -- duas conexões sem perda de revisão, duplicação ou commit parcial.
- `git diff --check` -- saída vazia e código zero.

Observar servidor leigo a 360/375/768/1024/1440 px e zoom 200%, teclado e leitor, contraste AA, movimento reduzido e ausência de rolagem horizontal essencial.

- Revisão independente (16 modelos): lacunas procedentes corrigidas — vínculo de rotina exige `origem_versao`, `modelo_chave` e `destino_ref_cipher` presentes e correspondentes; evento exige `versao_contrato` igual a `origem_versao`, finalidade igual à do destino e intenção com mesmo papel **e** chave idempotente da mensagem; worker revalida JID `@g.us` e finalidade allowlist do destino; flag de envio persistida em `configuracoes` versionada (`definirHabilitada` + trilha); idempotência serializada com advisory lock PG; comando `comunicacao:mensagens` apenas enfileira jobs por ID e está agendado a cada minuto; circuit breaker também contabiliza falhas transitórias em backoff.
- Revisão final Herdr (GPT-6.3-Astra low): 502/504/408 tratados como `desconhecido` (sem retry automático); rate limit conta tentativas efetivas (`ultima_tentativa_provedor_em`) e circuit breaker conta apenas falhas externas (`falha_provedor_em`), sem contaminar com adiamentos locais; tentativas só incrementam ao reservar capacidade para chamada real; espaço em branco removido (`git diff --check`).
- Revisão final Herdr rodada 2: tentativas efetivas agora são registradas por linha em `tentativas_mensagem` (inclusive retries da mesma mensagem) sob lock consultivo; rate limit conta linhas da janela e circuit breaker conta linhas com `falha_provedor`; testes de 502, circuito e cota por retry adicionados.

## Retrospectiva (Story 4.2)

- **Funcionou:** outbox/trilha transacional, job por ID, revalidação no worker, `tentativas_mensagem` por tentativa efetiva e estados de incerteza sem retry cego; revisões independentes capturaram vínculos de rotina/evento, flag persistida e contabilização de tentativas.
- **A melhorar:** registrar tentativa efetiva e vínculo de origem desde a primeira versão; próxima Story reutiliza padrão de versão/rollback sem publicação automática.
