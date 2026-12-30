---
title: 'Publicar nome mínimo de ingresso/conquista com opt-out'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O texto original da ata pode conter identificação excessiva e sobreviver a uma ocultação.

**Approach:** Selecionar a referência mínima da versão oficial e aplicar opt-out decidido, mantendo o original restrito.

## Boundaries & Constraints

**Always:** Aplicar a Policy vigente no backend e na tela. Reservar root a sessão pessoal elevada, temporal, justificada e auditada. Gravar alteração, evento, auditoria e intenção outbox aplicáveis na mesma transação. HTTP externo somente após commit. Preservar NULL distinto de zero e valores monetários decimais.

**Never:** Não vincular automaticamente pessoa ou conta, transportar contato Kit ou extrair nome do texto histórico. Não inferir identidade pelo Zoom, fundir homônimos ou incluir PII em logs, analytics, avisos ou export comum.

[Story 10.2 e matriz canônica](../planning-artifacts/epics/epic-10.md#story-10-2) — RF-RELATORIOS-020 e RF-COMUNICACAO-001 nos AC-01–04. RNF-03/05/17, RB-10/20, CA-22/30/37, UX-DR58.

Dependências de 1 (autorização e trilha) e 2 (atendimento e correlação), além de 10.1, 5.3 e oficialização em 5.5, protocolo e triagem de 2.5/2.6. A execução correlacionada cabe a 10.3. Conferir produtores entregues. Adiar apenas o consumidor ausente, sem rotas fictícias.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 10.2). Backlog apesar do frontmatter. Parecer CONCERNS aceito, somente 1.1 autorizada na Issue #36.
- Gate: homologação da finalidade, opt-out e procedimento de pedidos — permanece aberto (aplica-se antes de ativar publicação nominal real).
- Gate: parâmetros 03/05/12 aplicáveis e homologação da fonte — permanece aberto (aplica-se antes de divulgar dados reais). Comprovar opt-out, correção e invalidação de cache e export.
- Gate: aceite humano do lote em 15 — permanece aberto (aplica-se antes de publicar histórico).
- Gate: D3–D7 e continuidade administrativa — permanece aberto (aplica-se antes de habilitar as respectivas capacidades consumidoras).
- Gate: provas operacionais e homologação de canais e fornecedores — permanece aberto (aplica-se antes de ativar integrações reais). Validar segurança, finalidade e documentação com o provedor.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia usar início inclusivo à meia-noite e fim exclusivo à meia-noite seguinte ao último dia, converter a UTC e contar seis meses ou um ano no calendário civil.

Política por classe definida para finalidade, acesso, retenção, custódia, chaves, expurgo e backup/restore. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos à homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|---|---|---|---|
| Novo oficial | Liberado e visível | Exibir apelido aprovado | Sem forma segura, omitir nome |
| Histórico | em_triagem sem ocultação | Manter restrito | Exigir revisão do lote |
| Protocolo | Pedido recebido | Manter publicação vigente | Sem decisão, nenhuma escrita editorial |
| Decisão | Ocultação ou correção | Suprimir ou substituir | Bloquear versão antiga na falha |

</frozen-after-approval>

## Code Map

- `routes/web.php` -- entrada pública e grupo auth com usuario.ativo. `resources/views/inicio.blade.php` usa `resources/views/layouts/base.blade.php`.
- `app/Models/Usuario.php` e `app/Models/Pessoa.php` -- identidade existente. `tests/Feature/CsrfTest.php` -- referência de proteção dos formulários.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php` e `database/schema/pgsql-schema.sql` -- baseline de runtime sem tabelas editoriais. Sem migration prevista. Os caminhos de domínio sem [novo] abaixo são entregas esperadas dos predecessores, a conferir antes de editar.

## Tasks & Acceptance

**Execution:**

- [ ] `app/Models/Ingresso.php` e `app/Models/Conquista.php` -- Conferir em ingressos e conquistas de 5.3 os equivalentes de nome_exibicao e referencia_minima (nome_publico), nome_historico (nome_original), publicacao_status e oculto_publicamente (oculto). Mapear os atributos reais sem duplicar colunas nem serializar relações -- preservar snapshot e pessoa_id opcional.
- [ ] `app/Funcionalidades/Relatorios/PublicacaoNominal.php` -- [novo] Exigir ata oficial, publicacao_status=liberado e oculto_publicamente=false. Aplicar opt-out aos novos oficiais, rejeitar nome completo e nunca usar cadastro como fallback. Importados exigem aceite de 15 -- evitar divulgação acidental.
- [ ] `app/Policies/PublicacaoPolicy.php` e `app/Funcionalidades/Relatorios/ProjecaoPublica.php` -- Registrar ingressos e conquistas no GET /relatorios/publicos/{tipo}. Aplicar seleção nominal antes de renderizar e invalidar HTML, cache, busca e exports controlados ao mudar revisão. Excluir nomes de export comum -- respeitar a finalidade de cada saída.
- [ ] `resources/views/relatorios/publico.blade.php` -- Exibir referência escapada e “Solicitar ocultação ou correção” para GET /fale-conosco sem PII na URL. Reusar POST de 2.5, protocolo, triagem e notificação privada CG/SG de 4.8 quando habilitada -- explicar que o pedido aguarda análise.
- [ ] `tests/Feature/PublicacaoNominalTest.php` -- [novo] Cobrir cada AC e linha da matriz com fixtures sintéticas de dois homônimos sem conta, “Lia”, sobrenome e telefone sentinelas, conquista sem nome, legado e troca cadastral. Comparar pedido pendente, ocultação e correção em todas as saídas Testar acesso permitido, anônimo, conta inativa e sessão dormente após perda do mandato -- verificar saída e ausência de efeitos indevidos.
- [ ] `tests/Feature/PublicacaoNominalTest.php` -- Usar duas conexões PostgreSQL para disputar revisão e revogação, repetir operação e simular rollback por falha de auditoria -- provar atomicidade e ausência de versão obsoleta.

**Acceptance Criteria:**

- **AC-01.** **Given** registro novo oficial sem opt-out e com nome mínimo editorialmente permitido; **When** gerar projeção nominal; **Then** publicar somente primeiro nome/apelido conforme política, sem sobrenome completo nem contato Kit.
- **AC-02.** **Given** registro migrado ou importado sem revisão de privacidade; **When** consultar publicação; **Then** permanecer em_triagem até decisão de liberação humana por lote em 15.
- **AC-03.** **Given** pedido de ocultação pelo Fale Conosco com protocolo; **When** registrar pedido; **Then** preservar publicação até decisão humana competente, sem exclusão automática pelo visitante.
- **AC-04.** **Given** decisão de ocultar/retificar registrada; **When** republicar pela Policy da fonte; **Then** ocultação suprime a referência nominal pública, enquanto retificação substitui a forma anterior pela corrigida autorizada. Eliminar a forma pública obsoleta de HTML, cache, busca e exportações sob controle da plataforma, preservando histórico/trilha restritos e sem alterar retrospectivamente texto original por mera mudança cadastral.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde, incluindo PublicacaoNominalTest e negativas de autorização.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de concorrência, repetição ou rollback.
- `git diff --check` -- saída vazia e código zero.

Conferir em tela móvel, teclado e leitor de tela o foco, os estados degradados e a ausência de dados restritos. Revisar diff integral, arquivos novos e CI antes da revisão independente. Manter review até aprovação e merge.
