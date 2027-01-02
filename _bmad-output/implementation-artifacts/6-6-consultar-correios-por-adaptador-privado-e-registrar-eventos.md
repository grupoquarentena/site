---
title: 'Consultar Correios por adaptador privado e registrar eventos únicos'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O Coordenador Kit vigente precisa acompanhar rastreio automático e manual com tratamento de falhas para ver eventos confiáveis sem criar duplicatas ou interromper Kit.

**Approach:** Normalizar tempo e identidade antes de inserir. Revalidar remessa aberta e autoridade antes da consulta e da gravação. Tratar timeout, HTTP inválido, `429 rate_limit`, `502 portal_indisponivel`, `503 desafio_falhou` e rejeição com backoff, jitter, limites e circuit breaker. Auditar atualização manual.

## Boundaries & Constraints

**Always:** Aplicar os [contratos CL-01–05](../planning-artifacts/epics.md) e a [Story 6.6](../planning-artifacts/epics/epic-06.md#story-6-6). RNF-01/03–05/08/09, RB-07/17, CA-16, UX-DR35/36; autenticação Bearer obrigatória e nenhuma PII além do código no serviço.

**Never:** Correios continua no serviço próprio `cirinho/rastreio-correios` (Python/FastAPI, stack `rastreio-correios`) separado; Laravel usa REST privado autenticado (`Authorization: Bearer`), não inclui scraping PHP. Não inferir identidade pelo Zoom, unir homônimos ou expor PII em grupo, navegador persistente, logs, cache, analytics ou export comum.

**Dependências diretas/capacidades:** 6.4/6.5; serviço próprio `cirinho/rastreio-correios` (stack `rastreio-correios`, porta 18000 no nó hermes (escuta em 0.0.0.0; exigir firewall/ACL)) via REST privado com `API_TOKEN`/Bearer (`GET /v1/rastreio/{codigo}`, `POST /v1/rastreio` para 2–20 códigos). **RF principais:** `RF-KIT-009`, `RF-KIT-010`, `RF-KIT-015`, `RF-KIT-016`, `RF-AUTOMACOES-006`.

**Matriz de cobertura:** RF-KIT-009 AC-01–04, RF-KIT-010 AC-01–04, RF-KIT-015 AC-01–04, RF-KIT-016 AC-01–04, RF-AUTOMACOES-006 AC-01–04, RF-KIT-017 AC-01–04.

- Revalidar pessoa, conta e mandato exclusivo do Coordenador Kit antes do commit e da entrega. Rotina exige autoridade institucional própria. Root somente via 1.12 com elevação pessoal, MFA, motivo, TTL e auditoria reforçada.
- Auditar leitura sensível antes de liberar dados e negar se falhar. Comparar versão atomicamente. Gravar alteração, trilha sem conteúdo privado (autor, ação, origem, recurso, correlação, motivo e instante UTC), evento e intenção aplicáveis na mesma transação. Preservar histórico e NULL distinto de zero.
- HTTP externo só após commit. Revalidar flag, segredo, canal e destino, limitar tentativas e distinguir solicitação, aceite, entrega comprovada, falha e incerteza. Reconciliar resultado incerto sem retry cego.

Parecer CONCERNS aceito. Só 1.1 autorizada. Esta Story continua em backlog e depende de autorização expressa do responsável e dos produtores reais da capacidade.

D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Usar America/Bahia de 00:00 inicial inclusivo a 00:00 exclusivo do dia seguinte ao fim inclusivo, converter a UTC e contar seis meses ou um ano no calendário civil. Política por classe definida, com Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.

Gate: parâmetros 03/06/13 pertinentes e recuperação isolada E14-recuperacao — permanece aberto (aplica-se antes de produção, com prova de custódia, chaves, expurgo e restore antes de dados reais). Usar somente dados sintéticos até a comprovação.

Gate D7: **decidida em 01/01/2027** — CG/SG responsáveis pela Mesa; recuperação de senha/acesso por e-mail; TTL/limites/revogação/rotação/expiração devem ser configurados e testados antes da habilitação operacional (pendente); CLI de contingência e elevação permanecem desabilitadas por padrão até homologação (não habilitar por esta Story).

Gate: homologação do `rastreio-correios` (token obrigatório, acesso restrito por firewall/ACL (porta 18000 escuta em 0.0.0.0), allowlist, limites 8/10 min e lote 2–20, termos, estabilidade do scraper, expurgo auxiliar e fallback manual) — permanece aberto para operação real, não para documentar a integração; nunca usar dados reais sem homologação.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Eventos invertidos | Resposta repetida | Cronologia única | Impedir regressão |
| CAPTCHA/Turnstile ou token rejeitado | Remessa aberta | Preservar último evento | Agendar retry limitado e oferecer registro manual |

</frozen-after-approval>

## Code Map

- `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade da fundação em `routes/web.php`. Acrescentar Policy ao controle de atividade.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- vínculo pessoal existente. Confirmar estruturas predecessoras antes de implementar.
- `resources/views/layouts/base.blade.php` e `tests/Feature/AutenticacaoTest.php` -- layout e referência para sessão na suíte Feature.
- `app/Funcionalidades/KitIngresso/RegistrarRastreio.php` [novo] -- operação prevista. Os caminhos novos abaixo são propostas de implementação.

## Tasks & Acceptance

**Execution:**

- [ ] `database/migrations/2026_12_30_000005_criar_eventos_rastreio.php` -- [novo] Implementar adicionar ultima_consulta e proxima_tentativa a remessas. Criar eventos_rastreio(id PK, remessa_id FK, codigo_evento, ocorrido_em, descricao, cidade, uf, estado, hash_evento CHAR(64), UNIQUE(remessa_id, hash_evento)). Preservar NULL em campos externos opcionais -- garantir integridade no PostgreSQL.
- [ ] `app/Models/EventoRastreio.php` -- [novo] Mapear tabela, FKs, casts e campos ocultos -- restringir a projeção de dados.
- [ ] `app/Models/Remessa.php` -- Atualizar casts e relações da migration -- preservar o contrato anterior.
- [ ] `database/schema/pgsql-schema.sql` -- Executar `./scripts/banco-atualizar.sh` e conferir snapshot -- validar DDL real.
- [ ] `docs/banco/db.md` -- Atualizar catálogo e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se a decisão alterar o modelo -- documentar restrições e classificação.
- [ ] `app/Funcionalidades/KitIngresso/RegistrarRastreio.php` -- [novo] Normalizar tempo e identidade antes de inserir. Revalidar remessa aberta e autoridade antes da consulta e da gravação. Tratar timeout, HTTP inválido, CAPTCHA/Turnstile e rejeição com backoff, jitter, limites e circuit breaker. Auditar atualização manual -- cumprir a matriz sem efeitos duplicados.
- [ ] `app/Funcionalidades/Integracoes/Correios.php` -- [novo] chamar `cirinho/rastreio-correios` via REST com acesso restrito por firewall/ACL e `Authorization: Bearer` (`API_TOKEN` em env/segredo), usando `GET /v1/rastreio/{codigo}` ou `POST /v1/rastreio` (2–20 códigos), validar contrato/erros e bloquear acesso pelo navegador -- isolar a integração da operação principal.
- [ ] `app/Jobs/ConsultarCorreios.php` -- [novo] Processar remessas abertas pela agenda e reconsulta autorizada -- controlar concorrência e falhas.
- [ ] `routes/console.php` -- Agendar job nos limites homologados -- evitar consulta de remessa finalizada.
- [ ] `app/Policies/KitIngressoPolicy.php` -- Aplicar reconsultar e registrarEvento por recurso, inclusive chamadas diretas -- impedir acesso por herança.
- [ ] `routes/web.php` -- POST /admin/kits/{kit}/reconsulta e POST /admin/kits/{kit}/eventos sob auth e usuario.ativo, com CSRF nas mutações e rotas literais antes das dinâmicas -- proteger entradas web.
- [ ] `app/Http/Controllers/RegistrarRastreioController.php` -- [novo] Validar entrada, autorizar, chamar domínio e responder sem cache -- evitar exposição em erros e sessão.
- [ ] `resources/views/kit/rastreio.blade.php` -- [novo] Usar layout base e Policy, mostrar estados da matriz e instrução curta -- orientar com foco e erros anunciados.
- [ ] `tests/Feature/RegistrarRastreioTest.php` -- [novo] Cobrir cada linha da matriz e os quatro AC com fixtures sintéticas, Coordenador vigente, anônimo, CG/SG, ID trocado, sessão dormente e cache aquecido. Simular falha de auditoria, rollback, replay, fila parada e revogação concorrente em duas conexões PG -- verificar ausência de PII, efeitos parciais e duplicação.

**Acceptance Criteria:**

- **AC-01.** **Given** remessa não finalizada, token privado configurado e job agendado; **When** consultar REST autenticada de rastreio; **Then** validar resposta/timeout, normalizar eventos e gravar cada identidade de evento uma vez no PostgreSQL.
- **AC-02.** **Given** resposta repetida, execução paralela ou ordem externa invertida; **When** processar eventos equivalentes; **Then** deduplicar por chave estável da remessa/evento, preservar cronologia e impedir regressão indevida de estado.
- **AC-03.** **Given** serviço fora, CAPTCHA/Turnstile, HTTP inválido ou credencial rejeitada; **When** tentar consultar por agenda ou reconsulta manual autorizada; **Then** manter último evento e próximo retry com timeout, backoff/jitter, limites e circuit breaker básico; oferecer atualização manual auditada sem simular sucesso. Revalidar remessa não finalizada e mandato/autoridade da ação antes do efeito; diagnóstico comum não revela código, contato ou endereço.
- **AC-04.** **Given** browser ou ator sem direito tenta acessar serviço restrito/código; **When** acessar consulta diretamente; **Then** impedir acesso direto e ocultar credenciais, contato e código de saída pública; teste de segurança da rede privada.

## Implementation Notes

## Spec Change Log

- 01/01/2027 — Hotfix BMAD (Issue #90): substituído o serviço `opastorello/correios-rastreamento` por `cirinho/rastreio-correios` (stack `rastreio-correios`), com endpoints `GET /v1/rastreio/{codigo}`/`POST /v1/rastreio`, Bearer `API_TOKEN`, limite de lote 2–20 e cache/pacing do serviço; D7 registrada como decidida (CLI/elevação permanecem desabilitadas por padrão até homologação).

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` -- migration aplicada sem erro e snapshot coerente com o catálogo.
- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e negativas.
- `./scripts/testar.sh --postgres` -- constraints, concorrência e rollback comprovados no banco real.
- `git diff --check` -- saída vazia e código zero.

Ensaiar coluna única, teclado, leitor de tela, contraste AA, movimento reduzido, zoom 200% e 360/375/768/1024/1440 px com servidor leigo. Conferir vazio, carregamento, erro e sucesso pós-commit. Para integrações, comprovar autenticação e limites reais antes do aceite. Mocks não bastam.
