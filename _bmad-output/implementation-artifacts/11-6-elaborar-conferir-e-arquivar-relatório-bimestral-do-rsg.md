---
title: 'Elaborar, conferir e arquivar relatório bimestral do RSG'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O RSG precisa conferir números e complementos e recuperar a versão efetivamente arquivada.

**Approach:** Usar o modelo vigente e métricas autorizadas, congelar a versão conferida e reconciliar o PDF pelo fluxo de 8.4.

## Boundaries & Constraints

**Always:** [Story 11.6](../planning-artifacts/epics/epic-11.md#story-11-6). 11.1/11.2/11.4 e capacidade Drive/PDF de 8.4. **RF principais:** `RF-RSG-001`.

- RNF-03/05/06/09/11, RB-17/22, CA-24/38, UX-DR62. Aplicar CT-01–06 da identidade e CL-01–05 do [índice](../planning-artifacts/epics.md) conforme o efeito. Exigir autorização, consulta e trilha do Epic 1. Adiar apenas capacidades sem produtor real.
- CONCERNS aceito em 30/12/2026 (#36). Só 1.1 autorizada. Esta Story segue em backlog e exige autorização expressa do responsável.
- D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Converter de America/Bahia para UTC o intervalo de 00:00 inicial inclusivo a 00:00 do dia seguinte ao fim inclusivo, limite superior exclusivo. Seis meses e um ano seguem calendário civil.
- Política por classe decidida. Aplicar finalidade, acesso, retenção, custódia, cifra, chaves e expurgo. Zoom padrão 365 dias configurável por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- Gate: homologação do modelo, período bimestral livre, ACL e recuperação documental — permanece aberto (aplica-se antes de usar o relatório real). Usar “Modelo ou arquivamento ainda sem homologação.” no fluxo afetado.
- Gate: D4 — permanece aberto (aplica-se antes de habilitar substituição afetada). Usar “Substituição não confirmada.”
- Gate: E14-recuperação — permanece aberto (aplica-se antes de usar dados reais). Homologar guarda, descarte, chaves e restore isolado. Até lá usar apenas fixtures sintéticas. Antes de produção provar parâmetros 05/11, fórmulas, acesso, exportação e cache aplicáveis.

**Never:** Não exigir dados de módulos ainda não incluídos no modelo homologado; não recriar templates/Drive do Epic 8. Não duplicar livro financeiro, fila Kit, serviço ou lista Zoom. Não inferir identidade nem fundir homônimos. Não guardar dados privados em navegador, cache compartilhado, logs ou analytics. Sem privilégios implícitos. Root excepcional somente via 1.12 disponível, pessoal, elevado, justificado, temporário e auditado.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Prévia | Métrica sem fonte | Pendência explícita | Não validar automaticamente |
| Finalização | Duas confirmações da mesma revisão | Uma versão e uma intenção | Conflito exige recarga |
| Drive | Timeout após upload | Reconciliar antes de reenviar | Manter arquivo anterior |
| Acesso | Suplente sem substituição ou público | Negar edição ou PDF restrito | Não revelar referência |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão e identidade existentes. Conta ativa vinculada a pessoa ativa por pessoa_id único.
- `database/schema/pgsql-schema.sql` e `database/migrations/2026_10_20_000002_create_usuarios_table.php` -- fundação atual. Reutilizar `app/Funcionalidades/Integracoes/DrivePrivado.php` e `app/Models/Arquivo.php` previstos em 8.4. Não duplicar arquivos ou fila.
- `resources/views/layouts/base.blade.php` e `tests/Feature/AutenticacaoTest.php` -- layout e exemplos de identidade sintética. Caminhos de domínio abaixo são previstos.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000001_create_relatorios_rsg_table.php` [novo] -- criar relatorios_rsg com id bigint PK, serie uuid, versao integer CHECK > 0, UNIQUE(serie, versao), inicio e fim date CHECK fim >= inicio, modelo_versao text, metricas_cifradas text com fontes e pendências, complemento_cifrado text nullable, autor_usuario_id FK usuarios, registrado_em timestamptz, finalizado_em timestamptz nullable e pdf_arquivo_id FK arquivos nullable, FKs restritivas, demais campos obrigatórios -- manter revisões e referência privada sem sobrescrever conteúdo final.
- [ ] `app/Models/RelatorioRsg.php` [novo] -- mapear relatorios_rsg, casts cifrados, datas, autor e arquivo, limitar atribuição -- preservar autoria e classificação.
- [ ] `scripts/banco-atualizar.sh` -- executar `./scripts/banco-atualizar.sh` e conferir `database/schema/pgsql-schema.sql` e `docs/banco/db.md` atualizados, harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` com o modelo aprovado -- manter contrato físico reproduzível.
- [ ] `tests/Feature/RelatorioRsgTest.php` [novo] -- provar FKs, NOT NULL, CHECK, UNIQUE, rollback por falha de trilha/outbox, fila parada e reinício, ACL revogada e resposta incerta sem retry cego -- garantir recuperação. Homologar autenticação, destino, flags, limites e deduplicação reais de 8.4 antes de habilitar. Worker usa autoridade institucional e correlação por efeito.
- [ ] `app/Policies/RelatorioRsgPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar e aplicar mandato RSG ou substituição legítima para criar, editar e finalizar, com autorização documental e ACL separadas ao abrir PDF. Revalidar no servidor antes da entrega ou efeito -- impedir acesso após revogação.
- [ ] `app/Funcionalidades/Relatorios/RelatorioRsg.php` [novo] -- Ler PainelIndicadores, ResumoReunioes e QuadroServico conforme modelo. Bloquear a série, comparar versão esperada e prévia, exigir nova conferência se mudar. Persistir snapshot, autoria, evento e intenção outbox de 8.4 atomicamente. Reutilizar PDF e DrivePrivado após commit com chave estável por série/versão e ACL revalidada -- preservar fonte e versão.
- [ ] `routes/web.php` e `app/Http/Controllers/RelatorioRsgController.php` [novo] -- sob auth e usuario.ativo no prefixo `/admin/relatorios/`, registrar GET rsg, POST rsg, GET rsg/{relatorio}, PUT rsg/{relatorio}, POST rsg/{relatorio}/finalizar, GET rsg/{relatorio}/pdf. Validar entrada por lista permitida e consumir apenas projeção autorizada. Auditar leituras sensíveis e negativas em eventos distintos com ator, ação, módulo, origem, alvo, correlação, UTC, motivo, IP e agente disponíveis, sem conteúdo privado. Bloquear leitura se a trilha obrigatória falhar -- proteger acesso direto.
- [ ] `resources/views/relatorios/rsg.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- Oferecer datas livres, métricas com fonte, complemento identificado, pendências, prévia PDF, confirmação e consulta da referência por versão. Mostrar arquivado só após conferir ID externo, versão e hash. Mostrar ações por capacidade, erros associados e estados anunciados, sucesso após confirmação -- orientar operação sem expor campos ocultos.
- [ ] `tests/Feature/RelatorioRsgTest.php` [novo] -- testar isoladamente cada linha da matriz com fixtures sintéticas e cobrir AC-01–04 via HTTP. Exercitar titular válido, anônimo, outro encargo, ID adulterado, falha de auditoria, repetição e duas conexões PostgreSQL com sessão dormente, cache e sessão database, alteração concorrente de versão, revogação e scheduler parado -- provar isolamento e ausência de vazamento.

**Acceptance Criteria:**
- **AC-01.** **Given** RSG com mandato ou suplência autorizada e intervalo definido; **When** criar relatório no modelo vigente; **Then** pré-preencher métricas disponíveis do banco com período/fonte, permitindo complemento textual identificado.
- **AC-02.** **Given** indicador inexistente, incompleto ou sem fonte; **When** gerar prévia; **Then** exibir pendência, não inventar zero e não declarar relatório validado automaticamente.
- **AC-03.** **Given** RSG confere texto e números; **When** finalizar e gerar PDF; **Then** persistir versão/autor/instante e arquivar referência documental privada ou permitida no Drive reutilizando ACL, intenção durável, dedup, tratamento de upload incerto e reconciliação de 8.4. Falha não declara arquivo concluído; retry não sobrescreve versão anterior nem duplica documento, e divulgação depende de classificação própria.
- **AC-04.** **Given** suplente sem substituição vigente ou acesso público ao acervo restrito; **When** editar/abrir arquivo; **Then** negar por capacidade/documento, sem herdar CG/SG nem financeirização automática.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/banco-atualizar.sh` -- migration aplicada e snapshot e catálogo coerentes no banco de teste.
- `./scripts/testar.sh` -- suíte Feature verde incluindo a matriz e acessos negados.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de concorrência, integridade ou autorização.
- `git diff --check` -- saída vazia e código zero.

Conferir com servidor leigo em 360/375/768/1024/1440 px e zoom 200%, coluna única no celular, foco, teclado, leitor, contraste AA, movimento reduzido e ausência de rolagem horizontal essencial.
