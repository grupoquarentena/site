---
title: 'Versionar modelos de mensagem e textos de comandos com prévia segura'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Falta garantir que a próxima comunicação use conteúdo aprovado sem alterar código nem divulgar informação indevida.

**Approach:** responsável autorizado pelo conteúdo institucional precisa editar e conferir modelos e textos parametrizados permitidos. Implementar VersionarModelo sob Policy explícita.

## Boundaries & Constraints

**Always:** [Story 4.3](../planning-artifacts/epics/epic-04.md#story-4-3). **Dependências diretas:** 4.2, 1.6. **RF:** RF-ADMINISTRACAO-004; parcelas RF-AUTOMACOES-018/022. **RNF:** 03–06/09/10/13/17; **RB:** 07/09/10/17/23; **CA:** 25 parcial; **UX:** DR13–14/18/43–44/49/51–52. **Fatia:** catálogo de modelos das ações já entregues, versões/prévia/teste/aprovação do conteúdo, não editor visual nem implementação de comandos do Epic 12.

Planejamento condicionado em backlog. Só 1.1 foi autorizada na Issue #36. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 4.3).

- CL-01 — Revalidar pessoa, conta, mandato, recurso e ação em HTTP, CLI e job. Root excepcional somente após 1.12 com motivo, modo, autoria e TTL.
- CL-02 — Comparar revisão atomicamente. Confirmar negócio, trilha redigida e intenção aplicável juntos. Registrar ator, origem, módulo, entidade/ID, ação, correlação, UTC, IP/agente disponíveis e motivo aplicável. Eventos próprios para negação, segurança e leitura sensível, sem recursão. Se auditoria obrigatória falhar, reverter ou negar leitura.
- CL-03 — Cifrar referências sensíveis, minimizar projeções, preservar versões e separar exclusão lógica de expurgo conforme política por classe decidida na #36.
- CL-04 — Mobile-first, coluna única, estados vazio/carregando/erro e sucesso só após commit. Instrução curta, foco, rótulos e erros anunciados.
- CL-05 — Efeito após commit com autoridade institucional, flag, versão, segredo e destino revalidados. Limitar tentativas, correlacionar e reconciliar incerteza sem retry cego.

Gate: autoridade editorial, variáveis, canais e tratamento das pendências — permanece aberto (aplica-se antes de publicar versão em produção).

Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais, com prova de chaves, expurgo e restore isolado).

Gate: homologação operacional — permanece aberto (aplica-se antes de envio real, com contrato autenticado, canal, autoridade, contatos, consentimento, flags, parâmetros 03/08/13, worker, scheduler e locks comprovados).

**Never:** Criar usuário técnico fictício, expor conteúdo privado em log, cache, navegador persistente ou exportação comum, inferir entrega por HTTP 200 ou antecipar módulos privados e editor visual.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|---|---|---|---|
| Fluxo autorizado | texto com variável de catálogo permitida | renderizar prévia sintética e aprovar nova revisão | Falha de trilha impede confirmação |
| Exceção | variável privada ou versão vencida | rejeitar sem substituir versão | Orientar sem expor dados |
| Acesso revogado | Mandato expirado | Negar sem efeito | Registrar evento próprio |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão pessoal e vínculo com pessoa.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Estrutura proposta abaixo.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de teste da fundação. Caminhos futuros propostos na execução.

| RF principal | Story / AC | Limite de aceite |
|---|---|---|
| RF-ADMINISTRACAO-004 | 4.3 AC-01–05 | Texto configurável aqui, handler efetivo em 12. |

## Tasks & Acceptance

**Execution:**

