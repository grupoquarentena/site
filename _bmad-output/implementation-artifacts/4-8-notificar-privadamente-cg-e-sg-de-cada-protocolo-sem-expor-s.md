---
title: 'Notificar privadamente CG e SG de cada protocolo sem expor seu relato'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Falta garantir que CG e SG possam iniciar a triagem sem que informações íntimas ou do Kit sejam distribuídas a administradores.

**Approach:** CG ou SG vigente precisa receber aviso privado verificável quando um pedido geral for registrado. Implementar ConsumirProtocolo sob Policy explícita.

## Boundaries & Constraints

**Always:** [Story 4.8](../planning-artifacts/epics/epic-04.md#story-4-8). **Dependências diretas:** 2.5 (evento e duas obrigações lógicas) e 4.2 (transporte/destinos/estados), com autoridades de 1.6; a triagem de 2.6 pode existir antes desta integração. **RF consumidor:** RF-ATENDIMENTO-001, cujo responsável principal continua Epic 2; contribuições RF-WHATSAPP-009/010 e RF-AUTOMACOES-011/018/022 do Epic 4. **RNF:** 01/03–05/08–10/15/17; **RB:** 07/10/13/17/23; **CA:** 30/37 dependem do efeito real; **UX:** DR19/43/49/51–52/56–57. **Fatia:** consumidor restrito do evento existente, sem segunda caixa de atendimento, engine de envio ou acesso à mensagem original.

Planejamento condicionado em backlog. Só 1.1 foi autorizada na Issue #36. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 4.8).

- CL-01 — Revalidar pessoa, conta, mandato, recurso e ação em HTTP, CLI e job. Root excepcional somente após 1.12 com motivo, modo, autoria e TTL.
- CL-02 — Comparar revisão atomicamente. Confirmar negócio, trilha redigida e intenção aplicável juntos. Registrar ator, origem, módulo, entidade/ID, ação, correlação, UTC, IP/agente disponíveis e motivo aplicável. Eventos próprios para negação, segurança e leitura sensível, sem recursão. Se auditoria obrigatória falhar, reverter ou negar leitura.
- CL-03 — Cifrar referências sensíveis, minimizar projeções, preservar versões e separar exclusão lógica de expurgo conforme política por classe decidida na #36.
- CL-04 — Mobile-first, coluna única, estados vazio/carregando/erro e sucesso só após commit. Instrução curta, foco, rótulos e erros anunciados.
- CL-05 — Efeito após commit com autoridade institucional, flag, versão, segredo e destino revalidados. Limitar tentativas, correlacionar e reconciliar incerteza sem retry cego.

Gate: continuidade administrativa, vacância, sobreposição, deduplicação física e evidência de satisfação — permanece aberto (aplica-se antes de habilitar avisos privados).

Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais, com prova de chaves, expurgo e restore isolado).

Gate: homologação operacional — permanece aberto (aplica-se antes de envio real, com contrato autenticado, canal, autoridade, contatos, consentimento, flags, parâmetros 03/08/13, worker, scheduler e locks comprovados). Gate: E2-K — permanece aberto (aplica-se antes de liberar a projeção saneada em 2.6). Conferir 2.5 AC-02/03 e 2.6 AC-01/04/05.

**Never:** Criar usuário técnico fictício, expor conteúdo privado em log, cache, navegador persistente ou exportação comum, inferir entrega por HTTP 200 ou antecipar módulos privados e editor visual.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|---|---|---|---|
| Fluxo autorizado | evento sintético com CG e SG elegíveis | rastrear duas obrigações em privado | Falha de trilha impede confirmação |
| Exceção | vacância, acúmulo ou troca após resultado incerto | preservar pendências e reconciliar sem duplicar | Orientar sem expor dados |
| Acesso revogado | Mandato expirado | Negar sem efeito | Registrar evento próprio |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão pessoal e vínculo com pessoa.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Reusar tabelas de 4.2 e seus Models, sem migration nova.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de teste da fundação. Caminhos futuros propostos na execução.

## Tasks & Acceptance

**Execution:**

