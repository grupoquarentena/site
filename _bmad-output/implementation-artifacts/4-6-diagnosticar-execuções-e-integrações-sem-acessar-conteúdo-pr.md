---
title: 'Diagnosticar execuções e integrações sem acessar conteúdo privado'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Falta garantir que o gestor possa encaminhar incidentes sem obter PII de Kit ou Tesouraria.

**Approach:** CG ou SG vigente precisa consultar status de jobs, falhas e serviços opcionais habilitados. Implementar ConsultarExecucoes sob Policy explícita.

## Boundaries & Constraints

**Always:** [Story 4.6](../planning-artifacts/epics/epic-04.md#story-4-6). **Dependência direta:** 4.2; produtores 4.4/4.5 ampliam a lista quando disponíveis, não bloqueiam diagnóstico inicial. **RF:** RF-ADMINISTRACAO-006/007/010; complemento RF-WHATSAPP-009/010. **RNF:** 01/03–06/09/13/15/17; **RB:** 07/17/18/23; **CA:** 23/25 parciais; **UX:** DR17–19/42–43/49/51–52. **Fatia:** consulta/painel mínimo de operação e intervenção autorizada no transporte existente, não implantar Redis/MinIO nem jobs de backup/rastreio futuros.

Planejamento condicionado em backlog. Só 1.1 foi autorizada na Issue #36. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 4.6).

- CL-01 — Revalidar pessoa, conta, mandato, recurso e ação em HTTP, CLI e job. Root excepcional somente após 1.12 com motivo, modo, autoria e TTL.
- CL-02 — Comparar revisão atomicamente. Confirmar negócio, trilha redigida e intenção aplicável juntos. Registrar ator, origem, módulo, entidade/ID, ação, correlação, UTC, IP/agente disponíveis e motivo aplicável. Eventos próprios para negação, segurança e leitura sensível, sem recursão. Se auditoria obrigatória falhar, reverter ou negar leitura.
- CL-03 — Cifrar referências sensíveis, minimizar projeções, preservar versões e separar exclusão lógica de expurgo conforme política por classe decidida na #36.
- CL-04 — Mobile-first, coluna única, estados vazio/carregando/erro e sucesso só após commit. Instrução curta, foco, rótulos e erros anunciados.
- CL-05 — Efeito após commit com autoridade institucional, flag, versão, segredo e destino revalidados. Limitar tentativas, correlacionar e reconciliar incerteza sem retry cego.

Gate: prova de falha e recuperação, necessidade medida e autorização para opcionais — permanece aberto (aplica-se antes de uso real ou implantação opcional).

Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais, com prova de chaves, expurgo e restore isolado).

Gate: homologação operacional — permanece aberto (aplica-se antes de envio real, com contrato autenticado, canal, autoridade, contatos, consentimento, flags, parâmetros 03/08/13, worker, scheduler e locks comprovados).

**Never:** Criar usuário técnico fictício, expor conteúdo privado em log, cache, navegador persistente ou exportação comum, inferir entrega por HTTP 200 ou antecipar módulos privados e editor visual.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|---|---|---|---|
| Fluxo autorizado | worker com heartbeat e falha transitória | mostrar metadados e permitir intervenção autorizada | Falha de trilha impede confirmação |
| Exceção | heartbeat ausente ou resultado incerto | indicar desconhecido e bloquear repetição cega | Orientar sem expor dados |
| Acesso revogado | Mandato expirado | Negar sem efeito | Registrar evento próprio |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão pessoal e vínculo com pessoa.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Reusar tabelas de 4.2 e seus Models, sem migration nova.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de teste da fundação. Caminhos futuros propostos na execução.

| RF principal | Story / AC | Limite de aceite |
|---|---|---|
| RF-WHATSAPP-009 | 4.2 AC-01/03/04; 4.6 AC-01/02 | Log mínimo de envios, não corpo integral. |
| RF-WHATSAPP-010 | 4.2 AC-03/04; 4.6 AC-03 | Rate limit, falha/retry/incerteza explícitos. |
| RF-ADMINISTRACAO-006 | 4.6 AC-01/05 | Integra produtores reais; backup/rastreio futuros mantêm parcialidade. |
| RF-ADMINISTRACAO-007 | 4.6 AC-02/03/05 | Logs técnicos sem PII, sem acesso a dados por herança. |
| RF-ADMINISTRACAO-010 | 4.6 AC-04/05 | Serviços opcionais só por necessidade medida/habilitação própria. |

