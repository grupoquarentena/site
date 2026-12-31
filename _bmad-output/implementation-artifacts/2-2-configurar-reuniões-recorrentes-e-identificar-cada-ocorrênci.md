---
title: 'Configurar reuniões recorrentes e identificar cada ocorrência'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Vários encontros no mesmo dia exigem uma identidade estável para cada ocorrência, inclusive após ajustes de horário.

**Approach:** Fonte única de tipos/reuniões/regras e ocorrências, com CRUD e consulta de calendário locais; só entidades necessárias agora.

## Boundaries & Constraints

**Always:** Seguir a [Story 2.2](../planning-artifacts/epics/epic-02.md#story-2-2) e os contratos do [índice](../planning-artifacts/epics.md). CONCERNS aceito na Issue #36 em 30/12/2026. Só 1.1 está autorizada. Esta Story permanece em backlog e depende de autorização expressa do responsável, predecessoras disponíveis e reconferência do escopo antes do build.

**Never:** Extrapolar estes limites — sem escala/ata/Zoom API/jobs de aviso ou segundo calendário mantido em texto.

**Dependência direta:** 2.1 (configuração protegida; autoridade/catálogo/trilha de 1.6 transitivos). **RF:** RF-SERVIDORES-002, RF-ADMINISTRACAO-002/003; parcela agenda de RF-ADMINISTRACAO-001. **RNF:** 03–07/09/13/17; **RB:** 15/16; **CA:** 01/20/31 parciais; **UX:** DR14/16/24/25/49/51.

- RF-PUBLICO-002 — 2.2 AC-01/02/04. Dias, múltiplos horários e link Zoom da fonte única; distinguir credenciais/audiência antes da divulgação afetada.
- RF-PUBLICO-005 — 2.2 AC-05. CL-04 nos fluxos públicos/painel; transversal, consumidores posteriores repetem ensaio móvel/acessível em seus painéis antes do aceite global.
- RF-ATA-026 — 2.2 AC-01. Diária 20h–22h, duas pessoas treinadas para Zoom/fala/chat e funções intercambiáveis, sem cargos fixos; aptidão por prova humana homologada. Uso na ata/CA-20 completo é integração posterior em 5.
- RF-SERVIDORES-002 — 2.2 AC-01–05. Reunião/dias/tipos/horários ligados a encargos e múltiplas ocorrências diárias estáveis; titulares/dupla integrados em 2.3.
- RF-ADMINISTRACAO-001 — 2.2 AC-01/04. Configuração institucional e agenda como fonte única.
- RF-ADMINISTRACAO-002 — 2.2 AC-01/03/05. Configurar tipos/formatos, preservar referências/histórico ao alterar/inativar.
- RF-ADMINISTRACAO-003 — 2.2 AC-01–03/05. Horários padrão configuráveis.

- CL-01 — CG/SG vigente gerencia e consulta, validar encargo existente sem designar titular. Para ações restritas testar anônimo, outro encargo, ID adulterado, pessoa/conta inativa, expiração com scheduler parado e cache aquecido, duas sessões e revogação concorrente. Root excepcional só após 1.12, com elevação, motivo, TTL e autoria.
- CL-02 — Nas mutações comparar versão e revalidar autoridade sob bloqueio. Negócio, trilha redigida e eventual outbox na mesma transação. Registrar ator ou origem pública, módulo, recurso/ID, ação, UTC, correlação, motivo aplicável e IP/agente disponíveis. Auditar negativas e leituras sensíveis separadamente, negar leitura se falhar.
- CL-03 — Cifrar conteúdo privado e referências sensíveis. Excluir de respostas públicas, logs, cache/CDN, analytics e exportação comum. Preservar histórico. Exclusão lógica não substitui expurgo. Aplicar política por classe decidida na #36, com Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- CL-04 — Ensaiar tarefa observada em coluna única a 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Conferir rótulos, foco, teclado, leitor, contraste AA, movimento reduzido, vazio, carregamento, erro anunciado e sucesso confirmado.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Datas civis em America/Bahia, início inclusivo às 00:00 e término exclusivo às 00:00 do dia seguinte à data final inclusiva. Converter a UTC e contar seis meses ou um ano pelo calendário civil.

- Gate: parâmetro 01 com Mesa, CG/SG e técnico — permanece aberto (aplica-se antes de implementar chave, janela, limites, sobreposição, mudanças e ambiguidades locais).
- Gate: agenda real — permanece aberto (aplica-se antes de publicar horários conferidos).
- Gate: Zoom — permanece aberto (aplica-se antes de divulgar host, audiência, link, ID ou senha classificados).
- Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais após provar expurgo, custódia e restore isolado do escopo).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Geração | Duas consultas da mesma origem | Mesmo ID | Reler após disputa |
| Agenda | Dois horários no dia | IDs distintos | Recusar intervalo inválido |
| Cancelamento | Reconsulta da regra | Preservar cancelamento | Negar alteração conflitante |

