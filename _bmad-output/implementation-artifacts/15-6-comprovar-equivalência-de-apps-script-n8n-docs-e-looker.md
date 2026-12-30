---
title: 'Comprovar equivalência de Apps Script, n8n, Docs e Looker'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O inventário histórico não prova que uma função ativa pode ser desligada.

**Approach:** Cruzar export sanitizado de cada workflow com seu executor real. Comparar gatilhos, exceções, replay e saídas em ambiente isolado. Gerar evidência versionada por função com período, fórmula, diferenças e motivo de descontinuação.

## Boundaries & Constraints

**Always:** 3 inventário e módulos de destino reais de 1–14 conforme escopo. **RF principais:** `RF-MIGRACAO-013`, `RF-MIGRACAO-014`, `RF-MIGRACAO-015`. Aplicar os contratos de [15.6](../planning-artifacts/epics/epic-15.md#story-15-6) e do [índice](../planning-artifacts/epics.md) aos quatro ACs. RNF-03–05/08–10/12/16, RB-12/13/23, CA-17/18, UX-DR50/63.

**Never:** Não duplicar handlers/cálculos existentes; cada dono implementa a rotina no seu Epic. Não inferir identidade por nome ou Zoom, substituir NULL por zero, publicar automaticamente ou simular produtor ausente. IA é opcional. Não presumir Telegram ou IA ativos.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog mantido após CONCERNS aceito na Issue #36. Só 1.1 foi autorizada.
- Gate: parâmetros da função, homologação externa e aceite de equivalência ou descontinuação pelo dono — permanece aberto (aplica-se antes de desligar cada função).
- Gate: E3-A/F/P/T/N/H — permanece aberto (aplica-se antes de consumir a parcela real afetada). Validar autoridade por fonte/classe/ação, formatos e limites, custódia operacional, cadeia de versões, revisão humana e compatibilidade do pacote.
- Gate: D3–D7 e continuidade administrativa nos respectivos consumidores — permanece aberto (aplica-se antes de habilitar a capacidade afetada de credenciais, escala, destituição, delegação, elevação ou recuperação administrativa).
- D1 (prova independente e identidade da instalação) e D2 (calendário civil), cada um decidido em 30/12/2026 (Issue #36). Em America/Bahia usar início inclusivo às 00:00 e fim exclusivo às 00:00 do dia seguinte à data final inclusiva, converter para UTC e contar seis meses ou um ano pelo calendário.
- Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias como valores iniciais sujeitos a homologação operacional.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Conferência | VAGO com período e fórmula iguais | Resultado reproduzível por consulta PostgreSQL | Módulo ausente registra cobertura parcial |
| Acesso | Mandato expirado ou shell sem prova | Negar sem revelar conteúdo | Registrar recusa sanitizada |
| Retomada | Interrupção e replay concorrente | Preservar decisões e efeitos únicos | Reverter transação incompleta e sinalizar conflito |

</frozen-after-approval>

## Code Map

- `app/Console/Commands/CriarUsuario.php`, `tests/Feature/CriarUsuarioTest.php` -- referências de comando Artisan e teste da saída.
- `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade pessoal. Conferir vínculo e atividade de ambos.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php`, `database/schema/pgsql-schema.sql` -- baseline de identidade e runtime. Confirmar destinos entregues antes de integrar.
- `routes/console.php`, `routes/web.php`, `resources/views/admin/inicio.blade.php` -- manter sem agendamento, rota HTTP ou tela de migração. Usar CLI privada.
- `app/Funcionalidades/Relatorios/ConferirEquivalencia.php` [novo] -- operação prevista para o escopo autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/ConferirEquivalenciaPolicy.php` [novo] -- verificar capacidade por ação, classe, fonte e vigência para responsável pelas rotinas e domínio correspondente. Reaplicar a Policy em filtros e exports -- separar execução técnica, decisão e leitura. Root somente em sessão pessoal elevada, justificada, temporária e auditada.
- [ ] `app/Console/Commands/ConferirEquivalenciaCommand.php` [novo] -- implementar comando Artisan com escopo explícito e saída sanitizada e invocar a Policy via Gate com ator verificado -- recusar autorização ausente antes de ler dados e revalidar antes de gravar.
- [ ] `app/Funcionalidades/Relatorios/ConferirEquivalencia.php` [novo] -- Cruzar export sanitizado de cada workflow com seu executor real. Comparar gatilhos, exceções, replay e saídas em ambiente isolado. Gerar evidência versionada por função com período, fórmula, diferenças e motivo de descontinuação. -- conservar evidência por fonte e versão. Transacionar efeitos locais, auditoria e eventual intenção outbox juntos. HTTP somente após commit.
- [ ] `tests/Feature/ConferirEquivalenciaTest.php` [novo] -- criar fixtures sintéticas da matriz e dos quatro ACs, testar sucesso, recusa, sessão dormente, rollback e repetição -- conferir ausência de PII em erros e logs. Nas cargas, variar lote, mapa, hash e ordem com duas conexões PostgreSQL e verificar efeito único e preservação de correções.
- [ ] `CHANGELOG.md` -- resumir a capacidade quando implementada -- distinguir entrega de homologação operacional.

**Acceptance Criteria:**
- **AC-01.** **Given** ata-resumo, ata-kitingresso, kit-ingresso ou servico-terminio confirmado ativo; **When** executar casos de comportamento sintéticos/autorizados; **Then** demonstrar equivalência de gatilho, regras, erro/idempotência e resultado sem copiar script inseguro.
- **AC-02.** **Given** workflow n8n inventariado com origem/destino e credencial referenciada; **When** classificar função; **Then** relacionar implementação Laravel ou descontinuação formal humana, nunca presumir ativo ou obsoleto só pelo inventário antigo.
- **AC-03.** **Given** visão VAGO/Relação de Servidores/Looker ou documento operacional; **When** comparar dados e fórmula; **Then** usar PostgreSQL e consultas existentes, registrando divergência de totais/critério/período.
- **AC-04.** **Given** função depende de módulo não implementado ou parâmetro não homologado; **When** avaliar aceite; **Then** marcar cobertura parcial e impedir desligamento apenas dessa função, sem criar requisito de big-bang.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde incluindo ConferirEquivalenciaTest e recusas da matriz.
- `./scripts/testar.sh --postgres` -- PostgreSQL real sem falhas de integridade, concorrência ou repetição no escopo testado.
- `git diff --check` -- saída vazia e código zero.

Nas projeções afetadas, verificar celular, teclado, leitor de tela e indisponibilidade. Exigir prova real autorizada para homologar provedor externo.
