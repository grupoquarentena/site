---
title: 'Gerar e conferir um resumo sanitizado a partir da ata oficial'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** **Como** responsável pela comunicação da reunião, **quero** produzir um resumo autorizado da ata enviada para conferência, **para** comunicar informações permitidas sem divulgar o registro integral ou dados privados.

**Approach:** Consumir evento oficial após commit, projetar somente campos permitidos, invalidar prévia obsoleta e separar geração de aprovação.

## Boundaries & Constraints

**Always:** Seguir a [Story 5.8 e sua matriz](../planning-artifacts/epics/epic-05.md#story-5-8) e os [contratos globais](../planning-artifacts/epics.md).

**Dependências:** 5.5 e, para revisar versão corrigida, 5.7; não depende de transporte externo. **RF:** RF-ATA-022, RF-AUTOMACOES-002 (parte de geração), contribuição RF-ATA-011/023; **RNF:** 03–06/09/13/15/17; **RB:** 01/04/07/10/20; **CA:** 06/25 parciais; **UX:** DR18/20/28/30/33/49/51–52. **Fatia:** resumo/publicabilidade com modelo autorizado, prévia e origem/versão, sem envio real.

**Matriz RF → AC:** RF-ATA-022 AC-01–06, RF-AUTOMACOES-002 AC-01–05.

Planejamento condicionado em backlog. O parecer CONCERNS foi aceito e só 1.1 foi autorizada. Esta Story depende de autorização expressa do responsável, independentemente do frontmatter.

- CL-01 — Identificar ator pessoal, conta e pessoa ativas. Revalidar escopo e vigência por recurso em HTTP, CLI e job. Preservar direito próprio do remetente na retificação. Root excepcional exige motivo, modo, TTL e autoria.
- CL-02 — Uma ata por ocorrência. Comparar revisão atomicamente. Mutação, trilha redigida e intenções cabíveis confirmam ou revertem juntas. Registrar ator, origem, módulo, ação, entidade/ID, correlação, UTC, motivo aplicável e IP/agente disponíveis. Separar negações e leituras sensíveis sem recursão. Negar leitura obrigatoriamente auditada se falhar a trilha.
- CL-03 — Cifrar conteúdo privado, preservar versões e distinguir exclusão lógica de expurgo. Aplicar política decidida por classe para finalidade, acesso, guarda, custódia, chaves, descarte e restauração. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- CL-04 — Coluna única, teclado, leitor, contraste AA, movimento reduzido e estados vazio, carregando, erro e sucesso confirmado.
- CL-05 — Envio oficial, correção e anulação persistem evento mesmo sem consumidor ativo. Limitar dados a `ata_id`, `ocorrencia_id`, `versao`, `tipo`, `evento_id` e `correlacao`. Após commit revalidar versão, autoridade, flags, credenciais e destino. Distinguir solicitação, aceite, entrega comprovada, falha e incerteza. Aplicar limites e backoff seguro, reconciliar incerteza sem retry cego.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Usar America/Bahia, início inclusivo 00:00 e fim exclusivo 00:00 do dia seguinte à data final inclusiva, converter para UTC e calcular seis meses ou um ano no calendário civil.

- Gate: E14-recuperacao e provas operacionais de escala, autoridade e acessibilidade — permanece aberto (aplica-se antes de usar dados reais).
- Gate: liberação editorial por classe, nomes históricos e opt-out — permanece aberto (aplica-se antes de divulgar conteúdo).
- Gate: modelo e campos publicáveis do resumo — permanece aberto (aplica-se antes de liberar prévia para comunicação).
- Gate: D7 e elevação de 1.12 — permanece aberto (aplica-se antes de habilitar o ramo root).

D3, D5, D6, continuidade administrativa e E2-K seguem nos consumidores de credenciais, destituição, delegação, continuidade e pedidos mistos, sem autorizar essas capacidades aqui.

**Never:** Produzir indicadores, Kit, resumo ou envio por rascunho. Somar detalhe novamente ao total declarado, converter ausência em zero, lançar finanças, fundir pessoas automaticamente ou alterar nomes históricos. Expor dados de Kit ou Zoom, persistir ata no navegador, publicar pelo mero envio oficial ou fazer HTTP externo na transação.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Fluxo autorizado | Recurso vigente e ator legitimado | replay produz uma prévia privada | Sem confirmação se a operação falhar |
| Exceção | modelo ausente ou versão anulada | Preservar último estado comprovado | Exibir pendência e bloquear divulgação |
| Acesso indevido | ID de outra ocorrência sem competência | Nenhum dado ou efeito | Negar e registrar evento mínimo |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` e `app/Models/Pessoa.php` fornecem autenticação e identidade. A Policy complementa o middleware.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base sem atas. Conferir entregas predecessoras antes de aplicar os caminhos previstos abaixo.
- `resources/views/layouts/base.blade.php` fornece a estrutura visual. Seguir `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` na suíte Feature de `phpunit.xml`.

## Tasks & Acceptance

**Execution:**

- [ ] `routes/web.php` -- GET /admin/atas/{ata}/resumo e POST /admin/atas/{ata}/resumo/gerar ou /admin/atas/{ata}/resumo/aprovar no grupo auth e usuario.ativo, com CSRF nas mutações -- proteger também chamadas diretas.
- [ ] `app/Policies/AtaPolicy.php` -- GerarResumo — conferir acesso à ata e liberação editorial por finalidade consultando o recurso no servidor -- evitar autorização por ID, sessão antiga ou cargo genérico.
- [ ] `app/Http/Controllers/GerarResumoController.php` -- [novo] validar entrada por lista permitida, chamar authorize e delegar ao domínio -- responder sem eco de conteúdo privado.
- [ ] `app/Funcionalidades/Comunicacao/GerarResumo.php` -- [novo] consumir evento oficial após commit, projetar somente campos permitidos, invalidar prévia obsoleta e separar geração de aprovação -- cumprir a matriz e os ACs abaixo.
- [ ] `app/Jobs/GerarResumoJob.php` -- [novo] processar referência durável após commit, revalidar estado e autoridade e deduplicar por efeito -- retomar sem duplicar após interrupção.
- [ ] `database/migrations/2026_12_30_000006_gerarresumo.php` -- [novo] resumos_ata(ata_id, revisao, modelo_versao, finalidade, texto cifrado, estado, autor_usuario_id nullable, aprovado_por_usuario_id, aprovado_em, criado_em), FK para revisão e UNIQUE(ata_id,revisao,modelo_versao,finalidade). Autoria técnica por correlação do evento. Usar id bigint PK, FKs, NOT NULL nos obrigatórios e UTC. Reutilizar estruturas já entregues -- garantir integridade também via SQL.
- [ ] `app/Models/ResumoAta.php` -- [novo] mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `scripts/banco-atualizar.sh` -- executar `./scripts/banco-atualizar.sh` após aplicar migrations no PostgreSQL local, conferir `database/schema/pgsql-schema.sql` e `docs/banco/db.md` e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se mudar o contrato -- versionar o esquema comprovado.
- [ ] `resources/views/admin/atas/gerarresumo.blade.php` -- [novo] estender layouts.base, exibir ação, resultado e recuperação da matriz com erros associados e foco anunciado -- permitir operação móvel e por teclado.
- [ ] `tests/Feature/GerarResumoTest.php` -- [novo] usar duas pessoas e contas sintéticas, dupla escalada, terceira conta sem competência e duas ocorrências. Testar cada AC e linha da matriz, incluindo replay produz uma prévia privada, modelo ausente ou versão anulada, anônimo, ID trocado, conta inativa, revogação concorrente com cache quente e scheduler parado, falha da trilha e ausência de PII nas respostas indevidas -- provar resultado e ausência de efeitos proibidos.
- [ ] `tests/Feature/GerarResumoTest.php` -- exercitar duas conexões PostgreSQL com revisão concorrente, conferir rollback e constraints FK, NOT NULL, UNIQUE e CHECK aplicáveis -- validar atomicidade fora do SQLite.

**Acceptance Criteria:**

- **AC-01.** **Given** envio oficial confirmado e seu evento durável, com modelo de resumo homologado; **When** o consumidor de geração processar automaticamente esse evento após commit, sem depender de solicitação manual; **Then** compor resumo privado idempotente exclusivamente com campos de allowlist publicável, versão/ocorrência/fonte, mantendo ligação à revisão de origem e conteúdo passível de conferência; **And** rascunho jamais gera resumo comunicável. Testar geração inicial sem clique adicional, replay concorrente e retomada após falha sem duplicar; modelo ausente/não homologado deixa pendência verificável, sem reverter ata nem divulgar texto. Geração/regeneração solicitada de revisão válida também usa esse mecanismo; conferência/liberação e envio externo permanecem separados, e correção não autoriza reenvio automático.

- **AC-02.** **Given** original com nome completo, telefone/endereço, coluna Z legada, contribuição identificável, dados Kit, identidade nominal Zoom, credencial/link secreto ou observação íntima; **When** compor prévia; **Then** excluir esses campos pela projeção explicitamente permitida, sem depender de regex ou IA como única barreira; **And** não incluir ingresso/conquista nominal sem decisão editorial/opt-out/liberação conforme Epic 10.

- **AC-03.** **Given** alterações de template, correção ou anulação da ata após gerar resumo; **When** reabrir/publicar prévia; **Then** detectar origem obsoleta, não substituir silenciosamente texto histórico já enviado e bloquear envio de versão desatualizada até decisão autorizada; **And** não transformar erro de resumo em reversão do envio oficial da ata.

- **AC-04.** **Given** dados de origem parcialmente desconhecidos ou tema livre não aprovado para divulgação; **When** gerar; **Then** omitir ou sinalizar os dados não publicáveis, permitindo revisão humana e bloqueando publicação sem classificação confirmada, sem inventar zero/nome/título; **And** ausência de IA/Zoom/Telegram não impede prévia local.

- **AC-05.** **Given** geração concorrente/replay e falha no armazenamento/auditoria; **When** salvar resumo aprovado para a versão; **Then** usar chave única por ata/revisão/modelo/finalidade, gravar autor/instante/versão e impedir duplicatas sem anunciar sucesso falso; **And** texto completo fica em armazenamento privado apropriado, não no payload de outbox/log técnico.

- **AC-06.** **Given** revisor sem direito de acesso ao conteúdo da ata ou tela móvel; **When** consultar prévia/modelo; **Then** exigir Policy no backend e exibir estados claro/erro/pendência acessíveis, sem exposição por link público ou export comum; **And** integração de mensagens da Story 5.9 é fluxo distinto.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` — saída zero, snapshot e catálogo refletem a migration sem mudanças alheias.
- `./scripts/testar.sh` — suíte Feature verde, incluindo GerarResumoTest e negativas de acesso.
- `./scripts/testar.sh --postgres` — integridade, concorrência e falhas transacionais passam no PostgreSQL.
- `git diff --check` — saída zero sem erros de espaços.

Validar em 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Observar a tarefa com servidor leigo, conferir foco, leitor e recuperação. Incluir instrução curta no material existente.