- [ ] `app/Policies/AvisoProtocoloPolicy.php` [novo] -- verificar separadamente consultarPendencias por dono, recurso e vigência via 1.6. Registrar Policy explicitamente em `app/Providers/AppServiceProvider.php` quando sem descoberta automática -- negar por padrão inclusive IDs adulterados.
- [ ] `app/Funcionalidades/Comunicacao/ConsumirProtocolo.php` [novo] -- rastrear duas obrigações em privado. Bloquear obrigação de 2.5 por evento_id e papel na transação. Vincular mensagens_saida por chave física sem reabrir obrigação satisfeita -- evitar efeitos indevidos.
- [ ] `app/Console/Commands/ConsumirProtocolo.php` [novo] -- registrar comando `comunicacao:avisos-protocolo` em `routes/console.php` para varrer obrigações confirmadas de 2.5 sem carregar texto livre -- retomar com lock e revalidação institucional.
- [ ] `app/Funcionalidades/Comunicacao/EnviarMensagem.php` -- integrar ConsumirProtocolo ao contrato de 4.2 com revalidação antes do efeito -- reutilizar estados, trilha e deduplicação.
- [ ] `routes/web.php` -- adicionar GET /admin/avisos-protocolo no grupo auth e usuario.ativo -- proteger entrada.
- [ ] `app/Http/Controllers/AvisoProtocoloController.php` [novo] -- autorizar ação na Policy, validar escopo e devolver projeção mínima com no-store -- evitar vazamento.
- [ ] `resources/views/admin/avisos-protocolo.blade.php` [novo] -- usar layouts.base e apresentar estado autorizado de avisos-protocolo e orientação para vacância, acúmulo ou troca após resultado incerto -- distinguir pendência de sucesso.
- [ ] `tests/Feature/AvisoProtocoloTest.php` [novo] -- usar pessoa e conta sintéticas, relógio fixo e provedor fake. Cobrir cada AC e matriz, inclusive vacância, acúmulo ou troca após resultado incerto, anônimo, outro encargo, expiração com scheduler parado, cache aquecido, revogação concorrente e falha de auditoria. No PostgreSQL usar duas conexões, verificar constraints, rollback e retomada após parada -- provar permissões e integridade.

**Acceptance Criteria:**

- **AC-01.** **Given** protocolo confirmado na Story 2.5 e envelope de evento com obrigação lógica para CG e SG; **When** o consumidor 4.8 processar o evento após commit; **Then** resolver individualmente titulares/contas/canais atualmente elegíveis de ambos os encargos, enviar aviso por e-mail transacional (SMTP Gmail) a CG e SG e gerar aviso sanitizado ao grupo da Mesa via Evolution API/WhatsApp, com efeito por `evento_id + canal + destino aprovado` e rastreamento separado; **And** não depender de cópia congelada do telefone, de dados de Kit ou de simples existência de conta sem mandato vigente. Mesmo indivíduo em dois encargos não apaga nenhuma obrigação lógica: regra de deduplicação física entre papéis é decisão operacional expressa.
- **AC-02.** **Given** solicitação genérica ou texto livre contendo telefone, endereço, segredo Zoom, dado financeiro ou detalhe Kit; **When** renderizar aviso; **Then** usar somente protocolo, categoria de catálogo, motivo institucional genérico e ligação autorizada à caixa restrita; **And** jamais incluir assunto/corpo/contato originais nem projeção ainda não saneada, mesmo em push, logs, retries e tela de diagnóstico. CG/SG podem consultar apenas a projeção sanitizada da Story 2.6, após o gate E2-K.
- **AC-03.** **Given** provedor aceita, entrega comprovadamente, falha, fica incerto ou está desabilitado; **When** tentar/reprocessar; **Then** registrar resultado próprio por papel/destino, tentativa/correlação e estado honesto conforme 4.2/CL-05; **And** HTTP de aceite não é prova de entrega humana, resultado incerto não permite retry cego e a solicitação/protocolo permanecem mesmo se o transporte falhar.
- **AC-04.** **Given** repetição de evento, dois workers, alteração/revogação de mandato, destino antigo ou evento fora de ordem; **When** processar; **Then** unicidade/idempotência e revalidação atual impedem aviso duplicado indevido ou envio a ex-titular; **And** não descartar obrigação não atendida nem redirecioná-la a grupo público ou operador sem Policy. A obrigação lógica única por `evento_id + papel` não é reaberta automaticamente se já satisfeita segundo a evidência de resultado homologada, mesmo com novo titular/canal/destino. Redirecionar pendência preserva tentativas e histórico; resultado incerto exige reconciliação antes de outro disparo. Novo aviso de obrigação já satisfeita exige ação/regra expressamente autorizada e novo efeito correlacionado; a chave física de AC-01 não substitui essa barreira lógica. Testar replay após troca de destino e os dois papéis do mesmo titular, sem presumir entrega por HTTP 200.
- **AC-05.** **Given** CG ou SG sem titular elegível, destinatário sem canal homologado, mesma pessoa acumulando os encargos ou política de guarda pendente; **When** resolver audiência; **Then** manter pendência privada por papel, mostrar motivo sanitizado ao operador legitimado e admitir procedimento institucional de contingência somente quando homologado; **And** não fabricar entrega, destinatário, permissão Kit nem concluir integralmente RF-ATENDIMENTO-001 antes do ensaio das notificações efetivas sob cenário autorizado: e-mail a CG e SG e aviso sanitizado no grupo da Mesa via Evolution API/WhatsApp.
- **AC-06.** **Given** fluxo habilitado com destinos reais e prova de envio disponível; **When** conferir atendimento ponta a ponta; **Then** demonstrar protocolo sem alvo/contato, persistência, aviso por e-mail autorizado a **ambos** CG e SG e aviso sanitizado no grupo da Mesa via Evolution API/WhatsApp, preservação do sigilo e ligação à triagem 2.6; **And** teste sintético/mocks comprova contrato apenas, não substitui aceite de integração/canal/entrega real quando exigido pelo PRD.

## Implementation Notes

