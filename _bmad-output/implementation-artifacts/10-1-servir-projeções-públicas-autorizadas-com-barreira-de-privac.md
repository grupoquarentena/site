---
title: 'Servir projeções públicas autorizadas com barreira de privacidade'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Um link agregado pode revelar pessoas por filtros ou versões antigas.

**Approach:** Servir uma projeção calculada da fonte oficial com seleção por finalidade e controle de versão.

## Boundaries & Constraints

**Always:** Aplicar a Policy vigente no backend e na tela. Reservar root a sessão pessoal elevada, temporal, justificada e auditada. Gravar alteração, evento, auditoria e intenção outbox aplicáveis na mesma transação. HTTP externo somente após commit. Preservar NULL distinto de zero e valores monetários decimais.

**Never:** Não recriar dashboards de 11, aceitar colunas arbitrárias ou publicar acervo não liberado. Não inferir identidade pelo Zoom, fundir homônimos ou incluir PII em logs, analytics, avisos ou export comum.

[Story 10.1 e matriz canônica](../planning-artifacts/epics/epic-10.md#story-10-1) — RF-ACESSO-010, RF-RELATORIOS-015 e RF-RELATORIOS-016 nos AC-01–04. RNF-03/05–07/17, RB-10/17/20, CA-22/30/37, UX-DR38/52/58.

Dependências de 1 (autorização e trilha) e 2 (atendimento e correlação), além de 2.4, fonte oficial existente e contrato editorial. Começar pelos totais de atas oficiais de 5.5 quando disponíveis. Não exigir livro financeiro, remessas ou painéis. Conferir produtores entregues. Adiar apenas o consumidor ausente, sem rotas fictícias.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 10.1). Backlog apesar do frontmatter. Parecer CONCERNS aceito, somente 1.1 autorizada na Issue #36.
- Gate: classificação editorial por fonte — permanece aberto (aplica-se antes de divulgar dados reais).
- Gate: parâmetros 03/05/12 aplicáveis e homologação da fonte — permanece aberto (aplica-se antes de divulgar dados reais). Comprovar opt-out, correção e invalidação de cache e export.
- Gate: aceite humano do lote em 15 — permanece aberto (aplica-se antes de publicar histórico).
- Gate: D3–D7 e continuidade administrativa — permanece aberto (aplica-se antes de habilitar as respectivas capacidades consumidoras).
- Gate: provas operacionais e homologação de canais e fornecedores — permanece aberto (aplica-se antes de ativar integrações reais). Validar segurança, finalidade e documentação com o provedor.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia usar início inclusivo à meia-noite e fim exclusivo à meia-noite seguinte ao último dia, converter a UTC e contar seis meses ou um ano no calendário civil.

Política por classe definida para finalidade, acesso, retenção, custódia, chaves, expurgo e backup/restore. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos à homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|---|---|---|---|
| Consulta | Período permitido | Agregado autorizado sem login | Sem fonte homologada, mostrar indisponibilidade |
| Inferência | Recorte identificável ou ID interno | Suprimir resultado | Negar sem revelar existência |
| Revogação | Cache quente de revisão anterior | Descartar saída | Bloquear download mesmo com URL antiga |

</frozen-after-approval>

## Code Map

- `routes/web.php` -- entrada pública e grupo auth com usuario.ativo. `resources/views/inicio.blade.php` usa `resources/views/layouts/base.blade.php`.
- `app/Models/Usuario.php` e `app/Models/Pessoa.php` -- identidade existente. `tests/Feature/CsrfTest.php` -- referência de proteção dos formulários.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` -- baseline de runtime sem tabelas editoriais. Sem migration prevista. Os caminhos de domínio sem [novo] abaixo são entregas esperadas dos predecessores, a conferir antes de editar.

## Tasks & Acceptance

**Execution:**

- [ ] `app/Policies/PublicacaoPolicy.php` -- [novo] Permitir leitura anônima apenas da projeção aprovada. Separar publicar e revogar por mandato e Policy da fonte. Registrar tipos e finalidades explicitamente -- impedir acesso ao modelo interno.
- [ ] `app/Funcionalidades/Relatorios/ProjecaoPublica.php` -- [novo] Consultar atas oficiais por período, versão e classificação vigente. Selecionar somente totais permitidos. Recusar filtros livres, combinações identificáveis e recortes sem regra aprovada. Se houver prestação de 7.6, respeitar período/categoria e excluir contribuinte e identificadores bancários -- evitar reidentificação sem inventar limiar.
- [ ] `app/Funcionalidades/Relatorios/VisibilidadePublica.php` -- [novo] Usar liberação e revisão do produtor. Conferir novamente antes de responder, descartar cache e exports antigos na mudança de classificação ou revogação. Gerar sob demanda com Cache-Control no-store e negar saídas sem versão confirmada -- impedir retorno obsoleto inclusive em falha.
- [ ] `routes/web.php` -- Adicionar GET /relatorios/publicos/{tipo} apenas para tipos reais cadastrados. Manter ações editoriais nas rotas protegidas do dono -- separar leitura e escrita.
- [ ] `app/Http/Controllers/ProjecaoPublicaController.php` -- [novo] Validar período e formato autorizado, aplicar Policy antes da consulta e serializar só campos selecionados para HTML, JSON ou CSV permitido -- proteger também API e export.
- [ ] `resources/views/relatorios/publico.blade.php` -- [novo] Estender layouts.base, mostrar período, totais e estados vazio ou indisponível. Vincular em resources/views/inicio.blade.php só quando liberado -- oferecer acesso sem login.
- [ ] `tests/Feature/ProjecaoPublicaTest.php` -- [novo] Cobrir cada AC e linha da matriz com fixtures sintéticas de duas atas oficiais, rascunho, total zero, NULL e grupo identificável. Tentar ID interno, campo extra, link revogado e export antigo Testar acesso permitido, anônimo, conta inativa e sessão dormente após perda do mandato -- verificar saída e ausência de efeitos indevidos.
- [ ] `tests/Feature/ProjecaoPublicaTest.php` -- Usar duas conexões PostgreSQL para disputar revisão e revogação, repetir operação e simular rollback por falha de auditoria -- provar atomicidade e ausência de versão obsoleta.

**Acceptance Criteria:**

- **AC-01.** **Given** fonte oficial com campos classificados como públicos; **When** publicar projeção/URL sem login; **Then** entregar somente allowlist de campos por finalidade, sem contato/endereço, logs, Zoom nominal, Kit ou dados bancários.
- **AC-02.** **Given** fonte inexistente, não homologada ou em triagem; **When** acessar link publicado; **Then** exibir ausência/indisponibilidade sem endpoint fictício nem dado histórico não liberado.
- **AC-03.** **Given** classificação de fonte muda ou publicação é revogada; **When** refazer consulta pública/cache/export; **Then** invalidar versões e impedir vazamento de registro antigo.
- **AC-04.** **Given** visitante manipula parâmetros de API/filtros; **When** tentar acessar rota interna via link público; **Then** negar escalada por ID, contagem pequena identificável e projeção fora do contrato.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde, incluindo ProjecaoPublicaTest e negativas de autorização.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de concorrência, repetição ou rollback.
- `git diff --check` -- saída vazia e código zero.

Conferir em tela móvel, teclado e leitor de tela o foco, os estados degradados e a ausência de dados restritos. Revisar diff integral, arquivos novos e CI antes da revisão independente. Manter review até aprovação e merge.
