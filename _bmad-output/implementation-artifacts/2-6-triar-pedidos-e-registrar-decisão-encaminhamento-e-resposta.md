---
title: 'Triar pedidos e registrar decisão, encaminhamento e resposta humanos'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** CG e SG precisam acompanhar todos os protocolos sem acessar originais que possam conter dados privativos do Kit.

**Approach:** Caixa/detalhe do mesmo atendimento, atribuição/estados, projeção sanitizada após conferência humana E2-K, decisão/encaminhamento e resposta mínima manual operacional, com allowlist apenas de fontes existentes.

## Boundaries & Constraints

**Always:** Seguir a [Story 2.6](../planning-artifacts/epics/epic-02.md#story-2-6) e os contratos do [índice](../planning-artifacts/epics.md). CONCERNS aceito na Issue #36 em 30/12/2026. Só 1.1 está autorizada. Esta Story permanece em backlog e depende de autorização expressa do responsável, predecessoras disponíveis e reconferência do escopo antes do build.

**Never:** Extrapolar estes limites — não criar adaptadores de Kit/ata/editorial inexistentes, segunda caixa, mensageria, gestão de templates ou consulta pública por protocolo; não exigir esses módulos para dúvida genérica funcionar.

**Dependência direta:** 2.5 (solicitação/protocolo/evento; 1.6 e trilha/leitura protegida transitivas), **sem transporte futuro obrigatório**. **RF:** RF-ATENDIMENTO-002 e complemento parcial 001. **RNF:** 01/03–06/09/13/15/17; **RB:** 07/10/13/17/20; **CA:** 30/37 parciais até aviso e efeitos reais; **UX:** DR5/17–19/25/49/51–52/57/58.

- RF-PUBLICO-005 — 2.6 AC-06. CL-04 nos fluxos públicos/painel; transversal, consumidores posteriores repetem ensaio móvel/acessível em seus painéis antes do aceite global.
- RF-ATENDIMENTO-001 — 2.6 AC-01/05/07. Recepção geral/protocolo/confirmação/contato opcional e produtor durável locais. **Parcial até aviso privado real a CG e SG** pela [Story 4.8](epic-04.md#story-4-8), usando o transporte [4.2](epic-04.md#story-4-2); evento, fila, mock ou resposta manual ao solicitante não provam os dois avisos.
- RF-ATENDIMENTO-002 — 2.6 AC-01–07. Triagem de todos os pedidos com CG/SG só na projeção permitida, alvo opcional, decisão/motivo, efeito na fonte/projeções e resposta quando viável. E2-K condiciona acesso/coleta; fontes Kit/editorial são integrações diferidas, não completas por contrato. Sem segunda caixa e sem encerramento fictício enquanto faltar efeito/encaminhamento requerido.

- CL-01 — CG/SG vigente recebe metadados e projeção liberada. Conferir separadamente leitura de original, contato, ação na fonte e resposta por pedido, função e finalidade. Negar antes de exibir se auditoria falhar. Para ações restritas testar anônimo, outro encargo, ID adulterado, pessoa/conta inativa, expiração com scheduler parado e cache aquecido, duas sessões e revogação concorrente. Root excepcional só após 1.12, com elevação, motivo, TTL e autoria.
- CL-02 — Nas mutações comparar versão e revalidar autoridade sob bloqueio. Negócio, trilha redigida e eventual outbox na mesma transação. Registrar ator ou origem pública, módulo, recurso/ID, ação, UTC, correlação, motivo aplicável e IP/agente disponíveis. Auditar negativas e leituras sensíveis separadamente, negar leitura se falhar.
- CL-03 — Cifrar conteúdo privado e referências sensíveis. Excluir de respostas públicas, logs, cache/CDN, analytics e exportação comum. Preservar histórico. Exclusão lógica não substitui expurgo. Aplicar política por classe decidida na #36, com Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- CL-04 — Ensaiar tarefa observada em coluna única a 360/375/768/1024/1440 px e zoom 200%, sem rolagem horizontal essencial. Conferir rótulos, foco, teclado, leitor, contraste AA, movimento reduzido, vazio, carregamento, erro anunciado e sucesso confirmado.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Datas civis em America/Bahia, início inclusivo às 00:00 e término exclusivo às 00:00 do dia seguinte à data final inclusiva. Converter a UTC e contar seis meses ou um ano pelo calendário civil.

- Gate: allowlist e procedimento do dono — permanece aberto (aplica-se antes de implementar vínculo e efeito na fonte entregue).
- Gate: parâmetros 03/06/11 e procedimento privado — permanece aberto (aplica-se antes de usar canal real com conferência de operador, destinatário, finalidade e evidência de resultado).
- Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais após provar expurgo, custódia e restore isolado do escopo).
- Gate: E2-K — permanece aberto (aplica-se antes de implementar o percurso afetado, liberar originais ou habilitar qualquer coleta real).

Mesa, responsável, privacidade, Coordenador Kit e técnico devem registrar autoridade, finalidade, percurso protegido, conferência humana, liberação versionada, contato e encaminhamento, casos mistos ou duvidosos, ausência/revogação e falha da trilha. Até decisão e ensaio, manter coleta real desligada e negar leitura. Nova atribuição exige homologação e harmonização prévia de UX e Arquitetura. Testar com telefone e endereço fictícios de Kit em categoria genérica.

CL-05 — 4.8 consome o evento de 2.5 via 4.2 após commit. Revalidar flags, autoridade, canal, segredos e destinos privados por papel. Deduplicar efeitos, limitar tentativas e reconciliar resultado incerto sem repetição cega. HTTP 200 não prova entrega. RF-ATENDIMENTO-001 e CA-30/37 seguem parciais até evidência real para ambos. Transporte futuro não bloqueia a fatia local.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Dúvida | Sem alvo ou contato | Analisar e justificar retorno inviável | Manter efeito pendente se faltar |
| Original | Pedido misto atribuído | Somente metadados até liberação | Negar original a CG/SG |
| Retorno | Resultado desconhecido | Manter pendência | Reconciliar antes de repetir |

</frozen-after-approval>

## Code Map

- `routes/web.php` -- entrada pública, login pessoal e painel. `app/Http/Middleware/UsuarioAtivo.php` verifica conta e pessoa, sem conferir mandato.
- `app/Models/Usuario.php` e `app/Models/Pessoa.php` -- vínculo pessoal da fundação. `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` mostram a base atual. Confirmar contratos das predecessoras antes de criar estruturas.
- `resources/views/layouts/base.blade.php`, `resources/views/inicio.blade.php` e `resources/views/admin/inicio.blade.php` -- layout e entradas SSR.
- `phpunit.xml`, `tests/Feature/AutenticacaoTest.php` e `tests/Feature/CsrfTest.php` -- suíte Feature e padrões de sessão e proteção. Caminhos, rotas e colunas abaixo são propostas de implementação sujeitas aos gates.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000005_triagem.php` -- [novo] Aplicar o desenho abaixo com PK bigint id nas novas tabelas, FKs para referências reais, NOT NULL nos obrigatórios, instantes UTC e restrições PostgreSQL -- impedir estados inválidos inclusive por SQL direto.
- [ ] `app/Models/SolicitacaoAtendimento.php` -- Ajustar `solicitacoes_atendimento(responsavel_id, alvo_tipo, alvo_id, pendencia, projecao_sanitizada, conferencia_ref, contato_liberado_cifrado), opcionais, CHECK de alvo em par` -- explicitar tabela, casts e campos permitidos sem serializar valores protegidos.
- [ ] `app/Models/TratamentoAtendimento.php` -- [novo] Mapear `tratamentos_atendimento(solicitacao_id, versao, autor_id, instante_utc, acao, estado, decisao, motivo, conferencia_ref, projecao_sanitizada, efeito_ref, encaminhamento_ref, resposta_cifrada, destino_canal_cifrado, resultado, correlacao), campos por ação e UNIQUE(solicitacao_id, versao). Proteger referências sensíveis e separar visibilidade por escopo` -- explicitar tabela, casts e campos permitidos sem serializar valores protegidos.
- [ ] `database/schema/pgsql-schema.sql` -- Executar `./scripts/banco-atualizar.sh` e conferir também `docs/banco/db.md` regenerado -- sincronizar snapshot e catálogo com a migration.
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- Harmonizar se a decisão aprovada mudar o contrato ou dicionário -- evitar divergência estrutural.
- [ ] `app/Policies/SolicitacaoAtendimentoPolicy.php` -- [novo] CG/SG vigente recebe metadados e projeção liberada. Conferir separadamente leitura de original, contato, ação na fonte e resposta por pedido, função e finalidade. Negar antes de exibir se auditoria falhar -- validar cada operação no servidor.
- [ ] `app/Funcionalidades/Comunicacao/TratarSolicitacao.php` -- [novo] Bloquear versão, validar transições e alvo opcional via allowlist e Policy da fonte. Registrar histórico protegido, reconciliar efeito por correlação e distinguir resposta preparada de tentativa manual -- cumprir os invariantes da matriz.
- [ ] `app/Http/Controllers/TriagemController.php` -- [novo] Validar entrada e delegar ao domínio com autorização por ação e resposta só após confirmação -- evitar exposição e sucesso falso.
- [ ] `routes/web.php` -- GET /admin/pedidos e /admin/pedidos/{id}, POST neste detalhe com sufixos /atribuir, /conferir, /liberar, /vincular, /decidir, /encaminhar, /executar e /responder -- preservar CSRF e agrupar rotas administrativas sob auth e usuario.ativo.
- [ ] `resources/views/admin/pedidos.blade.php` -- [novo] Renderizar estados da matriz, instrução curta e dados permitidos com escape Blade -- permitir operação móvel e por teclado.
- [ ] `resources/views/admin/inicio.blade.php` -- Exibir acesso apenas conforme capacidade -- alinhar navegação à autorização.
- [ ] `tests/Feature/TriagemTest.php` -- [novo] Com fixtures sintéticas Lia, Rui e lia@example.invalid, testar isoladamente cada linha da matriz e via HTTP cobrir filtros, alvo incompleto ou proibido, efeito autorizado e rollback na fonte entregue, Kit disfarçado, conferente revogado, falha de trilha, disputa de liberação/decisão/atribuição, vacância, retorno inviável e incerto -- comprovar caminhos positivos e negativos.
- [ ] `tests/Feature/TriagemPostgresTest.php` -- [novo] Em duas conexões PostgreSQL, disputar gravações, testar FKs e constraints por SQL e injetar falha de trilha -- comprovar consistência no banco real.
- [ ] `CHANGELOG.md` -- Resumir o incremento efetivamente entregue -- registrar limites de aceite.

**Acceptance Criteria:**

**AC-01 — Caixa e decisão humanas.** **Given** CG/SG vigente; **When** filtrar por protocolo/categoria/assunto sanitizado/status/responsável e abrir pedido geral; **Then** listar metadados mínimos de todos os pedidos, inclusive os encaminhados, e permitir análise do conteúdo sanitizado liberado conforme AC-04, atribuição e transições recebida→em_analise→atendida/indeferida; **And** registrar autor/instante/decisão/motivo/versão/correlação, sem excluir pedido ou exigir alvo. Assunto ainda não saneado aparece somente como conteúdo aguardando conferência, sem busca no original cifrado. Transições finais exigem decisão fundamentada e situação de resposta explícita; pedido procedente sem efeito executado/encaminhamento concluído permanece em análise com pendência, não atendido ficticiamente. Atribuir responsável não retira de CG ou SG a obrigação de aviso nem concede permissão ao original.

**AC-02 — Alvo opcional com Policy.** **Given** tipo/ID de registro permitido existente; **When** vinculá-lo na triagem; **Then** exigir par tipo/ID coerente, allowlist e Policy da fonte e preservar correlação ao protocolo; **And** alvo inexistente/desautorizado é negado sem revelar sua existência, e tipo arbitrário nunca vira consulta polimórfica livre. Ambos nulos continuam válidos para dúvida geral; só um preenchido é inválido. Alvo privativo não aparece na projeção CG/SG nem em sugestão/filtro de fonte por falta de autorização. Sem adaptador disponível, registrar pendência de tratamento humano sem dereferenciar tabela futura ou fingir retificação concluída. A allowlist inicial e o procedimento de atuação sobre a fonte já entregue devem ser homologados antes da implementação afetada; não registrar tipo futuro como capacidade funcional.

**AC-03 — Efeito real pelo dono.** **Given** decisão procedente sobre fonte com ação autorizada já implementada; **When** operador competente executar retificação/ocultação pelo serviço do dono com versão esperada e motivo; **Then** fonte/versão/trilha e invalidação das projeções aplicáveis são correlacionadas ao protocolo, sem marcar resolvida se falharem; **And** decisão isolada não altera registro e a permissão do atendimento não substitui a da fonte. Demonstrar com fonte elegível já entregue, por exemplo configuração pública de 2.1/2.4 quando homologada na allowlist, sem criar módulo de teste fictício em produção. Dentro do mesmo banco, efeito/versão/trilha/projeção e registro de conclusão são consistentes transacionalmente; se o serviço exigir etapas separadas, registrar pendência durável e confirmar o resultado real antes da conclusão, com reconciliação após interrupção e sem repetir efeito. Epic 10 acrescentará o adaptador editorial/opt-out de ingresso/conquista e seus testes; Epic 6, o da fonte privativa Kit. Não contam como entregues aqui; RF-ATENDIMENTO-002 continua parcial até os encaminhamentos/efeitos requeridos serem comprovados nas fontes reais e suas projeções/cache/export, não só em contrato.

**AC-04 — Conferência e encaminhamento segregados.** **Given** percurso/autoridade homologados em E2-K e qualquer pedido, inclusive categoria genérica/assunto/contato com PII Kit ou conteúdo misto; **When** conferente pessoal legitimado examinar original no escopo autorizado e liberar projeção/encaminhar; **Then** manter original protegido, produzir versão sanitizada separada com autor/instante/referência da conferência e entregar a CG/SG somente essa projeção e metadados permitidos; **And** corpo/contato/dados Kit ficam exclusivamente com Coordenador Kit vigente, ou root elevado excepcional auditado quando disponível, nunca por herança administrativa. Contato próprio de retorno geral pode compor projeção privada específica ao operador autorizado do pedido somente após a conferência/finalidade homologadas; isso não libera contato Kit ou de terceiro por ter sido preenchido como retorno. O processamento humano usa a mesma solicitação, não copia PII para notas/motivo/trilha/lista. Caso duvidoso permanece protegido, sem liberação automática; se conferente perder autoridade, revalidar antes de entregar qualquer leitura ou liberar versão. Cada leitura original sensível, contato privado liberado e liberação é auditada sem os valores, falhando fechada se a trilha falhar. Acesso direto de CG/SG ao original/contato não saneado é negado inclusive após atribuição, categoria genérica ou liberação de projeção. Encaminhamento mínimo pode ser registrado/disponibilizado no próprio atendimento, sob Policy e procedimento homologados, sem módulo de remessas ou transporte; enquanto a fonte/adaptador Kit não existir, registrar pendência de providência pelo dono, sem alegar alteração de Kit nem conclusão do tratamento. Sem decisão E2-K implementável e ensaiada, não habilitar coleta real nem liberar original como contingência.

**AC-05 — Resposta mínima sem engine futura.** **Given** decisão humana com motivo e contato opcional legitimamente liberado ao operador competente, conforme E2-K; **When** preparar resposta mínima e efetuar retorno manual por canal institucional privado já disponível/homologado; **Then** registrar no atendimento resposta protegida, operador/instante, versão, referência de destino/canal protegida e resultado real da tentativa, sem depender de automação do Epic 4; **And** nenhuma mensagem é disparada automaticamente por salvar texto/decisão. Homologar antes do uso real o canal/procedimento, quem confere destinatário/finalidade e qual evidência mínima distingue tentativa, aceitação/entrega quando comprovável, falha e resultado desconhecido, sem presumir e-mail/WhatsApp configurado nem exigir novo provedor. Uma ação manual fora da aplicação é registrada como declaração/evidência do operador, nunca como confirmação técnica do provedor. Resposta preparada não significa enviada; com falha/resultado desconhecido, manter pendência e intervenção/reconciliação antes de repetir, sem promessa de exactly-once manual. Se ausente contato, inválido, indisponível ou não legitimamente liberado, registrar motivo de retorno não viável/pendente e orientação possível, sem inventar contato, impedir análise ou alegar solicitante informado. Resposta referente a Kit é realizada/registrada pelo dono no seu escopo, sem revelar contato/teor privado a CG/SG. Canal futuro automatizado reutilizará o mesmo registro de resposta/efeito e a engine comum de 4, sem segunda implementação nem envio duplicado.

**AC-06 — Concorrência, negativas e privacidade.** **Given** duas atribuições/decisões/liberações simultâneas, perda de mandato, ID manipulado ou falha da trilha; **When** ler/mutar/preparar ou registrar resposta; **Then** aplicar CL-01–03 com leitura sensível auditada/fail-closed, revisão esperada, negações/corridas e rollback, sem sobrescrever decisão/liberação ou confirmar após perda de autoridade na revalidação; **And** anônimo, encargo sem capacidade pertinente, antigo responsável que perdeu autoridade, pessoa/conta inativa e acesso fora do escopo do pedido não recebem conteúdo por URL/JSON/export/cache. Reatribuição não retira de outro CG/SG ainda vigente a triagem institucional permitida do AC-01 nem nega ao Coordenador Kit o encaminhamento autorizado do AC-04. A autoridade vale no instante da ação; atribuição antiga não é permissão permanente. Antes de qualquer retorno manual, revalidar operador/destino/finalidade conforme procedimento homologado; não prometer atomicidade distribuída entre contato externo humano e banco. Interface CL-04 mantém estados vazios/erros/pendências, resposta protegida e histórico, sem conteúdo original/contato em listas/log/analytics ou mensagem de erro.

**AC-07 — Pendências e continuidade rastreáveis.** **Given** vacância/inativação do responsável, ausência de conferente/canal/adaptador ou interrupção depois de decisão/efeito/tentativa; **When** CG/SG vigente reabrir caixa e histórico permitido; **Then** mostrar pendência sanitizada específica, autor/versões/correlação e permitir reatribuição/reconciliação autorizadas sem perder o protocolo ou repetir efeito/contato; **And** não fazer fallback público, liberar original, restaurar privilégio encerrado ou marcar resolvido por só registrar intenção. Ausência de contato pode encerrar a análise fundamentada com retorno explicitamente não viável; contato viável sem tentativa mantém pendência de resposta. Enquanto faltar aviso real a ambos, manter RF-ATENDIMENTO-001/CA-30/37 parciais independentemente do estado do pedido. Instrução curta diferencia decisão, efeito na fonte, encaminhamento, resposta e aviso institucional; nenhum estado único de sucesso encobre as obrigações faltantes.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/banco-atualizar.sh` -- snapshot e catálogo regenerados sem divergências inesperadas.
- `./scripts/testar.sh` -- suíte Feature verde, incluindo TriagemTest e regressões de autenticação.
- `./scripts/testar.sh --postgres` -- TriagemPostgresTest executado sem falhas nem omissões de concorrência.
- `git diff --check` -- saída vazia e código zero.