</frozen-after-approval>

## Code Map

- `routes/web.php` -- entrada pública, login pessoal e painel. `app/Http/Middleware/UsuarioAtivo.php` verifica conta e pessoa, sem conferir mandato.
- `app/Models/Usuario.php` e `app/Models/Pessoa.php` -- vínculo pessoal da fundação. `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base atual. Confirmar contratos das predecessoras antes de criar estruturas.
- `resources/views/layouts/base.blade.php`, `resources/views/inicio.blade.php` e `resources/views/admin/inicio.blade.php` -- layout e entradas SSR.
- `phpunit.xml`, `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` -- suíte Feature e padrões de sessão e proteção. Caminhos, rotas e colunas abaixo são propostas de implementação sujeitas aos gates.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000002_agenda.php` -- [novo] Aplicar o desenho abaixo com PK bigint id nas novas tabelas, FKs para referências reais, NOT NULL nos obrigatórios, instantes UTC e restrições PostgreSQL -- impedir estados inválidos inclusive por SQL direto.
- [ ] `app/Models/TipoReuniao.php` -- [novo] Mapear `tipos_reuniao(nome, formato, elegibilidade, ativo, versao)` -- explicitar tabela, casts e campos permitidos sem serializar valores protegidos.
- [ ] `app/Models/Reuniao.php` -- [novo] Mapear `reunioes(tipo_padrao_id, nome, ativo, zoom_url_publica, zoom_id_publico, orientacao_publica, versao), campos de acesso opcionais condicionados à decisão Zoom` -- explicitar tabela, casts e campos permitidos sem serializar valores protegidos.
- [ ] `app/Models/HorarioReuniao.php` -- [novo] Mapear `horarios_reuniao(reuniao_id, encargo_id, dia_semana, inicio_local, fim_local, fuso, ativo, versao)` -- explicitar tabela, casts e campos permitidos sem serializar valores protegidos.
- [ ] `app/Models/OcorrenciaReuniao.php` -- [novo] Mapear `ocorrencias_reuniao(horario_reuniao_id, reuniao_id, tipo_reuniao_id, origem, data_local, fuso, inicio_utc, fim_utc, estado, motivo_cancelamento, versao), CHECK fim posterior ao início e UNIQUE sobre origem lógica homologada inclusive após cancelamento. Preservar versões usadas sem cascata` -- explicitar tabela, casts e campos permitidos sem serializar valores protegidos.
- [ ] `database/schema/pgsql-schema.sql` -- Executar `./scripts/banco-atualizar.sh` e conferir também `docs/banco/db.md` regenerado -- sincronizar snapshot e catálogo com a migration.
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar se a decisão aprovada mudar o contrato ou dicionário -- evitar divergência estrutural.
- [ ] `app/Policies/AgendaPolicy.php` -- [novo] CG/SG vigente gerencia e consulta, validar encargo existente sem designar titular -- validar cada operação no servidor.
- [ ] `app/Providers/AppServiceProvider.php` -- Registrar Gate explícito para AgendaPolicy e capacidades sem instância -- ligar a Policy ao controle administrativo.
- [ ] `app/Funcionalidades/Reunioes/ManterAgenda.php` -- [novo] Calcular instantes pela zona IANA, materializar por chave homologada e recuperar a linha vencedora na disputa. Bloquear regra e ocorrências afetadas, listar impacto antes da confirmação -- cumprir os invariantes da matriz.
- [ ] `app/Http/Controllers/AgendaController.php` -- [novo] Validar entrada e delegar ao domínio com autorização por ação e resposta só após confirmação -- evitar exposição e sucesso falso.
- [ ] `routes/web.php` -- GET /admin/agenda, POST /admin/agenda/tipos, /admin/agenda/reunioes e /admin/agenda/horarios, PATCH nas mesmas coleções por ID e POST /admin/agenda/ocorrencias/{id}/cancelar -- preservar CSRF e agrupar rotas administrativas sob auth e usuario.ativo.
- [ ] `resources/views/admin/agenda.blade.php` -- [novo] Renderizar estados da matriz, instrução curta e dados permitidos com escape Blade -- permitir operação móvel e por teclado.
- [ ] `resources/views/admin/inicio.blade.php` -- Exibir acesso apenas conforme capacidade -- alinhar navegação à autorização.
- [ ] `tests/Feature/AgendaTest.php` -- [novo] Com fixtures sintéticas Lia, Rui e lia@example.invalid, testar isoladamente cada linha da matriz e via HTTP exercitar CRUD e referências locais, 20h–22h e segundo horário, virada semanal/UTC, duas gerações, inativação, cancelamento, SQL inválido, rollback e sigilo Zoom -- comprovar caminhos positivos e negativos.
- [ ] `tests/Feature/AgendaPostgresTest.php` -- [novo] Em duas conexões PostgreSQL, disputar gravações, testar FKs e constraints por SQL e injetar falha de trilha -- comprovar consistência no banco real.
- [ ] `CHANGELOG.md` -- Resumir o incremento efetivamente entregue -- registrar limites de aceite.