## Tasks & Acceptance

**Execution:**

- [ ] `app/Policies/DiagnosticoPolicy.php` [novo] -- verificar separadamente consultar, reprocessar por dono, recurso e vigência via 1.6. Registrar Policy explicitamente em `app/Providers/AppServiceProvider.php` quando sem descoberta automática -- negar por padrão inclusive IDs adulterados.
- [ ] `app/Funcionalidades/Comunicacao/ConsultarExecucoes.php` [novo] -- mostrar metadados e permitir intervenção autorizada. Projetar execucoes_rotinas e mensagens_saida sem desserializar failed_jobs. Reusar intenção original no retry -- evitar efeitos indevidos.
- [ ] `app/Funcionalidades/Comunicacao/EnviarMensagem.php` -- integrar ConsultarExecucoes ao contrato de 4.2 com revalidação antes do efeito -- reutilizar estados, trilha e deduplicação.
- [ ] `routes/web.php` -- adicionar GET /admin/diagnosticos e POST /admin/diagnosticos/{acao} limitado às mutações listadas na Policy, com CSRF no grupo auth e usuario.ativo -- proteger entrada.
- [ ] `app/Http/Controllers/DiagnosticoController.php` [novo] -- autorizar ação na Policy, validar escopo e devolver projeção mínima com no-store -- evitar vazamento.
- [ ] `resources/views/admin/diagnosticos.blade.php` [novo] -- usar layouts.base e apresentar estado autorizado de diagnosticos e orientação para heartbeat ausente ou resultado incerto -- distinguir pendência de sucesso.
- [ ] `tests/Feature/DiagnosticoTest.php` [novo] -- usar pessoa e conta sintéticas, relógio fixo e provedor fake. Cobrir cada AC e matriz, inclusive heartbeat ausente ou resultado incerto, anônimo, outro encargo, expiração com scheduler parado, cache aquecido, revogação concorrente e falha de auditoria. No PostgreSQL usar duas conexões, verificar constraints, rollback e retomada após parada -- provar permissões e integridade.

**Acceptance Criteria:**

- **AC-01.** **Given** jobs existentes com execução/heartbeat; **When** consultar rotinas/integradores; **Then** mostrar estado ativo/desligado, última/próxima execução quando aplicável, fila/tentativas/correlação e falha sanitizada, distinguindo não instalado/desconhecido de saudável; **And** incluir avisos/rastreio/backup conforme seus produtores se tornem disponíveis, sem entrada fictícia de sucesso. RF-ADMINISTRACAO-006 continua transversal/parcial até seus jobs exigidos estarem integrados.
- **AC-02.** **Given** CG/SG vigente ou root pessoalmente elevado disponível; **When** ler logs técnicos; **Then** exibir apenas metadados/erros redigidos autorizados sem corpo de mensagem, credenciais, contato/Kit/pagador; **And** permissão de diagnóstico não permite abrir fila privada nem payload falho bruto. Anônimo/outro encargo/ID manipulado e cache público não retornam logs; leitura sensível quando houver segue CL-02.
- **AC-03.** **Given** falha reprocessável de efeito permitido e operador com capacidade separada; **When** solicitar intervenção/retry; **Then** auditar solicitação e reutilizar chave/estado da intenção de 4.2 com revalidação, sem criar segundo envio; **And** resultado desconhecido exige reconciliação da evidência antes de novo efeito, sem botão genérico de reenviar qualquer payload.
- **AC-04.** **Given** Redis/MinIO não habilitados; **When** operar diagnóstico e envio; **Then** não exigir esses serviços nem simular falha por ausência. **Given** necessidade medida, decisão e configuração homologadas para habilitá-los; **When** integrar diagnóstico; **Then** exibir configuração não secreta/estado/falha reais sem expor credenciais, preservando PostgreSQL autoritativo e contingência; **And** implantação/migração desses serviços exige autorização própria, não decorre da Story. Testar estados com adaptador sintético não equivale a implantar serviço opcional.
- **AC-05.** **Given** lista vazia/serviço fora/filtro inválido/erro de consulta e uso móvel; **When** navegar; **Then** aplicar CL-04 com filtro/paginação e orientação curta de falha/retry, sem transformar falta de observação em zero ou sucesso; **And** política de retenção/minimização e evidência de falha/recuperação são homologadas antes do uso real.

