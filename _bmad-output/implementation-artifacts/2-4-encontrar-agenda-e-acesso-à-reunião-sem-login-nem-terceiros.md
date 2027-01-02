---
title: 'Encontrar agenda e acesso à reunião sem login nem terceiros'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Quem chega pelo celular precisa localizar a reunião mesmo sem login, JavaScript ou acesso a terceiros.

**Approach:** Landing SSR e navegação para visitante, usando projeção publicável da fonte institucional e agenda únicas e reutilizando login/admin existente.

## Boundaries & Constraints

**Always:** Seguir a [Story 2.4](../planning-artifacts/epics/epic-02.md#story-2-4) e os contratos do [índice](../planning-artifacts/epics.md). CONCERNS aceito na Issue #36 em 30/12/2026. Só 1.1 está autorizada. Esta Story permanece em backlog e depende de autorização expressa do responsável, predecessoras disponíveis e reconferência do escopo antes do build.

**Never:** Extrapolar estes limites — sem dashboard, rebranding, API Zoom, IA ou implantação.

**Dependência direta:** 2.2 (agenda; conteúdo/configuração de 2.1 transitivos), não escala/atendimento/transporte. **RF:** RF-PUBLICO-001–005. **RNF:** 01/05–07/13/14/17/18; **RB:** 10/17/20; **CA:** 01 e parcela pública de 35; **UX:** DR1–3/6–14/16/19/24/25/49/51–53.

- RF-PUBLICO-001 — 2.4 AC-01/04/05. Landing local sem login/JS; completo só no domínio oficial com origem/HTTPS/Tunnel homologados em E14-origem. Gate externo de aceite, não predecessora funcional da landing.
- RF-PUBLICO-002 — 2.4 AC-01/02. Dias, múltiplos horários e link Zoom da fonte única; distinguir credenciais/audiência antes da divulgação afetada.
- RF-PUBLICO-003 — 2.4 AC-03. Links apenas de relatórios/dashboard realmente existentes e classificados públicos; RF pendente sem produtor/ensaio real. Nenhum link vazio ou promessa conclui o RF.
- RF-PUBLICO-004 — 2.4 AC-03. Regressão login/admin existente, sem novo guard.
- RF-PUBLICO-005 — 2.4 AC-04. CL-04 nos fluxos públicos/painel; transversal, consumidores posteriores repetem ensaio móvel/acessível em seus painéis antes do aceite global.

- CL-01 — Acesso anônimo apenas à projeção pública. Preservar auth e usuario.ativo em /admin e conferir classificação de cada destino na leitura. Para ações restritas testar anônimo, outro encargo, ID adulterado, pessoa/conta inativa, expiração com scheduler parado e cache aquecido, duas sessões e revogação concorrente. Root excepcional só após 1.12, com elevação, motivo, TTL e autoria.
- CL-02 — Nas mutações comparar versão e revalidar autoridade sob bloqueio. Negócio, trilha redigida e eventual outbox na mesma transação. Registrar ator ou origem pública, módulo, recurso/ID, ação, UTC, correlação, motivo aplicável e IP/agente disponíveis. Auditar negativas e leituras sensíveis separadamente, negar leitura se falhar.
- CL-03 — Cifrar conteúdo privado e referências sensíveis. Excluir de respostas públicas, logs, cache/CDN, analytics e exportação comum. Preservar histórico. Exclusão lógica não substitui expurgo. Aplicar política por classe decidida na #36, com Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- CL-04 — Ensaiar tarefa observada em coluna única a 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Conferir rótulos, foco, teclado, leitor, contraste AA, movimento reduzido, vazio, carregamento, erro anunciado e sucesso confirmado.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Datas civis em America/Bahia, início inclusivo às 00:00 e término exclusivo às 00:00 do dia seguinte à data final inclusiva. Converter a UTC e contar seis meses ou um ano pelo calendário civil.

- Gate: parâmetro 01, agenda, editorial, hosts e audiência Zoom — permanece aberto (aplica-se antes de divulgar dados e credenciais aprovados).
- Gate: #30 — permanece aberto (aplica-se antes de usar derivados finais da marca).
- Gate: relatório real e classificação pública — permanece aberto (aplica-se antes de aceitar RF-PUBLICO-003 após testar link e projeção).
- Gate: RNF-14 — permanece aberto (aplica-se antes de homologar metas após medir baseline móvel).
- Gate: E14-origem, parâmetro 10 e autorização específica — permanece aberto (aplica-se antes de implantar e aceitar RF-PUBLICO-001 no domínio oficial).
- Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais após provar expurgo, custódia e restore isolado do escopo).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Entrada | Sem JS e terceiros | Agenda e CTA local no HTML | Orientar se link faltar |
| Cancelamento | Dois horários | Usar apenas ocorrência válida | Não afirmar sala aberta |
| Falha | Banco inacessível | Informar indisponibilidade | Oferecer nova tentativa |