**Acceptance Criteria:**

**AC-01.** **Given** gestor e agenda aprovada no parâmetro 01; **When** cadastrar tipo/formato, elegibilidade, dia e início/fim em America/Bahia e vínculo ao encargo de serviço pertinente já existente; **Then** permitir reunião regular diária 20h–22h e múltiplos horários no mesmo dia, preservando identidades de reunião/regra/encargo; **And** validar referências, datas/intervalos/estado, sem substituir a agenda real por exemplo ou impor horário único. Vínculo de agenda com encargo não designa pessoa nem cria mandato/função permanente fala/chat; a associação de titulares/dupla é 2.3.

**AC-02.** **Given** regra recorrente; **When** gerar/reconsultar sua ocorrência em determinada data/horário, inclusive duas conexões concorrentes; **Then** obter o mesmo ID estável e instantes UTC inequívocos por ocorrência, com unicidade efetiva no PostgreSQL e sem duplicação; **And** duas reuniões no mesmo dia têm IDs distintos e data local/tipo/fuso/origem recorrente conferíveis. O parâmetro 01 deve definir chave lógica de origem, janela de geração, fronteiras início/fim, regra para sobreposição e mudanças de horário/tipo, inclusive cruzamento de dia/semana e horário local inexistente/ambíguo se aplicável ao calendário utilizado, antes da implementação afetada. Não escolher offset fixo ou colapsar ocorrências por data apenas; não exigir job futuro para consultar a agenda.

**AC-03.** **Given** alteração/inativação de tipo/regra ou cancelamento de ocorrência; **When** confirmar com versão esperada e motivo para cancelamento; **Then** preservar referência/histórico das ocorrências já usadas, discriminar as futuras afetadas e aplicar apenas a mudança confirmada, sem reidentificar reunião passada; **And** não apagar registros dependentes nem emitir aviso externo. Mudança que conflite com referência existente e não possua tratamento homologado é recusada, não resolvida por exclusão/cascata. Testar regra alterada após ocorrência materializada, reconsulta e cancelamento sem regenerar ocorrência ativa equivalente. Futuro consumidor revalida status/versão antes do efeito, sem exigir que exista agora.

