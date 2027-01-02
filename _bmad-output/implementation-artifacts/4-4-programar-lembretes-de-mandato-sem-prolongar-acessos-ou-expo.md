---
title: 'Programar lembretes de mandato sem prolongar acessos ou expor contatos'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Falta garantir que servidores e grupo autorizado recebam lembretes úteis sem duplicação nem alertas indevidos.

**Approach:** CG ou SG vigente precisa configurar avisos de término e conclusão de serviço. Implementar ProgramarLembretes sob Policy explícita.

## Boundaries & Constraints

**Always:** [Story 4.4](../planning-artifacts/epics/epic-04.md#story-4-4). **Dependências diretas:** 1.6/1.7/1.8, 4.2/4.3; sem agenda/atendimento/Epic 3. **RF:** RF-SERVIDORES-010/011, RF-AUTOMACOES-007; parcelas 011/018/022. **RNF:** 03–05/09/10/13/15; **RB:** 05/11/13/16/17/23; **CA:** 08/19/25/26/33 parciais; **UX:** DR18–19/40/43–44/49/51–52. **Fatia:** rotina específica de avisos com tela mínima de habilitação/configuração, reutilizando transporte e transições de 1, não engine genérica/destituição por inferência.

Planejamento condicionado em backlog. Só 1.1 foi autorizada na Issue #36. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 4.4).

- CL-01 — Revalidar pessoa, conta, mandato, recurso e ação em HTTP, CLI e job. Root excepcional somente após 1.12 com motivo, modo, autoria e TTL.
- CL-02 — Comparar revisão atomicamente. Confirmar negócio, trilha redigida e intenção aplicável juntos. Registrar ator, origem, módulo, entidade/ID, ação, correlação, UTC, IP/agente disponíveis e motivo aplicável. Eventos próprios para negação, segurança e leitura sensível, sem recursão. Se auditoria obrigatória falhar, reverter ou negar leitura.
- CL-03 — Cifrar referências sensíveis, minimizar projeções, preservar versões e separar exclusão lógica de expurgo conforme política por classe decidida na #36.
- CL-04 — Mobile-first, coluna única, estados vazio/carregando/erro e sucesso só após commit. Instrução curta, foco, rótulos e erros anunciados.
- CL-05 — Efeito após commit com autoridade institucional, flag, versão, segredo e destino revalidados. Limitar tentativas, correlacionar e reconciliar incerteza sem retry cego.

Gate: atraso, reagendamento, conclusão e equivalência servico-terminio — permanece aberto (aplica-se antes de ativar rotina ou substituir legado).

Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais, com prova de chaves, expurgo e restore isolado).

