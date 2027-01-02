---
title: 'Divulgar cada ocorrência no horário configurado'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Falta garantir que reuniões em horários diferentes recebam lembretes próprios e atualizados.

**Approach:** responsável pela divulgação precisa programar aviso derivado de cada ocorrência da agenda. Implementar ProgramarDivulgacao sob Policy explícita.

## Boundaries & Constraints

**Always:** [Story 4.5](../planning-artifacts/epics/epic-04.md#story-4-5). **Dependências diretas:** 2.2 e 4.2/4.3; sem dupla/ata/atendimento. **RF:** RF-AUTOMACOES-010/019; parcelas 018/022. **RNF:** 03–07/09/10/13/15; **RB:** 09/10/13/17/23; **CA:** 25/31; **UX:** DR16/18–19/43–44/49/51–52. **Fatia:** aviso por ocorrência, não outra agenda nem n8n/editor.

Planejamento condicionado em backlog. Só 1.1 foi autorizada na Issue #36. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 4.5).

- CL-01 — Revalidar pessoa, conta, mandato, recurso e ação em HTTP, CLI e job. Root excepcional somente após 1.12 com motivo, modo, autoria e TTL.
- CL-02 — Comparar revisão atomicamente. Confirmar negócio, trilha redigida e intenção aplicável juntos. Registrar ator, origem, módulo, entidade/ID, ação, correlação, UTC, IP/agente disponíveis e motivo aplicável. Eventos próprios para negação, segurança e leitura sensível, sem recursão. Se auditoria obrigatória falhar, reverter ou negar leitura.
- CL-03 — Cifrar referências sensíveis, minimizar projeções, preservar versões e separar exclusão lógica de expurgo conforme política por classe decidida na #36.
- CL-04 — Mobile-first, coluna única, estados vazio/carregando/erro e sucesso só após commit. Instrução curta, foco, rótulos e erros anunciados.
- CL-05 — Efeito após commit com autoridade institucional, flag, versão, segredo e destino revalidados. Limitar tentativas, correlacionar e reconciliar incerteza sem retry cego.

Gate: agenda, canais, atraso, reagendamento e paridade n8n — permanece aberto (aplica-se antes de ativar divulgação ou substituir legado).

Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais, com prova de chaves, expurgo e restore isolado).

Gate: homologação operacional — permanece aberto (aplica-se antes de envio real, com contrato autenticado, canal, autoridade, contatos, consentimento, flags, parâmetros 03/08/13, worker, scheduler e locks comprovados).

**Never:** Criar usuário técnico fictício, expor conteúdo privado em log, cache, navegador persistente ou exportação comum, inferir entrega por HTTP 200 ou antecipar módulos privados e editor visual.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|---|---|---|---|
| Fluxo autorizado | inícios locais 00h05 e 19h | programar 23h50 da véspera e 18h45 | Falha de trilha impede confirmação |
| Exceção | cancelamento após reserva | suspender aviso sem alterar agenda | Orientar sem expor dados |
| Acesso revogado | Mandato expirado | Negar sem efeito | Registrar evento próprio |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão pessoal e vínculo com pessoa.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Reusar tabelas de 4.2 e seus Models, sem migration nova.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de teste da fundação. Caminhos futuros propostos na execução.

| RF principal | Story / AC | Limite de aceite |
|---|---|---|
| RF-AUTOMACOES-010 | 4.5 AC-01–05 | Avisos de agenda com paridade específica. |
| RF-AUTOMACOES-018 | 4.4 AC-01; 4.5 AC-05; 4.7 AC-01–05 | Contrato e rotinas comuns; específicas integram donos 6/7. |
| RF-AUTOMACOES-019 | 4.5 AC-01–05 | Dois horários/disparos, default 15 min configurável. |

## Tasks & Acceptance

**Execution:**

