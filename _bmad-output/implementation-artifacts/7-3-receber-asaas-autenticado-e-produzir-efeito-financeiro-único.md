---
title: 'Receber ASAAS autenticado e produzir efeito financeiro único'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Eventos sucessivos e falhas de fila podem duplicar ou perder um pagamento.

**Approach:** Separar recepção durável de efetivação idempotente e conciliar compensações pela cadeia econômica.

## Boundaries & Constraints

**Always:** 7.1 e inbox própria com identidade externa, sem depender dos Epics 3 e 4. Confirmar produtores reais da fundação, autorização por designação vigente e trilha restrita. Aplicar a mesma Policy a filtros e exportações. Para mutações, revalidar sob transação e incluir alteração, auditoria e eventual intenção outbox no commit. HTTP externo só depois. Preservar NULL, decimais exatos e dados mínimos por classe.

**Never:** Não lançar pela ata, inventar usuário técnico, herdar permissão de administração ou criar aprovação financeira. Não exigir aceite manual entre recebimento elegível e lançamento; não copiar dados bancários para logs. Root somente em sessão pessoal elevada, temporal, justificada e auditada.

[Story 7.3 e matriz](../planning-artifacts/epics/epic-07.md#story-7-3) · [Índice](../planning-artifacts/epics.md) · [Contexto](epic-7-context.md)

- RF principais e compartilhados por critério — RF-TESOURARIA-004 AC-01/04 · RF-TESOURARIA-005 AC-01 · RF-TESOURARIA-016 AC-01–04 · RF-TESOURARIA-001 AC-01–04 · RF-TESOURARIA-002 AC-01–04 · RF-TESOURARIA-003 AC-01–04 · RF-AUTOMACOES-012 AC-01–04 · RF-AUTOMACOES-025 AC-01–04.
- Contratos AC-01–04 — RNF-01/03–05/08/09, RB-08/19, CA-04/21/28, UX-DR37/49/52.
- Backlog condicionado. Parecer CONCERNS aceito, só 1.1 autorizada. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story).
- Gate: Contrato oficial ASAAS, credenciais, autenticação, categorias, eventos elegíveis, compensações e homologação de worker e scheduler — permanece aberto (aplica-se antes de webhook real).
- Gate: recuperação testada e aceite por origem — permanece aberto (aplica-se antes de produção). Sem homologação, usar “Operação real indisponível” na capacidade afetada.
- Gate: D7 — permanece aberto (aplica-se antes de habilitar a exceção root). D3–D6, continuidade administrativa e E2-K seguem abertos nos respectivos consumidores.
- D1, prova independente e identidade da instalação — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia converter para UTC desde 00:00 inclusivo até 00:00 exclusivo do dia seguinte ao fim inclusivo. Seis meses e um ano seguem calendário civil.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| PIX | Eventos E1 e E2 da transação T1 de 40,00 | Duas evidências e um crédito | Hash divergente no mesmo ID exige análise |
| Fila | Queda após commit | Retomar pela inbox | Não perder evento |
| Compensação | 40,00 já revertidos manualmente | Preservar evento sem novo débito | Isolar valor incerto |
| Origem falsa | Autenticação inválida | Nenhum efeito | Rejeitar sem ecoar corpo |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão e vínculo pessoal da base, insuficientes para autorizar Tesouraria.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- infraestrutura atual sem livro financeiro.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e exemplos de sessão inativada.
- `app/Funcionalidades/Identidade/Capacidades.php` e `app/Funcionalidades/Identidade/RegistrarAuditoria.php` -- produtores previstos do Epic 1. Confirmar caminhos entregues antes de integrar.
- `app/Funcionalidades/Tesouraria/ReceberAsaas.php` [novo] -- Separar recepção durável de efetivação idempotente e conciliar compensações pela cadeia econômica. Reutilizar app/Funcionalidades/Tesouraria/Livro.php e modelos de 7.1.

## Tasks & Acceptance

**Execution:**