- `ConsumirProtocolo` consome eventos `recepcao_solicitacao_recebida` (2.5) sem migration, sob advisory lock PostgreSQL e lock do evento; obrigações lógicas independentes `evento_id+papel` (CG e SG) gravadas no próprio envelope (`intencoes[].protocolo_estado`, sem config/autor fictício), com estado/motivo/tentativas/evidência e chaves físicas de e-mail `evento+papel+hash(destino)` — papel não é apagado por acúmulo; endereços nunca persistidos/expostos, só hash.
- E-mail transacional SMTP via `EnviarEmail` + `AvisoProtocoloMail` (texto sanitizado só com protocolo, categoria de catálogo e link da caixa restrita; sem assunto/relato/contato/PII); resolução atual de titulares/contas vigentes dos encargos CG/SG em `designacoes_servico` + `usuarios` ativos com e-mail; sem titular -> pendência `sem_titular_elegivel`, sem conta/canal -> `sem_canal_homologado`; aceite SMTP registrado como evidência técnica (`aceito_tecnico_transporte`), nunca entrega humana; exceção SMTP vira `desconhecido` sem retry cego; obrigação `atendida` não reabre por replay/troca de titular; pendência preservada.
- Aviso sanitizado ao grupo da Mesa via Evolution API/outbox 4.2: `MensagemSaida` `origem='evento'` (allowlist existente) com contexto sanitizado de protocolo, chave física `protocolo:{evento}:grupo:{grupo}`, modelo próprio aprovado `aviso_protocolo_v1`, contexto cifrado só com evento/protocolo/categoria; `EnviarMensagem` revalida grupo ativo finalidade `mesa`, evento 2.5 existente e renderiza somente variáveis publicáveis (sem Zoom/contatos/relato); sem grupo/modelo/gate fica pendência sanitizada; job após commit; comando `comunicacao:avisos-protocolo` agendado por minuto.
- `AvisoProtocoloPolicy` `consultarPendencias` para CG/SG com leitura de comunicação + vigência; `/admin/avisos-protocolo` no-store COM projeção sanitizada (sem conteúdo/contato/PII), leitura auditada `aviso_protocolo.consultado` com 503 se falhar e negativa auditada; gates E2-K/E14/homologação/continuidade/vacância/dedup permanecem pendentes; testes `AvisoProtocoloTest` 11/68.


## Spec Change Log

- 01/01/2027 — Hotfix BMAD (Issue #90): RF-ATENDIMENTO-001 (01/01/2027): aviso sanitizado por e-mail a CG e SG e no grupo da Mesa via Evolution API/WhatsApp; sem corpo/contato/PII; reutilizar 4.2 e SMTP comum.

## Review Triage Log

- Herdr rodada 3: `obrigacaoEmEnviando` verifica TTL imediatamente antes do SMTP; reserva vencida é marcada desconhecida (`reserva_expirada_sem_confirmacao`) sem envio/retry; teste de reserva expirada adicionado.
- Herdr rodada 2: destinatário revalidado imediatamente antes do SMTP (conta ativa, hash de e-mail e encargo vigente); reserva com token proprietário e expiração TTL (default 300s) impede consumidor concorrente de classificar como desconhecido enquanto ativa, e reserva expirada vira desconhecida sem retry; gate revalidado antes do envio; testes de revogação entre reserva/envio e consumidor concorrente.
- Herdr rodada 1: SMTP saiu da transação do lote — reserva `enviando` persistida antes do envio, resultado gravado por destinatário em transação própria, interrupção vira `desconhecido` sem retry cego e aceite anterior não é revertido por falha posterior; removido limite fixo de 200 eventos (todos processados; eventos sem intenções ignorados); worker revalida `avisos_protocolo.habilitado` antes do disparo; UI projeta status real da mensagem do grupo; testes cobrindo rollback entre papeis, evento além de 200 e gate desligado no worker.


## Verification

- `AvisoProtocoloTest` 11/68; suíte SQLite **353 passed (3154 assertions)**; PostgreSQL direct+snapshot **353 passed (3358 assertions)**; Pint/PHPStan OK.


**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde incluindo AvisoProtocoloTest e negativas sem chamadas reais.
- `./scripts/testar.sh --postgres` -- duas conexões sem perda de revisão, duplicação ou commit parcial.
- `git diff --check` -- saída vazia e código zero.

Observar servidor leigo a 360/375/768/1024/1440 px e zoom 200%, teclado e leitor, contraste AA, movimento reduzido e ausência de rolagem horizontal essencial.

## Retrospectiva (Story 4.8)

- **Funcionou:** obrigações lógicas por evento+papel sem config/autor fictício, resolução atual de titulares, e-mail sanitizado fora da transação com reserva+TLL e revalidação de destinatário/gate, aviso à Mesa pela outbox 4.2 com origem evento e contexto sanitizado, replay/troca de titular sem reabertura e incerteza sem retry cego.
- **A melhorar:** teste com avanço de relógio entre reserva e SMTP (MINOR Herdr), prova de entrega/aceite real e procedimento de contingência para vacância/guarda (gates abertos).