- [ ] `app/Policies/DivulgacaoPolicy.php` [novo] -- verificar separadamente editarAgenda, editarModelo, editarDestino, consultar por dono, recurso e vigência via 1.6. Registrar Policy explicitamente em `app/Providers/AppServiceProvider.php` quando sem descoberta automática -- negar por padrão inclusive IDs adulterados.
- [ ] `app/Funcionalidades/Comunicacao/ProgramarDivulgacao.php` [novo] -- programar 23h50 da véspera e 18h45. Ler ocorrência local 2.2 e deduplicar por ocorrência, efeito e destino mesmo após edição -- evitar efeitos indevidos.
- [ ] `app/Console/Commands/ProgramarDivulgacao.php` [novo] -- registrar comando `comunicacao:divulgacoes` em `routes/console.php` para varrer ocorrências elegíveis na janela configurada -- retomar com lock e revalidação institucional.
- [ ] `app/Funcionalidades/Comunicacao/EnviarMensagem.php` -- integrar ProgramarDivulgacao ao contrato de 4.2 com revalidação antes do efeito -- reutilizar estados, trilha e deduplicação.
- [ ] `routes/web.php` -- adicionar GET /admin/divulgacoes e POST /admin/divulgacoes/{acao} limitado às mutações listadas na Policy, com CSRF no grupo auth e usuario.ativo -- proteger entrada.
- [ ] `app/Http/Controllers/DivulgacaoController.php` [novo] -- autorizar ação na Policy, validar escopo e devolver projeção mínima com no-store -- evitar vazamento.
- [ ] `resources/views/admin/divulgacoes.blade.php` [novo] -- usar layouts.base e apresentar estado autorizado de divulgacoes e orientação para cancelamento após reserva -- distinguir pendência de sucesso.
- [ ] `tests/Feature/DivulgacaoTest.php` [novo] -- usar pessoa e conta sintéticas, relógio fixo e provedor fake. Cobrir cada AC e matriz, inclusive cancelamento após reserva, anônimo, outro encargo, expiração com scheduler parado, cache aquecido, revogação concorrente e falha de auditoria. No PostgreSQL usar duas conexões, verificar constraints, rollback e retomada após parada -- provar permissões e integridade.

**Acceptance Criteria:**

- **AC-01.** **Given** rotina habilitada e duas ocorrências no mesmo dia; **When** calcular divulgação; **Then** gerar dois disparos independentes 15 minutos antes de cada início por padrão, salvo antecedência configurada pelo autorizado; **And** usar instantes/IDs de 2.2 e fuso America/Bahia, inclusive antecedência que atravesse dia/mês, não cron global fixo.
- **AC-02.** **Given** mudança/cancelamento da ocorrência, destino/integrador desativado ou flag desligada com mensagem já pendente; **When** chegar ao disparo; **Then** revalidar fonte/versão/flag/destino e não enviar aviso obsoleto; **And** reagendamento e atraso obedecem política homologada sem mensagem duplicada para a mesma consequência/ocorrência, nem envio automático de acervo atrasado ao reiniciar.
- **AC-03.** **Given** conteúdo autorizado de dia/horário/tipo/link; **When** renderizar e enviar aviso; **Then** usar modelo vigente/aprovado e só dados publicáveis da ocorrência, sem senha administrativa, lista Zoom ou contatos; **And** indisponibilidade Zoom/IA não muda agenda nem obriga consulta externa para compor texto.
- **AC-04.** **Given** execução concorrente/replay/falha externa; **When** reprocessar; **Then** 4.2/CL-05 tratam chave única por ocorrência/efeito/destino, rate limit/retry/incerteza e estados honestos; **And** erro de mensagem não cancela reunião nem reverte configuração confirmada.
- **AC-05.** **Given** gestor autorizado ou operador sem escopo; **When** editar antecedência/modelo/destino ou consultar próxima execução; **Then** aplicar capacidades separadas/trilha/revisão e UX CL-04, negando manipulação direta de IDs; **And** confirmar agenda/canais e equivalência n8n correspondente antes de ativação/cutover, sem depender da conclusão de 3 inteiro.

