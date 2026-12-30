---
title: 'Autenticar webhook Zoom e reconhecer eventos por ocorrência'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Receber o mesmo ingresso duas vezes pode inflar a contagem ou associá-lo à reunião errada.

**Approach:** Autenticar os bytes, confirmar a gravação durável e processar cada execução isoladamente.

## Boundaries & Constraints

**Always:** Exigir Policies e trilha do Epic 1, ocorrência de 2.2 e ata manual funcional de 5. Dependências diretas adicionais ou reiteradas — 2.2 ocorrência; contrato Zoom oficial vigente. Adiar consumidor sem produtor real. Preservar NULL distinto de zero, instantes UTC e calendário America/Bahia.

**Never:** Não habilitar inferência de pessoa pelo evento nem tornar webhook dependência do formulário de ata. Não criar conta técnica fictícia, vínculo Zoom→pessoa, fusão de homônimos ou histórico individual.

[Story 9.1](../planning-artifacts/epics/epic-09.md#story-9-1) — `RF-ZOOM-001`, `RF-ZOOM-002`, `RF-ZOOM-003`, `RF-ZOOM-004`, `RF-ZOOM-010`. Cobrir AC-01–04 com RNF-01/03–05/08/09, RB-02/05/17, CA-03/34/35, UX-DR31/52. RF-ZOOM-011 atravessa 9.1 AC-03, 9.2 AC-01–04, 9.3 AC-01/02, 9.4 AC-01 e 9.5 AC-01–04.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 9.1). CONCERNS aceito, só 1.1 autorizada. Esta Story continua em backlog.
- Gate: Contrato da conta, parâmetros 03/12 e ensaio de indisponibilidade — permanece aberto (aplica-se antes de ativar o webhook produtivo).
- Gate: homologação operacional — permanece aberto (aplica-se antes de usar dados reais). Comprovar contrato Zoom, parâmetros 03/12, finalidade e acesso por campo, custódia, chaves, expurgo, indisponibilidade e restore isolado com a capacidade de recuperação do Epic 14.
- Issue #36 — D1 (prova independente e identidade da instalação) decidido em 30/12/2026 (Issue #36). D2 (vigência civil) decidido em 30/12/2026 (Issue #36). Política definida por classe, Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos à homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Ingresso | Conta A, reunião R, execução U1 | Uma gravação antes do ACK | Rollback sem ACK de sucesso |
| Retry simultâneo | Mesmo ingresso em duas conexões | Uma evidência | Retomar pendência após queda |
| Recorrência | R com U2 ou intervalos ambíguos | Separar execuções | Descartar se incerto |
| Fraude | Corpo alterado ou timestamp vencido | Rejeição | Sem efeitos na ata |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php` e `app/Models/Usuario.php` -- base humana existente. Revalidar capacidade no servidor mesmo com sessão dormente.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` -- runtime atual sem tabelas Zoom. Caminhos abaixo são previstos, inclusive os de produtores futuros. Conferir entregas antes de editar.
- `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CsrfTest.php` e `phpunit.xml` -- padrões da suíte Feature.

## Tasks & Acceptance

**Execution:**
- [ ] `routes/web.php`, `bootstrap/app.php` -- registrar POST /webhooks/zoom e limitar eventual exceção CSRF a esse endpoint técnico -- preservar CSRF humano.
- [ ] `app/Http/Controllers/WebhookZoomController.php`, `app/Funcionalidades/Integracoes/ValidarWebhookZoom.php` -- [novo] verificar contrato oficial e conta, escopos, challenge, assinatura bruta, relógio, limites, ACK e retries. Avaliar campo a campo RF-ZOOM-004 no PRD e outros eventos úteis antes de permitir coleta -- sem janela ou chave presumida.
- [ ] `database/migrations/2026_12_30_000001_receber_zoom.php` -- [novo] reusar inbox se entregue ou criar eventos_webhook(id bigint PK, provedor, identificador, recebido_em timestamptz, status, payload_minimizado jsonb, UNIQUE(provedor, identificador)). Criar eventos_zoom(id bigint PK, ocorrencia_id FK anulável para ocorrencias_reuniao, external_event_id varchar UNIQUE, tipo, ocorreu_em timestamptz, participante_ref_hash char(64) opcional, nome_exibicao_cipher text opcional, expira_em timestamptz indexado) -- usar chave comprovada também como identificador interno de dedup.
- [ ] `app/Models/EventoWebhook.php`, `app/Models/EventoZoom.php` -- [novo] reutilizar modelo da inbox se disponível, declarar tabelas, ocultar campos sensíveis e filtrar validade e status antes de ler -- não serializar dados privados.
- [ ] `app/Funcionalidades/Integracoes/ReceberZoom.php`, `app/Funcionalidades/Integracoes/RetencaoZoom.php` -- [novo] correlacionar conta, reunião, UUID e intervalo, descartar ambíguos. Gravar atomicamente evento cifrado e envelope sem PII, bloquear coleta insegura e descartar vencidos mantendo só controle opaco permitido -- proteger desde a entrada.
- [ ] `app/Jobs/ProcessarZoom.php`, `app/Console/Commands/RetomarZoom.php` -- [novo] enfileirar após commit só por chave interna, reler validade e recuperar pendências idempotentemente -- tolerar queda.
- [ ] `routes/console.php` -- agendar retomada e descarte mínimo -- não esperar 9.5.
- [ ] `tests/Feature/WebhookZoomTest.php` -- [novo] testar matriz, challenge inicial e periódico, reentrada legítima, replay, chave ausente, queda antes da fila e isolamento de pessoas/usuarios -- validar assinatura com segredo sintético.
- [ ] `scripts/banco-atualizar.sh`, `database/schema/pgsql-schema.sql`, `docs/banco/db.md` -- executar `./scripts/banco-atualizar.sh`, revisar snapshot e atualizar catálogo. Harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se o desenho aprovado divergir -- manter estrutura reproduzível.

Aplicar [contratos transversais](../planning-artifacts/epics.md) aos caminhos acima.

- CL-01 — autorizar HTTP, CLI e jobs por origem e recurso. Testar mandato revogado em corrida, sessão antiga e cache quente. Root só após 1.12 em sessão pessoal elevada, justificada, temporária e auditada.
- CL-02 — comparar versão atomicamente, gravar alteração, auditoria redigida, evento e outbox aplicáveis na mesma transação. Registrar ator, ação, origem, recurso, correlação, instante e motivo pertinente. Falha reverte tudo ou nega leitura sensível. Testar rollback.
- CL-03 — minimizar e cifrar desde a entrada, vedar PII em logs, cache público, analytics e export comum. Negar vencidos mesmo sem job.
- CL-04 — usar fixtures sintéticas.
- CL-05 — HTTP externo somente após commit, revalidar destino, autoridade, flags e segredo, respeitar limites e reconciliar resultado incerto sem repetição cega. Mock não homologa conta.

**Acceptance Criteria:**
- **AC-01.** **Given** contrato Zoom vigente verificado e evento `meeting.participant_joined` autenticado; **When** receber requisição; **Then** validar assinatura sobre os bytes recebidos, timestamp e segredo homologados, persistir inbox durável antes do ACK e deduplicar por identidade tecnicamente comprovada, não por presumir `event_id` universal. Na ausência de ID de evento confiável, homologar chave determinística minimizada que distinga evento/reentrada legítimos e deduplique retries concorrentes. Correlacionar conta/reunião/UUID da execução e intervalo à ocorrência local estável; mesmo ID recorrente com UUIDs/ocorrências distintos não se mistura. ACK não espera conferência humana nem cálculo pesado; queda antes do enqueue é retomada pela inbox.
- **AC-02.** **Given** evento falso, replay ou payload fora do contrato vigente; **When** enviar requisição; **Then** rejeitar sem criar identidade, presença validada ou atualizar ata.
- **AC-03.** **Given** evento válido sem ocorrência identificável ou com horário ambíguo; **When** correlacionar; **Then** reter em triagem mínima restrita ou descartar conforme política, sem atribuir reunião aleatória. Desde esta primeira persistência, inclusive envelope/triagem/falhas, minimizar campos, cifrar nome necessário separado de pessoas/usuarios, atribuir expiração default 365 dias configurável CG/SG, negar leitura vencida e aplicar descarte mínimo/controle de replay que não ressuscite PII. Política/chave/cifra ausentes impedem coleta real. 9.2 amplia sugestões e 9.5 a gestão/ensaio de expurgo; não inauguram proteção de dados já coletados.
- **AC-04.** **Given** validação inicial/periódica do endpoint ou alteração da documentação Zoom; **When** homologar adaptador; **Then** implementar/testar challenge-response `endpoint.url_validation` e autenticidade/replay conforme contrato vigente; verificar campos efetivamente disponíveis/necessários de RF-ZOOM-004, eventos úteis, ACK/limites/retries e chave/correlação antes de habilitar. A pesquisa não é homologação da conta real; não inventar campo externo obrigatório nem usar apenas IP como autenticação.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/banco-atualizar.sh` -- migration aplicada, snapshot e catálogo coerentes.
- `./scripts/testar.sh` -- suíte Feature verde incluindo matriz e negativas de 9.1.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de FK, CHECK, NOT NULL ou UNIQUE aplicáveis, sem perda ou duplicação em duas conexões concorrentes.
- `git diff --check` -- saída vazia e código zero.
