---
title: 'Escalar a dupla e alternar fala e chat com histórico'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** A dupla precisa trocar funções sem perder o histórico nem confundir a escala do dia com mandatos da Mesa.

**Approach:** CG/SG mantém escala por ocorrência e relação derivada por dia/horário/encargo; a dupla vê sua ocorrência e alterna fala/chat.

## Boundaries & Constraints

**Always:** Seguir a [Story 2.3](../planning-artifacts/epics/epic-02.md#story-2-3) e os contratos do [índice](../planning-artifacts/epics.md). CONCERNS aceito na Issue #36 em 30/12/2026. Só 1.1 está autorizada. Esta Story permanece em backlog e depende de autorização expressa do responsável, predecessoras disponíveis e reconferência do escopo antes do build.

**Never:** Extrapolar estes limites — não criar cargos da Mesa, login, treinamento/IA, comando !servidores ou ata; a aptidão é comprovada por procedimento humano homologado, não por presença/evento Zoom.

**Dependências diretas:** 1.7 (encerramentos/revogação) e 2.2 (agenda/vínculos); 1.6/busca/contas/catálogo/trilha transitivos. **RF:** RF-ATA-026, RF-SERVIDORES-009/016; integração consumidora de RF-SERVIDORES-004 (principal continua em 1) e do vínculo de RF-SERVIDORES-002. **RNF:** 03–06/13/15/17; **RB:** 05/11/14–17/21; **CA:** 08/19/20/26/29/33 parciais; **UX:** DR5/15–18/25/40/49/51/54.

- RF-PUBLICO-005 — 2.3 AC-05. CL-04 nos fluxos públicos/painel; transversal, consumidores posteriores repetem ensaio móvel/acessível em seus painéis antes do aceite global.
- RF-ATA-026 — 2.3 AC-01/02/05. Diária 20h–22h, duas pessoas treinadas para Zoom/fala/chat e funções intercambiáveis, sem cargos fixos; aptidão por prova humana homologada. Uso na ata/CA-20 completo é integração posterior em 5.
- RF-SERVIDORES-002 — 2.3 AC-01/03. Reunião/dias/tipos/horários ligados a encargos e múltiplas ocorrências diárias estáveis; titulares/dupla integrados em 2.3.
- RF-SERVIDORES-009 — 2.3 AC-03/05. Relação restrita; editorial público não presumido.
- RF-SERVIDORES-016 — 2.3 AC-01–05. Duas pessoas/funções intercambiáveis, sem dois cargos fixos.

- CL-01 — CG/SG vigente lista, escala e substitui. Integrante válido consulta e alterna apenas na própria ocorrência dentro da janela permitida. Para ações restritas testar anônimo, outro encargo, ID adulterado, pessoa/conta inativa, expiração com scheduler parado e cache aquecido, duas sessões e revogação concorrente. Root excepcional só após 1.12, com elevação, motivo, TTL e autoria.
- CL-02 — Nas mutações comparar versão e revalidar autoridade sob bloqueio. Negócio, trilha redigida e eventual outbox na mesma transação. Registrar ator ou origem pública, módulo, recurso/ID, ação, UTC, correlação, motivo aplicável e IP/agente disponíveis. Auditar negativas e leituras sensíveis separadamente, negar leitura se falhar.
- CL-03 — Cifrar conteúdo privado e referências sensíveis. Excluir de respostas públicas, logs, cache/CDN, analytics e exportação comum. Preservar histórico. Exclusão lógica não substitui expurgo. Aplicar política por classe decidida na #36, com Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- CL-04 — Ensaiar tarefa observada em coluna única a 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Conferir rótulos, foco, teclado, leitor, contraste AA, movimento reduzido, vazio, carregamento, erro anunciado e sucesso confirmado.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Datas civis em America/Bahia, início inclusivo às 00:00 e término exclusivo às 00:00 do dia seguinte à data final inclusiva. Converter a UTC e contar seis meses ou um ano pelo calendário civil.

- Gate: aptidão com Mesa, CG/SG e moderação — permanece aberto (aplica-se antes de implementar autoridade comprovadora e referência mínima).
- Decisão D4 (01/01/2027): não acumular dois encargos da Mesa; permitido Mesa+moderação e mais de um dia moderando; delegação via CG/SG. Parâmetros 01/02 e aptidão seguem pendentes; ver Spec Change Log.
- Gate: editorial de nomes — permanece aberto (aplica-se antes de publicar nomes de serviço externamente).
- Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais após provar expurgo, custódia e restore isolado do escopo).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Permuta | Lia e Rui na mesma dupla | Trocar ambas as funções | Reverter juntas se falhar |
| Substituição | Bia entra por Lia | Manter função de Rui | Negar terceiro indicado pelo par |
| Vaga | Mandato encerrado | Indicar falta de cobertura | Negar atuação |