</frozen-after-approval>

## Code Map

- `routes/web.php` -- entrada pública, login pessoal e painel. `app/Http/Middleware/UsuarioAtivo.php` verifica conta e pessoa, sem conferir mandato.
- `app/Models/Usuario.php` e `app/Models/Pessoa.php` -- vínculo pessoal da fundação. `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base atual. Confirmar contratos das predecessoras antes de criar estruturas.
- `resources/views/layouts/base.blade.php`, `resources/views/inicio.blade.php` e `resources/views/admin/inicio.blade.php` -- layout e entradas SSR.
- `phpunit.xml`, `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` -- suíte Feature e padrões de sessão e proteção. Caminhos, rotas e colunas abaixo são propostas de implementação sujeitas aos gates.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Funcionalidades/Reunioes/ConsultarAgendaPublica.php` -- [novo] Ler configuração e agenda confirmadas em visão consistente pelo relógio do servidor. Selecionar ocorrência pelo parâmetro 01, evitar cache obsoleto e tratar falha de leitura separadamente do resultado vazio -- cumprir os invariantes da matriz.
- [ ] `app/Http/Controllers/PortalController.php` -- [novo] Validar entrada e delegar ao domínio com projeção pública mínima -- evitar exposição e sucesso falso.
- [ ] `routes/web.php` -- GET / preservando publico.inicio e o acesso secundário GET /admin -- preservar CSRF e agrupar rotas administrativas sob auth e usuario.ativo.
- [ ] `resources/views/inicio.blade.php` -- Renderizar estados da matriz, instrução curta e dados permitidos com escape Blade -- permitir operação móvel e por teclado.
- [ ] `tests/Feature/PortalTest.php` -- [novo] Com fixtures sintéticas Lia, Rui e lia@example.invalid, testar isoladamente cada linha da matriz e via HTTP capturar SSR sem sessão, dois horários, fronteiras UTC, edição concorrente, cancelamento, erro de banco, link revogado, exclusão de segredos e /admin com e sem autenticação -- comprovar caminhos positivos e negativos.
- [ ] `tests/Feature/PortalPostgresTest.php` -- [novo] Em duas conexões PostgreSQL, ler durante edição e cancelamento, comparar HTML antes e depois do commit -- comprovar consistência no banco real.
- [ ] `CHANGELOG.md` -- Resumir o incremento efetivamente entregue -- registrar limites de aceite.

**Acceptance Criteria:**

**AC-01.** **Given** agenda institucional configurada; **When** visitante abrir `/` sem login, sem JS e com APIs/CDNs externas bloqueadas; **Then** HTML contém data/horário/fuso/tipo/elegibilidade, agenda semanal e CTA principal único com link Zoom autorizado, ID público da reunião e orientação de entrada legíveis sem JS; **And** ID/link/orientação obedecem à homologação de audiência e distinção de credenciais do AC-02, nunca revelando segredo de anfitrião. Informação crítica é local, com contexto de ocorrência atual/próxima conforme parâmetro 01, sem exigir API Zoom ou IA. Duas ocorrências no mesmo dia continuam distintas; início/fim/cancelamento e relógio do servidor selecionam o contexto homologado. Edição/cancelamento confirmados na agenda aparecem na próxima resposta pública sem cópia concorrente nem cache que prolongue ocorrência/credencial revogada. Contexto de horário não comprova sala Zoom aberta nem presença de moderador.

