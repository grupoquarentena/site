---
title: 'Registrar expedição e avisar em canais privados'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O Coordenador Kit vigente precisa confirmar remessa e avisar somente destinatários permitidos para permitir acompanhamento sem divulgar código ou identidade individual.

**Approach:** Confirmar vínculo, data e código. Gravar comprovante privado opcional, transição e obrigações na outbox compartilhada por Kit, fato e papel destinatário, sem usar telefone como identidade. Testar falha parcial entre os dois destinos.

## Boundaries & Constraints

**Always:** Aplicar os [contratos CL-01–05](../planning-artifacts/epics.md) e a [Story 6.5](../planning-artifacts/epics/epic-06.md#story-6-5). RNF-03–06/08–10, RB-07/17, CA-22/36, UX-DR35.

**Never:** Código de rastreio individual jamais integra mensagem grupal; sem atribuir remessa a pessoa sem confirmação. Não inferir identidade pelo Zoom, unir homônimos ou expor PII em grupo, navegador persistente, logs, cache, analytics ou export comum.

**Dependências diretas/capacidades:** 6.2/6.4 para expedição manual; 4.2 somente para avisos automatizados, sem exigir solicitação de endereço de 6.3 quando endereço já estiver legitimamente disponível. **RF principais:** `RF-KIT-007`, `RF-KIT-008`.

**Matriz de cobertura:** RF-KIT-003 AC-01, RF-AUTOMACOES-005 AC-01–04, RF-KIT-007 AC-01–04, RF-KIT-008 AC-01–04.

- Revalidar pessoa, conta e mandato exclusivo do Coordenador Kit antes do commit e da entrega. Rotina exige autoridade institucional própria. Root somente via 1.12 com elevação pessoal, MFA, motivo, TTL e auditoria reforçada.
- Auditar leitura sensível antes de liberar dados e negar se falhar. Comparar versão atomicamente. Gravar alteração, trilha sem conteúdo privado (autor, ação, origem, recurso, correlação, motivo e instante UTC), evento e intenção aplicáveis na mesma transação. Preservar histórico e NULL distinto de zero.
- HTTP externo só após commit. Revalidar flag, segredo, canal e destino, limitar tentativas e distinguir solicitação, aceite, entrega comprovada, falha e incerteza. Reconciliar resultado incerto sem retry cego.

Parecer CONCERNS aceito. Só 1.1 autorizada. Esta Story continua em backlog e depende de autorização expressa do responsável e dos produtores reais da capacidade.

D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Usar America/Bahia de 00:00 inicial inclusivo a 00:00 exclusivo do dia seguinte ao fim inclusivo, converter a UTC e contar seis meses ou um ano no calendário civil. Política por classe definida, com Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.

Gate: parâmetros 03/06/13 pertinentes e recuperação isolada E14-recuperacao — permanece aberto (aplica-se antes de produção, com prova de custódia, chaves, expurgo e restore antes de dados reais). Usar somente dados sintéticos até a comprovação.

Gate: D7 — permanece aberto (aplica-se antes de habilitar intervenção root). Manter exceção desabilitada até 1.12.

Gate: canais, destinos, guarda de mensagens, condição e frequência de falta enviar e recuperação — permanece aberto (aplica-se antes de ativar avisos reais).

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Código conferido | Kit apto e transporte parado | Expedição e avisos pendentes | Retomar após reconciliação |
| Troca de destino | Entrega comprovada | Efeito encerrado | Impedir reenvio |

</frozen-after-approval>

## Code Map

- `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade da fundação em `routes/web.php`. Acrescentar Policy ao controle de atividade.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- vínculo pessoal existente. Confirmar estruturas predecessoras antes de implementar.
- `resources/views/layouts/base.blade.php` e `tests/Feature/AutenticacaoTest.php` -- layout e referência para sessão na suíte Feature.
- `app/Funcionalidades/KitIngresso/ExpedirKit.php` [novo] -- operação prevista. Os caminhos novos abaixo são propostas de implementação.

## Tasks & Acceptance

**Execution:**

- [ ] `database/migrations/2026_12_30_000004_criar_remessas.php` -- [novo] Implementar remessas(id PK, kit_id FK, codigo_rastreio TEXT cifrado, codigo_hash UNIQUE para índice cego, expedido_em, status, comprovante_cipher opcional). Harmonizar a unicidade sugerida na Arquitetura com a cifra antes da migration -- garantir integridade no PostgreSQL.
- [ ] `app/Models/Remessa.php` -- [novo] Mapear tabela, FKs, casts e campos ocultos -- restringir a projeção de dados.
- [ ] `database/schema/pgsql-schema.sql` -- Executar `./scripts/banco-atualizar.sh` e conferir snapshot -- validar DDL real.
- [ ] `docs/banco/db.md` -- Atualizar catálogo e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se a decisão alterar o modelo -- documentar restrições e classificação.
- [ ] `app/Funcionalidades/KitIngresso/ExpedirKit.php` -- [novo] Confirmar vínculo, data e código. Gravar comprovante privado opcional, transição e obrigações na outbox compartilhada por Kit, fato e papel destinatário, sem usar telefone como identidade. Testar falha parcial entre os dois destinos -- cumprir a matriz sem efeitos duplicados.
- [ ] `app/Jobs/AvisarFaltaEnvioKit.php` -- [novo] ligar à rotina homologada em routes/console.php somente após decisão de disparo, preservando ambos os resultados -- isolar a integração da operação principal.
- [ ] `app/Policies/KitIngressoPolicy.php` -- Aplicar expedir por recurso, inclusive chamadas diretas -- impedir acesso por herança.
- [ ] `routes/web.php` -- POST /admin/kits/{kit}/expedicao sob auth e usuario.ativo, com CSRF nas mutações e rotas literais antes das dinâmicas -- proteger entradas web.
- [ ] `app/Http/Controllers/ExpedirKitController.php` -- [novo] Validar entrada, autorizar, chamar domínio e responder sem cache -- evitar exposição em erros e sessão.
- [ ] `resources/views/kit/expedicao.blade.php` -- [novo] Usar layout base e Policy, mostrar estados da matriz e instrução curta -- orientar com foco e erros anunciados.
- [ ] `tests/Feature/ExpedirKitTest.php` -- [novo] Cobrir cada linha da matriz e os quatro AC com fixtures sintéticas, Coordenador vigente, anônimo, CG/SG, ID trocado, sessão dormente e cache aquecido. Simular falha de auditoria, rollback, replay, fila parada e revogação concorrente em duas conexões PG -- verificar ausência de PII, efeitos parciais e duplicação.

**Acceptance Criteria:**

- **AC-01.** **Given** pendência apta e código de rastreio conferido; **When** registrar expedição; **Then** persistir código protegido, data/status, comprovante quando disponível, trilha e intenções privadas a ingressante e Coordenador Kit na mesma transação; somente o disparo externo ocorre depois do commit. Mensageria indisponível não bloqueia expedição manual nem perde a intenção pendente.
- **AC-02.** **Given** pendência de falta de envio e condição de aviso homologada para a rotina; **When** essa condição ocorrer; **Then** registrar obrigação privada para ambos, Coordenador Kit e ingressante, com resultado por destinatário e chave de efeito estável. Ausência de contato/canal/autoridade mantém a obrigação afetada pendente; efeito já satisfeito não reabre por troca de destino. Disparo/frequência são parâmetros humanos da rotina, não periodicidade inventada. Eventual aviso grupal contém apenas agregado não identificável.
- **AC-03.** **Given** envio externo falha ou destino altera após entrega comprovada; **When** processar retry; **Then** não duplicar comunicação lógica já satisfeita; registrar incerteza e exigir reconciliação/novo aviso autorizado.
- **AC-04.** **Given** grupo geral, usuário da Mesa ou endpoint público; **When** pedir código, destinatário ou detalhes; **Then** negar e remover identificadores de payloads, logs, listagens e caches comuns.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` -- migration aplicada sem erro e snapshot coerente com o catálogo.
- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e negativas.
- `./scripts/testar.sh --postgres` -- constraints, concorrência e rollback comprovados no banco real.
- `git diff --check` -- saída vazia e código zero.

Ensaiar coluna única, teclado, leitor de tela, contraste AA, movimento reduzido, zoom 200% e 360/375/768/1024/1440 px com servidor leigo. Conferir vazio, carregamento, erro e sucesso pós-commit. Para integrações, comprovar autenticação e limites reais antes do aceite. Mocks não bastam.