Gate: homologação operacional — permanece aberto (aplica-se antes de envio real, com contrato autenticado, canal, autoridade, contatos, consentimento, flags, parâmetros 03/08/13, worker, scheduler e locks comprovados). D2 — decidido em 30/12/2026 (Issue #36). America/Bahia, início inclusivo 00:00 e término exclusivo 00:00 do dia seguinte à data final inclusiva. Converter a UTC e usar seis meses ou um ano civis.

**Never:** Criar usuário técnico fictício, expor conteúdo privado em log, cache, navegador persistente ou exportação comum, inferir entrega por HTTP 200 ou antecipar módulos privados e editor visual.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|---|---|---|---|
| Fluxo autorizado | designação a sete dias do término | reservar marco privado único | Falha de trilha impede confirmação |
| Exceção | entrega antecipada ou contato retirado | suprimir obsoleto ou registrar pendência | Orientar sem expor dados |
| Acesso revogado | Mandato expirado | Negar sem efeito | Registrar evento próprio |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão pessoal e vínculo com pessoa.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Reusar tabelas de 4.2 e seus Models, sem migration nova.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de teste da fundação. Caminhos futuros propostos na execução.

| RF principal | Story / AC | Limite de aceite |
|---|---|---|
| RF-SERVIDORES-010 | 4.4 AC-01–05 | Marcos configuráveis e conclusão, D2/política de atraso. |
| RF-SERVIDORES-011 | 4.4 AC-02/03/05; 4.2 AC-02/05 | Privado autorizado, grupo sem contato; revalidar desligamento. |
| RF-AUTOMACOES-007 | 4.4 AC-01–05 | Equivalência da rotina de término, sem desligar legado aqui. |
| RF-AUTOMACOES-011 | 4.2 AC-01–05; 4.4 AC-02; 4.7 AC-01/02 | Mensagens individuais/grupo autorizadas, consentimento/limites/histórico. |
| RF-AUTOMACOES-018 | 4.4 AC-01; 4.5 AC-05; 4.7 AC-01–05 | Contrato e rotinas comuns; específicas integram donos 6/7. |

## Tasks & Acceptance

**Execution:**

- [ ] `app/Policies/LembreteMandatoPolicy.php` [novo] -- verificar separadamente configurar, habilitar, consultar por dono, recurso e vigência via 1.6. Registrar Policy explicitamente em `app/Providers/AppServiceProvider.php` quando sem descoberta automática -- negar por padrão inclusive IDs adulterados.
- [ ] `app/Funcionalidades/Comunicacao/ProgramarLembretes.php` [novo] -- reservar marco privado único. Ler designação de 1.7/1.8 e separar conclusão natural por fato, destino e marco -- evitar efeitos indevidos.
- [ ] `app/Console/Commands/ProgramarLembretes.php` [novo] -- registrar comando `comunicacao:lembretes` em `routes/console.php` para varrer marcos vencidos configurados -- retomar com lock e revalidação institucional.
- [ ] `app/Funcionalidades/Comunicacao/EnviarMensagem.php` -- integrar ProgramarLembretes ao contrato de 4.2 com revalidação antes do efeito -- reutilizar estados, trilha e deduplicação.
- [ ] `routes/web.php` -- adicionar GET /admin/lembretes e POST /admin/lembretes/{acao} limitado às mutações listadas na Policy, com CSRF no grupo auth e usuario.ativo -- proteger entrada.
- [ ] `app/Http/Controllers/LembreteMandatoController.php` [novo] -- autorizar ação na Policy, validar escopo e devolver projeção mínima com no-store -- evitar vazamento.
- [ ] `resources/views/admin/lembretes.blade.php` [novo] -- usar layouts.base e apresentar estado autorizado de lembretes e orientação para entrega antecipada ou contato retirado -- distinguir pendência de sucesso.
- [ ] `tests/Feature/LembreteMandatoTest.php` [novo] -- usar pessoa e conta sintéticas, relógio fixo e provedor fake. Cobrir cada AC e matriz, inclusive entrega antecipada ou contato retirado, anônimo, outro encargo, expiração com scheduler parado, cache aquecido, revogação concorrente e falha de auditoria. No PostgreSQL usar duas conexões, verificar constraints, rollback e retomada após parada -- provar permissões e integridade.

**Acceptance Criteria:**

- **AC-01.** **Given** mandato com término homologado e rotina habilitada; **When** calcular marcos configuráveis 90/60/30/15/7/3/2/1 dias e conclusão conforme D2; **Then** programar intenção distinta por designação/marco/destino usando calendário America/Bahia e UTC, sem duplicação em scheduler/retry concorrente; **And** permitir habilitar/desabilitar marcos/agenda/modelo/destinos permitidos, sem converter meses/ano civil em duração arbitrária.
- **AC-02.** **Given** servidor com contato operacional autorizado, distinto do contato Kit; **When** marco vencer; **Then** enviar privadamente ao titular autorizado e, se autorizado, aviso sanitizado ao grupo de serviço, nunca contato/fundamento íntimo; **And** contato ausente/consentimento retirado é pendência explícita, não consulta ao Kit ou envio a terceiro.
- **AC-03.** **Given** mandato entregue/destituído/expirado, regra desabilitada, término alterado ou titular substituído após agendar; **When** revalidar antes de disparar; **Then** impedir lembrete obsoleto e preservar trilha/estado da intenção; **And** conclusão natural pode gerar seu evento próprio único quando legítimo, distinto de lembrete pré-término indevido, nunca após entrega/destituição por suposição. Política de atraso/reagendamento/conclusão precisa ser homologada e testada, sem avalanche retroativa.
- **AC-04.** **Given** dois schedulers/workers, repetição de conclusão ou falha no provedor/trilha; **When** executar/reprocessar; **Then** aplicar CL-02/05 e chave de efeito por marco/fato de origem, preservando conclusão e sem duplicar avisos; **And** scheduler parado jamais mantém capacidade expirada, cuja negação já é de 1, nem envio de mensagem modifica mandato.
- **AC-05.** **Given** gestor não autorizado ou celular com rotina vazia/falha; **When** configurar/conferir execuções; **Then** negar alterações indevidas e mostrar última/próxima execução, estado/pendência sanitizados conforme CL-04; **And** equivalência servico-terminio exige evidência da rotina ativa correspondente e aceite próprio, não cópia insegura nem desligamento antes de 15.

## Implementation Notes

- Reutiliza `rotinas_programadas` (chave `lembretes_mandato`, agenda JSON com marcos 90/60/30/15/7/3/2/1, grupo autorizado, contato operacional/consentimento, modelo aprovado), `execucoes_rotinas` e outbox `mensagens_saida`; sem migration nova.
- `ProgramarLembretes` calcula marcos e conclusão natural em America/Bahia/UTC (D2), sem avalanche retroativa (somente dia exato), reserva idempotente por `lembrete:{designacao}:{marco}:{destino}` com advisory lock PostgreSQL, contato operacional privado de `Pessoa.telefone_cipher` (cifrado) distinto do Kit, grupo sanitizado sem contato/fundamento, pendência explícita `suspenso` quando contato ausente/consentimento negado; trilha e execução na mesma transação; jobs enfileirados após commit; comando `comunicacao:lembretes` agendado a cada minuto.
- `EnviarMensagem` passou a aceitar destino privado originado de rotina com revalidação de rotina ativa/versão/modelo/consentimento/designação vigente e telefone coincidente; entrega/destituição/expiração/desativação suspendem sem HTTP; envio não altera mandato nem capacidade. Policy `LembreteMandatoPolicy` separa leitura de configuração/habilitação; UI no-store, sanitizada, com última/próxima execução e sem contato.
- Testes `LembreteMandatoTest` (3/35) cobrem Policy/anônimo/negativa, marcos/idempotência/Jobs/trilha sem telefone, pendência sem contato, conclusão única, revalidação pós-entrega e rollback por falha de trilha. Acessibilidade visual manual pendente.

## Spec Change Log

## Review Triage Log

- QA independente (carbon/hydrogen/neon): consentimento passou a ser individual e versionado por pessoa em `configuracoes` (`lembrete.consent.{id}`), com registro auditado e revalidação no worker; toda origem rotina (grupo ou privado) revalida designação/titular, status ativo/concluído, data de término e marco devido hoje em America/Bahia (mudança de término, entrega, destituição ou atraso suspendem); falha durante execução deixa `execucoes_rotinas.status=falha` com erro redigido, sem envio parcial. UI adiciona consentimento individual sem expor telefone; testes ajustados.
- Herdr rodada 1: destino de grupo restrito à finalidade `servico` na configuração e no worker; lembretes exigem modelo próprio aprovado no catálogo (rejeita legado de teste) e renderiza somente variáveis permitidas com contexto seguro (`prazo` civil, protocolo, categoria, grupo), suspendendo se variável sem contexto; rotina ausente/desabilitada encerra execução como sucesso com erro redigido; teste processa envio real fake com conteúdo renderizado e depois suspende após entrega.

## Verification

- `LembreteMandatoTest` 3/35; suíte SQLite **329 passed (2932 assertions)**; PostgreSQL direct+snapshot **329 passed (3136 assertions)**; Pint/PHPStan OK; sem migration nova.
- Acessibilidade visual manual pendente declarada.

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde incluindo LembreteMandatoTest e negativas sem chamadas reais.
- `./scripts/testar.sh --postgres` -- duas conexões sem perda de revisão, duplicação ou commit parcial.
- `git diff --check` -- saída vazia e código zero.

Observar servidor leigo a 360/375/768/1024/1440 px e zoom 200%, teclado e leitor, contraste AA, movimento reduzido e ausência de rolagem horizontal essencial.

## Retrospectiva (Story 4.4)

- **Funcionou:** marcos D2 exatos em America/Bahia/UTC sem avalanche, reserva idempotente com lock, consentimento individual versionado, revalidação de designação/término/marco/entrega no worker, pendência explícita sem contato e grupo sanitizado restrito a serviço; conteúdo usa modelo aprovado com variáveis em contexto seguro.
- **A melhorar:** usar `Vigencia::terminoExclusivo()` também na apresentação do prazo (MINOR registrado no Herdr); próximas histórias reutilizam rotina/execução e outbox.
- Review independente carbon/neon-high (correções #102): consentimento agora é registrado/retirado somente pelo próprio titular autenticado em `/conta/consentimento-lembretes`, com evidência versionada (origem autoatendimento, pessoa, usuário, instante) revalidada no worker; CG/SG não consente por terceiro; rota administrativa removida; teste de retirada pelo titular suspende envio. Suíte SQLite 330/2946 e PG 330/3150.