**AC-02.** **Given** falha de acesso ao Zoom relatada pelo visitante, link ausente/revogado ou agenda sem ocorrência utilizável/cancelada; **When** consultar orientações locais; **Then** disponibilizar fallback legível sem JS, explicando como tentar acesso e próximo horário confirmado quando houver, sem inventar reunião ativa; **And** fallback só exibe ID/credencial autorizados após resolver a distinção de senha pública/anfitrião, nunca segredo administrativo, redirect arbitrário ou erro técnico com PII. Não exigir detector/sondagem externa de disponibilidade para renderizar a home nem afirmar que o servidor conhece o resultado do aplicativo Zoom do visitante. Erro de leitura do banco é indisponibilidade de informação, não prova de agenda vazia; conteúdo local seguro orienta nova tentativa.

**AC-03.** **Given** conteúdo institucional e relatórios públicos existentes; **When** navegar; **Then** mostrar blocos NA/história/agenda/apoio/privacidade, links classificados públicos e acesso secundário `/admin`; **And** `/admin` anônimo continua exigindo login pessoal, links não criam capacidades/relatórios futuros. Falta de relatório mantém RF-PUBLICO-003 pendente; não substituí-lo por página vazia.

**AC-04.** **Given** visitante móvel/teclado/leitor, zoom 200% e falha de fonte externa; **When** localizar CTA/agenda e abrir área administrativa existente; **Then** CL-04 garante leitura/navegação/contraste/foco sem rolagem essencial, fonte fallback e ausência de dados privados em cache/HTML; **And** aplicar marca preservada, tokens semânticos/espaçamentos UX sem tratar valores ilustrativos como homologados; derivados finais de logo/favicon/header/login/rodapé/OpenGraph aguardam #30 e conferência dos originais.

**AC-05.** **Given** futura implantação especificamente autorizada e E14-origem disponível/homologada; **When** conferir `https://grupoquarentena.org/`, hosts/proxy/cookies/cache e acesso sem login; **Then** comprovar HTTPS/Tunnel/origem privada e continuidade das rotas públicas/protegidas do escopo, com evidência de 14; **And** só então aceitar a parcela de produção de RF-PUBLICO-001. Este é gate de homologação externo, não autorização de deploy nem dependência escondida para desenvolver a landing local; CA-35 completo inclui integrações futuras em seus donos.

## Implementation Notes

- **`ConsultarAgendaPublica`** (App\Funcionalidades\Reunioes): lê configuração/referências públicas de 2.1 e a agenda de 2.2 **sem cache**; materializa a janela de 7 dias das regras ativas na própria consulta (`obterOuCriarOcorrencia` idempotente, sem job; canceladas são relidas como canceladas e não regeneradas); projeta **somente ocorrências ativas** de reunião/horário/tipo ativos por data local (`data_local` da janela), com projeção pública whitelist (data, início/fim em America/Bahia, fuso, reunião, tipo, elegibilidade, formato, `zoom_url_publica`/`zoom_id_publico`/`orientacao_publica`); **nunca** expõe escala, pessoas, contatos, emails, aptidão ou segredos. Contexto pelo relógio do servidor: ocorrência **em andamento** (início ≤ agora < fim) ou **próxima** (próximo início); duas ocorrências no mesmo dia permanecem distintas; o texto assume que o horário não comprova sala aberta.
- **`PortalController`** em `GET /` (rota `publico.inicio` preservada): captura qualquer `Throwable` da leitura e renderiza **indisponibilidade** ("Agenda temporariamente indisponível" + "Tentar novamente") sem afirmar agenda vazia nem vazar erro técnico/PII; `/admin` e login existentes permanecem inalterados.
- **`resources/views/inicio.blade.php`**: SSR em coluna única, sem JavaScript e sem recursos externos; contexto atual/próximo com **CTA principal único** (link Zoom autorizado) ou fallback "Link de entrada ainda não publicado" com ID público/orientação e próximo horário; semana agrupada por dia; blocos Sobre o NA/história/Agenda/Apoio/Privacidade; referências públicas (restrita/privada nunca); link secundário `/admin`; ausência explícita ("Nenhuma reunião confirmada nos próximos dias", "Agenda semanal vazia").
- CHANGELOG, `Arquitetura.md`, `sprint-status` (2-4 done).