- [ ] `database/migrations/2026_12_30_000003_criar_modelos.php` [novo] -- criar com id bigint PK, instantes timestamptz, NOT NULL nos obrigatórios e CHECK de domínio `modelos_mensagem` (chave UNIQUE, conteudo, ativo, aprovado_em, versao), `versoes_modelo` (modelo_id FK, versao, conteudo protegido, autor_id FK, criado_em, aprovado_em, UNIQUE(modelo_id,versao)). Adicionar mensagens_saida.modelo_id FK opcional e preservar referência da versão fixa anterior -- garantir integridade inclusive em concorrência.
- [ ] `app/Models/ModeloMensagem.php` [novo] -- mapear modelos_mensagem com casts tipados e atributos sensíveis ocultos -- restringir gravação e serialização.
- [ ] `app/Models/VersaoModelo.php` [novo] -- mapear versoes_modelo com casts tipados e atributos sensíveis ocultos -- restringir gravação e serialização.
- [ ] `database/schema/pgsql-schema.sql` -- executar `./scripts/banco-atualizar.sh` e conferir também `docs/banco/db.md`. Harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se a decisão estrutural alterar o contrato -- manter snapshot e catálogo coerentes.
- [ ] `app/Policies/ModeloMensagemPolicy.php` [novo] -- verificar separadamente editar, visualizar, aprovar, testar por dono, recurso e vigência via 1.6. Registrar Policy explicitamente em `app/Providers/AppServiceProvider.php` quando sem descoberta automática -- negar por padrão inclusive IDs adulterados.
- [ ] `app/Funcionalidades/Comunicacao/VersionarModelo.php` [novo] -- renderizar prévia sintética e aprovar nova revisão. Resolver somente variáveis tipadas, comparar revisão e congelar histórico sem avaliar expressões -- evitar efeitos indevidos.
- [ ] `app/Funcionalidades/Comunicacao/EnviarMensagem.php` -- integrar VersionarModelo ao contrato de 4.2 com revalidação antes do efeito -- reutilizar estados, trilha e deduplicação.
- [ ] `routes/web.php` -- adicionar GET /admin/modelos e POST /admin/modelos/{acao} limitado às mutações listadas na Policy, com CSRF no grupo auth e usuario.ativo -- proteger entrada.
- [ ] `app/Http/Controllers/ModeloMensagemController.php` [novo] -- autorizar ação na Policy, validar escopo e devolver projeção mínima com no-store -- evitar vazamento.
- [ ] `resources/views/admin/modelos.blade.php` [novo] -- usar layouts.base e apresentar estado autorizado de modelos e orientação para variável privada ou versão vencida -- distinguir pendência de sucesso.
- [ ] `tests/Feature/ModeloMensagemTest.php` [novo] -- usar pessoa e conta sintéticas, relógio fixo e provedor fake. Cobrir cada AC e matriz, inclusive variável privada ou versão vencida, anônimo, outro encargo, expiração com scheduler parado, cache aquecido, revogação concorrente e falha de auditoria. No PostgreSQL usar duas conexões, verificar constraints, rollback e retomada após parada -- provar permissões e integridade.

**Acceptance Criteria:**

- **AC-01.** **Given** responsável com escopo de editar modelo e ação existente; **When** alterar texto e variáveis da allowlist, conferir prévia e confirmar aprovação da versão conforme autoridade homologada; **Then** persistir versão imutável anterior/autor/instante/trilha e indicar a versão vigente para próximos envios; **And** não impor segunda aprovação universal sem regra institucional, nem permitir que teste/prévia dispare produção implicitamente.
- **AC-02.** **Given** variável desconhecida, HTML/script/código/PHP/SQL/shell ou tentativa de inserir contato/segredo/campo restrito; **When** salvar/renderizar; **Then** rejeitar expressão não permitida e sanitizar saída segundo canal/audiência; **And** preview usa fixture sintética ou dados mínimos autorizados, sem resolver PII de módulo privado por variável.
- **AC-03.** **Given** texto retornável por comando WhatsApp e catálogo de textos institucionalmente autorizado; **When** editar/pré-visualizar o texto quando aplicável; **Then** guardar versão e demonstrar sua resolução pelo contrato de conteúdo sem receber/executar comandos inexistentes; **And** handlers em 12 usarão a mesma fonte, sem copiar textos autoritativos. RF-ADMINISTRACAO-004 tem configuração planejada aqui e prova no consumidor quando comando existir; !kit não é reintroduzido.
- **AC-04.** **Given** mensagem já expedida e nova versão do modelo; **When** consultar histórico/enfileirar próxima comunicação; **Then** preservar versão/texto autorizado da anterior no armazenamento protegido mínimo e usar versão aprovada nas novas; **And** política de mensagem já pendente versus nova versão é explícita e testada antes de habilitar, sem alterar retroativamente evidência nem reenvio automático. Retenção não autoriza corpo integral no log técnico.
- **AC-05.** **Given** duas edições, perda de autoridade ou teste de envio sem capacidade/destino; **When** salvar/aprovar/testar; **Then** aplicar CL-01/02/05, recusar versão obsoleta e teste externo não autorizado; **And** UI CL-04 diferencia prévia, teste restrito e envio real, sem sucesso falso. Autoridade editorial/variáveis/canais são parâmetros a homologar, não lacuna preenchida por suposição.

## Implementation Notes

