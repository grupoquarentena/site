---
title: 'Registrar visitas, ingressos e conquistas preservando a identidade histórica'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** **Como** moderador responsável pelo registro, **quero** registrar visitas, ingressos e conquistas sem exigir conta para seus participantes, **para** preservar os fatos relatados e permitir reconciliação cuidadosa no futuro.

**Approach:** Validar pertencimento da visita, versionar listas por identificador estável e guardar confirmação do vínculo separada do nome.

## Boundaries & Constraints

**Always:** Seguir a [Story 5.3 e sua matriz](../planning-artifacts/epics/epic-05.md#story-5-3) e os [contratos globais](../planning-artifacts/epics.md).

**Dependências:** 5.2 e cadastro/contexto de pessoas do Epic 1 apenas quando disponível; criação de conta nunca é pré-requisito. **RF:** RF-ATA-013/016/017/019/020/027/028 e RF-IDENTIDADE-003; **RNF:** 03–06/13/15/17; **RB:** 03/05/14/20/21; **CA:** 07/29/36 parciais; **UX:** DR15/26–28/49/51–52. **Fatia:** listas estruturadas da ata e vínculo opcional confirmado; sem criar ficha de Kit ou usar dados de contato.

**Matriz RF → AC:** RF-ATA-013 AC-01–05, RF-ATA-016 AC-01/05, RF-ATA-017 AC-01/04, RF-ATA-019 AC-03/04, RF-ATA-020 AC-02, RF-ATA-027 AC-04/06, RF-ATA-028 AC-01–03, RF-IDENTIDADE-003 AC-04.

Planejamento condicionado em backlog. O parecer CONCERNS foi aceito e só 1.1 foi autorizada. Esta Story depende de autorização expressa do responsável, independentemente do frontmatter.

- CL-01 — Identificar ator pessoal, conta e pessoa ativas. Revalidar escopo e vigência por recurso em HTTP, CLI e job. Preservar direito próprio do remetente na retificação. Root excepcional exige motivo, modo, TTL e autoria.
- CL-02 — Uma ata por ocorrência. Comparar revisão atomicamente. Mutação, trilha redigida e intenções cabíveis confirmam ou revertem juntas. Registrar ator, origem, módulo, ação, entidade/ID, correlação, UTC, motivo aplicável e IP/agente disponíveis. Separar negações e leituras sensíveis sem recursão. Negar leitura obrigatoriamente auditada se falhar a trilha.
- CL-03 — Cifrar conteúdo privado, preservar versões e distinguir exclusão lógica de expurgo. Aplicar política decidida por classe para finalidade, acesso, guarda, custódia, chaves, descarte e restauração. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- CL-04 — Coluna única, teclado, leitor, contraste AA, movimento reduzido e estados vazio, carregando, erro e sucesso confirmado.
- CL-05 — Envio oficial, correção e anulação persistem evento mesmo sem consumidor ativo. Limitar dados a `ata_id`, `ocorrencia_id`, `versao`, `tipo`, `evento_id` e `correlacao`. Após commit revalidar versão, autoridade, flags, credenciais e destino. Distinguir solicitação, aceite, entrega comprovada, falha e incerteza. Aplicar limites e backoff seguro, reconciliar incerteza sem retry cego.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Usar America/Bahia, início inclusivo 00:00 e fim exclusivo 00:00 do dia seguinte à data final inclusiva, converter para UTC e calcular seis meses ou um ano no calendário civil.

- Gate: E14-recuperacao e provas operacionais de escala, autoridade e acessibilidade — permanece aberto (aplica-se antes de usar dados reais).
- Gate: D4, janela da dupla e regra de registro tardio e contingência CG/SG — permanece aberto (aplica-se antes de implementar a parcela dependente de escala ou habilitar apoio e envio excepcionais).
- Gate: tratamento de PII e ensaio de conteúdo misto na ata — permanece aberto (aplica-se antes de habilitar texto livre real, inclusive em correções).
- Gate: liberação editorial por classe, nomes históricos e opt-out — permanece aberto (aplica-se antes de divulgar conteúdo).
- Gate: D7 e elevação de 1.12 — permanece aberto (aplica-se antes de habilitar o ramo root).

D3, D5, D6, continuidade administrativa e E2-K seguem nos consumidores de credenciais, destituição, delegação, continuidade e pedidos mistos, sem autorizar essas capacidades aqui.

**Never:** Produzir indicadores, Kit, resumo ou envio por rascunho. Somar detalhe novamente ao total declarado, converter ausência em zero, lançar finanças, fundir pessoas automaticamente ou alterar nomes históricos. Expor dados de Kit ou Zoom, persistir ata no navegador, publicar pelo mero envio oficial ou fazer HTTP externo na transação.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Fluxo autorizado | Recurso vigente e ator legitimado | visita sem ingresso preserva origem | Sem confirmação se a operação falhar |
| Exceção | homônimo ou ingresso sem apelido | Preservar último estado comprovado | Não vincular automaticamente e rejeitar nome obrigatório ausente |
| Acesso indevido | ID de outra ocorrência sem competência | Nenhum dado ou efeito | Negar e registrar evento mínimo |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` e `app/Models/Pessoa.php` fornecem autenticação e identidade. A Policy complementa o middleware.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base sem atas. Conferir entregas predecessoras antes de aplicar os caminhos previstos abaixo.
- `resources/views/layouts/base.blade.php` fornece a estrutura visual. Seguir `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` na suíte Feature de `phpunit.xml`.

## Tasks & Acceptance

**Execution:**

- [ ] `routes/web.php` -- PATCH /admin/atas/{ata}/detalhes no grupo auth e usuario.ativo, com CSRF nas mutações -- proteger também chamadas diretas.
- [ ] `app/Policies/AtaPolicy.php` -- RegistrarDetalhes — editar detalhes da própria ocorrência e verificar acesso à pessoa sugerida consultando o recurso no servidor -- evitar autorização por ID, sessão antiga ou cargo genérico.
- [ ] `app/Http/Controllers/RegistrarDetalhesController.php` -- [novo] validar entrada por lista permitida, chamar authorize e delegar ao domínio -- responder sem eco de conteúdo privado.
- [ ] `app/Funcionalidades/Reunioes/RegistrarDetalhes.php` -- [novo] validar pertencimento da visita, versionar listas por identificador estável e guardar confirmação do vínculo separada do nome -- cumprir a matriz e os ACs abaixo.
- [ ] `database/migrations/2026_12_30_000003_registrardetalhes.php` -- [novo] origens_visita(nome), tipos_conquista(nome), visitas(ata_id, origem_visita_id, quantidade, observacao), ingressos(ata_id, visita_id, nome_original, pessoa_id nullable), conquistas(ata_id, tipo_conquista_id, quantidade, tempo_limpo, nome_original nullable, pessoa_id nullable). Em ingressos e conquistas prever nome_publico, publicacao_status e oculto. Garantir FK composta da visita na mesma ata. Usar id bigint PK, FKs, NOT NULL nos obrigatórios e UTC. Reutilizar estruturas já entregues -- garantir integridade também via SQL.
- [ ] `app/Models/OrigemVisita.php` -- [novo] mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `app/Models/TipoConquista.php` -- [novo] mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `app/Models/Visita.php` -- [novo] mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `app/Models/Ingresso.php` -- [novo] mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `app/Models/Conquista.php` -- [novo] mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `scripts/banco-atualizar.sh` -- executar `./scripts/banco-atualizar.sh` após aplicar migrations no PostgreSQL local, conferir `database/schema/pgsql-schema.sql` e `docs/banco/db.md` e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se mudar o contrato -- versionar o esquema comprovado.
- [ ] `resources/views/admin/atas/salvarcontagens.blade.php` -- incluir a seção desta Story no editor de 5.2 e compartilhar o estado da revisão -- evitar gravações concorrentes entre seções.
- [ ] `resources/views/admin/atas/registrardetalhes.blade.php` -- [novo] estender layouts.base, exibir ação, resultado e recuperação da matriz com erros associados e foco anunciado -- permitir operação móvel e por teclado.
- [ ] `tests/Feature/RegistrarDetalhesTest.php` -- [novo] usar duas pessoas e contas sintéticas, dupla escalada, terceira conta sem competência e duas ocorrências. Testar cada AC e linha da matriz, incluindo visita sem ingresso preserva origem, homônimo ou ingresso sem apelido, anônimo, ID trocado, conta inativa, revogação concorrente com cache quente e scheduler parado, falha da trilha e ausência de PII nas respostas indevidas -- provar resultado e ausência de efeitos proibidos.
- [ ] `tests/Feature/RegistrarDetalhesTest.php` -- exercitar duas conexões PostgreSQL com revisão concorrente, conferir rollback e constraints FK, NOT NULL, UNIQUE e CHECK aplicáveis -- validar atomicidade fora do SQLite.

**Acceptance Criteria:**

- **AC-01.** **Given** rascunho com total de visitas e ingressos; **When** incluir ingresso; **Then** exigir nome mínimo/apelido da ocorrência e refletir a relação lógica de ingresso associado a visita, sem impedir visita sem ingresso; **And** não duplicar contagem quando detalhes e totais declarados coexistirem; inconsistências geram aviso de conferência, não correção arbitrária.

- **AC-02.** **Given** visita; **When** registrar quantidade, origem e observação autorizada; **Then** salvar valores estruturados e preservar texto histórico, inclusive origem desconhecida declarada como desconhecida; **And** contato/endereço/campo operacional Kit não aparece no formulário ou log comum.

- **AC-03.** **Given** conquista; **When** informar quantidade, tempo limpo e nome/apelido quando houver; **Then** persistir valores válidos conforme requisito, preservando a declaração e sem fazer inferência de participação Zoom ou criar identidade automaticamente; **And** dado íntimo/nominal permanece restrito à finalidade, sem publicação por gravar a ata.

- **AC-04.** **Given** nome semelhante ou homônimo cadastrado em `pessoas`; **When** sugerir vínculo opcional a ingresso/conquista; **Then** mostrar contexto mínimo autorizado, exigir seleção/confirmação humana explícita e guardar referência separada do nome originalmente informado; **And** não exigir `usuario`, não fundir pessoas e não reescrever versões históricas quando cadastro for alterado. Entregar projeção de busca contextual própria deste consumidor, autorizada pela competência atual sobre a ocorrência, com ID estável e nome/apelido/contexto mínimo permitido, sem contatos/notas/Kit nem acesso à gestão cadastral de 1.2. Testar moderador autorizado, pessoa sem login, homônimos, outra ocorrência e perda de competência; resultado ambíguo permanece sem vínculo, sem ampliar a Policy administrativa de pessoas. A mesma projeção atende 5.4 AC-01.

- **AC-05.** **Given** edição/remoção de detalhe, reapresentação de formulário ou divergência com quantidade declarada; **When** salvar; **Then** aplicar versão esperada, autoria e coerência sem apagar histórico nem gerar evento Kit por rascunho; **And** resultado de contagem mostra separadamente total declarado e detalhes, sem somar ambos outra vez.

- **AC-06.** **Given** visitante, conta sem escala ou consulta pública a endpoints de detalhe; **When** acessar entradas nominais; **Then** negar exposição/edição por Policy e impedir índice/cache/exportação pública; **And** eventual publicação de nome mínimo obedece regras e opt-out do Epic 10, não esta edição.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` — saída zero, snapshot e catálogo refletem a migration sem mudanças alheias.
- `./scripts/testar.sh` — suíte Feature verde, incluindo RegistrarDetalhesTest e negativas de acesso.
- `./scripts/testar.sh --postgres` — integridade, concorrência e falhas transacionais passam no PostgreSQL.
- `git diff --check` — saída zero sem erros de espaços.

Validar em 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Observar a tarefa com servidor leigo, conferir foco, leitor e recuperação. Incluir instrução curta no material existente.
