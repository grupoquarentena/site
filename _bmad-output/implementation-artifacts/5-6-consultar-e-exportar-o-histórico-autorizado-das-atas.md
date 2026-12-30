---
title: 'Consultar e exportar o histórico autorizado das atas'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** **Como** servidor com competência de consulta, **quero** localizar atas oficiais e imprimir/exportar somente os registros que posso consultar, **para** conferir o histórico sem reabrir planilhas nem divulgar dados de outras finalidades.

**Approach:** Paginar com desempate por ID, fixar revisão e instante em leitura consistente, projetar antes de serializar e neutralizar fórmulas.

## Boundaries & Constraints

**Always:** Seguir a [Story 5.6 e sua matriz](../planning-artifacts/epics/epic-05.md#story-5-6) e os [contratos globais](../planning-artifacts/epics.md).

**Dependência:** 5.5; usar filtros da ocorrência de 2.2 e controle de acesso do Epic 1. **RF:** RF-ATA-024/025, complementos RF-ATA-011/027; **RNF:** 03–06/13–15/17; **RB:** 01/05/10/20; **CA:** 05/13 parciais; **UX:** DR17/20/23/39/49/51–52. **Fatia:** listagem/detalhe/export por Policy, sem dashboards do Epic 11.

**Matriz RF → AC:** RF-ATA-024 AC-01/02/04, RF-ATA-025 AC-03–05.

Planejamento condicionado em backlog. O parecer CONCERNS foi aceito e só 1.1 foi autorizada. Esta Story depende de autorização expressa do responsável, independentemente do frontmatter.

- CL-01 — Identificar ator pessoal, conta e pessoa ativas. Revalidar escopo e vigência por recurso em HTTP, CLI e job. Preservar direito próprio do remetente na retificação. Root excepcional exige motivo, modo, TTL e autoria.
- CL-02 — Uma ata por ocorrência. Comparar revisão atomicamente. Mutação, trilha redigida e intenções cabíveis confirmam ou revertem juntas. Registrar ator, origem, módulo, ação, entidade/ID, correlação, UTC, motivo aplicável e IP/agente disponíveis. Separar negações e leituras sensíveis sem recursão. Negar leitura obrigatoriamente auditada se falhar a trilha.
- CL-03 — Cifrar conteúdo privado, preservar versões e distinguir exclusão lógica de expurgo. Aplicar política decidida por classe para finalidade, acesso, guarda, custódia, chaves, descarte e restauração. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- CL-04 — Coluna única, teclado, leitor, contraste AA, movimento reduzido e estados vazio, carregando, erro e sucesso confirmado.
- CL-05 — Envio oficial, correção e anulação persistem evento mesmo sem consumidor ativo. Limitar dados a `ata_id`, `ocorrencia_id`, `versao`, `tipo`, `evento_id` e `correlacao`. Após commit revalidar versão, autoridade, flags, credenciais e destino. Distinguir solicitação, aceite, entrega comprovada, falha e incerteza. Aplicar limites e backoff seguro, reconciliar incerteza sem retry cego.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Usar America/Bahia, início inclusivo 00:00 e fim exclusivo 00:00 do dia seguinte à data final inclusiva, converter para UTC e calcular seis meses ou um ano no calendário civil.

- Gate: E14-recuperacao e provas operacionais de escala, autoridade e acessibilidade — permanece aberto (aplica-se antes de usar dados reais).
- Gate: liberação editorial por classe, nomes históricos e opt-out — permanece aberto (aplica-se antes de divulgar conteúdo).
- Gate: D7 e elevação de 1.12 — permanece aberto (aplica-se antes de habilitar o ramo root).

D3, D5, D6, continuidade administrativa e E2-K seguem nos consumidores de credenciais, destituição, delegação, continuidade e pedidos mistos, sem autorizar essas capacidades aqui.

**Never:** Produzir indicadores, Kit, resumo ou envio por rascunho. Somar detalhe novamente ao total declarado, converter ausência em zero, lançar finanças, fundir pessoas automaticamente ou alterar nomes históricos. Expor dados de Kit ou Zoom, persistir ata no navegador, publicar pelo mero envio oficial ou fazer HTTP externo na transação.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Fluxo autorizado | Recurso vigente e ator legitimado | filtros retornam só versões permitidas | Sem confirmação se a operação falhar |
| Exceção | escopo revogado durante exportação | Preservar último estado comprovado | Interromper sem entregar arquivo parcial |
| Acesso indevido | ID de outra ocorrência sem competência | Nenhum dado ou efeito | Negar e registrar evento mínimo |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` e `app/Models/Pessoa.php` fornecem autenticação e identidade. A Policy complementa o middleware.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base sem atas. Conferir entregas predecessoras antes de aplicar os caminhos previstos abaixo.
- `resources/views/layouts/base.blade.php` fornece a estrutura visual. Seguir `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` na suíte Feature de `phpunit.xml`.

## Tasks & Acceptance

**Execution:**

- [ ] `routes/web.php` -- POST /admin/atas/consulta, POST /admin/atas/exportar, POST /admin/atas/imprimir e GET /admin/atas/{ata}/historico no grupo auth e usuario.ativo, com CSRF nas mutações -- proteger também chamadas diretas.
- [ ] `app/Policies/AtaPolicy.php` -- ConsultarAtas — consultar, imprimir e exportar com escopo por linha e campo consultando o recurso no servidor -- evitar autorização por ID, sessão antiga ou cargo genérico.
- [ ] `app/Http/Controllers/ConsultarAtasController.php` -- [novo] validar entrada por lista permitida, chamar authorize e delegar ao domínio -- responder sem eco de conteúdo privado.
- [ ] `app/Funcionalidades/Reunioes/ConsultarAtas.php` -- [novo] paginar com desempate por ID, fixar revisão e instante em leitura consistente, projetar antes de serializar e neutralizar fórmulas -- cumprir a matriz e os ACs abaixo.
- [ ] `app/Funcionalidades/Reunioes/ConsultarAtas.php` -- ler atas, revisoes_ata, ocorrencias_reuniao e detalhes por ata_id, sem nova tabela -- evitar duplicação de estado.
- [ ] `resources/views/admin/atas/consultaratas.blade.php` -- [novo] estender layouts.base, exibir ação, resultado e recuperação da matriz com erros associados e foco anunciado -- permitir operação móvel e por teclado.
- [ ] `tests/Feature/ConsultarAtasTest.php` -- [novo] usar duas pessoas e contas sintéticas, dupla escalada, terceira conta sem competência e duas ocorrências. Testar cada AC e linha da matriz, incluindo filtros retornam só versões permitidas, escopo revogado durante exportação, anônimo, ID trocado, conta inativa, revogação concorrente com cache quente e scheduler parado, falha da trilha e ausência de PII nas respostas indevidas -- provar resultado e ausência de efeitos proibidos.
- [ ] `tests/Feature/ConsultarAtasTest.php` -- exercitar duas conexões PostgreSQL com revisão concorrente, conferir rollback e constraints FK, NOT NULL, UNIQUE e CHECK aplicáveis -- validar atomicidade fora do SQLite.

**Acceptance Criteria:**

- **AC-01.** **Given** servidor autorizado; **When** consultar histórico por período, tipo, dia/horário, ocorrência, servidor e estados, e filtros de visitas/ingressos/conquistas/temática; **Then** retornar páginas ordenadas de atas acessíveis e seus metadados, preservando histórico mesmo após troca de mandato; **And** anônimo/outro encargo/ID manipulado não obtém detalhe indevido nem contorna filtro da Policy.

- **AC-02.** **Given** rascunhos e atas oficiais; **When** compor indicadores/lista oficiais; **Then** manter rascunhos fora das métricas de produção e destacar estado e versão corrente, sem somar versões antigas à ata oficial; **And** total desconhecido não aparece como zero confirmado.

- **AC-03.** **Given** exportação CSV ou impressão; **When** operador autorizado solicitar; **Then** aplicar ao resultado a mesma Policy e projeção autorizada da consulta, com fórmulas de planilha neutralizadas no CSV e controle contra vazamento por arquivo/cache/log; **And** CSV com encoding, datas/unidades e cabeçalho claros, sem contato Kit, identidade Zoom, segredo, dado íntimo desnecessário ou contribuinte pessoal.

- **AC-04.** **Given** leitura alterada durante paginação/exportação ou versão corrigida; **When** gerar arquivo/impressão; **Then** identificar versão/filtros/instante de referência e não misturar dados de versões incompatíveis silenciosamente; **And** exportações sensíveis seguem autorização atual, trilha mínima de acesso/retentiva e política de descarte por classe.

- **AC-05.** **Given** lista vazia, erro de consulta, celular ou teclado; **When** usar filtros e abrir detalhe; **Then** UI apresenta estados corretos, paginação acessível e orientação clara sem expor dados em URLs, analytics e mensagens de erro; **And** não criar relatórios públicos nominalmente liberados nesta Story.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` — suíte Feature verde, incluindo ConsultarAtasTest e negativas de acesso.
- `./scripts/testar.sh --postgres` — integridade, concorrência e falhas transacionais passam no PostgreSQL.
- `git diff --check` — saída zero sem erros de espaços.

Validar em 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Observar a tarefa com servidor leigo, conferir foco, leitor e recuperação. Incluir instrução curta no material existente.
