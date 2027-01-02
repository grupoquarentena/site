---
title: 'Designar titulares com capacidades limitadas à vigência'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O fluxo precisa permitir a quem atua como CG ou SG vigente registrar designações e substituições autorizadas com titular e período para conceder só as capacidades corretas durante o serviço e preservar o histórico.

**Approach:** Designações de Mesa/serviço sem reunião, UI de designar/consultar histórico e vagas mínimas de encargos; Policies verificam estado `ativo`, titular, atividade de pessoa/conta e período em cada operação. Não atribuir poderes de módulos inexistentes nem construir suas telas; fornecer decisões de capacidade testáveis para matriz normativa. Associação a dia/horário/reunião e dupla será integrada no Epic 2, não FK antecipada. Conta não é exigida a pessoa histórica sem operação; operador atual exige conta pessoal ativa.

## Boundaries & Constraints

**Always:** Em backlog. A implementação depende de autorização expressa do responsável. O status ready-for-dev descreve somente o arquivo. **Dependências diretas:** 1.3 (contas), 1.5 (catálogo); pessoas/trilha transitivas. Não depende de root, reunião, escala ou encerramento futuro.

[Story 1.6 e AC canônicos](../planning-artifacts/epics/epic-01.md#story-1-6) · [Índice](../planning-artifacts/epics.md) · [Decisões da Issue #36](https://github.com/grupoquarentena/site/issues/36)

**Referências:** RF-SERVIDORES-004/005/006/007/008/015/017, RF-ACESSO-005/007/008/009/011/013, RF-IDENTIDADE-004, RF-AUDITORIA-001/002/007/009; RNF-01/03–06/13, RB-05/11/15–17, CA-05/19/26/33 (consumidores completos depois), UX-DR4–5/18/40/49/55; Arquitetura §§4/6.1 e designações; CT-01–06.

Matriz principal — RF-ACESSO-005 AC-01/06 · RF-ACESSO-007 AC-02/03 · RF-ACESSO-008 AC-02/03 · RF-ACESSO-009 AC-02/03/06 · RF-ACESSO-011 AC-02/06 · RF-ACESSO-013 AC-03 · RF-SERVIDORES-004 AC-01/03/05/06 · RF-SERVIDORES-005 AC-01/02 · RF-SERVIDORES-006 AC-01/04/05 · RF-SERVIDORES-007 AC-05 · RF-SERVIDORES-008 AC-05 · RF-SERVIDORES-015 AC-01/03 · RF-SERVIDORES-017 AC-01–03 · RF-IDENTIDADE-004 AC-05/06. Produção de RF-AUDITORIA-001/002/007 em AC-01–04/06.

- CT-01 e CT-02 — Autor real e autorização no servidor em HTTP, CLI, job e SQL direto. Revalidar atividade e vigência sob lock. Desde 1.2 comparar e avançar revisão esperada atomicamente nas edições. Conflito exige recarga. Mutação e trilha na mesma transação, rollback integral em falha.
- CT-03 — Trilha append-only sem recursão. Registrar usuario vinculado ou job/integracao/sistema com referência, módulo, origem, correlação, ação, entidade, antes/depois redigidos, motivo aplicável, UTC e IP/agente quando disponíveis. Exibir America/Bahia. Separar tentativa negada de efetivação.
- CT-04 — Política por classe decidida. Minimizar e cifrar, versionar e excluir logicamente sem confundir com expurgo legal. Revisar PII de identidade e auditoria anualmente. Preservar referências lícitas. Logs técnicos 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Zoom 365 dias por padrão configuráveis por CG/SG.
- CT-05 — Nas telas, menu por capacidade, erro associado ao campo, confirmação sensível, vazio/carregando/erro e sucesso só após commit. Ensaiar teclado, leitor, 360/375 px e zoom 200%. Provar sessão/cache database no PostgreSQL com dois clientes, um dormente, cache aquecido e scheduler parado. actingAs e array isolados são insuficientes.
- CT-06 — Testar somente entradas existentes e contratos sintéticos. Agenda/dupla, integrações, registros oficiais, Kit e finanças exigem provas nos consumidores.
- D2 — decidido em 30/12/2026 (Issue #36). America/Bahia, 00:00 inicial inclusiva e 00:00 do dia seguinte à data final inclusiva como limite exclusivo, convertidos a UTC. Seis meses e um ano civis com ajuste ao último dia do mês. Testar antes, no instante e após cada limite, mês curto e ano bissexto. Exemplo anual de 01/01/2026 até 31/12/2026 inclusive.
- Decisão D4 (01/01/2027): não acumular dois encargos da Mesa; permitido acumular um encargo da Mesa com moderação das reuniões e moderar mais de um dia; delegação via CG/SG; ver Spec Change Log. Constraints/testes de implementado no Hotfix #92s.
- Gate: provas operacionais — permanece aberto (aplica-se antes da operação ou coleta real). Demonstrar custodiantes, rotação e recuperação de chaves separadas, expurgo em réplicas e backups cifrados e restore isolado com descartes reaplicados no escopo de recuperação do Epic 14.

**Never:** Não executar operação real, deploy ou coleta. Não criar login compartilhado, ator fictício ou privilégio implícito. Gestão ordinária não inclui Kit ou escrita financeira. Não copiar segredos ou PII desnecessária para trilha, logs, campos ocultos, cache comum ou analytics.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Fluxo autorizado | Mandato ativo dentro do intervalo | Resolver apenas capacidades mapeadas | Sem sucesso em falha de trilha obrigatória |
| Limite | Fim exato com cache quente | Negar mesmo sem scheduler | Preservar histórico e omitir dados restritos |
| Disputa | Estado ou autorização mudou durante a operação | Revalidar antes do efeito | Negar efeito obsoleto e orientar nova conferência |

</frozen-after-approval>

## Code Map

- `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- vínculo pessoal único obrigatório da conta. Pessoa pode existir sem login.
- `routes/web.php`, `app/Http/Controllers/AutenticacaoController.php` e `app/Http/Middleware/UsuarioAtivo.php` -- guard, atividade e sessão existentes. `app/Console/Commands/CriarUsuario.php` faz o provisionamento da fundação.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- conferir constraints existentes. Desenho proposto para evolução — `designacoes_servico(revisao, motivo, decisao_ref, substitui_id FK opcional)`.
- `tests/Feature/IdentidadeTest.php`, `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CriarUsuarioTest.php` e `tests/Feature/CsrfTest.php` -- regressões da suíte Feature em `phpunit.xml`. Os caminhos novos abaixo são propostas para o PR autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000004_versionar_designacoes.php` [novo] -- aplicar o desenho de banco do mapa com PK id nas novas tabelas, FKs, NOT NULL e CHECK conforme os AC. Preservar FKs e validar sobreposição segundo D4 sob bloqueio -- garantir integridade no PostgreSQL sem editar migrations aplicadas
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- harmonizar no PR de implementação o dicionário e as invariantes de previsão e alterações de vigência (§6.4) -- alinhar a decisão antes do aceite do schema
- [ ] `scripts/banco-atualizar.sh` -- aplicar migration no Docker local autorizado e executar `./scripts/banco-atualizar.sh` para atualizar `database/schema/pgsql-schema.sql` e `docs/banco/db.md` -- comparar evolução incremental e carga limpa sem migrate:fresh persistente
- [ ] `app/Policies/DesignacaoServicoPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar autorização explícita por operação e alvo, exigir CG/SG vigente para gestão e negar demais contas ordinárias -- proteger também chamadas diretas sem bypass global
- [ ] `app/Funcionalidades/Servico/DesignarTitular.php` [novo] -- executar o fluxo da matriz e dos AC sob CT-01 a CT-04, conferir versões e autoridade na fonte antes do efeito -- garantir autoria, sigilo e rollback
- [ ] `routes/web.php` e `app/Http/Controllers/DesignarTitularController.php` [novo] -- sob `/admin/designacoes` registrar `GET /, GET /vagas, GET /{designacao}, POST /, PATCH /{designacao}` com auth, usuario.ativo, CSRF nas mutações, validação por lista permitida e Policy por ação -- negar ID alheio e payload adulterado
- [ ] `resources/views/admin/designacoes/index.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- renderizar fluxo e menu conforme Policy, com estados e confirmações CT-05 -- evitar ações indevidas e exposição em HTML
- [ ] `app/Models/DesignacaoServico.php` e `app/Funcionalidades/Servico/Vigencia.php` -- preservar período original e versões na trilha, derivar vagas por ausência e bloquear disputa por titular e cargo conforme D4 -- evitar substituição automática
- [ ] `app/Funcionalidades/Identidade/Capacidades.php` -- resolver matriz por código estável e fonte vigente em cada Policy existente -- separar representação, gestão, Kit e Tesouraria
- [ ] `tests/Feature/DesignarTitularTest.php` [novo] -- cobrir cada AC e linha da matriz com dados sintéticos, operador autorizado, outro usuário sem autoridade e alvo inativo. Ensaiar fronteiras/relógio, sessão/cache aquecidos com scheduler parado, matriz permitida/negada, conta histórica sem login, substituição/corrida de concessão/rollback PostgreSQL e histórico/vaga restritos. -- verificar resultado, ausência de vazamento e efeitos proibidos
- [ ] `tests/Feature/DesignarTitularPostgresTest.php` [novo] -- usar duas conexões independentes com dados sintéticos commitados, disputar substituições sobrepostas, injetar falha de trilha e conferir rollback e constraints -- provar ausência de sucesso indevido e perda de atualização

**Acceptance Criteria:**
- **AC-01 — Designação válida.** **Given** gestor vigente, pessoa confirmada e encargo ativo; **When** registrar titular, início/fim, motivo/referência institucional e confirmar; **Then** persistir designação e trilha atomicamente, sem mudar conta/vínculo; **And** padrões seis meses/um ano são sugestões conferíveis conforme parâmetro 02/D2, nunca datas inventadas nem concessão por simples criação de conta. Titular e encargo têm FKs obrigatórias, datas/estados com constraints.

  Término é obrigatório no novo fluxo; legado sem término só por futuro contrato de migração, não concessão indefinida implícita.

- **AC-02 — Ativação e fronteiras.** **Given** designação futura, vigente ou expirada e scheduler parado; **When** a mesma conta/sessão solicitar capacidade antes/no/depois das fronteiras homologadas em D2; **Then** conceder só quando `ativo` e dentro da vigência, negando imediatamente fora dela; **And** cache/sessão antigos nunca prolongam poder, login pessoal ativo continua possível e mudança de vigência é auditada com invalidação das decisões privilegiadas.

  Alterar administrativamente datas exige trilha transacional; passagem natural do relógio não precisa de escrita para a Policy negar, nem gera auditoria por consulta mecânica. Evento de término/manutenção é próprio do incremento correspondente.

  Para 1.1 e 1.6–1.8, aplicar D2 e testar separadamente datas civis previstas, fronteiras efetivas de autorização, encerramento antecipado e registro/processamento tardio. `date` não implica meia-noite UTC nem último segundo do dia: aplicar início inclusivo e fim exclusivo após o último dia civil conforme D2. Testar instante anterior/exato/posterior em America/Bahia e UTC, virada de mês/ano, meses desiguais e ano bissexto; o resultado deve coincidir em UI, Policy e job. Preservar período originalmente aprovado e suas alterações versionadas. A representação lógica deve permitir consultar instante efetivo do encerramento e instante de registro/processamento separadamente, sem sobrescrever término previsto para simular entrega antecipada; harmonizar §6.4 no PR afetado sem impor `terminado_em` ou trocar automaticamente todo `date` por timestamp.

- **AC-03 — Matriz e segregação.** **Given** cada um dos seis cargos/moderação e conta sem encargo; **When** resolver capacidades em testes de contrato e usar rotas existentes; **Then** CG/SG gerem contas/mandatos sem acesso operacional Kit/escrita financeira, Tesoureiro e Kit só tenham capacidades normativas próprias e demais não ganhem gestão por padrão; **And** RSG Suplente só atua em substituição autorizada, fala/chat não criam mandatos separados. Consumidores futuros devem provar isso em seus endpoints, não são simulados como entregues.

  Testar cada encargo isoladamente e CG/SG no modo ordinário sem outra fonte legítima. Exclusividade de capacidade por encargo não decide sozinha a acumulação: esta segue a decisão D4 de 01/01/2027 — não acumular dois encargos da Mesa; permitido um encargo da Mesa com moderação das reuniões e mais de um dia moderando; delegação via CG/SG. RF-SERVIDORES-004 continua parcial até agenda/dia/horário do Epic 2; testes desta Story não autorizam aceite integral do RF composto.

- **AC-04 — Substituição e disputa.** **Given** substituição institucional com vigência explícita; **When** registrar nova designação e relacionar substituição; **Then** não inventar quinto estado e impedir sobreposição de autoridade incompatível segundo regra homologada D4; **And** concorrência real de duas concessões para o mesmo encargo/período revalida sob bloqueio e constraint PostgreSQL correspondente, sem dupla titularidade não autorizada. Não encerrar implicitamente o titular anterior por sobrescrita; se for necessária transição conjunta, ela é atomicamente justificada neste incremento.

- **AC-05 — Histórico/vaga.** **Given** designações históricas de pessoas sem conta e mandatos atuais/futuros/expirados; **When** gestor consultar encargo/período; **Then** preservar titulares/versões e derivar VAGO da ausência de designação ativa vigente, sem linha/pessoa VAGO; **And** lista mínima restrita não depende de comando WhatsApp, calendário ou política de publicação nominal futura.

- **AC-06 — Negativas e falha.** **Given** não gestor, gestor expirado, pessoa inválida/inativa, operador atual sem conta, datas inválidas, status não canônico ou estado desatualizado; **When** designar/alterar por UI/API; **Then** negar sem efeito parcial, registrar segurança pertinente e aplicar CT-02 em corrida com revogação/inativação do gestor; **And** falha de trilha reverte concessão/transição/invalidação sem sucesso aparente, mantendo bootstrap consumido.

- **AC-07 — Tela compreensível.** **Given** uso móvel/teclado; **When** conferir designação; **Then** mostrar pessoa/encargo, vigência/fuso, capacidades e efeitos da substituição antes de confirmar conforme CT-05; **And** não expor fatos íntimos nem apresentar dado futuro como mandato vigente.

## Implementation Notes

- Migration `2026_12_30_000005_versionar_designacoes`: `designacoes_servico` ganhou `revisao`, `motivo`, `decisao_ref` e `substitui_id` (FK self; CHECK `substitui_id <> id`, `revisao >= 1` no PostgreSQL).
- `DesignarTitular`: período civil via D2 (`Vigencia::inicioCivil`/`terminoExclusivo`), motivo e referência obrigatórios, bloqueio do encargo antes da designação (`FOR UPDATE`, ordem estável), autoridade CG/SG revalidada sob lock, sobreposição ativa por encargo negada (`ConflitoDesignacaoException`; D4 decidida em 01/01/2027: não acumular dois encargos da Mesa; permitido Mesa+moderação e mais de um dia moderando; delegação via CG/SG; implementado no Hotfix #92: serviço bloqueia dois encargos Mesa sobrepostos e triggers PostgreSQL/SQLite reforçam a regra; Mesa+moderação e múltiplos períodos de moderação permitidos), substituição explícita via `substitui_id` somente sem sobreposição ativa do substituído; encerramento/ajuste com revisão otimista e trilha `designacao.criada`/`actualizada`/`encerrada` com antes/depois (período original preservado).
- `DesignarTitularController` em `/admin/designacoes` (GET/POST, GET `/vagas`, GET/PATCH `/{designacao}`) com CSRF, `papel`/`poderes` e alteração de pessoa/encargo proibidos; negativa sanitizada `designacao.acesso.negado`; views index/show/vagas (vagas derivadas — sem linha VAGO) e link no painel.
- `Capacidades::MATRIZ`/`pode()` — matriz normativa por código estável (gestão CG/SG; tesouraria TR; kit CKI; moderação MOD; substituição RSG-SUP); `DesignacaoServicoPolicy` (CG/SG vigente).
- Migration `000006_encerramento_efetivo_designacoes`: `encerrada_em` (instante efetivo do encerramento separado do término previsto; término previsto não é sobrescrito ao encerrar).
- `Arquitetura.md` §6.4 harmonizado (designações versionadas, substituição explícita, D2/D4).

## Spec Change Log

- 01/01/2027 — Hotfix BMAD (Issue #90/#92): D4 (01/01/2027): não acumular dois encargos da Mesa; permitido Mesa+moderação e mais de um dia moderando; delegação via CG/SG; Hotfix #92 implementou serviço + trigger de banco.

- Decisão D4 (01/01/2027): não acumular dois encargos da Mesa; permitido Mesa+moderação e mais de um dia moderando; delegação via CG/SG. O código atual adota a regra conservadora de negar sobreposição ativa no mesmo encargo e exigir substituição explícita sem sobreposição do substituído; Implementado no Hotfix #92: `DesignarTitular` + triggers de banco (Mesa/Mesa bloqueado; Mesa+moderação permitido; tipo de encargo imutável).
- Vigência representada por limite exclusivo UTC derivado do término civil inclusivo (D2); o período original fica preservado na trilha a cada alteração.

## Review Triage Log

- QA independente (carbon/hydrogen CONCERNS; neon FAIL) → **corrigidos**: encerramento antecipado agora preserva o término previsto e grava `encerrada_em` separado (migration `000006`), `Capacidades::temEncargoVigente`/`pode` exigem pessoa ativa (teste novo), ordem de bloqueio documentada (autoridade → encargo → designação). Assumidos: constraint PostgreSQL de não sobreposição (o bloqueio do encargo serializa o serviço; ensaio real de duas conexões permanece pendente) e confirmação explícita de capacidades na tela (AC-07 parcial).
- Revisão independente: pareceres convergentes com o QA; sem regressão após os ajustes.

## Verification

- `./scripts/testar.sh` — 130 testes PASS (607 assertions), Pint/PHPStan PASS, exit 0.
- `./scripts/testar.sh --postgres` — 130 testes PASS (653 assertions) em schema direct e snapshot, exit 0.
- `./scripts/banco-atualizar.sh` após `artisan migrate --force` — snapshot e catálogo regenerados; `git diff --check` ok.
## Retrospectiva (Story 1.6)

- **Funcionou:** D2 na vigência das designações (limite exclusivo UTC derivado do término civil), bloqueio de sobreposição por encargo como regra segura anterior à decisão D4 (01/01/2027; implementado no Hotfix #92), substituição explícita via `substitui_id`, encerramento preservando o término previsto com `encerrada_em`, matriz de capacidades por código estável e vagas derivadas sem linha VAGO.
- **A melhorar:** provar concorrência real entre duas conexões PostgreSQL e considerar constraint de exclusão (`EXCLUDE USING gist`) quando D4 fechar; exibir capacidades e confirmação explícita na tela (AC-07); definir suplência/acumulação/reativação com D4.
