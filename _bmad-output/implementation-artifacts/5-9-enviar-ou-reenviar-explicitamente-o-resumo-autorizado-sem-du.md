---
title: 'Enviar ou reenviar explicitamente o resumo autorizado sem duplicação'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** **Como** responsável pela comunicação institucional autorizado, **quero** encaminhar resumo aprovado a destino permitido e acompanhar seu resultado, **para** avisar o grupo com idempotência sem transformar falha externa em perda da ata.

**Approach:** Delegar à capacidade 4.2 com chave por resumo, versão, finalidade, destino e operação explícita, repetir a chave nos retries e reconciliar resposta incerta.

## Boundaries & Constraints

**Always:** Seguir a [Story 5.9 e sua matriz](../planning-artifacts/epics/epic-05.md#story-5-9) e os [contratos globais](../planning-artifacts/epics.md).

**Dependências:** 5.8 e **capacidade de transporte 4.2** aprovada/disponível, sem exigir editor/rotinas completos do Epic 4; 5.7 fornece eventos de correção. **RF:** RF-ATA-023, RF-AUTOMACOES-002/014/020; contribuição RF-ATA-022. **RNF:** 03–06/08–10/13/15/17; **RB:** 01/04/07/09/10/13/20/23; **CA:** 06/17/25/36 parciais; **UX:** DR18–19/30/32–33/43–44/49/51–52. **Fatia:** envio externo de resumo já autorizado, não engine nova nem implementação do bot de comandos.

**Matriz RF → AC:** RF-ATA-023 AC-01–06, RF-AUTOMACOES-002 AC-01/04, RF-AUTOMACOES-014 AC-03, RF-AUTOMACOES-020 AC-01/04/05.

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
- Gate: contrato real de 4.2, destinos, limites e comprovação de Telegram se usado — permanece aberto (aplica-se antes de ativar o canal correspondente).
- Gate: D7 e elevação de 1.12 — permanece aberto (aplica-se antes de habilitar o ramo root).

D3, D5, D6, continuidade administrativa e E2-K seguem nos consumidores de credenciais, destituição, delegação, continuidade e pedidos mistos, sem autorizar essas capacidades aqui.

**Never:** Produzir indicadores, Kit, resumo ou envio por rascunho. Somar detalhe novamente ao total declarado, converter ausência em zero, lançar finanças, fundir pessoas automaticamente ou alterar nomes históricos. Expor dados de Kit ou Zoom, persistir ata no navegador, publicar pelo mero envio oficial ou fazer HTTP externo na transação.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Fluxo autorizado | Recurso vigente e ator legitimado | pedido repetido conserva um efeito | Sem confirmação se a operação falhar |
| Exceção | timeout após aceite possível | Preservar último estado comprovado | Registrar desconhecido e suspender repetição automática |
| Acesso indevido | ID de outra ocorrência sem competência | Nenhum dado ou efeito | Negar e registrar evento mínimo |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` e `app/Models/Pessoa.php` fornecem autenticação e identidade. A Policy complementa o middleware.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base sem atas. Conferir entregas predecessoras antes de aplicar os caminhos previstos abaixo.
- `resources/views/layouts/base.blade.php` fornece a estrutura visual. Seguir `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` na suíte Feature de `phpunit.xml`.

## Tasks & Acceptance

**Execution:**

- [ ] `routes/web.php` -- POST /admin/resumos/{resumo}/enviar ou /admin/resumos/{resumo}/reenviar e GET /admin/resumos/{resumo}/resultado no grupo auth e usuario.ativo, com CSRF nas mutações -- proteger também chamadas diretas.
- [ ] `app/Policies/AtaPolicy.php` -- EnviarResumo — validar competência de comunicação, resumo, canal e destino no pedido e no worker consultando o recurso no servidor -- evitar autorização por ID, sessão antiga ou cargo genérico.
- [ ] `app/Http/Controllers/EnviarResumoController.php` -- [novo] validar entrada por lista permitida, chamar authorize e delegar ao domínio -- responder sem eco de conteúdo privado.
- [ ] `app/Funcionalidades/Comunicacao/EnviarResumo.php` -- [novo] delegar à capacidade 4.2 com chave por resumo, versão, finalidade, destino e operação explícita, repetir a chave nos retries e reconciliar resposta incerta -- cumprir a matriz e os ACs abaixo.
- [ ] `app/Jobs/EnviarResumoJob.php` -- [novo] processar referência durável após commit, revalidar estado e autoridade e deduplicar por efeito -- retomar sem duplicar após interrupção.
- [ ] `app/Funcionalidades/Comunicacao/EnviarResumo.php` -- usar resumos_ata, mensagens_saida e eventos_outbox de 4.2 com referência, chave do efeito, destino, tentativa, correlação e estado -- evitar duplicação de estado.
- [ ] `resources/views/admin/atas/enviarresumo.blade.php` -- [novo] estender layouts.base, exibir ação, resultado e recuperação da matriz com erros associados e foco anunciado -- permitir operação móvel e por teclado.
- [ ] `tests/Feature/EnviarResumoTest.php` -- [novo] usar duas pessoas e contas sintéticas, dupla escalada, terceira conta sem competência e duas ocorrências. Testar cada AC e linha da matriz, incluindo pedido repetido conserva um efeito, timeout após aceite possível, anônimo, ID trocado, conta inativa, revogação concorrente com cache quente e scheduler parado, falha da trilha e ausência de PII nas respostas indevidas -- provar resultado e ausência de efeitos proibidos.
- [ ] `tests/Feature/EnviarResumoTest.php` -- exercitar duas conexões PostgreSQL com revisão concorrente, conferir rollback e constraints FK, NOT NULL, UNIQUE e CHECK aplicáveis -- validar atomicidade fora do SQLite.

**Acceptance Criteria:**

- **AC-01.** **Given** ata oficialmente confirmada, resumo aprovado da versão vigente, transporte/destino e rotina habilitados; **When** solicitar envio permitido; **Then** gravar intenção idempotente com referência de resumo/versão/destino/efeito e trilha, deixando a chamada externa para worker posterior ao commit; **And** não copiar contato/endereço, coluna Z, nome Zoom, conteúdo privado ou segredo para envelope/logs.

- **AC-02.** **Given** integração Evolution válida e canal/grupo autorizado; **When** processar intenção; **Then** usar template/versão aprovada e mecanismos de 4.2 (auth, allowlist, rate limit, retry/backoff, resultado por efeito), separando aceito pelo provedor de entregue comprovado; **And** falha/desativação não reverte a ata e não permite retry cego de resultado incerto.

- **AC-03.** **Given** opção Telegram; **When** configurar canal e envio; **Then** somente habilitar após comprovação institucional de uso atual, contrato real autenticado e proteção equivalente por destino, sem reintroduzir bot legado por suposição; **And** Telegram inativo/inexistente não impede envio via Evolution ou operação local da ata. Registrar equivalência/descontinuação da função legada sob o Epic 15 quando aplicável.

- **AC-04.** **Given** alteração/correção/anulação da ata depois de pedido de envio, ou flag/destino desativado; **When** worker executar ou responsável solicitar reenvio; **Then** revalidar versão, modelo, autoridade e estado; enviar nova mensagem apenas por ação explícita, com correlação entre versões e indicação de revisão, nunca duplicar efeito da anterior ou divulgar versão cancelada; **And** revisão/anulação solicita encaminhamento privado ao dono do Kit conforme consumidor 6 quando existir, sem usar grupo público ou dados pessoais.

- **AC-05.** **Given** reprocessamento concorrente, erro 429, timeout ou crash após resposta incerta; **When** retomar; **Then** registrar tentativa/estado e reconciliação segura, sem prometer exactly-once externo não suportado; **And** chave de efeito por resumo/versão/finalidade/destino evita reenvio repetido pela mesma intenção.

- **AC-06.** **Given** pessoa sem competência, destino manipulado, relatório sensível ou root não elevado; **When** pré-visualizar/enviar/reprocessar; **Then** negar uso indevido, revalidar Policy inclusive com sessão antiga, auditar ação permitida e exibir status honesto e acessível; **And** autorização de escrever ata não concede automaticamente editar integração/segredo ou enviar para qualquer grupo.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` — suíte Feature verde, incluindo EnviarResumoTest e negativas de acesso.
- `./scripts/testar.sh --postgres` — integridade, concorrência e falhas transacionais passam no PostgreSQL.
- `git diff --check` — saída zero sem erros de espaços.

Validar em 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Observar a tarefa com servidor leigo, conferir foco, leitor e recuperação. Incluir instrução curta no material existente.