</frozen-after-approval>

## Code Map

- `routes/web.php` -- entrada pública, login pessoal e painel. `app/Http/Middleware/UsuarioAtivo.php` verifica conta e pessoa, sem conferir mandato.
- `app/Models/Usuario.php` e `app/Models/Pessoa.php` -- vínculo pessoal da fundação. `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base atual. Confirmar contratos das predecessoras antes de criar estruturas.
- `resources/views/layouts/base.blade.php`, `resources/views/inicio.blade.php` e `resources/views/admin/inicio.blade.php` -- layout e entradas SSR.
- `phpunit.xml`, `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` -- suíte Feature e padrões de sessão e proteção. Caminhos, rotas e colunas abaixo são propostas de implementação sujeitas aos gates.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000003_escala.php` -- [novo] Aplicar o desenho abaixo com PK bigint id nas novas tabelas, FKs para referências reais, NOT NULL nos obrigatórios, instantes UTC e restrições PostgreSQL -- impedir estados inválidos inclusive por SQL direto.
- [ ] `app/Models/DesignacaoServico.php` -- conferir o modelo previsto em 1.6 e mapear horario_reuniao_id opcional com FK na migration desta Story se ainda ausente -- associar o titular ao horário sem duplicar mandato.
- [ ] `app/Models/EscalaReuniao.php` -- [novo] Mapear `escalas_reuniao(ocorrencia_id, designacao_servico_id, pessoa_id, usuario_id, funcao, aptidao_ref, inicio_utc, fim_utc, anterior_id, autor_id, motivo, versao, registrada_em, substituida_em), CHECK fala/chat, índices UNIQUE parciais por ocorrência + função e ocorrência + pessoa nas versões correntes. Compatibilizar horário da designação com horarios_reuniao e preservar histórico sem exigir login retroativo` -- explicitar tabela, casts e campos permitidos sem serializar valores protegidos.
- [ ] `database/schema/pgsql-schema.sql` -- Executar `./scripts/banco-atualizar.sh` e conferir também `docs/banco/db.md` regenerado -- sincronizar snapshot e catálogo com a migration.
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar se a decisão aprovada mudar o contrato ou dicionário -- evitar divergência estrutural.
- [ ] `app/Policies/EscalaReuniaoPolicy.php` -- [novo] CG/SG vigente lista, escala e substitui. Integrante válido consulta e alterna apenas na própria ocorrência dentro da janela permitida -- validar cada operação no servidor.
- [ ] `app/Funcionalidades/Servico/GerirEscala.php` -- [novo] Confirmar PK pela busca de pessoas, revalidar designações, aptidão e ocorrência sob bloqueio. Encerrar posições alteradas antes de inserir sucessoras na transação. Derivar vagas e relação por vigência -- cumprir os invariantes da matriz.
- [ ] `app/Http/Controllers/EscalaController.php` -- [novo] Validar entrada e delegar ao domínio com autorização por ação e resposta só após confirmação -- evitar exposição e sucesso falso.
- [ ] `routes/web.php` -- GET /admin/escalas, GET e PUT /admin/ocorrencias/{id}/escala, POST no mesmo recurso com sufixos /alternar e /substituir -- preservar CSRF e agrupar rotas administrativas sob auth e usuario.ativo.
- [ ] `resources/views/admin/escala.blade.php` -- [novo] Renderizar estados da matriz, instrução curta e dados permitidos com escape Blade -- permitir operação móvel e por teclado.
- [ ] `resources/views/admin/inicio.blade.php` -- Exibir acesso apenas conforme capacidade -- alinhar navegação à autorização.
- [ ] `tests/Feature/EscalaTest.php` -- [novo] Com fixtures sintéticas Lia, Rui e lia@example.invalid, testar isoladamente cada linha da matriz e via HTTP testar homônimos, permuta, substituição isolada, vaga, filtros, histórico, outra ocorrência, corrida com cancelamento/revogação e unicidade parcial. Uso em ata e CA-20 dependem do Epic 5 -- comprovar caminhos positivos e negativos.
- [ ] `tests/Feature/EscalaPostgresTest.php` -- [novo] Em duas conexões PostgreSQL, disputar gravações, testar FKs e constraints por SQL e injetar falha de trilha -- comprovar consistência no banco real.
- [ ] `CHANGELOG.md` -- Resumir o incremento efetivamente entregue -- registrar limites de aceite.