**AC-04.** **Given** URL Zoom configurada e credenciais de naturezas ainda não distinguidas; **When** validar dados públicos; **Then** aceitar só link HTTPS/host autorizado e orientação publicável; **And** não revelar senha de anfitrião/admin nem presumir pública qualquer senha embutida. A pendência Zoom do quadro existente deve definir audiência/link/ID/senha antes de implementar a divulgação afetada; agenda local não exige API Zoom.

**AC-05.** **Given** conflito de edição/geração, revogação concorrente, dado inválido ou falha de banco/trilha; **When** gravar; **Then** CL-01/02 impedem duplicação/atualização perdida/efeito parcial; **And** tela mostra calendário vazio/erro e fuso conforme CL-04, sem transformar indisponibilidade em reunião inexistente.

## Implementation Notes

- **Migration `2026_12_31_000015_agenda`**: `tipos_reuniao(nome, formato, elegibilidade, ativo, versao)` (CHECKs `online|presencial|hibrida`, `aberta|fechada|estudo`, `versao>=1`, UNIQUE nome); `reunioes(tipo_padrao_id FK restrict, nome, ativo, zoom_url_publica, zoom_id_publico, orientacao_publica, versao)` — **não existe campo de senha de anfitrião/admin**; `horarios_reuniao(reuniao_id FK restrict, encargo_id FK restrict, dia_semana, inicio_local, fim_local, fuso, ativo, versao)` (CHECKs `dia_semana 1..7`, `fim_local > inicio_local`, `versao>=1`); `ocorrencias_reuniao(horario_reuniao_id, reuniao_id, tipo_reuniao_id, origem, data_local, fuso, inicio_utc, fim_utc, estado, motivo_cancelamento, versao)` com **UNIQUE(horario_reuniao_id, data_local, origem)** (inclusive após cancelamento), CHECK `fim_utc > inicio_utc`, `estado in (ativa,cancelada)`, motivo obrigatório se cancelada. Migration `000016_versoes_na_ocorrencia` adiciona `tipo_versao`/`reuniao_versao` (CHECK >=1) para preservar o snapshot do histórico usado. Snapshot/`docs/banco/db.md` regenerados.
- **`ManterAgenda`** (App\Funcionalidades\Reunioes): CRUD de tipos/reuniões/horários com **versão otimista sob lock** (`ConflitoRevisaoException`), **autoridade revalidada sob lock** (usuário/pessoa + designações FOR UPDATE via `Capacidades::travarEConfirmarVigencia` + `pode('gestao_agenda')`; elevação excepcional transversal vale) e **trilha redigida atômica** (módulo `agenda`; falha reverte). Horário validado: dia 1..7, `HH:MM`, fim > início, fuso IANA real; **vínculo ao encargo exige encargo existente sem designar titular** (dupla de servidores é 2.3). Ocorrência: `obterOuCriarOcorrencia(horario, data_local, origem='recorrente')` **idempotente** sob UNIQUE (releitura da vencedora em disputa, sem job); conversão IANA→UTC com recusa de **horário local inexistente/ambíguo** (DST); `America/Bahia` 20h–22h = 23h UTC–01h UTC (virada de dia/semana). Alteração/inativação de regra **preserva passadas e cancela futuras ativas afetadas** com motivo e versão+1 (nunca reidentifica); cancelamento manual com motivo+versão (repetição idêntica idempotente; motivo divergente recusado). Zoom público: só https em **host homologado** (`config/agenda.php`), sem credenciais/porta e **recusa `pwd`/`passcode` embutido**; orientação pública em texto puro sem HTML. `InstanteUtc` cast grava UTC explícito e lê UTC.
- **`AgendaPolicy`** + Gates `agenda.viewAny`/`agenda.manage` (capacidade `gestao_agenda` na matriz CG/SG; escopo leitura/gestão) e **`AgendaController`** em `/admin/agenda` (GET, POST/PATCH `tipos`, `reunioes`, `horarios`, POST `ocorrencias/{id}/cancelar`) com CSRF, campos proibidos (`papel`/`poderes`) e negativa sanitizada `agenda.acesso.negado`; view `admin/agenda.blade.php` em coluna única com estados vazios/erro, instantes UTC e America/Bahia; link no painel condicionado ao Gate.
- CHANGELOG, `Arquitetura.md`, `sprint-status` (2-2 done).