## Implementation Notes

- Reutiliza `rotinas_programadas` (chave `divulgacoes_reuniao`), `execucoes_rotinas`, `mensagens_saida` e catálogo 4.3 sem migration nova. Configuração separada em `antecedencia` (gestao_agenda), `destino`/`modelo` (gestao_comunicacao) e `habilitar` exige ambas; grupo restrito à finalidade `servico`; modelo próprio aprovado.
- `ProgramarDivulgacao` varre ocorrências ativas 2.2 cuja janela `inicio_utc - antecedência` cai no minuto corrente (default 15 min; America/Bahia/UTC, atravessa dia/mês), gera intenção idempotente `divulgacao:{ocorrencia}:v{versao}:grupo:{id}` com advisory lock PG, contexto cifrado (ocorrência/versão/início/antecedência) e trilha sanitizada; sem avalanche retroativa; jobs enfileirados após commit; comando `comunicacao:divulgacoes` agendado por minuto.
- `EnviarMensagem` revalida rotina ativa/versão/modelo/destino/grupo serviço e ocorrência ativa/versão/início/estado/janela `disparo <= agora < início`; cancelamento, edição de versão/início, rotina desligada ou destino inválido suspendem sem enviar; conteúdo renderizado com modelo aprovado e somente variáveis publicáveis (`prazo` local, `protocolo`, `categoria`, `nome_grupo`, `link_portal`), sem Zoom/senha/contatos; erro de mensagem não altera agenda.
- `DivulgacaoPolicy` registrada via Gate (`divulgacao.*`), UI /admin/divulgacoes no-store sanitizada, negativa auditada com 503 em falha de trilha; testes `DivulgacaoTest` 3/28. Acessibilidade visual manual pendente.

## Spec Change Log

## Review Triage Log

- Herdr rodada 1: tolerância explícita de atraso (default 1 min) capturada no contexto e revalidada no worker (suspende após início ou tolerância); teste negativo de gate desligado e de GET com falha de trilha 503 adicionados.
- QA independente (carbon/hydrogen/neon): GET `/admin/divulgacoes` registra leitura redigida `divulgacao.listada` e nega com 503 se a trilha falhar; habilitação da rotina exige gate persistido de envio homologado (`EnviarMensagem::habilitada`), bloqueando ativação enquanto pendente; janela usa minuto cheio (`startOfMinute`) para não perder ocorrência por segundos de scheduler, sem acervo retroativo; teste cobre scheduler com segundos e gate. MINOR de virada de mês/concorrência direta registrado para cobertura complementar.

## Verification

- `DivulgacaoTest` 3/28; suíte SQLite **333 passed (2974 assertions)**; PostgreSQL direct+snapshot **333 passed (3178 assertions)**; Pint/PHPStan OK; `git diff --check` limpo.
- Acessibilidade visual manual pendente declarada.

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde incluindo DivulgacaoTest e negativas sem chamadas reais.
- `./scripts/testar.sh --postgres` -- duas conexões sem perda de revisão, duplicação ou commit parcial.
- `git diff --check` -- saída vazia e código zero.

Observar servidor leigo a 360/375/768/1024/1440 px e zoom 200%, teclado e leitor, contraste AA, movimento reduzido e ausência de rolagem horizontal essencial.

## Retrospectiva (Story 4.5)

- **Funcionou:** janela por ocorrência em minuto cheio, disparos independentes, dedupe por ocorrência/versão/destino, revalidação de cancelamento/versão/início e tolerância explícita de atraso, modelo aprovado com contexto publicável e gate persistido.
- **A melhorar:** cobrir virada de mês e concorrência direta em PostgreSQL, e manter parâmetros de atraso homologados; 4.6 reutiliza outbox/execuções para diagnóstico.