- [ ] `database/migrations/2026_12_30_000003_tesouraria_3.php` [novo] -- Criar eventos_asaas (id bigint PK, evento_externo_id único, transacao_externa_id anulável, tipo, recebido_em timestamptz, hash_payload char(64), origem, original_cifrado restrito imutável, payload_minimizado jsonb, status, motivo sanitizado). Adicionar lancamentos_financeiros.asaas_evento_id FK anulável e usar chave_efeito única para transação e tipo econômico -- garantir integridade no PostgreSQL
- [ ] `app/Models/EventoAsaas.php` [novo] -- Mapear tabela explícita, casts decimais e temporais cabíveis e restringir atribuição e serialização -- preservar precisão e sigilo
- [ ] `app/Models/LancamentoFinanceiro.php` -- Mapear os campos e relacionamentos adicionados sem aceitar autoria ou estado do cliente -- proteger origem
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar extensões de colunas e restrições propostas com o modelo aprovado antes da migration -- evitar divergência estrutural
- [ ] `database/schema/pgsql-schema.sql` -- Executar ./scripts/banco-atualizar.sh e revisar snapshot junto com `docs/banco/db.md`, atualizando dicionário, índices e classificação -- manter restauração e documentação alinhadas
- [ ] `app/Funcionalidades/Tesouraria/ReceberAsaas.php` [novo] -- autenticar apenas a entrada técnica pelo adaptador, persistir antes do sucesso HTTP e autorizar consultarPendencias apenas na consulta humana. Exibir estado sanitizado e divergências para reconciliação -- cumprir os cenários da matriz
- [ ] `app/Funcionalidades/Integracoes/Asaas.php` [novo] -- Validar origem e mapear apenas eventos homologados. Sem mapa usar “Evento sem elegibilidade confirmada”. Para saída elegível sem mensagem usar “Saída ASAAS sem descrição — revisar” -- separar fallback de descrição de elegibilidade
- [ ] `bootstrap/app.php` -- Isolar da proteção CSRF apenas o POST técnico autenticado, sem sessão humana -- manter formulários protegidos
- [ ] `app/Jobs/ProcessarEventoAsaas.php` [novo] -- Despachar após commit só com ID, bloquear inbox e conta, conferir efeito e cadeia, gravar diferença devida, trilha técnica e estado atomicamente. Tratar colisão única relendo efeito sem sobrescrever correção -- resistir a concorrência e replay
- [ ] `app/Console/Commands/RetomarAsaas.php` [novo] -- Reenfileirar recebidos sem conclusão e falhas recuperáveis, sem repetir pendências de decisão -- recuperar queda de fila
- [ ] `routes/console.php` -- Agendar retomada segundo operação homologada -- recuperar inbox mesmo sem despacho inicial
- [ ] `app/Policies/TesourariaPolicy.php` -- Implementar a regra de acesso descrita acima e aplicá-la no servidor e Blade, rechecando vigência no ato -- impedir acesso direto indevido
- [ ] `routes/web.php` -- Registrar POST /webhooks/asaas e GET /admin/tesouraria/pendencias. Usar auth e usuario.ativo apenas no grupo administrativo -- separar superfícies
- [ ] `app/Http/Controllers/ReceberAsaasController.php` [novo] -- Validar entrada, chamar autorização e domínio, retornar somente a projeção permitida -- evitar serialização direta do modelo
- [ ] `resources/views/tesouraria/receber.blade.php` [novo] -- Usar layouts.base, rótulos, foco e feedback acessíveis no celular e teclado. Mostrar pendências sem bruto nem pagador -- facilitar conferência com leitor de tela
- [ ] `tests/Feature/ReceberAsaasTest.php` [novo] -- Testar cada linha da matriz e AC com fixtures sintéticas, inclusive replay paralelo, evento tardio, fila indisponível, PIX literal, saída sem descrição e ausência de PII em logs. Verificar URL privada com visitante, CG/SG, Kit e sessão dormente revogada frente ao Tesoureiro vigente -- provar positivos e negativos em PostgreSQL real

**Acceptance Criteria:**

**AC-01.** **Given** webhook ASAAS autenticado e evento elegível homologado; **When** receber o evento; **Then** preservar a evidência original imutável necessária à reconciliação, com hash/origem e acesso financeiro restrito, separada da projeção minimizada de processamento e dos logs. Registrar inbox durável e identificador único antes de confirmar recepção; falha de enqueue após commit é recuperável pela inbox sem perder evento. Ao processamento válido, efetivar lançamento, trilha e marca do efeito na mesma transação imediatamente, sem aprovação intermediária. PIX recebido usa descrição `7ª Tradição - PIX recebido` e categoria de contribuição; saída usa descrição sanitizada do evento ou fallback explícito para retificação posterior, sem bloquear lançamento elegível. Guarda/cifra/expurgo do original seguem política por classe, sem copiar pagador a logs ou projeções públicas.

**AC-02.** **Given** mesmo webhook repetido ou eventos ASAAS distintos para a mesma transação/efeito; **When** processar em concorrência; **Then** usar dedup de inbox por evento e unicidade financeira por transação+tipo de movimento; saldo muda só uma vez.

**AC-03.** **Given** evento inválido, não elegível, fora de ordem ou valor/identidade inconciliável; **When** processar; **Then** não efetivar lançamento indevido; registrar estado sanitizado/pendência para análise do Tesoureiro sem inventar pagador.

**AC-04.** **Given** eventos compensatórios/estorno emitidos legitimamente pelo provedor, inclusive após correção/estorno manual da mesma reversão econômica; **When** processar segundo regras aprovadas; **Then** correlacionar a compensação externa à cadeia manual e aplicar somente diferença econômica ainda não contabilizada, sob bloqueio e identidade do efeito. Evento distinto legítimo é preservado sem apagar origem; conflito/valor incerto exige reconciliação pelo Tesoureiro, não segundo débito/crédito automático da mesma reversão.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` -- migration aplicada em ambiente isolado e snapshot conferido com o dicionário.
- `./scripts/testar.sh` -- suíte Feature verde incluindo ReceberAsaasTest e regressões de sessão.
- `./scripts/testar.sh --postgres` -- matriz e AC-01–04 passam no PostgreSQL real com valores exatos e sem efeito duplicado.
- `git diff --check` -- saída vazia e código zero.