**Acceptance Criteria:**

**AC-01.** **Given** gestor vigente, ocorrência utilizável e designações de moderação válidas; **When** associar pessoas confirmadas pela busca a dia/horário/reunião e escalar cobertura; **Then** registrar duas pessoas distintas aptas a fala/chat, uma por função vigente na ocorrência, referenciando pessoa/conta/designação e ocorrência estáveis; **And** preservar mandato e conta pessoal, sem criar encargos permanentes de coordenador/secretário do dia nem duplicar homônimo. Revalidar elegibilidade do período escalado e autoridade atual de quem grava; conta atual ativa é obrigatória para quem operará a plataforma, sem exigir conta retroativa de pessoa histórica. Ausência de cobertura fica explícita como pendência/vaga derivada, nunca dupla completa, pessoa fictícia ou uma pessoa em duas funções. Registrar referência mínima da comprovação humana de aptidão para configurar Zoom e atuar em ambas as funções, conforme gate abaixo; não armazenar avaliação íntima nem inferir treinamento pelo Zoom.

**AC-02.** **Given** dupla válida; **When** um dos dois registrar alternância fala↔chat; **Then** permutar atomicamente as funções dos mesmos integrantes. **Given** substituição autorizada pelo gestor com pessoa/conta/designação e período válidos; **When** confirmar escala substituída, pessoa entrante, função e vigência; **Then** substituir somente aquele integrante/função, preservando o outro sem inversão involuntária e mantendo vínculo à escala anterior/autor/instante/motivo. **And** alteração pelo par fica limitada à própria ocorrência e aos mesmos dois integrantes, sem autoinclusão de terceiro; testar separadamente alternância e saída/entrada de substituto. Elegibilidade/compatibilidade de substituição e prova de aptidão devem ser homologadas junto aos parâmetros 01/02 e à decisão D4 de 01/01/2027 (sem acumular dois encargos da Mesa; permitido Mesa+moderação e mais de um dia moderando), antes da parte afetada, não por cargo na Mesa.

**AC-03.** **Given** escala futura/vigente e mandato expirado/entregue/destituído ou pessoa/conta inativa; **When** consultar relação restrita por dia/horário/encargo ou tentar atuar; **Then** derivar titulares/cobertura da vigência real, distinguir previsão de atuação atual e negar capacidade encerrada mesmo com scheduler parado/cache aquecido; **And** preservar histórico e mostrar cobertura faltante, sem remover outro mandato legítimo nem bloquear login pessoal por fim de mandato. Gestor consulta o conjunto institucional; moderador vê sua própria ocorrência; qualquer consulta mais ampla por outro encargo exige capacidade institucional explicitamente homologada, nunca mera posse de login/escala. A relação é gerada dos vínculos e vigências, não cópia editável em documento. Janela de alternância/atuação por ocorrência é homologada com parâmetro 01/D2 antes da implementação afetada, sem permissão perpetuada pela escala histórica.

**AC-04.** **Given** duas escalas/substituições simultâneas ou troca concorrente com revogação/cancelamento; **When** confirmar; **Then** constraints sobre escala vigente e revalidação PostgreSQL impedem duas pessoas na mesma função, a mesma pessoa nas duas posições e sobrescrita da escala anterior; **And** perdedor recarrega sem sucesso/efeito parcial, preservando versões históricas das substituições. Alternância e troca de titular são atômicas com trilha, sem estado intermediário utilizável; não usar UNIQUE irrestrita que impeça guardar o histórico. Anônimo, não escalado, integrante de outra ocorrência, pessoa/conta inativa e gestor expirado não alteram por ID/endpoint. Falha da trilha reverte a escala inteira; nenhuma mutação confirma após perder autoridade na revalidação sob bloqueio.

