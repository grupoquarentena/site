---
title: 'Consultar resumo e registros oficiais de reuniões'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Contar revisões como reuniões distorce os totais e impede conferir sua origem.

**Approach:** Ligar cada indicador do painel às ocorrências oficiais e separar permissões de lista e detalhe.

## Boundaries & Constraints

**Always:** [Story 11.2](../planning-artifacts/epics/epic-11.md#story-11-2). 11.1 e atas oficiais de 5. **RF principais:** `RF-RELATORIOS-005`, `RF-RELATORIOS-006`.

- RNF-03/05/06/17, RB-01–04/20, CA-06/14, UX-DR39/41. Aplicar CT-01–06 da identidade e CL-01–05 do [índice](../planning-artifacts/epics.md) conforme o efeito. Exigir autorização, consulta e trilha do Epic 1. Adiar apenas capacidades sem produtor real.
- CONCERNS aceito em 30/12/2026 (#36). Só 1.1 autorizada. Esta Story segue em backlog e exige autorização expressa do responsável.
- D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Converter de America/Bahia para UTC o intervalo de 00:00 inicial inclusivo a 00:00 do dia seguinte ao fim inclusivo, limite superior exclusivo. Seis meses e um ano seguem calendário civil.
- Política por classe decidida. Aplicar finalidade, acesso, retenção, custódia, cifra, chaves e expurgo. Zoom padrão 365 dias configurável por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- Gate: política editorial de publicação, privacidade e conferência dos cálculos — permanece aberto (aplica-se antes de expor indicadores reais). Usar “Indicadores indisponíveis para publicação.” no fluxo afetado.
- Gate: E2-K — permanece aberto (aplica-se antes de consumir texto livre afetado da ata). Omitir o campo e indicar “Texto restrito.”
- Contribui para RF-RELATORIOS-001/003 (AC-01–04) e RF-RELATORIOS-002 + RF-AUTOMACOES-013 (AC-01). Paridade composta exige 15.6 AC-03 e 15.7 AC-02 com fontes reais.
- Gate: E14-recuperação — permanece aberto (aplica-se antes de usar dados reais). Homologar guarda, descarte, chaves e restore isolado. Até lá usar apenas fixtures sintéticas. Antes de produção provar parâmetros 05/11, fórmulas, acesso, exportação e cache aplicáveis.

**Never:** Não lançar valores financeiros a partir de ata nem inferir identidades Zoom. Não duplicar livro financeiro, fila Kit, serviço ou lista Zoom. Não inferir identidade nem fundir homônimos. Não guardar dados privados em navegador, cache compartilhado, logs ou analytics. Sem privilégios implícitos. Root excepcional somente via 1.12 disponível, pessoal, elevado, justificado, temporário e auditado.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Revisão | Ata corrigida de 4 para 6 presenças | Uma reunião e 6 presenças | Anulação remove a reunião |
| Fronteira | Duas reuniões no dia e outra à meia-noite seguinte | Duas ocorrências distintas | Excluir limite superior |
| Detalhe | ID fora do escopo | Bloquear acesso | Omitir nomes também no CSV |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão e identidade existentes. Conta ativa vinculada a pessoa ativa por pessoa_id único.
- `database/schema/pgsql-schema.sql` e `database/migrations/2026_10_20_000002_create_usuarios_table.php` -- fundação atual. Sem migration ou tabela nova. Ler somente projeções dos produtores entregues.
- `resources/views/layouts/base.blade.php` e `tests/Feature/AutenticacaoTest.php` -- layout e exemplos de identidade sintética. Caminhos de domínio abaixo são previstos.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/ResumoReunioesPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar e aplicar AtaPolicy para resumo, lista, detalhe e eventual CSV de 5.6, validando ocorrência individual. Revalidar no servidor antes da entrega ou efeito -- impedir acesso após revogação.
- [ ] `app/Funcionalidades/Relatorios/ResumoReunioes.php` [novo] -- Partir de PainelIndicadores e ConsultarAtas. Selecionar uma revisão oficial válida por atas.ocorrencia_id antes de somar membros_total, partilhas_total, visitas_total, ingressos_total e conquistas_total. Excluir ata anulada inteira sem ressuscitar versão anterior -- preservar fonte e versão.
- [ ] `routes/web.php` e `app/Http/Controllers/ResumoReunioesController.php` [novo] -- sob auth e usuario.ativo no prefixo `/admin/relatorios/`, registrar GET resumo, GET reunioes, GET reunioes/{ocorrencia}. Validar entrada por lista permitida e consumir apenas projeção autorizada. Auditar leituras sensíveis e negativas em eventos distintos com ator, ação, módulo, origem, alvo, correlação, UTC, motivo, IP e agente disponíveis, sem conteúdo privado. Bloquear leitura se a trilha obrigatória falhar -- proteger acesso direto.
- [ ] `routes/web.php` e `app/Http/Controllers/ResumoReunioesController.php` -- somente após liberação editorial, registrar sob `/relatorios/` as consultas GET aprovadas da lista administrativa, com Policy pública independente e projeção mínima antes da serialização. Testar ausência de campos restritos em HTML e cache -- separar publicação de administração.
- [ ] `resources/views/relatorios/resumo.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- Montar Resumo com cards, gráfico diário, tabela e links filtrados para Dados da Reunião. Renderizar lista paginada e detalhe conforme capacidade. Mostrar ações por capacidade, erros associados e estados anunciados, sucesso após confirmação -- orientar operação sem expor campos ocultos.
- [ ] `tests/Feature/ResumoReunioesTest.php` [novo] -- testar isoladamente cada linha da matriz com fixtures sintéticas e cobrir AC-01–04 via HTTP. Exercitar titular válido, anônimo, outro encargo, ID adulterado, falha de auditoria, repetição e duas conexões PostgreSQL com sessão dormente, cache e sessão database, alteração concorrente de versão, revogação e scheduler parado -- provar isolamento e ausência de vazamento.

**Acceptance Criteria:**
- **AC-01.** **Given** atas oficiais com revisões e totais declarados; **When** abrir página Resumo por período; **Then** apresentar reuniões, presenças, partilhas, visitas, ingressos e conquistas da versão vigente por ocorrência, com fonte/status/período e acesso autorizado às ocorrências que compõem cada total. Página Dados da Reunião oferece listagem/detalhe das atas acessíveis. Totais declarados não são somados novamente aos detalhes nem substituídos pela quantidade de nomes informados.
- **AC-02.** **Given** ata em rascunho/anulada ou corrigida; **When** recalcular indicador; **Then** excluir rascunho/anulação da publicação e aplicar última versão oficial válida.
- **AC-03.** **Given** usuário sem direito de detalhe ou página pública; **When** abrir listagem/CSV; **Then** restringir dados nominativos não liberados e separar visão pública de consulta administrativa.
- **AC-04.** **Given** intervalo cruza fuso America/Bahia ou ocorrência múltipla no dia; **When** aplicar filtro; **Then** agrupar pela data e horário da ocorrência correta, sem duplicar reunião.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo a matriz e acessos negados.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de concorrência, integridade ou autorização.
- `git diff --check` -- saída vazia e código zero.

Conferir com servidor leigo em 360/375/768/1024/1440 px e zoom 200%, coluna única no celular, foco, teclado, leitor, contraste AA, movimento reduzido e ausência de rolagem horizontal essencial.
