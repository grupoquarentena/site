---
title: 'Solicitar endereço pelo canal privado autorizado'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O Coordenador Kit vigente precisa solicitar ao ingressante os dados necessários à entrega para obter contato de forma restrita e sem exposição em grupo.

**Approach:** Conferir consentimento e pedido devido. Persistir na outbox de 4.2 referência privada e chave única por kit_id, tipo e versão autorizada. Exibir prévia mínima, alternativa manual e resultado das tentativas sem copiar mensagem.

## Boundaries & Constraints

**Always:** Aplicar os [contratos CL-01–05](../planning-artifacts/epics.md) e a [Story 6.3](../planning-artifacts/epics/epic-06.md#story-6-3). RNF-03–05/08–10, RB-07/09, CA-07/22, UX-DR34.

**Never:** Não duplicar engine/outbox do Epic 4 ou armazenar mensagem integral em auditoria. Não inferir identidade pelo Zoom, unir homônimos ou expor PII em grupo, navegador persistente, logs, cache, analytics ou export comum.

**Dependências diretas/capacidades:** 6.2; transporte mínimo 4.2. **RF principais:** `RF-KIT-006`, `RF-AUTOMACOES-004`.

**Matriz de cobertura:** RF-KIT-006 AC-01–04, RF-AUTOMACOES-004 AC-01–04, RF-AUTOMACOES-005 AC-01–04.

- Revalidar pessoa, conta e mandato exclusivo do Coordenador Kit antes do commit e da entrega. Rotina exige autoridade institucional própria. Root somente via 1.12 com elevação pessoal, MFA, motivo, TTL e auditoria reforçada.
- Auditar leitura sensível antes de liberar dados e negar se falhar. Comparar versão atomicamente. Gravar alteração, trilha sem conteúdo privado (autor, ação, origem, recurso, correlação, motivo e instante UTC), evento e intenção aplicáveis na mesma transação. Preservar histórico e NULL distinto de zero.
- HTTP externo só após commit. Revalidar flag, segredo, canal e destino, limitar tentativas e distinguir solicitação, aceite, entrega comprovada, falha e incerteza. Reconciliar resultado incerto sem retry cego.

Parecer CONCERNS aceito. Só 1.1 autorizada. Esta Story continua em backlog e depende de autorização expressa do responsável e dos produtores reais da capacidade.

D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Usar America/Bahia de 00:00 inicial inclusivo a 00:00 exclusivo do dia seguinte ao fim inclusivo, converter a UTC e contar seis meses ou um ano no calendário civil. Política por classe definida, com Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.

Gate: parâmetros 03/06/13 pertinentes e recuperação isolada E14-recuperacao — permanece aberto (aplica-se antes de produção, com prova de custódia, chaves, expurgo e restore antes de dados reais). Usar somente dados sintéticos até a comprovação.

Gate: D7 — permanece aberto (aplica-se antes de habilitar intervenção root). Manter exceção desabilitada até 1.12.

Gate: homologação de contato, canal e destinatário — permanece aberto (aplica-se antes de envio real).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Contato autorizado | Pedido devido | Obrigação privada única | Manter pendente se offline |
| Destino coletivo | Grupo selecionado | Nenhum disparo | Negar sem expor telefone |

</frozen-after-approval>

## Code Map

- `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade da fundação em `routes/web.php`. Acrescentar Policy ao controle de atividade.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- vínculo pessoal existente. Confirmar estruturas predecessoras antes de implementar.
- `resources/views/layouts/base.blade.php` e `tests/Feature/AutenticacaoTest.php` -- layout e referência para sessão na suíte Feature.
- `app/Funcionalidades/KitIngresso/SolicitarEndereco.php` [novo] -- operação prevista. Os caminhos novos abaixo são propostas de implementação.

## Tasks & Acceptance

**Execution:**

- [ ] `app/Funcionalidades/KitIngresso/SolicitarEndereco.php` -- [novo] Conferir consentimento e pedido devido. Persistir na outbox de 4.2 referência privada e chave única por kit_id, tipo e versão autorizada. Exibir prévia mínima, alternativa manual e resultado das tentativas sem copiar mensagem -- cumprir a matriz sem efeitos duplicados.
- [ ] `app/Funcionalidades/Comunicacao/PedidoEnderecoKit.php` -- [novo] resolver modelo mínimo no transporte existente e testar webhook repetido sem novo disparo -- isolar a integração da operação principal.
- [ ] `app/Policies/KitIngressoPolicy.php` -- Aplicar solicitarEndereco por recurso, inclusive chamadas diretas -- impedir acesso por herança.
- [ ] `routes/web.php` -- POST /admin/kits/{kit}/solicitar-endereco sob auth e usuario.ativo, com CSRF nas mutações e rotas literais antes das dinâmicas -- proteger entradas web.
- [ ] `app/Http/Controllers/SolicitarEnderecoController.php` -- [novo] Validar entrada, autorizar, chamar domínio e responder sem cache -- evitar exposição em erros e sessão.
- [ ] `resources/views/kit/solicitacao.blade.php` -- [novo] Usar layout base e Policy, mostrar estados da matriz e instrução curta -- orientar com foco e erros anunciados.
- [ ] `tests/Feature/SolicitarEnderecoTest.php` -- [novo] Cobrir cada linha da matriz e os quatro AC com fixtures sintéticas, Coordenador vigente, anônimo, CG/SG, ID trocado, sessão dormente e cache aquecido. Simular falha de auditoria, rollback, replay, fila parada e revogação concorrente em duas conexões PG -- verificar ausência de PII, efeitos parciais e duplicação.

**Acceptance Criteria:**

- **AC-01.** **Given** destinatário com canal privado autorizado e pedido ainda devido; **When** Coordenador Kit solicitar endereço; **Then** persistir obrigação única e enviar modelo mínimo permitido após commit com referência privada à pendência.
- **AC-02.** **Given** destinatário sem contato, consentimento/canal inválido ou transporte offline; **When** solicitar mensagem; **Then** manter pendência e indicar ação manual segura, sem marcar mensagem como entregue.
- **AC-03.** **Given** pedido reprocessado ou webhook/tentativa repetidos; **When** enviar novamente sem nova autorização; **Then** deduplicar efeito por pendência/tipo/versão e registrar tentativas/resultado.
- **AC-04.** **Given** usuário fora da função ou grupo coletivo como destino; **When** tentar obter conteúdo/telefone ou enviar mensagem; **Then** negar via Policy e impedir vazamento do contato/endereço em payload de grupo ou logs.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e negativas.
- `./scripts/testar.sh --postgres` -- constraints, concorrência e rollback comprovados no banco real.
- `git diff --check` -- saída vazia e código zero.

Ensaiar coluna única, teclado, leitor de tela, contraste AA, movimento reduzido, zoom 200% e 360/375/768/1024/1440 px com servidor leigo. Conferir vazio, carregamento, erro e sucesso pós-commit. Para integrações, comprovar autenticação e limites reais antes do aceite. Mocks não bastam.