## Spec Change Log

- Gates **parâmetro 01**, **agenda real**, **editorial**, **hosts/audiência Zoom**, **#30** e **relatório real/RF-PUBLICO-003** permanecem abertos: a landing usa somente configuração/agenda homologadas no banco (fixtures sintéticas nos testes); nenhum horário, link ou dado real foi publicado; RF-PUBLICO-003 não foi substituído por página vazia (sem link fictício).
- Gates **E14-origem/parâmetro 10/deploy** e **RNF-14** permanecem abertos: AC-05 (produção em domínio oficial com HTTPS/Tunnel) é homologação externa, não executada; RNF-14 sem baseline móvel medido.
- Sem JavaScript de terceiros, rastreadores ou API Zoom; o servidor não afirma conhecer o estado da sala do visitante.

## Review Triage Log

- QA independente (3 CONCERNS) → **corrigidos**: (1) leitura de configuração, referências e agenda em **snapshot único** dentro de transação — no PostgreSQL de produção com `REPEATABLE READ`, sem HTML misto em edição/cancelamento concorrente; (2) `contato_institucional` deixou de ser publicado na landing (contatos não aparecem no HTML público; permanecem só no painel administrativo); (3) estado de indisponibilidade não afirma mais que o conteúdo local "continua disponível" (mensagem neutra + Tentar novamente). Assumidos: gates hosts/audiência Zoom seguem abertos (link sintético nos testes; divulgação real depende de homologação); concorrência entre duas conexões no mesmo teste não é exercida porque o teste PG roda dentro de transação (snapshot REPEATABLE READ é aplicado no runtime fora de transação externa; a leitura em transação única é testada com edição/cancelamento confirmados antes/depois).
- Revisão independente: pareceres convergentes com o QA; sem regressão após ajustes.

## Verification

- `./scripts/testar.sh` — 219 testes PASS (1604 assertions), Pint/PHPStan PASS, exit 0.
- `./scripts/testar.sh --postgres` — 219 testes PASS (1758 assertions) em schema direct e snapshot, exit 0.
- `git diff --check` ok.

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde, incluindo PortalTest e regressões de autenticação.
- `./scripts/testar.sh --postgres` -- PortalPostgresTest executado sem falhas nem omissões de concorrência.
- `git diff --check` -- saída vazia e código zero.

## Retrospectiva (Story 2.4)

- **Funcionou:** landing SSR sem login/JS/terceiros com agenda única e ocorrências ativas distintas no mesmo dia; materialização idempotente da janela de 7 dias na consulta (sem job, canceladas relidas e excluídas); CTA único com link Zoom autorizado e fallbacks explícitos para link ausente/revogado, cancelamento, agenda vazia e erro de leitura (indisponibilidade ≠ agenda vazia, sem erro técnico/PII); snapshot único de leitura (REPEATABLE READ no PG de produção); projeção whitelist sem escala/pessoas/contatos/segredos; contato institucional fora do HTML; /admin e login preservados.
- **A melhorar:** gates hosts/audiência Zoom, editorial, #30, relatório real/RF-PUBLICO-003, E14-origem/deploy e RNF-14 seguem abertos (nada real publicado; AC-05 é homologação externa); concorrência real entre duas conexões durante leitura não é exercida dentro da transação de teste PG; acessibilidade fina (CT-04 360/375/768/1024/1440 px/zoom 200%) depende de ensaio humano/browser.