**AC-05.** **Given** tela móvel/teclado e consulta autorizada; **When** conferir dupla/vagas/troca; **Then** mostrar ocorrência, funções temporárias, nomes mínimos de serviço, vigência e histórico conforme CL-04; **And** não retornar contatos, motivo íntimo, Kit ou lista Zoom. Publicação externa de nomes de serviço exige diretriz editorial específica já pendente, não se deduz de opt-out de ingressos.

## Implementation Notes

- **Migration `2026_12_31_000017_escala`**: `designacoes_servico.horario_reuniao_id` opcional (FK restrict no PostgreSQL) — associa designação ao horário sem duplicar mandato; `escalas_reuniao(ocorrencia_id, designacao_servico_id, pessoa_id, usuario_id, funcao, aptidao_ref, inicio_utc, fim_utc, anterior_id self-FK, autor_id, motivo, versao, registrada_em, substituida_em)` com CHECKs (`funcao fala|chat`, `fim_utc > inicio_utc`, `versao >= 1`, aptidão/motivo não vazios) e **índices únicos parciais** `WHERE substituida_em IS NULL` por `(ocorrencia_id, funcao)` e `(ocorrencia_id, pessoa_id)` (PostgreSQL e SQLite) — histórico substituído permanece livre. Migration `000018_integridade_escala`: trigger PostgreSQL `escalas_reuniao_integridade_trigger` exige que `usuario_id` pertença à `pessoa_id` e que `designacao_servico_id` seja da mesma pessoa. Snapshot/`docs/banco/db.md` regenerados.
- **`GerirEscala`** (App\Funcionalidades\Servico\.): funções **temporárias** fala/chat sem cargos da Mesa; designação deve ser **do encargo do horário** e **cobrir o período** da ocorrência (status ativo, `encerrada_em` nulo); pessoas **distintas** com **conta atual ativa** (pessoa/conta inativa negadas); `aptidao_ref` obrigatória (3–200, referência mínima — sem prova por IA/presença Zoom; gate de aptidão aberto). `escalar` atômico (dupla, versão 1, trilha por linha, rollback em falha); `alternar` permuta atômica fala↔chat dos mesmos dois integrantes (versões esperadas; fecha antigas com `substituida_em`, cria sucessoras com `anterior_id`/versão+1 e trilha `escala_reuniao.alterada`), permitida a **gestor** ou **integrante da própria dupla dentro da janela** (`escala.janela_antes_minutos=30` antes do início até o fim) e negada a terceiro/fora da janela/capacidade encerrada (sem scheduler/cache); `substituir` isolado pelo gestor (função, entrante diferente da atual e da outra função, versão, motivo, preserva a outra função e o vínculo `anterior_id`); ocorrência cancelada não aceita escala; `relacao()` deriva titulares do encargo por vigência (previsão x vigência atual), cobertura `completa|incompleta|pendente`, vagas explícitas, alertas (designação não vigente/pessoa inativa/conta inativa) e histórico; visão restrita com nomes mínimos (sem contatos, Kit ou Zoom).
- **`EscalaReuniaoPolicy`** + Gates `escala.viewAny`/`escala.viewOcorrencia`/`escala.alternar`/`escala.substituir` (capacidade `gestao_escala` CG/SG na matriz; elevação transversal vale) e **`EscalaController`** em `/admin/escalas` (GET, filtros `data` e `encargo_id`), `/admin/ocorrencias/{ocorrencia}/escala` (GET/PUT) e sufixos `/alternar` e `/substituir` (POST) com CSRF, campos proibidos (`papel`/`poderes`) e negativa sanitizada `escala.acesso.negado`; views `admin/escalas.blade.php` e `admin/escala.blade.php` em coluna única; link no painel só para gestor.
- CHANGELOG, `Arquitetura.md`, `sprint-status` (2-3 done).

## Spec Change Log

