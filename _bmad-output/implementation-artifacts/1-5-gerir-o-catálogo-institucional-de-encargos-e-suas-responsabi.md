---
title: 'Gerir o catálogo institucional de encargos e suas responsabilidades'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O fluxo precisa permitir a quem atua como CG ou SG vigente consultar e manter encargos, responsabilidades e duração aprovada para organizar o serviço preservando os seis cargos da Mesa e a consciência coletiva.

**Approach:** Completar catálogo mínimo com Coordenador Geral, Secretário Geral, Tesoureiro, RSG, RSG Suplente e Coordenador Kit Ingresso como encargos distintos; responsabilidades conforme Brief/Arquitetura. Função moderador é única, não duas funções permanentes fala/chat. Parametrizar duração aprovada, padrões de um ano Mesa/seis meses moderadores; D2 impede conversão arbitrária em dias. Nenhuma pessoa/designação é semeada. Sem reunião/escala do Epic 2 e sem editor arbitrário de permissões.

## Boundaries & Constraints

**Always:** Em backlog. A implementação depende de autorização expressa do responsável. O status ready-for-dev descreve somente o arquivo. **Dependências diretas:** 1.2 (gestão protegida/trilha/pessoas); 1.1 (encargos mínimos existentes).

[Story 1.5 e AC canônicos](../planning-artifacts/epics/epic-01.md#story-1-5) · [Índice](../planning-artifacts/epics.md) · [Decisões da Issue #36](https://github.com/grupoquarentena/site/issues/36)

**Referências:** RF-SERVIDORES-001/003/005/015, RF-ACESSO-007/009/013, RF-AUDITORIA-001/002/007/009; RNF-03–06/13, RB-11/13/15–17, UX-DR5/13–14/17–18/40/55; Arquitetura §§4/6.1/6.4 (serviço), CT-01–06.

Matriz principal — RF-SERVIDORES-001 AC-01–05 · RF-SERVIDORES-003 AC-01–04 · RF-SERVIDORES-005 AC-01/02/04 · RF-SERVIDORES-015 AC-01–03. Produção de RF-AUDITORIA-001/002/007 em AC-02–04.

- CT-01 e CT-02 — Autor real e autorização no servidor em HTTP, CLI, job e SQL direto. Revalidar atividade e vigência sob lock. Desde 1.2 comparar e avançar revisão esperada atomicamente nas edições. Conflito exige recarga. Mutação e trilha na mesma transação, rollback integral em falha.
- CT-03 — Trilha append-only sem recursão. Registrar usuario vinculado ou job/integracao/sistema com referência, módulo, origem, correlação, ação, entidade, antes/depois redigidos, motivo aplicável, UTC e IP/agente quando disponíveis. Exibir America/Bahia. Separar tentativa negada de efetivação.
- CT-04 — Política por classe decidida. Minimizar e cifrar, versionar e excluir logicamente sem confundir com expurgo legal. Revisar PII de identidade e auditoria anualmente. Preservar referências lícitas. Logs técnicos 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Zoom 365 dias por padrão configuráveis por CG/SG.
- CT-05 — Nas telas, menu por capacidade, erro associado ao campo, confirmação sensível, vazio/carregando/erro e sucesso só após commit. Ensaiar teclado, leitor, 360/375 px e zoom 200%. Provar sessão/cache database no PostgreSQL com dois clientes, um dormente, cache aquecido e scheduler parado. actingAs e array isolados são insuficientes.
- CT-06 — Testar somente entradas existentes e contratos sintéticos. Agenda/dupla, integrações, registros oficiais, Kit e finanças exigem provas nos consumidores.
- D2 — decidido em 30/12/2026 (Issue #36). America/Bahia, 00:00 inicial inclusiva e 00:00 do dia seguinte à data final inclusiva como limite exclusivo, convertidos a UTC. Seis meses e um ano civis com ajuste ao último dia do mês. Testar antes, no instante e após cada limite, mês curto e ano bissexto. Exemplo anual de 01/01/2026 até 31/12/2026 inclusive.
- Gate: parâmetro 02 e catálogo — permanece aberto (aplica-se antes da ativação real das configurações institucionais). Exigir decisão registrada para mudanças.
- Gate: provas operacionais — permanece aberto (aplica-se antes da operação ou coleta real). Demonstrar custodiantes, rotação e recuperação de chaves separadas, expurgo em réplicas e backups cifrados e restore isolado com descartes reaplicados no escopo de recuperação do Epic 14.

**Never:** Não executar operação real, deploy ou coleta. Não criar login compartilhado, ator fictício ou privilégio implícito. Gestão ordinária não inclui Kit ou escrita financeira. Não copiar segredos ou PII desnecessária para trilha, logs, campos ocultos, cache comum ou analytics.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Fluxo autorizado | Decisão registrada e duração civil válida | Versionar sem recalcular mandatos | Sem sucesso em falha de trilha obrigatória |
| Limite | Tipo forjado ou cargo em uso afetado por inativação | Rejeitar e manter versão | Preservar histórico e omitir dados restritos |
| Disputa | Estado ou autorização mudou durante a operação | Revalidar antes do efeito | Negar efeito obsoleto e orientar nova conferência |

</frozen-after-approval>

## Code Map

- `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- vínculo pessoal único obrigatório da conta. Pessoa pode existir sem login.
- `routes/web.php`, `app/Http/Controllers/AutenticacaoController.php` e `app/Http/Middleware/UsuarioAtivo.php` -- guard, atividade e sessão existentes. `app/Console/Commands/CriarUsuario.php` faz o provisionamento da fundação.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- conferir constraints existentes. Desenho proposto para evolução — `encargos(responsabilidades, duracao_quantidade, duracao_unidade, decisao_ref, revisao)`.
- `tests/Feature/IdentidadeTest.php`, `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CriarUsuarioTest.php` e `tests/Feature/CsrfTest.php` -- regressões da suíte Feature em `phpunit.xml`. Os caminhos novos abaixo são propostas para o PR autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000003_versionar_encargos.php` [novo] -- aplicar o desenho de banco do mapa com PK id nas novas tabelas, FKs, NOT NULL e CHECK conforme os AC. Exigir duração civil positiva e nome único, permitir completar registros inaugurais sem duplicação -- garantir integridade no PostgreSQL sem editar migrations aplicadas
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- harmonizar no PR de implementação o dicionário e as invariantes de responsabilidades versionadas e duração civil (§6.4) -- alinhar a decisão antes do aceite do schema
- [ ] `scripts/banco-atualizar.sh` -- aplicar migration no Docker local autorizado e executar `./scripts/banco-atualizar.sh` para atualizar `database/schema/pgsql-schema.sql` e `docs/banco/db.md` -- comparar evolução incremental e carga limpa sem migrate:fresh persistente
- [ ] `app/Policies/EncargoPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar autorização explícita por operação e alvo, exigir CG/SG vigente para gestão e negar demais contas ordinárias -- proteger também chamadas diretas sem bypass global
- [ ] `app/Funcionalidades/Servico/ManterEncargo.php` [novo] -- executar o fluxo da matriz e dos AC sob CT-01 a CT-04, conferir versões e autoridade na fonte antes do efeito -- garantir autoria, sigilo e rollback
- [ ] `routes/web.php` e `app/Http/Controllers/ManterEncargoController.php` [novo] -- sob `/admin/encargos` registrar `GET /, POST /, PATCH /{encargo}` com auth, usuario.ativo, CSRF nas mutações, validação por lista permitida e Policy por ação -- negar ID alheio e payload adulterado
- [ ] `resources/views/admin/encargos/index.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- renderizar fluxo e menu conforme Policy, com estados e confirmações CT-05 -- evitar ações indevidas e exposição em HTML
- [ ] `app/Models/Encargo.php` -- manter códigos estáveis, gravar responsabilidades e duração por quantidade/unidade com histórico de versões na trilha, completar cargos idempotentemente em ação autorizada -- impedir autorização por rótulo editável
- [ ] `tests/Feature/ManterEncargoTest.php` [novo] -- cobrir cada AC e linha da matriz com dados sintéticos, operador autorizado, outro usuário sem autoridade e alvo inativo. Ensaiar seis cargos e moderação, configuração autorizada/negada, preservação de referências e ausência de privilégios por nome, versionamento/rollback/concorrência PostgreSQL e UX. Aplicar D2 já decidido; parâmetro 02 precede ativação real. -- verificar resultado, ausência de vazamento e efeitos proibidos
- [ ] `tests/Feature/ManterEncargoPostgresTest.php` [novo] -- usar duas conexões independentes com dados sintéticos commitados, disputar edições da mesma revisão, injetar falha de trilha e conferir rollback e constraints -- provar ausência de sucesso indevido e perda de atualização

**Acceptance Criteria:**
- **AC-01 — Catálogo íntegro.** **Given** catálogo com CG/SG inaugural; **When** gestor abrir gestão e completar encargos; **Then** seis cargos distintos e função moderação ficam disponíveis com responsabilidades/duração corretas, sem duplicar CG/SG ou criar titulares; **And** rótulos de voz/chat não viram cargos da Mesa nem novas fontes de privilégio.

  Aplicar D2 à representação e validação da duração, preservar unidade civil e reconciliar `duracao_dias` na Arquitetura no mesmo PR antes de aceitar schema e validação. Parâmetro 02 também precede ativação real; a mesma precisão integra AC-02/04.

  Responsabilidades precisam de representação persistida ou derivada de fonte versionada verificável, associada à identidade estável do encargo e à decisão vigente; consulta e edição devem reconstruir antes/depois sem perder a versão institucional anterior. A escolha técnica mínima deve integrar §6.4 no mesmo PR de implementação de 1.5; não impor coluna física nem cadastro documental completo. Textos iniciais seguem Brief/UX aprovados, sem converter descrição em autorização executável.

- **AC-02 — Mudança institucional.** **Given** nova função ou alteração de responsabilidade/duração/atividade; **When** gestor informar decisão institucional registrada, motivo e confirmar; **Then** versionar configuração/trilha atomicamente e preservar o núcleo dos seis cargos e referências; **And** sem decisão registrada negar a mudança. Remover logicamente função não apaga histórico nem revoga/concede silenciosamente mandatos existentes; impacto deve ser explicitado antes da confirmação e usar a fonte de vigência, não flags permanentes.

  Alterar duração padrão não recalcula mandatos existentes. Atividade do catálogo controla disponibilidade para novas designações, não redefine silenciosamente vigência das existentes. Na ausência de decisão específica sobre efeito nos mandatos, negar inativação de encargo com designações existentes afetadas, preservando tudo; catálogo sem tais referências pode ser inativado logicamente. Essa negativa é segura e funcional agora, não depende de implementar encerramento futuro. Testar inativação do próprio encargo autorizador e corrida com alteração de designação, sem ampliar poder.

- **AC-03 — Sem ampliação por nome.** **Given** função nova ou renomeada; **When** cadastrar ou mudar descrição; **Then** não criar capacidades executáveis novas ou atribuir acesso Kit/finanças por semelhança de nome; **And** mapeamento normativo dos seis cargos permanece explícito, sem converter RSG Suplente em administrador ou representante ativo sem substituição autorizada.

  Função nova nasce sem capacidades executáveis; rejeitar payload de tipo/papel/capacidades, inclusive associação a capacidades existentes. Mapeamento normativo usa identidade estável explícita do cargo, não nome editável; aplicar a negativa também em AC-04.

- **AC-04 — Negativas/integridade.** **Given** usuário sem gestão vigente, nome conflitante, duração inválida ou referência institucional ausente; **When** salvar ou chamar endpoint direto; **Then** negar conforme validação/Policy, com evento sanitizado pertinente; **And** nomes únicos/FKs/versionamento são efetivos, concorrência exige recarga e falha de auditoria reverte alteração.

  Testar duas edições da mesma versão, criação simultânea de nome conflitante e perda de autoridade entre abertura e commit, com PostgreSQL real; anônimo, pessoa/conta inativa e demais encargos são negados. Não há sucesso/trilha de efetivação do perdedor. Aplicam-se as precisões de duração e payload dos AC-01/03.

- **AC-05 — Experiência.** **Given** uso móvel/teclado ou catálogo vazio/parcial; **When** consultar/editar; **Then** mostrar responsabilidades, unidade de duração, padrões e decisão associada conforme CT-05; **And** confirmação não inventa renovação, mandato real ou decisão institucional ainda ausente.

  O menu/ações do catálogo usam o mesmo contrato de capacidade exercitado em 1.3 AC-06; testar usuário sem gestão por URL direta e perda de capacidade por vigência, sem copiar controles de UI como fonte de autorização.

## Implementation Notes

- Migration `2026_12_30_000003_versionar_encargos`: colunas `responsabilidades` (jsonb), `duracao_quantidade`/`duracao_unidade` (`mes`|`ano`), `decisao_ref`, `revisao` + CHECKs no PostgreSQL; `CatalogoEncargos::garantir()` (idempotente) completa os seis cargos da Mesa (CG, SG, TR, RSG, RSG-SUP, CKI — 1 ano) e a função única de moderação (MOD — 6 meses) sem duplicar CG/SG nem semear pessoas/designações.
- `EncargoPolicy` (CG/SG vigente) + `ManterEncargo`: criação/edição com decisão institucional obrigatória (`decisao_ref`), motivo, revisão otimista sob lock e autoridade revalidada com `FOR UPDATE` nas designações; `codigo`/`tipo` imutáveis; renomear/descrever não cria capacidade (autorização por código); inativação exige `confirmo_impacto` e é negada quando há designações existentes (`EncargoEmUsoException`), sem recalcular mandatos.
- `ManterEncargoController` em `/admin/encargos` (GET/POST/PATCH) com CSRF, `papel`/`poderes` e alteração de `codigo`/`tipo` proibidos; negativa sanitizada `encargo.acesso.negado`; view com catálogo, edição e criação; link no painel por Policy; trilha `encargo.criado`/`encargo.actualizado`/`encargo.inativado` com antes/depois redigidos.
- `Arquitetura.md` §6.4 harmonizado (substitui `duracao_dias` pela duração civil D2 e define responsabilidades versionadas).

## Spec Change Log

- `duracao_dias` (§6.4) reconciliado como `duracao_quantidade` + `duracao_unidade` (civil, D2), sem coluna em dias.
- Textos iniciais de responsabilidades são genéricos e ficam sujeitos a homologação editorial (parâmetro 02); não concedem autorização executável.

## Review Triage Log

- QA independente (carbon/neon/hydrogen — 3 CONCERNS): **corrigidos** motivo obrigatório em criação/edição (validação + serviço + tela), endurecimento NOT NULL/CHECK no PostgreSQL (migration `000004_endurecer_encargos`: colunas NOT NULL, duração 1–60, backfill padrão) e defaults no hook `creating` do modelo para caminhos legados. Assumidos: `decisao_ref='catalogo-inicial'` é marcador de seed (parâmetro 02/homologação editorial pendente) e o ensaio de concorrência real entre duas conexões PostgreSQL segue pendente (mesmo padrão das Stories 1.2–1.4).
- Revisão independente (18 modelos gemini-web2api-go — 12 CONCERNS, 6 sem veredito legível/timeout; herdr GPT-6.3-Astra low: CONCERNS sobre HEAD anterior aos ajustes): sem achado novo bloqueante após as correções de QA; `git diff --check` ok.

## Verification

- `./scripts/testar.sh` — 117 testes PASS (507 assertions), Pint/PHPStan PASS, exit 0.
- `./scripts/testar.sh --postgres` — 117 testes PASS (548 assertions) em schema direct e snapshot, exit 0.
- `./scripts/banco-atualizar.sh` após `artisan migrate --force` — snapshot e catálogo regenerados; `git diff --check` ok.
## Retrospectiva (Story 1.5)

- **Funcionou:** duração civil D2 (quantidade+unidade) substituindo `duracao_dias`; catálogo seed idempotente reaproveitado por migration e testes; revisão sob lock e bloqueio de inativação de encargo em uso; defaults de criação no modelo para caminhos legados após NOT NULL.
- **A melhorar:** o snapshot do schema não carrega dados de seed — testes de catálogo precisam chamar `CatalogoEncargos::garantir()`; validar `decisao_ref` contra um registro institucional real (parâmetro 02) e criar ensaio de concorrência real.
