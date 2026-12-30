---
title: 'Migrar tesouraria e reserva prudente com saldo conciliado'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Uma sobreposição com ASAAS distorce o saldo e a reserva prudente.

**Approach:** Comparar o corte e a chave de efeito de lancamentos_financeiros com o evento bruto. Reutilizar categorias e cálculo decimal oficial para conferir abertura, entradas, saídas e reserva por período.

## Boundaries & Constraints

**Always:** 15.1 e livro do Epic 7 com saldo inicial/categorias aprovados. **RF principais:** `RF-MIGRACAO-003`. Aplicar os contratos de [15.4](../planning-artifacts/epics/epic-15.md#story-15-4) e do [índice](../planning-artifacts/epics.md) aos quatro ACs. RNF-03–05/08/09/12/17, RB-08/12/17/19, CA-04/10/14/21/28, UX-DR37/38/50/63.

**Never:** Não atribuir lançamento a CG/SG nem inventar aprovação do Tesoureiro a dado antigo. Não inferir identidade por nome ou Zoom, substituir NULL por zero, publicar automaticamente ou simular produtor ausente. IA é opcional. Não presumir Telegram ou IA ativos.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog mantido após CONCERNS aceito na Issue #36. Só 1.1 foi autorizada.
- Gate: 07/09, categorias, corte, compensações ASAAS, assinatura do saldo inicial e recuperação — permanece aberto (aplica-se antes de importar livro real).
- Gate: E3-A/F/P/T/N/H — permanece aberto (aplica-se antes de consumir a parcela real afetada). Validar autoridade por fonte/classe/ação, formatos e limites, custódia operacional, cadeia de versões, revisão humana e compatibilidade do pacote.
- Gate: D3–D7 e continuidade administrativa nos respectivos consumidores — permanece aberto (aplica-se antes de habilitar a capacidade afetada de credenciais, escala, destituição, delegação, elevação ou recuperação administrativa).
- D1 (prova independente e identidade da instalação) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Em America/Bahia usar início inclusivo às 00:00 e fim exclusivo às 00:00 do dia seguinte à data final inclusiva, converter para UTC e contar seis meses ou um ano pelo calendário.
- Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias como valores iniciais sujeitos a homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Conferência | Entrada de 12,30 já aplicada via ASAAS | Saldo inalterado e origem adicional rastreada | Reserva incompatível exige decisão do Tesoureiro |
| Acesso | Mandato expirado ou shell sem prova | Negar sem revelar conteúdo | Registrar recusa sanitizada |
| Retomada | Interrupção e replay concorrente | Preservar decisões e efeitos únicos | Reverter transação incompleta e sinalizar conflito |

</frozen-after-approval>

## Code Map

- `app/Console/Commands/CriarUsuario.php`, `tests/Feature/CriarUsuarioTest.php` -- referências de comando Artisan e teste da saída.
- `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade pessoal. Conferir vínculo e atividade de ambos.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php`, `database/schema/pgsql-schema.sql` -- baseline de identidade e runtime. Confirmar destinos entregues antes de integrar.
- `routes/console.php`, `routes/web.php`, `resources/views/admin/inicio.blade.php` -- manter sem agendamento, rota HTTP ou tela de migração. Usar CLI privada.
- `app/Funcionalidades/Tesouraria/ImportarLivro.php` [novo] -- operação prevista para o escopo autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/ImportarLivroPolicy.php` [novo] -- verificar capacidade por ação, classe, fonte e vigência para Tesoureiro vigente e responsável técnico autorizado. Reaplicar a Policy em filtros e exports -- separar execução técnica, decisão e leitura. Root somente em sessão pessoal elevada, justificada, temporária e auditada.
- [ ] `app/Console/Commands/MigrarLote.php` [previsto em 15.1] -- integrar o adaptador ao comando de lote e ao ProcessarLote de 15.1 e invocar a Policy via Gate com ator verificado -- recusar autorização ausente antes de ler dados e revalidar antes de gravar.
- [ ] `app/Funcionalidades/Tesouraria/ImportarLivro.php` [novo] -- Comparar o corte e a chave de efeito de lancamentos_financeiros com o evento bruto. Reutilizar categorias e cálculo decimal oficial para conferir abertura, entradas, saídas e reserva por período. -- conservar evidência por fonte e versão. Transacionar efeitos locais, auditoria e eventual intenção outbox juntos. HTTP somente após commit.
- [ ] `tests/Feature/ImportarLivroTest.php` [novo] -- criar fixtures sintéticas da matriz e dos quatro ACs, testar sucesso, recusa, sessão dormente, rollback e repetição -- conferir ausência de PII em erros e logs. Nas cargas, variar lote, mapa, hash e ordem com duas conexões PostgreSQL e verificar efeito único e preservação de correções.
- [ ] `CHANGELOG.md` -- resumir a capacidade quando implementada -- distinguir entrega de homologação operacional.

**Acceptance Criteria:**
- **AC-01.** **Given** planilha de tesouraria/reserva validada e marco de corte explícito; **When** importar lote; **Then** registrar origem, categoria, valores decimais, datas e tipo de movimento com autoria histórica conhecida ou desconhecida honesta.
- **AC-02.** **Given** movimento legado coincide com evento ASAAS já aplicado; **When** reconciliar; **Then** detectar identidade do efeito e impedir dupla entrada no saldo, mantendo evento original bruto.
- **AC-03.** **Given** categoria incompatível, reserva divergente ou saldo desconhecido; **When** analisar; **Then** apontar diferenças e exigir decisão do Tesoureiro sem transformar ausência em zero.
- **AC-04.** **Given** relatório de paridade do período e saldo inicial; **When** comparar contra fonte; **Then** demonstrar conciliação por categoria/movimento e manter lote pendente quando houver divergência não aceita.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo ImportarLivroTest e recusas da matriz.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de integridade, concorrência ou repetição no escopo testado.
- `git diff --check` -- saída vazia e código zero.

Nas projeções afetadas, verificar celular, teclado, leitor de tela e indisponibilidade. Exigir prova real autorizada para homologar provedor externo.