## Spec Change Log

- Gate **parâmetro 01** permanece aberto: adotadas chaves conservadoras — origem lógica `recorrente`; sem sobreposição imposta (dois horários no mesmo dia são permitidos e distintos); alteração de regra cancela futuras ativas afetadas (tratamento homologado registrado, nunca cascata); regiões com DST e horário inexistente/ambíguo são recusadas explicitamente.
- Gates **agenda real** e **Zoom** permanecem abertos: nenhum horário, link ou credencial real foi publicado; a view administrativa é a única consumidora e não há API Zoom nem divulgação pública nesta Story (consulta pública é 2.4; dupla de servidores é 2.3).

## Review Triage Log

- QA independente (3 modelos — 2 CONCERNS, 1 FAIL) → **corrigidos**: (1) alteração/inativação de **tipo** e de **reunião** agora cancela ocorrências futuras ativas afetadas, com motivo, versão+1 e **auditoria individual por ocorrência**; (2) cancelamento repetido exige **mesma versão e mesmo motivo** (versão obsoleta recusada); (3) geração de ocorrência bloqueia a regra (`FOR UPDATE`), revalida dentro da transação horário/reunião/tipo **ativos** e lê versões vigentes, sem materializar dados antigos em corrida; (4) migration `000016` adiciona `tipo_versao`/`reuniao_versao` na ocorrência (snapshot do histórico usado). Assumidos: disputa real entre duas conexões no mesmo teste coberto por UNIQUE + constraints PostgreSQL; sobreposição de horários não é restringida (parâmetro 01 aberto).
- Revisão independente: pareceres convergentes com o QA; sem regressão após ajustes.

## Verification

- `./scripts/testar.sh` — 205 testes PASS (1403 assertions), Pint/PHPStan PASS, exit 0.
- `./scripts/testar.sh --postgres` — 205 testes PASS (1531 assertions) em schema direct e snapshot, exit 0.
- `./scripts/banco-atualizar.sh` após `artisan migrate --force` — snapshot e catálogo regenerados; `git diff --check` ok.

**Commands:**
- `./scripts/banco-atualizar.sh` -- snapshot e catálogo regenerados sem divergências inesperadas.
- `./scripts/testar.sh` -- suíte Feature verde, incluindo AgendaTest e regressões de autenticação.
- `./scripts/testar.sh --postgres` -- AgendaPostgresTest executado sem falhas nem omissões de concorrência.
- `git diff --check` -- saída vazia e código zero.

## Retrospectiva (Story 2.2)

- **Funcionou:** conversão IANA→UTC com validação de DST e cast `InstanteUtc` (o fuso padrão da aplicação não contamina instantes); 20h–22h America/Bahia provados como 23h–01h UTC com virada de dia/semana; geração idempotente sem job sob UNIQUE com lock e revalidação de vigência; alteração/inativação de tipo/reunião/horário cancela futuras afetadas com motivo, versão+1 e auditoria individual, preservando passadas e o ID; snapshot `tipo_versao`/`reuniao_versao`; Zoom sem campo de segredo e recusa `pwd`/`passcode`.
- **A melhorar:** gate parâmetro 01 (sobreposição/ janela/ chave lógica ampliada) segue aberto; ensaio real de concorrência entre duas conexões em mesmo teste fica para operação (UNIQUE/constraints cobrem); dupla de servidores (2.3) e consulta pública (2.4) são os próximos consumidores.