- Migration `2027_01_02_000027_criar_modelos_mensagens`: `modelos_mensagem` (chave única, tipo mensagem/comando, ativo, conteúdo cifrado/hidden, variáveis, versão vigente, revisão otimista, aprovado_em), `versoes_modelo` (imutável após aprovação, conteúdo cifrado/hidden, autor/instante, única por modelo/versão) e `mensagens_saida.modelo_id` opcional.
- `VersionarModelo`: valida texto puro (rejeita HTML/script/PHP/SQL/shell e variáveis privadas/fora da allowlist), renderiza prévia sintética sem PII/efeito externo, salva rascunho imutável, aprova nova versão (sem segunda aprovação universal; atualiza vigente e preserva histórico), desativa modelo; falha de trilha reverte; concorrência por revisão otimista. `EnviarMensagem` captura modelo/versão aprovada na intenção, revalida no worker (modelo desativado/versão não aprovada suspende) e **política explícita**: pendências conservam a versão capturada (não migram para versão nova); novas intenções usam a versão vigente; legado fixo da 4.2 permanece apenas quando não há modelo cadastrado.
- Policy separa visualizar/testar (leitura) de editar/aprovar/desativar (escrita) via `gestao_comunicacao`; `/admin/modelos` no-store, old input allowlist, negativa auditada com 503 em falha de trilha; prévia/teste não persiste nem enfileira. Comandos do Epic 12 consumirão o mesmo catálogo; `!kit` não reintroduzido; gates editoriais/homologação seguem pendentes.
- Testes `ModeloMensagemTest` (4/74) e `ModeloMensagemPostgresTest` 1/21.

## Spec Change Log

## Review Triage Log

## Review Triage Log

- Revisão independente (16 modelos): aprovados exigem `previa_hash` da versão exata conferida (prévia de rascunho armazenada na sessão); comando restrito a `!ajuda/!status/!orientacao` (rejeita `!kit`); prévia/salvar rejeitam e-mail/telefone/URL literal/segredo; nome/tipo imutáveis após criação; criação serializada por advisory lock PG; histórico exibe autor/instantes; evidências alinhadas.
- QA independente (carbon/hydrogen/neon): validação reforçada contra payloads SQL/shell com comentários/operadores alternativos; versão de modelo protegida contra mutação/exclusão por evento do modelo e trigger PostgreSQL `versoes_modelo_imutavel`; testes negativos adicionados.

## Verification

- Testes: `ModeloMensagemTest` 4/116; `ModeloMensagemPostgresTest` 1/4; suíte SQLite **326 passed (2896 assertions)**; PostgreSQL direct+snapshot **326 passed (3100 assertions)**; Pint/PHPStan OK; snapshot atualizado.
- Determinismo temporal dos testes legados: `tests/TestCase` congela relógio em 01/01/2027 12:00 UTC; apoio sintético usa vigência até 31/12/2027 e o teste de revalidação no commit aponta para 2028.
- Acessibilidade visual manual pendente declarada.

**Commands:**

- `./scripts/banco-atualizar.sh` -- migrations aplicadas, snapshot e catálogo sincronizados.
- `./scripts/testar.sh` -- suíte Feature verde incluindo ModeloMensagemTest e negativas sem chamadas reais.
- `./scripts/testar.sh --postgres` -- duas conexões sem perda de revisão, duplicação ou commit parcial.
- `git diff --check` -- saída vazia e código zero.

Observar servidor leigo a 360/375/768/1024/1440 px e zoom 200%, teclado e leitor, contraste AA, movimento reduzido e ausência de rolagem horizontal essencial.
- Herdr rodada 1: aprovação vinculada a prévia emitida pelo servidor (`previas_modelo`, operador/modelo/versão/hash, uso único) com formulário de prévia por rascunho e envio de `previa_id`; CPF/CNPJ formatados rejeitados; teste cobre fluxo de prévia via aplicação.

## Retrospectiva (Story 4.3)

- **Funcionou:** catálogo versionado com prévia emitida pelo servidor e aprovação vinculada ao conteúdo exato, imutabilidade em evento+trigger, integração preservando versão capturada em pendências; achados de validação de código/PII e formulário foram corrigidos.
- **A melhorar:** separar desde cedo prévia de rascunho e evidência de conferência; próxima Story reutiliza `modelos_mensagem`/`versoes_modelo` e agendamento seguro sem prorrogar vigência.
- Review independente (correções #102): `registrarPrevia` revalida capacidade de leitura sob lock e registra trilha redigida `modelo.previa_emitida` na mesma transação.
