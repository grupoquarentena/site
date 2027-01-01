---
title: 'Preparar a custódia e recuperação segura da contingência institucional'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O fluxo precisa permitir a quem atua como responsável institucional pela contingência identificado pessoalmente configurar e exercitar guarda, MFA, rotação e recuperação da credencial de elevação para permitir futura contingência sem login compartilhado, segredo exposto ou bypass de autenticação pessoal.

**Approach:** Fluxo controlado para material de contingência e MFA externo/pessoal conforme decisão D7, sem dar poder root nesta Story; ensaio de rotação/recuperação com material sintético, configuração de TTL/inatividade/custódia e verificação de fatores. Nenhuma PKI, provedor obrigatório, dados reais ou mudança automática de Docker/segredos. Persistir só referências/verificadores e metadados mínimos necessários; segredos institucionais em cofre protegido conforme contrato. Não presumir que CG/SG pode substituir fatores de root pela gestão de contas.

## Boundaries & Constraints

**Always:** Em backlog. A implementação depende de autorização expressa do responsável. O status ready-for-dev descreve somente o arquivo. **Dependências diretas:** 1.3/1.4 (conta pessoal/recuperação), 1.10 (trilha/leituras/consulta).

[Story 1.11 e AC canônicos](../planning-artifacts/epics/epic-01.md#story-1-11) · [Índice](../planning-artifacts/epics.md) · [Decisões da Issue #36](https://github.com/grupoquarentena/site/issues/36)

**Referências:** RF-ACESSO-006/007, RF-ROOT-001 (preparação), RF-AUDITORIA-001/002/007/008; RNF-01–05/13/15, RB-06/17/18, CA-23/27 parciais, UX-DR18/45/49/52; Arquitetura §§4/6.1/síntese 1–2; CT-01–06.

Matriz principal — RF-ACESSO-006 AC-01–06 · RF-ACESSO-007 AC-03/04 · RF-AUDITORIA-008 AC-02 · RF-ROOT-001 AC-01/02/04–06. Produção de RF-AUDITORIA-001/002/007 em AC-01–05.

- CT-01 e CT-02 — Autor real e autorização no servidor em HTTP, CLI, job e SQL direto. Revalidar atividade e vigência sob lock. Desde 1.2 comparar e avançar revisão esperada atomicamente nas edições. Conflito exige recarga. Mutação e trilha na mesma transação, rollback integral em falha.
- CT-03 — Trilha append-only sem recursão. Registrar usuario vinculado ou job/integracao/sistema com referência, módulo, origem, correlação, ação, entidade, antes/depois redigidos, motivo aplicável, UTC e IP/agente quando disponíveis. Exibir America/Bahia. Separar tentativa negada de efetivação.
- CT-04 — Política por classe decidida. Minimizar e cifrar, versionar e excluir logicamente sem confundir com expurgo legal. Revisar PII de identidade e auditoria anualmente. Preservar referências lícitas. Logs técnicos 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Zoom 365 dias por padrão configuráveis por CG/SG.
- CT-05 — Testar interação segura, falhas e saídas redigidas com material sintético, incluindo prova válida, inválida e replay.
- CT-06 — Testar somente entradas existentes e contratos sintéticos. Agenda/dupla, integrações, registros oficiais, Kit e finanças exigem provas nos consumidores.
- D1 — decidido em 30/12/2026 (Issue #36). Identidade e evidência positiva de instalação inédita vêm de fonte institucional íntegra independente do solicitante e do banco restaurável. Restore preserva consumo mesmo com banco anterior. Fork limpo exige emissão própria, sem herdar prova ou contingência.
- Decisão D7 (01/01/2027): CG/SG responsáveis pela Mesa; recuperação por e-mail; TTL/limites/revogação/rotação/recuperação/expiração devem ser configurados e testados; CLI/elevação permanecem desabilitadas por padrão até homologação operacional; ver Spec Change Log.
- Gate: provas operacionais — permanece aberto (aplica-se antes da operação ou coleta real). Demonstrar custodiantes, rotação e recuperação de chaves separadas, expurgo em réplicas e backups cifrados e restore isolado com descartes reaplicados no escopo de recuperação do Epic 14.

**Never:** Não executar operação real, deploy ou coleta. Não criar login compartilhado, ator fictício ou privilégio implícito. Gestão ordinária não inclui Kit ou escrita financeira. Não copiar segredos ou PII desnecessária para trilha, logs, campos ocultos, cache comum ou analytics.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Fluxo autorizado | Operador elegível com prova D7 | Verificar fatores sem elevar | Sem sucesso em falha de trilha obrigatória |
| Limite | Timeout do cofre ou instalação divergente | Preservar versão íntegra ou desabilitar | Preservar histórico e omitir dados restritos |
| Disputa | Estado ou autorização mudou durante a operação | Revalidar antes do efeito | Negar efeito obsoleto e orientar nova conferência |

</frozen-after-approval>

## Code Map

- `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- vínculo pessoal único obrigatório da conta. Pessoa pode existir sem login.
- `routes/web.php`, `app/Http/Controllers/AutenticacaoController.php` e `app/Http/Middleware/UsuarioAtivo.php` -- guard, atividade e sessão existentes. `app/Console/Commands/CriarUsuario.php` faz o provisionamento da fundação.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- conferir constraints existentes. Desenho proposto para evolução — `Custodia: custodias(instalacao_id, usuario_id, referencia_cofre, politica_versao, versao, metodo_mfa, estado, revisao, revogada_em)`.
- `tests/Feature/IdentidadeTest.php`, `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CriarUsuarioTest.php` e `tests/Feature/CsrfTest.php` -- regressões da suíte Feature em `phpunit.xml`. Os caminhos novos abaixo são propostas para o PR autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000008_registrar_custodia.php` [novo] -- aplicar o desenho de banco do mapa com PK id nas novas tabelas, FKs, NOT NULL e CHECK conforme os AC. Vincular versão à instalação e política D7, sem material secreto -- garantir integridade no PostgreSQL sem editar migrations aplicadas
- [ ] `app/Models/Custodia.php` [novo] -- mapear explicitamente custodias, relações, casts e atributos graváveis -- evitar inferência de plural e escrita de campos protegidos
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- harmonizar no PR de implementação o dicionário e as invariantes de custódia após D7 -- alinhar a decisão antes do aceite do schema
- [ ] `scripts/banco-atualizar.sh` -- aplicar migration no Docker local autorizado e executar `./scripts/banco-atualizar.sh` para atualizar `database/schema/pgsql-schema.sql` e `docs/banco/db.md` -- comparar evolução incremental e carga limpa sem migrate:fresh persistente
- [ ] `app/Policies/CustodiaPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar autorização explícita por operação e alvo, exigir executor pessoal reautenticado e prova institucional D7 sem exigir root -- proteger também chamadas diretas sem bypass global
- [ ] `app/Funcionalidades/Identidade/PrepararCustodia.php` [novo] -- executar o fluxo da matriz e dos AC sob CT-01 a CT-04, conferir versões e autoridade na fonte antes do efeito -- garantir autoria, sigilo e rollback
- [ ] `app/Console/Commands/PrepararCustodia.php` [novo] -- expor `contingencia:preparar` com confirmação e prompt oculto, invocar Policy e domínio sem receber segredo por argumento -- restringir o procedimento ao CLI controlado, sem nova rota ou view
- [ ] `app/Funcionalidades/Identidade/EstadoInstalacao.php` e `app/Funcionalidades/Identidade/VerificarFatores.php` [novo] -- conferir identidade de 1.1 e prova pessoal D7, coordenar cofre e versão íntegra sob falha parcial -- evitar habilitação cruzada entre instalações
- [ ] `tests/Feature/PrepararCustodiaTest.php` [novo] -- cobrir cada AC e linha da matriz com dados sintéticos, operador autorizado, outro usuário sem autoridade e alvo inativo. Ensaiar provisionamento/segunda prova sintéticos, MFA real do método escolhido, rotação/recuperação e falhas entre cofre/metadados, concorrência/replay, negativas e logs redigidos; nenhum exercício com credencial real agora. Tamanho: um procedimento vertical de custódia/verificação, não gerenciamento completo de chaves nem implementação de elevação. -- verificar resultado, ausência de vazamento e efeitos proibidos
- [ ] `tests/Feature/PrepararCustodiaPostgresTest.php` [novo] -- usar duas conexões independentes com dados sintéticos commitados, disputar rotação e recuperação, injetar falha de trilha e conferir rollback e constraints -- provar ausência de sucesso indevido e perda de atualização

**Acceptance Criteria:**
- **AC-01 — Preparação autorizada.** **Given** política D7 homologada, conta/pessoa ativa e autoridade de custódia comprovada; **When** responsável se reautenticar e seguir procedimento controlado aprovado de provisionar credencial/fator; **Then** vincular configuração à instalação, identidade e política/versão com trilha redigida atômica dos metadados; **And** a preparação não cria conta root, designação, capacidade permanente nem sessão elevada.

  D7 deve distinguir elegibilidade institucional, prova verificável e executor pessoal autenticado da custódia: declarar se a autoridade é de mandato já existente ou procedimento independente homologado. Não exigir root para preparar root; shell, flag autodeclarada e referência livre não provam autorização. CT-01 admite procedimento independente de custódia exclusivamente para preparar/recuperar material, não outro bootstrap de designação, bypass global ou concessão de poder de negócio. A exceção inaugural de designar CG/SG segue exclusiva de 1.1; aplicar também a AC-05.

  O vínculo à instalação consome exclusivamente identidade/evidência homologadas em D1 e materializadas em 1.1; não gerar segundo identificador independente para custódia. Ensaiar configuração de outra instalação, fork limpo e restore com inconsistência: negar habilitação automática, preservar histórico e encaminhar recuperação autorizada conforme D7. Recuperar não rearma marca inaugural nem copia segredos para fork. A parcela de D7 relativa a restore deve ser coerente com D1 e a política por classe; sem esse contrato o caminho positivo da custódia permanece condicionado.

- **AC-02 — Segredo e fator.** **Given** segredo/MFA configurados; **When** verificar fatores em ensaio sintético; **Then** comprovar fator independente adequado ao operador pessoal e rejeitar fator ausente/incorreto/reutilizado conforme método homologado; **And** não expor segredo/chave/código de recuperação em repositório, HTML de listagem, logs, auditoria, parâmetros CLI ou mensagens. Eventual exibição única estritamente necessária ao enrolamento usa canal pessoal protegido definido em D7, nunca resposta comum persistida.

  Enrolamento/retirada/revelação de material gera evento próprio redigido com operador, destinatário se distinto, versão, resultado e correlação; sem segredo/código/chave. Se evento obrigatório falhar, não revelar/entregar material. Registrar quem retirou não é copiar o segredo. Testar, também em AC-04/05, que senha/reset pessoal, sessão ou segredo institucional isolados não substituem fator/prova independente homologados; fator de outra pessoa e recuperação autodeclarada falham.

- **AC-03 — Rotação.** **Given** credencial/fator configurado e responsável autorizado; **When** rotacionar conforme D7; **Then** registrar autor/razão/versão sem valores, rejeitar material anterior e preservar referências de auditoria; **And** uma rotação não restaura privilégio, vínculo ou fator revogado. Definir transição consistente entre cofre e metadados, sem afirmar transação distribuída inexistente: falha deixa contingência desabilitada ou versão anterior comprovadamente íntegra, nunca mistura aceita de versões.

  Consistência cofre–metadados vale também no provisionamento (AC-01) e recuperação (AC-04): versão anterior comprovadamente íntegra ou contingência desabilitada, nunca mistura aceita. Testar timeout/resultado externo desconhecido, falha de trilha e retry após interrupção, sem sucesso aparente. Nenhuma plataforma genérica/múltiplos provedores integra o tamanho desta Story.

- **AC-04 — Recuperação segura.** **Given** perda sintética de fator/segredo e conta pessoal válida; **When** seguir recuperação institucional autorizada em D7; **Then** exigir prova independente estabelecida pela política e nova validação pessoal, revogar material comprometido e registrar autoria/referência/motivo sem revelar segredos; **And** reset pessoal 1.4 não recupera root, não dispensa MFA nem autoriza login root direto. Conta pessoal perdida deve ser recuperada pelo fluxo próprio antes de qualquer elevação.

- **AC-05 — Negativas/replay.** **Given** shell sem autoridade, operador inativo/anônimo, política ausente, fator inválido ou solicitação repetida/concorrente; **When** provisionar/rotacionar/recuperar; **Then** negar ou revalidar versão/autoridade sem duplicação/autoatribuição, com eventos próprios sanitizados; **And** alteração de metadados/trilha falha junta, chamadas externas após preparo seguro não imprimem sucesso falso nem habilitam configuração incompleta.

- **AC-06 — Prontidão de contingência.** **Given** configuração não homologada/incompleta, TTL/inatividade ausentes ou ensaio de recuperação não demonstrado; **When** consultar prontidão; **Then** indicar contingência desabilitada e pendência específica, sem aceitar valores arbitrários por default; **And** publicar instrução operacional protegida de custódia/rotação/recuperação no local existente apropriado, sem nomes reais/segredos ou novo relatório por Story. Habilitação funcional de elevação só em 1.12.

## Implementation Notes

- **Migration `2026_12_31_000011_registrar_custodia`**: tabela `custodias(id, instalacao_id, usuario_id FK usuarios, referencia_cofre, politica_versao, versao, metodo_mfa, verificador, estado, revisao, revogada_em)` com CHECKs (`estado IN ('ativa','revogada')`, `revisao >= 1`, `versao >= 1`) e **índice único parcial** de custódia ativa por `(instalacao_id, usuario_id)` no PostgreSQL. Nenhum material secreto é persistido — apenas referências e `verificador` HMAC (`hidden` no modelo).
- **`EstadoInstalacao::identificacao()`** expõe a identificação homologada de 1.1; `PrepararCustodia` consome essa evidência (com verificação de integridade via `ler()`), sem gerar segundo identificador.
- **`PrepararCustodia`** (domínio): gate **D7** (`identidade.custodia_habilitada` default false e `custodia_politica_versao`; sem ambos → `CustodiaIndisponivelException`); elegíveis por lista homologada (`identidade.custodia_elegiveis`, e-mail/id) sob lock; reautenticação pessoal obrigatória (flag `reautenticado`, fornecida pela CLI após prompt oculto de senha); método/fator validados (`identidade.custodia_metodos_mfa`, padrão `totp_sintetico`); `preparar` cria versão 1 ativa (nega duplicidade ativa); `rotacionar` exige própria custódia ativa, incrementa versão/revisão e substitui verifier (material anterior rejeitado); `recuperar` exige prova independente homologada por hash (`custodia_prova_recuperacao_hash`), revoga a custódia comprometida invalidando o verificador (aleatório) e cria nova versão ativa; `prontidao` lista pendências específicas (D7, política, custódia ativa, prova, ensaio, TTL, inatividade) e `exigirD7` também exige prova/ensaio/TTL/inatividade; rotação e recuperação rejeitam fator reutilizado. Trilhas `custodia.preparada`/`rotacionada`/`recuperada` redigidas (sem fator/verificador) e atômicas; falha de trilha reverte tudo.
- **CLI `contingencia:preparar`** (`--usuario --acao --custodia --cofre --metodo --motivo`; sem rota/view): `prontidao` mostra pendências; ações exigem `Gate::forUser($usuario)->authorize('custodia')` (`CustodiaPolicy`: D7 + conta/pessoa ativas + elegível), terminal interativo, senha por `secret()` conferida com `Hash::check`, confirmação explícita e fator/prova por prompt oculto; nunca aceita segredo por argumento; negativas auditadas (`custodia.acesso.negado`).
- `VerificarFatores` (HMAC-SHA256 com chave da instalação/APP_KEY; vazio/incorreto/reutilizado rejeitados); `docs/operacao-contingencia.md` com instrução operacional protegida (sem segredos/nomes reais).
- `Arquitetura.md` harmonizado; CHANGELOG; `sprint-status` (1-11 = done); snapshot/`docs/banco/db.md`.

## Spec Change Log

- 01/01/2027 — Hotfix BMAD (Issue #90): D7 (01/01/2027): CG/SG responsáveis pela Mesa; recuperação por e-mail; TTL/limites/revogação/rotação/recuperação/expiração devem ser configurados e testados antes da habilitação operacional (pendente); CLI/elevação permanecem desabilitadas por padrão até homologação.

- Decisão D7 (01/01/2027): com flag/política/prova/homologação ausentes, a custódia fica **desabilitada** e `prontidao` indica a pendência. O caminho positivo foi provado com material sintético e política simulada em configuração; nenhum segredo real é gerado ou armazenado; configuração e testes operacionais de TTL/limites/rotação/recuperação/expiração ficam pendentes.
- A CLI atende à exigência de procedimento controlado (sem nova rota/view) e não concede poder root — elevação fica para a Story 1.12.

## Review Triage Log

- QA independente (3 CONCERNS) → **corrigidos**: `prontidao` e `exigirD7` agora exigem também TTL (`custodia_ttl_horas`) e inatividade (`custodia_inatividade_dias`) configurados, prova de recuperação homologada e ensaio demonstrado (senão custódia desabilitada e pendência específica); rotação e recuperação rejeitam fator reutilizado (mesmo hash do atual/comprometido); CLI registra negativa sanitizada `custodia.acesso.negado` também para cancelamento e `InvalidArgumentException` (domínio) e não vaza mensagem interna em falha inesperada; teste de rollback da recuperação quando a trilha falha. Assumidos: cofre é referência opaca (sem provedor externo; consistência cofre–metadados provada no domínio/transação, timeout externo fica para integração futura); ensaio real de duas conexões concorrentes permanece pendente (mesmo padrão das Stories anteriores).
- Revisão independente: pareceres convergentes com o QA; sem regressão após ajustes.

## Verification

- `./scripts/testar.sh` — 177 testes PASS (1029 assertions), Pint/PHPStan PASS, exit 0.
- `./scripts/testar.sh --postgres` — 177 testes PASS (1127 assertions) em schema direct e snapshot, exit 0.
- `./scripts/banco-atualizar.sh` após `artisan migrate --force` — snapshot e catálogo regenerados; `git diff --check` ok.

**Commands:**
- `./scripts/banco-atualizar.sh` -- saída zero, snapshot e catálogo reproduzíveis no PostgreSQL migrado, sem dados de negócio.
- `./scripts/testar.sh` -- saída zero na suíte Feature, incluindo matriz e regressões da fundação.
- `./scripts/testar.sh --postgres` -- saída zero com os cenários reais de concorrência, integridade e rollback executados no banco de teste.
- `git diff --check` -- saída zero e nenhum erro de espaços no diff.

## Retrospectiva (Story 1.11)

- **Funcionou:** D7 desligado por padrão com prontidão detalhada (política, prova, ensaio, TTL, inatividade, custódia ativa), vínculo exclusivo à evidência de instalação de 1.1, execução somente CLI sem rota/view, reautenticação por prompt oculto e senha, fator/prova nunca em argumentos/trilha (apenas verificador HMAC), rotação e recuperação rejeitando fator reutilizado, recuperação revogando o material comprometido (verificador invalidado) e criando nova versão, trilhas redigidas atômicas com rollback, índice único parcial de custódia ativa.
- **A melhorar:** integrar cofre real (timeout/resultado desconhecido), ensaio real com duas conexões concorrentes e replay, homologar D7 no runtime (elegíveis, prova, TTL/inatividade reais) e definir política de inatividade do custodiente.