## Implementation Notes

- Sem migration: `ConsultarExecucoes` projeta rotinas/execuções (`rotinas_programadas`, `execucoes_rotinas`), integrações sanitizadas via `ValidarIntegracao::listar` (sem endpoint/parâmetros/segredo), contagens e lista paginada/filtrada de `mensagens_saida` somente com metadados e `erro_redigido` (nunca destinatário/contexto/corpo/payload de fila falha); `failed_jobs_expostos=false`; heartbeat em execução antigo (>5 min) vira `desconhecido_sem_heartbeat`; rotina nunca executada não é sucesso; Redis/MinIO opcionais desligados são `nao_habilitado_nao_instalado` e configurados sem verificação não viram saúde; filtro inválido exibe orientação sem lista.
- `DiagnosticoPolicy` via Gate `diagnostico.*`: leitura em `gestao_comunicacao` leitura; `reprocessar`/`reconciliar` exigem `gestao_diagnostico` completa (nova capacidade CG/SG na matriz), revalidada sob lock. Reprocessar só `falha` -> `pendente`, reutiliza chave/intenção e enfileira o mesmo job; `desconhecido` exige reconciliação de evidência (`nao_enviado` -> `falha`, `aceito` -> `aceito_tecnico`) sem reenvio cego; trilha na mesma transação e fila após commit; auditoria de leitura `diagnostico.consultado` com 503 se falhar; negativa auditada.
- UI `/admin/diagnosticos` no-store com resumo, rotinas/heartbeat, integrações, opcionais, filtro/paginação e ações; testes `DiagnosticoTest` 5/48; acessibilidade manual e prova de falha/recuperação reais permanecem pendentes.


## Spec Change Log

## Review Triage Log

## Review Triage Log

- Herdr rodada 1: falha de `Queue::push` só reverte para `falha` se a mensagem ainda estiver `pendente` com a mesma marca da solicitação (evita sobrescrever processamento concorrente); reconciliação exige referência sanitizada de evidência (3–200, auditada); erro genérico de runtime na UI é mensagem sanitizada.
- QA independente (carbon/hydrogen/neon): lista de mensagens usa seleção explícita de colunas permitidas (não carrega destino/contexto cifrados); heartbeat do scheduler ausente/antigo aparece como `desconhecido_sem_heartbeat`; filtro inválido não exibe lista completa; falha de `Queue::push` no reprocessamento marca `falha` com erro redigido e trilha `diagnostico.reprocessamento_agendamento_falhou`; testes negativos adicionados (inclusive endpoint/parâmetros ausentes da resposta).

## Verification

- `DiagnosticoTest` 5/48; suíte SQLite/PG a executar; Pint/PHPStan OK.
- Acessibilidade visual manual e prova de falha/recuperação com infraestrutura real permanecem pendentes (gate operacional).


**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde incluindo DiagnosticoTest e negativas sem chamadas reais.
- `./scripts/testar.sh --postgres` -- duas conexões sem perda de revisão, duplicação ou commit parcial.
- `git diff --check` -- saída vazia e código zero.

Observar servidor leigo a 360/375/768/1024/1440 px e zoom 200%, teclado e leitor, contraste AA, movimento reduzido e ausência de rolagem horizontal essencial.

## Retrospectiva (Story 4.6)

- **Funcionou:** projeção sanitizada com select explícito, heartbeat desconhecido explícito, reconciliação com evidência sanitizada e proteção contra sobrescrita concorrente; leitura auditada com 503.
- **A melhorar:** identificador único da solicitação de reprocessamento (MINOR Herdr) e prova de falha/recuperação com Redis/MinIO reais para homologação.