- 01/01/2027 — Hotfix BMAD (Issue #90): D4 (01/01/2027): acúmulo Mesa+moderação permitido e mais de um dia moderando; dois encargos da Mesa não; delegação via CG/SG; ajustar cobertura/regras conforme decisão.

- Gate **aptidão** (Mesa/CG/SG/moderação) permanece aberto: aceita-se `aptidao_ref` declarada pelo gestor (referência mínima), sem validador de prova humana nem presença/Zoom/IA.
- Decisão D4 (01/01/2027): não acumular dois encargos da Mesa; permitido Mesa+moderação e mais de um dia moderando; delegação via CG/SG. Parâmetros 01/02 e aptidão seguem pendentes; janela de alternância adotada conservadoramente (30 min antes do início até o fim, configurável), designação precisa cobrir todo o período, substituição exige mesma função/encargo; ajuste de acumulação/sobreposição conforme D4 pendente.
- Gate **editorial de nomes** aberto: nomes de serviço exibidos apenas na área autenticada restrita (gestor ou integrante da própria ocorrência), nunca no portal público; sem contatos/Kit/Zoom na view.
- Dependência do uso em ata/CA-20 permanece para o Epic 5; planilha de servidores existente no banco não foi alterada (novas associações são via designações vigentes + `escalas_reuniao`).

## Review Triage Log

- QA independente (3 CONCERNS) → **corrigidos**: (1) pessoa inativa é recusada na validação da designação; (2) alternância revalida sob bloqueio **os dois** integrantes (designação vigente/status/período, pessoa ativa, conta ativa e, para o integrante que aciona, vigência atual) — capacidade encerrada de qualquer lado impede permuta e integrante encerrado recebe 403; (3) designação com `horario_reuniao_id` de outro horário do mesmo encargo é recusada; (4) histórico exibe `motivo` livre somente ao gestor (integrante vê "motivo restrito"); (5) migration `000018_integridade_escala` cria trigger PostgreSQL garantindo `usuario_id` e `designacao_servico_id` da mesma `pessoa_id` (SQL direto incoerente recusado). Assumidos: disputa real entre duas conexões no mesmo teste segue coberta por índices parciais/FKs/trigger PostgreSQL (http test transacional não commita para segunda conexão); janela/aptidão/D4 seguem gates abertos conforme Spec Change Log.
- Revisão independente: pareceres convergentes com o QA; sem regressão após ajustes.

## Verification

- `./scripts/testar.sh` — 213 testes PASS (1523 assertions), Pint/PHPStan PASS, exit 0.
- `./scripts/testar.sh --postgres` — 213 testes PASS (1665 assertions) em schema direct e snapshot, exit 0.
- `./scripts/banco-atualizar.sh` após `artisan migrate --force` — snapshot e catálogo regenerados; `git diff --check` ok.

**Commands:**
- `./scripts/banco-atualizar.sh` -- snapshot e catálogo regenerados sem divergências inesperadas.
- `./scripts/testar.sh` -- suíte Feature verde, incluindo EscalaTest e regressões de autenticação.
- `./scripts/testar.sh --postgres` -- EscalaPostgresTest executado sem falhas nem omissões de concorrência.
- `git diff --check` -- saída vazia e código zero.

## Retrospectiva (Story 2.3)

- **Funcionou:** funções temporárias fala/chat sem cargos de Mesa; vínculo a designação vigente do encargo do horário com validação de pessoa/conta ativas; permuta atômica dos mesmos dois com fechamento (`substituida_em`) + sucessora (`anterior_id`/versão+1) e trilha por linha; índices únicos parciais provados no PostgreSQL (histórico substituído livre); revalidação dos dois integrantes sob bloqueio e negação de capacidade encerrada sem scheduler; substituição isolada preservando a outra função; trigger PG de integridade de pessoa; relação derivada com titulares/cobertura/vagas/alertas/histórico e motivo livre restrito ao gestor.
- **A melhorar:** parâmetros 01/02, aptidão e editorial de nomes seguem pendentes (D4 decidida em 01/01/2027; janela conservadora de 30 min antes até o fim; designação precisa cobrir todo o período; sem validador de prova humana); disputa real de duas conexões no mesmo teste fica para operação (índices/FKs/trigger cobrem); uso em ata/CA-20 fica para o Epic 5; planilha de servidores existente no banco permanece intacta (associações via designações + escalas).
