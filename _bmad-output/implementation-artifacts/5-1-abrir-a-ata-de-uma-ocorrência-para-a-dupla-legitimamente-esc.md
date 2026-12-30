---
title: 'Abrir a ata de uma ocorrência para a dupla legitimamente escalada'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** **Como** moderador escalado para uma ocorrência de reunião, **quero** abrir ou retomar a ata correta com meus dados de reunião e papel conhecidos, **para** iniciar o registro sem duplicar atas ou precisar localizar a reunião por texto livre.

**Approach:** Bloquear ocorrência, consultar escalas_reuniao, recuperar a ata já criada em caso de conflito de unicidade e registrar divergências por campo.

## Boundaries & Constraints

**Always:** Seguir a [Story 5.1 e sua matriz](../planning-artifacts/epics/epic-05.md#story-5-1) e os [contratos globais](../planning-artifacts/epics.md).

**Dependências:** 1.3/1.6 e 2.2/2.3 entregues nas capacidades efetivamente usadas; modelo inicial mínimo de ata/revisão. **RF principais:** RF-ATA-001/002/004/005 e contribuição a RF-ATA-003/028; RF-ATA-026 é responsabilidade principal de 2. **RNF:** 01/03–07/13/15; **RB:** 01/05/15/16; **CA:** 20/26 parciais; **UX:** DR5/16/25–26/49/51. **Fatia:** selector de ocorrência, identificação da dupla e criação idempotente de rascunho, sem formulário completo ou envio oficial.

**Matriz RF → AC:** RF-ATA-001 AC-01–04, RF-ATA-002 AC-01/02/06, RF-ATA-003 AC-06, RF-ATA-004 AC-02, RF-ATA-005 AC-01/02, RF-ATA-008 AC-03.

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
| Fluxo autorizado | Recurso vigente e ator legitimado | dupla simultânea retorna o mesmo ID | Sem confirmação se a operação falhar |
| Exceção | cancelamento ou papel forjado | Preservar último estado comprovado | Recusar sem criar ou revelar ata |
| Acesso indevido | ID de outra ocorrência sem competência | Nenhum dado ou efeito | Negar e registrar evento mínimo |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` e `app/Models/Pessoa.php` fornecem autenticação e identidade. A Policy complementa o middleware.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base sem atas. Conferir entregas predecessoras antes de aplicar os caminhos previstos abaixo.
- `resources/views/layouts/base.blade.php` fornece a estrutura visual. Seguir `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` na suíte Feature de `phpunit.xml`.

## Tasks & Acceptance

**Execution:**

- [ ] `routes/web.php` -- GET /admin/ocorrencias e POST /admin/ocorrencias/{ocorrencia}/ata, PATCH /admin/atas/{ata}/origem no grupo auth e usuario.ativo, com CSRF nas mutações -- proteger também chamadas diretas.
- [ ] `app/Policies/AtaPolicy.php` -- [novo] AbrirAta — abrir e ajustar sugestões pela escala vigente ou contingência homologada consultando o recurso no servidor -- evitar autorização por ID, sessão antiga ou cargo genérico.
- [ ] `app/Http/Controllers/AbrirAtaController.php` -- [novo] validar entrada por lista permitida, chamar authorize e delegar ao domínio -- responder sem eco de conteúdo privado.
- [ ] `app/Funcionalidades/Reunioes/AbrirAta.php` -- [novo] bloquear ocorrência, consultar escalas_reuniao, recuperar a ata já criada em caso de conflito de unicidade e registrar divergências por campo -- cumprir a matriz e os ACs abaixo.
- [ ] `database/migrations/2026_12_30_000001_abrirata.php` -- [novo] atas(ocorrencia_id UNIQUE FK ocorrencias_reuniao, estado, revisao, data, horario, fuso, tipo, dupla_historica, referencia, origens, criado_por_usuario_id), revisoes_ata(ata_id, revisao, snapshot cifrado, autor_usuario_id, motivo, estado, criado_em, UNIQUE(ata_id,revisao)). Usar id bigint PK, FKs, NOT NULL nos obrigatórios e UTC. Reutilizar estruturas já entregues -- garantir integridade também via SQL.
- [ ] `app/Models/Ata.php` -- [novo] mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `app/Models/RevisaoAta.php` -- [novo] mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `scripts/banco-atualizar.sh` -- executar `./scripts/banco-atualizar.sh` após aplicar migrations no PostgreSQL local, conferir `database/schema/pgsql-schema.sql` e `docs/banco/db.md` e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se mudar o contrato -- versionar o esquema comprovado.
- [ ] `resources/views/admin/atas/abrirata.blade.php` -- [novo] estender layouts.base, exibir ação, resultado e recuperação da matriz com erros associados e foco anunciado -- permitir operação móvel e por teclado.
- [ ] `tests/Feature/AbrirAtaTest.php` -- [novo] usar duas pessoas e contas sintéticas, dupla escalada, terceira conta sem competência e duas ocorrências. Testar cada AC e linha da matriz, incluindo dupla simultânea retorna o mesmo ID, cancelamento ou papel forjado, anônimo, ID trocado, conta inativa, revogação concorrente com cache quente e scheduler parado, falha da trilha e ausência de PII nas respostas indevidas -- provar resultado e ausência de efeitos proibidos.
- [ ] `tests/Feature/AbrirAtaTest.php` -- exercitar duas conexões PostgreSQL com revisão concorrente, conferir rollback e constraints FK, NOT NULL, UNIQUE e CHECK aplicáveis -- validar atomicidade fora do SQLite.

**Acceptance Criteria:**

- **AC-01.** **Given** moderador com conta e pessoa ativas, escala vigente na ocorrência existente e papel de fala ou chat; **When** escolher a ocorrência pelo calendário autorizado; **Then** mostrar data, horário local, fuso, tipo, dupla e papel derivados da agenda/escala, criar ou abrir a **mesma ata lógica**; **And** não confiar em `ocorrencia_id`, `usuario_id` ou papel enviado pelo navegador sem Policy/consulta vigente no servidor.

- **AC-02.** **Given** dupla com papéis intercambiados ou substituição oficialmente registrada; **When** abrir o rascunho após a mudança; **Then** resolver a capacidade atual dos dois moderadores e sugerir responsável por chat/ata conforme escala, mantendo histórico de papéis; **And** não criar dois cargos permanentes ou duplicar ata por troca de papel.

- **AC-03.** **Given** dois moderadores abrindo a mesma ocorrência simultaneamente ou visitante repetindo requisição; **When** criar rascunho; **Then** unicidade PostgreSQL por ocorrência e tratamento atômico de concorrência retornam uma ata existente/mesmo identificador; **And** ausência de autorização não revela rascunho de outra ocorrência.

- **AC-04.** **Given** ocorrência inexistente, cancelada, encerrada fora de janela autorizada, pessoa/conta inativa ou escala expirada; **When** abrir ou editar; **Then** negar ou indicar indisponibilidade sem criar rascunho nem conceder acesso por sessão antiga; **And** critérios para registro tardio/contingência exigem regra institucional aprovada, sem conceder automaticamente root ou papel editorial. **Given** CG/SG vigente, conta/pessoa ativa e contingência legitimada pela regra homologada; **When** justificar criação ou apoio ao rascunho da ocorrência; **Then** permitir esse caminho administrativo com autoria pessoal, motivo e trilha, na mesma ata lógica, sem exigir participação na dupla nem root; **And** negar sem justificativa/condição institucional ou a outro membro da Mesa sem autoridade. A regra precisa explicitar também a competência de envio em contingência antes de habilitar esse uso real; não inferir identidade de moderador nem alterar escala.

- **AC-05.** **Given** falha transacional, conflito ou acesso por outro servidor; **When** iniciar a ata pelo celular/teclado; **Then** mostrar apenas estado real, manter foco/semântica e possibilidade de retomar o rascunho existente; **And** registrar criação/autoria no evento de auditoria de negócio sem registrar dados privados ou exigir provedor externo.

- **AC-06.** **Given** ocorrência com horário/tipo/dupla e referência institucional vigente da 7ª Tradição, e eventualmente sugestão de contagem Zoom disponível; **When** abrir a ata; **Then** pré-preencher os valores locais autorizados de ocorrência/data/horário/tipo/dupla e referência monetária declarativa, identificando a origem editável de cada sugestão; **And** ausência/falha de Zoom produz estado `indisponível`/`sem sugestão`, nunca zero inventado, não bloqueia abertura e mantém contagem humana editável. A integração efetiva de sugestões Zoom pertence ao Epic 9; este AC não afirma que o webhook/lista existe. Antes do envio, permitir corrigir valores históricos sugeridos de data/horário/tipo/referência na ata com origem/divergência e autoria registradas, sem alterar silenciosamente agenda, `ocorrencia_id` ou autoridade. Seleção equivocada de ocorrência exige revalidar a ocorrência correta e sua ata única; troca de dupla/servidor usa seleção autorizada e escala/substituição de 2.3, nunca texto/ID arbitrário. Testar correção legítima de cada grupo sugerido e negativa de forjar ocorrência/papel ou editar agenda sem permissão.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` — saída zero, snapshot e catálogo refletem a migration sem mudanças alheias.
- `./scripts/testar.sh` — suíte Feature verde, incluindo AbrirAtaTest e negativas de acesso.
- `./scripts/testar.sh --postgres` — integridade, concorrência e falhas transacionais passam no PostgreSQL.
- `git diff --check` — saída zero sem erros de espaços.

Validar em 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Observar a tarefa com servidor leigo, conferir foco, leitor e recuperação. Incluir instrução curta no material existente.
