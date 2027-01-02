---
title: 'Exportar e imprimir relatórios respeitando o mesmo escopo'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Uma exportação com consulta própria pode entregar colunas ocultas ou ignorar uma revogação.

**Approach:** Adaptar a projeção existente de cada página para CSV UTF-8 e impressão pelo navegador.

## Boundaries & Constraints

**Always:** [Story 11.5](../planning-artifacts/epics/epic-11.md#story-11-5). consulta/projeção do relatório efetivamente exportado em 11.1, 11.2, 11.3 ou 11.4, sem exigir todas as páginas para a primeira exportação útil. **RF principais:** `RF-RELATORIOS-018`, `RF-RELATORIOS-019`.

- RNF-03/05/06/16/17, RB-10/17/20, CA-10/22, UX-DR17/23/51/52. Aplicar CT-01–06 da identidade e CL-01–05 do [índice](../planning-artifacts/epics.md) conforme o efeito. Exigir autorização, consulta e trilha do Epic 1. Adiar apenas capacidades sem produtor real.
- CONCERNS aceito em 30/12/2026 (#36). Só 1.1 autorizada. Esta Story segue em backlog e exige autorização expressa do responsável.
- D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Converter de America/Bahia para UTC o intervalo de 00:00 inicial inclusivo a 00:00 do dia seguinte ao fim inclusivo, limite superior exclusivo. Seis meses e um ano seguem calendário civil.
- Política por classe decidida. Aplicar finalidade, acesso, retenção, custódia, cifra, chaves e expurgo. Zoom padrão 365 dias configurável por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- Gate: revisão de inferência em grupos pequenos — permanece aberto (aplica-se antes de publicar saídas reais). Usar “Publicação da saída indisponível.” no fluxo afetado.
- Aceite integral somente após cobrir todas as saídas aplicáveis. Integrar cada página quando disponível.
- Gate: E14-recuperação — permanece aberto (aplica-se antes de usar dados reais). Homologar guarda, descarte, chaves e restore isolado. Até lá usar apenas fixtures sintéticas. Antes de produção provar parâmetros 05/11, fórmulas, acesso, exportação e cache aplicáveis.

**Never:** Impressão/PDF pelo navegador, não infraestrutura nova de PDF por requisito isolado. Não duplicar livro financeiro, fila Kit, serviço ou lista Zoom. Não inferir identidade nem fundir homônimos. Não guardar dados privados em navegador, cache compartilhado, logs ou analytics. Sem privilégios implícitos. Root excepcional somente via 1.12 disponível, pessoal, elevado, justificado, temporário e auditado.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| CSV | Texto com acento, aspas, quebra de linha e =1+1 | Colunas íntegras e fórmula inerte | Não emitir célula executável |
| Impressão | Janela vazia ou parcial | Manter cabeçalhos e alerta | Não inventar linhas |
| Revogação | Sessão antiga ou filtro adulterado | Negar antes do download | Nenhum byte privado |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão e identidade existentes. Conta ativa vinculada a pessoa ativa por pessoa_id único.
- `database/schema/pgsql-schema.sql` e `database/migrations/2026_10_20_000002_create_usuarios_table.php` -- fundação atual. Sem migration ou tabela nova. Ler somente projeções dos produtores entregues.
- `resources/views/layouts/base.blade.php` e `tests/Feature/AutenticacaoTest.php` -- layout e exemplos de identidade sintética. Caminhos de domínio abaixo são previstos.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/SaidaRelatorioPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar e aplicar Policy do produtor e capacidade da saída por relatório, campos e filtros antes de entregar qualquer byte. Revalidar no servidor antes da entrega ou efeito -- impedir acesso após revogação.
- [ ] `app/Funcionalidades/Relatorios/SaidaRelatorio.php` [novo] -- Mapear somente chaves entregues de PainelIndicadores, ResumoReunioes, IndicadoresTematicos ou QuadroServico. Reexecutar a consulta consistente autorizada. No CSV usar fputcsv com escape explícito vazio, aspas e prefixo textual seguro em células não confiáveis iniciadas por =, +, - ou @ inclusive após espaços ou controles. Preservar números tipados -- preservar fonte e versão.
- [ ] `routes/web.php` e `app/Http/Controllers/SaidaRelatorioController.php` [novo] -- sob auth e usuario.ativo no prefixo `/admin/relatorios/`, registrar GET {relatorio}/csv, GET {relatorio}/impressao. Validar entrada por lista permitida e consumir apenas projeção autorizada. Auditar leituras sensíveis e negativas em eventos distintos com ator, ação, módulo, origem, alvo, correlação, UTC, motivo, IP e agente disponíveis, sem conteúdo privado. Bloquear leitura se a trilha obrigatória falhar -- proteger acesso direto.
- [ ] `resources/views/relatorios/impressao.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- Renderizar tabela de impressão com filtros, unidades, período, origem, versão e avisos também no CSV. Usar CSS de impressão e ações nas páginas disponíveis de `resources/views/relatorios/` (painel.blade.php, resumo.blade.php, tematicos.blade.php e quadro.blade.php conforme entrega). Mostrar ações por capacidade, erros associados e estados anunciados, sucesso após confirmação -- orientar operação sem expor campos ocultos.
- [ ] `tests/Feature/SaidaRelatorioTest.php` [novo] -- testar isoladamente cada linha da matriz com fixtures sintéticas e cobrir AC-01–04 via HTTP. Exercitar titular válido, anônimo, outro encargo, ID adulterado, falha de auditoria, repetição e duas conexões PostgreSQL com sessão dormente, cache e sessão database, alteração concorrente de versão, revogação e scheduler parado -- provar isolamento e ausência de vazamento.

**Acceptance Criteria:**
- **AC-01.** **Given** usuário com direito à consulta de determinado relatório; **When** exportar CSV ou preparar impressão; **Then** gerar mesmos campos/período/filtros da tela, com unidades, fonte e versão do indicador.
- **AC-02.** **Given** sem dados ou dados incompletos; **When** exportar; **Then** sinalizar conjunto vazio/parcial, sem colunas inventadas nem esconder alerta metodológico.
- **AC-03.** **Given** CSV com valores começando por fórmula ou conteúdo não confiável; **When** gerar arquivo; **Then** proteger contra CSV injection e manter UTF-8/colunas interpretáveis.
- **AC-04.** **Given** usuário perdeu permissão antes da exportação ou força filtro oculto; **When** solicitar download; **Then** revalidar autorização no servidor e impedir exposição de outra classe de dados.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo a matriz e acessos negados.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de concorrência, integridade ou autorização.
- `git diff --check` -- saída vazia e código zero.

Conferir com servidor leigo em 360/375/768/1024/1440 px e zoom 200%, coluna única no celular, foco, teclado, leitor, contraste AA, movimento reduzido e ausência de rolagem horizontal essencial.
