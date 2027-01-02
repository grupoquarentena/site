---
title: 'Preencher contagens e valores da reunião com autossalvamento recuperável'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** **Como** moderador autorizado à ata, **quero** preencher totais e dados objetivos com salvamento confirmado, **para** não perder registros e não confundir valores desconhecidos com zeros.

**Approach:** Validar campos parciais, comparar revisão sob bloqueio, devolver versão confirmada e diferenças autorizadas em conflito.

## Boundaries & Constraints

**Always:** Seguir a [Story 5.2 e sua matriz](../planning-artifacts/epics/epic-05.md#story-5-2) e os [contratos globais](../planning-artifacts/epics.md).

**Dependência:** 5.1. **RF:** RF-ATA-003/008/012/013/015/028, contribuição RF-ATA-007; **RNF:** 03–07/13–15; **RB:** 01/02/03; **CA:** 02/03/13 parciais; **UX:** DR13–16/26–29/49/51. **Fatia:** editor da ata e autossalvamento incremental apenas de dados objetivos já presentes, sem envio oficial.

**Matriz RF → AC:** RF-ATA-002 AC-05, RF-ATA-003 AC-01–04, RF-ATA-008 AC-02–04, RF-ATA-012 AC-01/05, RF-ATA-013 AC-01, RF-ATA-028 AC-01.

Planejamento condicionado em backlog. O parecer CONCERNS foi aceito e só 1.1 foi autorizada. Esta Story depende de autorização expressa do responsável, independentemente do frontmatter.

- CL-01 — Identificar ator pessoal, conta e pessoa ativas. Revalidar escopo e vigência por recurso em HTTP, CLI e job. Preservar direito próprio do remetente na retificação. Root excepcional exige motivo, modo, TTL e autoria.
- CL-02 — Uma ata por ocorrência. Comparar revisão atomicamente. Mutação, trilha redigida e intenções cabíveis confirmam ou revertem juntas. Registrar ator, origem, módulo, ação, entidade/ID, correlação, UTC, motivo aplicável e IP/agente disponíveis. Separar negações e leituras sensíveis sem recursão. Negar leitura obrigatoriamente auditada se falhar a trilha.
- CL-03 — Cifrar conteúdo privado, preservar versões e distinguir exclusão lógica de expurgo. Aplicar política decidida por classe para finalidade, acesso, guarda, custódia, chaves, descarte e restauração. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- CL-04 — Coluna única, teclado, leitor, contraste AA, movimento reduzido e estados vazio, carregando, erro e sucesso confirmado.
- CL-05 — Envio oficial, correção e anulação persistem evento mesmo sem consumidor ativo. Limitar dados a `ata_id`, `ocorrencia_id`, `versao`, `tipo`, `evento_id` e `correlacao`. Após commit revalidar versão, autoridade, flags, credenciais e destino. Distinguir solicitação, aceite, entrega comprovada, falha e incerteza. Aplicar limites e backoff seguro, reconciliar incerteza sem retry cego.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Usar America/Bahia, início inclusivo 00:00 e fim exclusivo 00:00 do dia seguinte à data final inclusiva, converter para UTC e calcular seis meses ou um ano no calendário civil.

- Gate: E14-recuperacao e provas operacionais de escala, autoridade e acessibilidade — permanece aberto (aplica-se antes de usar dados reais).
- Gate: D4, janela da dupla e regra de registro tardio e contingência CG/SG — permanece aberto (aplica-se antes de implementar a parcela dependente de escala ou habilitar apoio e envio excepcionais).
- Gate: D7 e elevação de 1.12 — permanece aberto (aplica-se antes de habilitar o ramo root).

D3, D5, D6, continuidade administrativa e E2-K seguem nos consumidores de credenciais, destituição, delegação, continuidade e pedidos mistos, sem autorizar essas capacidades aqui.

**Never:** Produzir indicadores, Kit, resumo ou envio por rascunho. Somar detalhe novamente ao total declarado, converter ausência em zero, lançar finanças, fundir pessoas automaticamente ou alterar nomes históricos. Expor dados de Kit ou Zoom, persistir ata no navegador, publicar pelo mero envio oficial ou fazer HTTP externo na transação.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Fluxo autorizado | Recurso vigente e ator legitimado | zero explícito persiste e nulo continua desconhecido | Sem confirmação se a operação falhar |
| Exceção | duas abas ou queda de rede | Preservar último estado comprovado | Sinalizar pendência e retomar último commit |
| Acesso indevido | ID de outra ocorrência sem competência | Nenhum dado ou efeito | Negar e registrar evento mínimo |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` e `app/Models/Pessoa.php` fornecem autenticação e identidade. A Policy complementa o middleware.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base sem atas. Conferir entregas predecessoras antes de aplicar os caminhos previstos abaixo.
- `resources/views/layouts/base.blade.php` fornece a estrutura visual. Seguir `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` na suíte Feature de `phpunit.xml`.

## Tasks & Acceptance

**Execution:**

- [ ] `routes/web.php` -- GET /admin/atas/{ata}/editar e PATCH /admin/atas/{ata}/contagens no grupo auth e usuario.ativo, com CSRF nas mutações -- proteger também chamadas diretas.
- [ ] `app/Policies/AtaPolicy.php` -- SalvarContagens — editar rascunho pela dupla vigente consultando o recurso no servidor -- evitar autorização por ID, sessão antiga ou cargo genérico.
- [ ] `app/Http/Controllers/SalvarContagensController.php` -- [novo] validar entrada por lista permitida, chamar authorize e delegar ao domínio -- responder sem eco de conteúdo privado.
- [ ] `app/Funcionalidades/Reunioes/SalvarContagens.php` -- [novo] validar campos parciais, comparar revisão sob bloqueio, devolver versão confirmada e diferenças autorizadas em conflito -- cumprir a matriz e os ACs abaixo.
- [ ] `database/migrations/2026_12_30_000002_salvarcontagens.php` -- [novo] alterar atas com presencas, partilhas, visitas_total, ingressos_total, conquistas_total inteiros anuláveis CHECK >= 0, setima_tradicao_valor e despesas_valor decimais exatos, setima_tradicao_atualizada_em UTC. Usar id bigint PK, FKs, NOT NULL nos obrigatórios e UTC. Reutilizar estruturas já entregues -- garantir integridade também via SQL.
- [ ] `app/Models/Ata.php` -- mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `scripts/banco-atualizar.sh` -- executar `./scripts/banco-atualizar.sh` após aplicar migrations no PostgreSQL local, conferir `database/schema/pgsql-schema.sql` e `docs/banco/db.md` e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se mudar o contrato -- versionar o esquema comprovado.
- [ ] `resources/views/admin/atas/salvarcontagens.blade.php` -- [novo] estender layouts.base, exibir ação, resultado e recuperação da matriz com erros associados e foco anunciado -- permitir operação móvel e por teclado.
- [ ] `tests/Feature/SalvarContagensTest.php` -- [novo] usar duas pessoas e contas sintéticas, dupla escalada, terceira conta sem competência e duas ocorrências. Testar cada AC e linha da matriz, incluindo zero explícito persiste e nulo continua desconhecido, duas abas ou queda de rede, anônimo, ID trocado, conta inativa, revogação concorrente com cache quente e scheduler parado, falha da trilha e ausência de PII nas respostas indevidas -- provar resultado e ausência de efeitos proibidos.
- [ ] `tests/Feature/SalvarContagensTest.php` -- exercitar duas conexões PostgreSQL com revisão concorrente, conferir rollback e constraints FK, NOT NULL, UNIQUE e CHECK aplicáveis -- validar atomicidade fora do SQLite.

**Acceptance Criteria:**

- **AC-01.** **Given** rascunho autorizado; **When** informar presenças declaradas, partilhas, quantidades, 7ª Tradição, despesas e demais campos objetivos previstos no PRD; **Then** validar tipo, unidade, nulidade e quantidades inteiras não negativas ou dinheiro decimal quando aplicável; **And** não converter ausência em zero, valor inválido em sucesso ou quantia informativa em lançamento de Tesouraria.

- **AC-02.** **Given** alteração de campo; **When** executar autossalvamento autenticado; **Then** persistir revisão esperada com autoria/trilha apropriadas e mostrar `Salvando`, `Salvo` somente após commit ou `Falha` com recuperação; **And** manter o servidor como persistência autoritativa, sem guardar dados de ata, nomes Zoom, contato ou endereço em localStorage ou outro armazenamento persistente do navegador. Cache temporário excepcional somente em memória, limitado e expurgado ao encerrar/perder a sessão; testar ausência de cópia persistente e limpeza após logout/revogação, inclusive em dispositivo compartilhado. Não depender de script externo ou estado efêmero como fonte autoritativa. Sem JavaScript, o formulário permite salvamento explícito equivalente.

- **AC-03.** **Given** duas abas/dispositivos ou moderadores alterando a mesma revisão; **When** salvar versões concorrentes; **Then** detectar conflito de revisão sem sobrescrever silenciosamente a versão confirmada, mostrar campos divergentes e permitir revisão humana autorizada; **And** duplicar requisição de mesmo conteúdo/revisão não produz duas alterações inesperadas.

- **AC-04.** **Given** interrupção de rede, expiração da sessão, token inválido, falha do banco ou da trilha; **When** salvar/retomar; **Then** manter o último estado comprovadamente persistido e distinguir edição ainda não gravada; **And** o servidor nega escrita desautorizada mesmo com cache/permissões antigas, sem alegar sucesso após falha.

- **AC-05.** **Given** sugestão futura Zoom indisponível ou conflitante com total informado; **When** editar a presença; **Then** manter campo humano editável e fonte/estado da sugestão explícitos, sem importar lista nominal ou travar registro; **And** a integração real de RF-ATA-006 pertence ao Epic 9, não a esta Story.

- **AC-06.** **Given** celular de largura reduzida ou formulário com campos inválidos; **When** preencher/retomar; **Then** labels, ajuda de unidade, erro associado, teclados apropriados e foco atendem CL-04; **And** a UI não declara salvamento só pela digitação e nunca transmite conteúdo privado a analytics/cache público.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` — saída zero, snapshot e catálogo refletem a migration sem mudanças alheias.
- `./scripts/testar.sh` — suíte Feature verde, incluindo SalvarContagensTest e negativas de acesso.
- `./scripts/testar.sh --postgres` — integridade, concorrência e falhas transacionais passam no PostgreSQL.
- `git diff --check` — saída zero sem erros de espaços.

Validar em 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Observar a tarefa com servidor leigo, conferir foco, leitor e recuperação. Incluir instrução curta no material existente.
