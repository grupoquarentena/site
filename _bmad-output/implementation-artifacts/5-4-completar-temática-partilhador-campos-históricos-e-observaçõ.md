---
title: 'Completar temática, partilhador, campos históricos e observações'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** **Como** moderador da ocorrência, **quero** concluir os campos contextuais e narrativos da reunião, **para** substituir o formulário antigo sem perder informações importantes.

**Approach:** Reutilizar controle de revisão de 5.2, validar seletores e recusar conteúdo misto antes de flash de sessão, trilha ou snapshot.

## Boundaries & Constraints

**Always:** Seguir a [Story 5.4 e sua matriz](../planning-artifacts/epics/epic-05.md#story-5-4) e os [contratos globais](../planning-artifacts/epics.md).

**Dependências:** 5.2/5.3; apenas campos existentes na ata, sem exigir Kit, Zoom, Tesouraria ou Drive. **RF:** RF-ATA-004/013/014/015/021/027/028, contribuição RF-ATA-003; **RNF:** 03–07/13–15; **RB:** 01/03/05/14/21; **CA:** 02/20/29 parciais; **UX:** DR15/26–29/49/51. **Fatia:** completar formulário histórico sem duplicar armazenamento de pessoa ou módulo alheio.

**Matriz RF → AC:** RF-ATA-003 AC-03, RF-ATA-004 AC-04, RF-ATA-005 AC-04, RF-ATA-013 AC-02/03, RF-ATA-014 AC-02/05, RF-ATA-015 AC-02/03, RF-ATA-021 AC-01/03, RF-ATA-027 AC-01, RF-ATA-028 AC-03, RF-IDENTIDADE-003 AC-01.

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
| Fluxo autorizado | Recurso vigente e ator legitimado | tema e apelido confirmados sobrevivem à troca de editor | Sem confirmação se a operação falhar |
| Exceção | telefone misturado à narrativa | Preservar último estado comprovado | Solicitar saneamento sem guardar original |
| Acesso indevido | ID de outra ocorrência sem competência | Nenhum dado ou efeito | Negar e registrar evento mínimo |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` e `app/Models/Pessoa.php` fornecem autenticação e identidade. A Policy complementa o middleware.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base sem atas. Conferir entregas predecessoras antes de aplicar os caminhos previstos abaixo.
- `resources/views/layouts/base.blade.php` fornece a estrutura visual. Seguir `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` na suíte Feature de `phpunit.xml`.

## Tasks & Acceptance

**Execution:**

- [ ] `routes/web.php` -- PATCH /admin/atas/{ata}/contexto no grupo auth e usuario.ativo, com CSRF nas mutações -- proteger também chamadas diretas.
- [ ] `app/Policies/AtaPolicy.php` -- CompletarAta — editar contexto em rascunho e limitar consulta de pessoas consultando o recurso no servidor -- evitar autorização por ID, sessão antiga ou cargo genérico.
- [ ] `app/Http/Controllers/CompletarAtaController.php` -- [novo] validar entrada por lista permitida, chamar authorize e delegar ao domínio -- responder sem eco de conteúdo privado.
- [ ] `app/Funcionalidades/Reunioes/CompletarAta.php` -- [novo] reutilizar controle de revisão de 5.2, validar seletores e recusar conteúdo misto antes de flash de sessão, trilha ou snapshot -- cumprir a matriz e os ACs abaixo.
- [ ] `database/migrations/2026_12_30_000004_completarata.php` -- [novo] tematicas(nome), atas_tematicas(ata_id, tematica_id nullable, tema_original, partilhador_original, pessoa_id nullable), acrescentar a atas despesas_descricao, informacoes_adicionais, eleicoes, observacoes e complemento_outro. Usar id bigint PK, FKs, NOT NULL nos obrigatórios e UTC. Reutilizar estruturas já entregues -- garantir integridade também via SQL.
- [ ] `app/Models/Tematica.php` -- [novo] mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `app/Models/AtaTematica.php` -- [novo] mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `app/Models/Ata.php` -- mapear tabela, relações e casts do desenho acima, limitar atributos graváveis e ocultar dados privados -- evitar escrita indevida e serialização sensível.
- [ ] `scripts/banco-atualizar.sh` -- executar `./scripts/banco-atualizar.sh` após aplicar migrations no PostgreSQL local, conferir `database/schema/pgsql-schema.sql` e `docs/banco/db.md` e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se mudar o contrato -- versionar o esquema comprovado.
- [ ] `resources/views/admin/atas/salvarcontagens.blade.php` -- incluir a seção desta Story no editor de 5.2 e compartilhar o estado da revisão -- evitar gravações concorrentes entre seções.
- [ ] `resources/views/admin/atas/completarata.blade.php` -- [novo] estender layouts.base, exibir ação, resultado e recuperação da matriz com erros associados e foco anunciado -- permitir operação móvel e por teclado.
- [ ] `tests/Feature/CompletarAtaTest.php` -- [novo] usar duas pessoas e contas sintéticas, dupla escalada, terceira conta sem competência e duas ocorrências. Testar cada AC e linha da matriz, incluindo tema e apelido confirmados sobrevivem à troca de editor, telefone misturado à narrativa, anônimo, ID trocado, conta inativa, revogação concorrente com cache quente e scheduler parado, falha da trilha e ausência de PII nas respostas indevidas -- provar resultado e ausência de efeitos proibidos.
- [ ] `tests/Feature/CompletarAtaTest.php` -- exercitar duas conexões PostgreSQL com revisão concorrente, conferir rollback e constraints FK, NOT NULL, UNIQUE e CHECK aplicáveis -- validar atomicidade fora do SQLite.

**Acceptance Criteria:**

- **AC-01.** **Given** ata de ocorrência; **When** preencher temática e nome/apelido de partilhador; **Then** guardar valor histórico da ocorrência e permitir vínculo contextual opcional com `pessoas` mediante conferência de homônimos; **And** preservar original após correção cadastral sem exigir conta de login.

- **AC-02.** **Given** modalidade de informação objetiva com opção `outro`; **When** escolher `outro`; **Then** exigir complemento quando a regra aprovada o pedir e registrar contexto sem aceitar enumerador arbitrário; **And** campos subjetivos utilizam texto livre controlado e protegido conforme finalidade.

- **AC-03.** **Given** formulário completo do legado como referência; **When** revisar campos de presença, partilha, visitas/origem, ingresso/nome, conquista/tempo, tema/partilhador, 7ª Tradição/referência, despesas, adicionais, eleições e observações; **Then** assegurar representação de cada grupo de informação aplicável na ata e assinalar campos realmente ausentes; **And** sem preencher dados inexistentes com zero/nome fictício nem antecipar módulo financeiro/Kit. O legado é referência de paridade funcional, não permissão para copiar coluna Z/PII.

- **AC-04.** **Given** alteração de papel fala/chat dentro da dupla autorizada ou troca de editor; **When** continuar preenchimento; **Then** manter autoria de cada alteração e sugestão atual de responsável pela ata, sem perder campos salvos; **And** uso de escala nunca concede leitura fora da ocorrência.

- **AC-05.** **Given** textos com HTML/script, PII de Kit, telefone, endereço, links perigosos ou conteúdo incorreto; **When** editar/renderizar/consultar; **Then** tratar texto como não confiável e renderizar escapado, sem confundir escape/restrição da ata com autorização Kit; **And** não distribuir original por preview pública, toast, evento, log ou mensagem de resumo. Antes de habilitar texto livre com dados reais, homologar o tratamento de conteúdo indevido/misto e seus responsáveis no procedimento existente de finalidade/PII: contato/endereço/PII Kit não pode ser persistido nas versões comuns nem liberado à dupla, CG/SG ou exportadores por terem acesso à ata. O fluxo deve recusar o trecho indevido e permitir saneamento pelo próprio autor antes da gravação, sem reter o original em histórico/log/cache; eventual coleta necessária usa exclusivamente o fluxo privado Kit autorizado quando disponível. Aviso, autodeclaração, regex ou IA isolados não provam saneamento; ensaiar conteúdo misto, leitura posterior e falha da validação, mantendo esse uso real bloqueado enquanto tratamento/ensaio não forem homologados. Não criar papel de triador, acesso Kit ou dependência obrigatória do Epic 6 para a ata sintética.

- **AC-06.** **Given** edição concorrente e conexão intermitente; **When** salvar/retomar esta seção; **Then** aplicar o mesmo mecanismo de revisão/persistência da 5.2, com confirmação do último commit real e UX acessível; **And** recusa de gravação não deixa estado declarado como salvo.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` — saída zero, snapshot e catálogo refletem a migration sem mudanças alheias.
- `./scripts/testar.sh` — suíte Feature verde, incluindo CompletarAtaTest e negativas de acesso.
- `./scripts/testar.sh --postgres` — integridade, concorrência e falhas transacionais passam no PostgreSQL.
- `git diff --check` — saída zero sem erros de espaços.

Validar em 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Observar a tarefa com servidor leigo, conferir foco, leitor e recuperação. Incluir instrução curta no material existente.
