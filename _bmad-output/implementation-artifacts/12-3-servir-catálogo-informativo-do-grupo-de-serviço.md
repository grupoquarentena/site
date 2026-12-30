---
title: 'Servir catálogo informativo do grupo de serviço'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** A ajuda pode anunciar ações ausentes ou expor escalas vencidas.

**Approach:** Resolver textos de 2.1/4.3 e quadro vigente de 1.6/2.3 por audiência.

## Boundaries & Constraints

**Always:** [Story 12.3](../planning-artifacts/epics/epic-12.md#story-12-3) e matriz do Epic. Dependências diretas — 12.2; 1.6/2.3 dados reais de serviços. Usar identidade, autorização e trilha de 1 e transporte de 4. Adiar apenas o consumidor sem produtor real.

- AC-01–04 — `RF-WHATSAPP-004`, `RF-SERVIDORES-013`, `RF-SERVIDORES-014`. RNF-03/05/08–10, RB-09/10/16, CA-08/25/26, UX-DR40/43/52. RF-AUTOMACOES-024 AC-01/03.
- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar). Parecer CONCERNS aceito na Issue #36. Só 1.1 autorizada. Esta Story segue em backlog.
- Gate: Parâmetro 08, textos, links, nomes publicáveis, reformulações e autoridade por comando — permanece aberto (aplica-se antes de ativar a capacidade afetada). Sem homologação, manter desabilitada e usar “Recurso não habilitado” apenas se permitido responder.
- Gate: provas operacionais — permanece aberto (aplica-se antes de produção). Homologar fornecedor real, segurança, finalidade, documentação, replay, limites e permissões. Mocks não dão aceite.
- D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inclusivo até 00:00 exclusivo após o último dia, seis meses e um ano civis, instantes UTC.
- Aplicar política por classe para acesso, custódia, chaves, retenção, expurgo e restore. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Preservar NULL distinto de zero.
- Gravar alteração, auditoria mínima e intenção aplicável na mesma transação. HTTP só após commit. Atribuir eventos à origem de sistema, sem usuário fictício.

Gate: D4 — permanece aberto (aplica-se antes de consumir regras de titularidade e escala ainda não homologadas).

**Never:** esta Story entrega somente comandos informativos e consultas de serviço cujos produtores já existem, sem depender de 12.5/12.6. RF-WHATSAPP-004 é composto: catálogo completo só é aceito depois dos comandos dinâmicos de 12.5 e restritos de 12.6; listar em ajuda, responder indisponível ou testar mock não conclui esses comandos. Nenhuma Story anterior exige a conclusão futura do RF composto para funcionar. Não criar handler `!kit`, expor segredos em logs ou ampliar acesso a Kit e Tesouraria.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Permitido | !vago com encargo livre e !script vigente | vaga e orientação textual | indicar ausência sem inventar titular |
| Restrição ou falha | mandato encerrado, !kit ou link revogado | sem contato ou conteúdo vencido | negar comando indevido |

</frozen-after-approval>

## Code Map

- Base atual — `routes/web.php` concentra entradas HTTP. `tests/Feature/CsrfTest.php` cobre formulários. Reusar POST /webhooks/evolution de 12.1 sem rota ou view nova.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` incluem jobs e cache. Sem nova tabela ou migration. Caminhos de produtores nas tarefas são previstos e exigem conferir a entrega anterior.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Funcionalidades/Comunicacao/InterpretarComando.php` -- registrar apenas os literais do AC-01 com produtor aceito e público explícito -- usar a única entrada autenticada.
- [ ] `app/Funcionalidades/Comunicacao/EnviarMensagem.php` -- usar mensagens_saida com chave única por evento, comando e destino, revalidar fonte e público antes da saída e registrar resultado mínimo -- impedir duplicação e vazamento após revogação.
- [ ] `app/Policies/ComandoWhatsAppPolicy.php` -- aplicar regra explícita para CatalogoServico por instância, grupo ativo e ação. Exigir identidade comprovada e mandato vigente em comandos restritos -- negar por padrão.
- [ ] `app/Funcionalidades/Comunicacao/CatalogoServico.php` [novo] -- mapear cada literal do AC-01 à versão liberada para serviço. Cruzar mandato e escala no instante da consulta, projetar só nome autorizado e função. Calcular ajuda pela interseção entre flag, audiência e produtor disponível -- cumprir os limites da audiência.
- [ ] `tests/Feature/CatalogoServicoTest.php` [novo] -- cobrir cada linha da matriz e AC-01–04 com fixtures sintéticas de serviço S, membros M e grupo bloqueado X. Verificar positivos, negações, logs redigidos, rollback e concorrência em PostgreSQL, replay e provedor offline sem duplicação -- provar resultado e ausência de efeitos indevidos.

**Acceptance Criteria:**
- **AC-01.** **Given** mensagem autenticada no grupo de serviço; **When** executar `!ajuda`, `!vago`, `!servidores`, `!coletiva`, `!diretriz`, `!link`, `!gbatepapo`, `!gingresso`, `!script`, `!setima`, `!telas`, `!tematica` ou `!textos`; **Then** ajuda informa comandos efetivamente habilitados; vagas/servidores consultam PostgreSQL por vigência; os demais retornam respectivamente conteúdo/decisão coletiva, diretriz, link de reunião, grupos institucionais, roteiro, referência de contribuição, telas, programação temática e textos homologados da fonte versionada de 2.1/4.3. Cada comando tem teste positivo de conteúdo vigente e negativo de audiência/link/versão; reformulação exige destino funcional e aceite explícitos no catálogo operacional, não simples supressão. `!script` retorna orientação, jamais executa código. Não antecipar consultas de 12.5/12.6.
- **AC-02.** **Given** dados de serviço desatualizados ou mandato expirou; **When** consultar !vago/!servidores; **Then** não usar cópia Google Docs nem scheduler como fonte; indicar ausência corretamente.
- **AC-03.** **Given** pedido !kit ou comando de outro grupo; **When** consultar; **Then** não haver handler !kit e rejeitar audiência não autorizada.
- **AC-04.** **Given** comando de serviço com dados privados ou excesso de campos; **When** gerar resposta; **Then** sanitizar nomes/dados conforme público autorizado e jamais listar contatos ou justificativas.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo CatalogoServicoTest.
- `./scripts/testar.sh --postgres` -- matriz aprovada com rollback íntegro e sem duplicação concorrente.
- `git diff --check` -- saída vazia e código zero.
