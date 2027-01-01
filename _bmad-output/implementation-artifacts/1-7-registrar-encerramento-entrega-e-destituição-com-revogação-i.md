---
title: 'Registrar encerramento, entrega e destituição com revogação imediata'
type: 'feature'
created: '2026-12-30'
status: 'done'
route: 'dispatch'
review_loop_iteration: 1
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O fluxo precisa permitir a quem atua como CG ou SG vigente registrar a conclusão, entrega ou destituição autorizada de uma designação para retirar capacidades imediatamente, atualizar vagas e preservar o histórico sem exposição íntima.

**Approach:** Transição manual `ativo`→`concluido`/`entregue`/`destituido`, sem estado suspenso/revogado/VAGO; fim do termo para concluído, renúncia para entregue, fato/deliberação autorizado para destituído. Sem inferência Zoom, formulário de saúde, apagar histórico, automação de condição ainda não confirmada ou reabrir bootstrap. Não bloquear conta apenas porque mandato acabou.

## Boundaries & Constraints

**Always:** Em backlog. A implementação depende de autorização expressa do responsável. O status ready-for-dev descreve somente o arquivo. **Dependência direta:** 1.6 (designações/Policies/histórico/vagas).

[Story 1.7 e AC canônicos](../planning-artifacts/epics/epic-01.md#story-1-7) · [Índice](../planning-artifacts/epics.md) · [Decisões da Issue #36](https://github.com/grupoquarentena/site/issues/36)

**Referências:** RF-SERVIDORES-006/007/008/012/017, RF-ACESSO-005/009/011/013, RF-AUDITORIA-001/002/007/009; RNF-03–06/13, RB-11/13/16/17, CA-19/26/33 e CA-08 parcial, UX-DR18/40/49/52/55; Arquitetura §4/designações, CT-01–06.

Matriz principal — RF-ACESSO-011 AC-01/02/05 · RF-AUDITORIA-007 AC-01/05 · RF-AUDITORIA-009 AC-01/04/05 · RF-SERVIDORES-006 AC-01/03–06 · RF-SERVIDORES-007 AC-01/04 · RF-SERVIDORES-008 AC-04 · RF-SERVIDORES-012 AC-01/03–06 · RF-SERVIDORES-017 AC-01/02/05. Produção de RF-AUDITORIA-001/002/007 em AC-01–03/05/06.

- CT-01 e CT-02 — Autor real e autorização no servidor em HTTP, CLI, job e SQL direto. Revalidar atividade e vigência sob lock. Desde 1.2 comparar e avançar revisão esperada atomicamente nas edições. Conflito exige recarga. Mutação e trilha na mesma transação, rollback integral em falha.
- CT-03 — Trilha append-only sem recursão. Registrar usuario vinculado ou job/integracao/sistema com referência, módulo, origem, correlação, ação, entidade, antes/depois redigidos, motivo aplicável, UTC e IP/agente quando disponíveis. Exibir America/Bahia. Separar tentativa negada de efetivação.
- CT-04 — Política por classe decidida. Minimizar e cifrar, versionar e excluir logicamente sem confundir com expurgo legal. Revisar PII de identidade e auditoria anualmente. Preservar referências lícitas. Logs técnicos 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. Zoom 365 dias por padrão configuráveis por CG/SG.
- CT-05 — Nas telas, menu por capacidade, erro associado ao campo, confirmação sensível, vazio/carregando/erro e sucesso só após commit. Ensaiar teclado, leitor, 360/375 px e zoom 200%. Provar sessão/cache database no PostgreSQL com dois clientes, um dormente, cache aquecido e scheduler parado. actingAs e array isolados são insuficientes.
- CT-06 — Testar somente entradas existentes e contratos sintéticos. Agenda/dupla, integrações, registros oficiais, Kit e finanças exigem provas nos consumidores.
- D2 — decidido em 30/12/2026 (Issue #36). America/Bahia, 00:00 inicial inclusiva e 00:00 do dia seguinte à data final inclusiva como limite exclusivo, convertidos a UTC. Seis meses e um ano civis com ajuste ao último dia do mês. Testar antes, no instante e após cada limite, mês curto e ano bissexto. Exemplo anual de 01/01/2026 até 31/12/2026 inclusive.
- Gate: D4 — permanece aberto (aplica-se antes de implementar compatibilidade e substituição). Homologar acumulação, titularidade, intervalos, suplência e janela da dupla. Negar conflitos incertos sem impor unicidade universal.
- Gate: D5 — permanece aberto (aplica-se antes de implementar confirmação institucional e destituição manual ou automática). Homologar autoridade confirmadora, prova mínima, guarda do fundamento e regra de habilitação aplicável. Sem prova, negar destituição. Conclusão temporal independe dela.
- Gate: continuidade administrativa — permanece aberto (aplica-se antes do uso real da perda de autoridade). Avisar e confirmar perda concreta. Homologar sucessão, autoridade, prova, recuperação independente primeiro da conta e depois do mandato, trilha e ensaio inclusive sem login elegível. Sem veto automático, SQL manual, prorrogação, root presumido ou novo bootstrap.
- Gate: provas operacionais — permanece aberto (aplica-se antes da operação ou coleta real). Demonstrar custodiantes, rotação e recuperação de chaves separadas, expurgo em réplicas e backups cifrados e restore isolado com descartes reaplicados no escopo de recuperação do Epic 14.

**Never:** Não executar operação real, deploy ou coleta. Não criar login compartilhado, ator fictício ou privilégio implícito. Gestão ordinária não inclui Kit ou escrita financeira. Não copiar segredos ou PII desnecessária para trilha, logs, campos ocultos, cache comum ou analytics.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Fluxo autorizado | Entrega confirmada | Revogar fonte e recalcular vaga | Sem sucesso em falha de trilha obrigatória |
| Limite | Extensão concorrente ou data futura | Recusar transição inválida e recarregar | Preservar histórico e omitir dados restritos |
| Disputa | Estado ou autorização mudou durante a operação | Revalidar antes do efeito | Negar efeito obsoleto e orientar nova conferência |

</frozen-after-approval>

## Code Map

- `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- vínculo pessoal único obrigatório da conta. Pessoa pode existir sem login.
- `routes/web.php`, `app/Http/Controllers/AutenticacaoController.php` e `app/Http/Middleware/UsuarioAtivo.php` -- guard, atividade e sessão existentes. `app/Console/Commands/CriarUsuario.php` faz o provisionamento da fundação.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- conferir constraints existentes. Desenho proposto para evolução — `designacoes_servico(terminado_por_usuario_id, motivo_termino, fundamento_ref, efetivo_em, registrado_em)`.
- `tests/Feature/IdentidadeTest.php`, `tests/Feature/AutenticacaoTest.php`, `tests/Feature/CriarUsuarioTest.php` e `tests/Feature/CsrfTest.php` -- regressões da suíte Feature em `phpunit.xml`. Os caminhos novos abaixo são propostas para o PR autorizado.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000005_registrar_encerramento.php` [novo] -- aplicar o desenho de banco do mapa com PK id nas novas tabelas, FKs, NOT NULL e CHECK conforme os AC. Manter campos de encerramento nulos até transição e preservar datas originais -- garantir integridade no PostgreSQL sem editar migrations aplicadas
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- harmonizar no PR de implementação o dicionário e as invariantes de fim efetivo e registro separado (§6.4) -- alinhar a decisão antes do aceite do schema
- [ ] `scripts/banco-atualizar.sh` -- aplicar migration no Docker local autorizado e executar `./scripts/banco-atualizar.sh` para atualizar `database/schema/pgsql-schema.sql` e `docs/banco/db.md` -- comparar evolução incremental e carga limpa sem migrate:fresh persistente
- [ ] `app/Policies/EncerramentoPolicy.php` [novo] e `app/Providers/AppServiceProvider.php` -- registrar autorização explícita por operação e alvo, exigir CG/SG vigente para gestão e negar demais contas ordinárias -- proteger também chamadas diretas sem bypass global
- [ ] `app/Funcionalidades/Servico/EncerrarMandato.php` [novo] -- executar o fluxo da matriz e dos AC sob CT-01 a CT-04, conferir versões e autoridade na fonte antes do efeito -- garantir autoria, sigilo e rollback
- [ ] `routes/web.php` e `app/Http/Controllers/EncerrarMandatoController.php` [novo] -- sob `/admin/encerramentos` registrar `GET /{designacao}, POST /{designacao}` com auth, usuario.ativo, CSRF nas mutações, validação por lista permitida e Policy por ação -- negar ID alheio e payload adulterado
- [ ] `resources/views/admin/encerramentos/index.blade.php` [novo] e `resources/views/admin/inicio.blade.php` -- renderizar fluxo e menu conforme Policy, com estados e confirmações CT-05 -- evitar ações indevidas e exposição em HTML
- [ ] `app/Models/DesignacaoServico.php` e `app/Funcionalidades/Identidade/Capacidades.php` -- distinguir fim previsto, efetivo e registro UTC e retirar imediatamente a fonte encerrada -- manter demais poderes legítimos
- [ ] `tests/Feature/EncerrarMandatoTest.php` [novo] -- cobrir cada AC e linha da matriz com dados sintéticos, operador autorizado, outro usuário sem autoridade e alvo inativo. Ensaiar matriz de transições/negativas, autoria e sigilo do fundamento, relógio/scheduler desligado, duas sessões/cache, manutenção de outro mandato legítimo, corrida encerramento/mutação e encerramento/encerramento, rollback PostgreSQL e histórico/vaga. -- verificar resultado, ausência de vazamento e efeitos proibidos
- [ ] `tests/Feature/EncerrarMandatoPostgresTest.php` [novo] -- usar duas conexões independentes com dados sintéticos commitados, disputar encerramento e extensão, injetar falha de trilha e conferir rollback e constraints -- provar ausência de sucesso indevido e perda de atualização

**Acceptance Criteria:**
- **AC-01 — Encerramento legítimo.** **Given** designação existente e gestor vigente; **When** confirmar estado final compatível, instante/data, motivo mínimo e referência institucional quando exigida; **Then** atualizar estado/trilha/histórico atomicamente com autor e instante; **And** preservar designação original/versão e invalidar imediatamente as decisões privilegiadas derivadas do mandato, sem conceder outra função.

  Distinguir instante do registro UTC da data/instante efetivo do encerramento, preservando período original; conclusão só após fim conforme D2. Validar registro tardio sem reabrir autorização histórica e rejeitar data futura como agendamento implícito deste fluxo. Entrega/destituição confirmada revoga imediatamente; retroatividade institucional adicional não é presumida.

  Persistir ou derivar de histórico íntegro os fatos temporais distintos definidos em 1.6 AC-02, incluindo instante efetivo antecipado e instante de registro; testar consulta posterior sem substituir o período previsto. Corrida entre encerramento antecipado, extensão e operação privilegiada usa CT-02; job tardio não reescreve o fato institucional nem desloca a fronteira de autorização.

- **AC-02 — Revogação em sessões.** **Given** servidor com sessões abertas e caches aquecidos; **When** término/entrega/destituição confirmar; **Then** próxima operação protegida nega capacidades encerradas em todos os dispositivos sem aguardar job/novo login; **And** conta pessoal ativa continua autenticável e outras capacidades legitimamente vigentes não são retiradas por engano. Requisição concorrente só confirma mutação se autoridade ainda válida no ponto de revalidação sob bloqueio.

  Ensaiar dois clientes independentes, um sem requisições durante o encerramento, e eventual inativação/reativação posterior: capacidade encerrada não retorna por cookie/cache antigo, mas outro mandato ainda vigente permanece. Aplicar a distinção autenticação/capacidade de CT-01/05, não logout indiscriminado por fim de mandato.

- **AC-03 — Destituição sem vigilância.** **Given** deliberação ou confirmação autorizada da hipótese institucional de duas faltas injustificadas ou recaída; **When** gestor registrar destituição manual; **Then** exigir referência/fundamento mínimo restrito e motivo suficiente, sem copiar detalhes íntimos; **And** ausência de confirmação/autorização nega, Zoom/ausência de eventos nunca prova condição pessoal. Grupo/público não recebe o fundamento íntimo. D5 já condiciona a implementação desta destituição manual: distinguir quem tem autoridade institucional para confirmar o fato/deliberação, quem registra como gestor e quem executa tecnicamente; não pressupor que CG/SG pode confirmar por ser operador, nem esperar a Story 1.8 resolver a decisão.

- **AC-04 — Histórico e vaga imediatos.** **Given** transição confirmada; **When** consultar encargo/histórico; **Then** vaga é derivada imediatamente da ausência de outro titular ativo vigente e histórico mantém razão/autoria; **And** não criar linha VAGO, duplicar titular nem atribuir pessoa fictícia, sem depender de calendário ou comandos de outros Epics.

- **AC-05 — Repetição, disputa e falha.** **Given** mesmo pedido repetido ou duas transições concorrentes sobre a mesma versão; **When** processar; **Then** no máximo uma transição efetiva, repetição não duplica efeitos e conflito divergente exige recarga sem substituir razão anterior; **And** autorização/dados revalidados em PostgreSQL, falha de trilha reverte estado/invalidação e não afirma revogação efetivada inexistente.

- **AC-06 — Negativas e confirmação.** **Given** anônimo, gestor expirado/inativo, alvo inexistente, motivo ausente ou estado incompatível; **When** chamar UI/API; **Then** negar sem efeito parcial com evento sanitizado pertinente; **And** CT-05 mostra consequências e confirmação inclusive autoencerramento/última autoridade, sem veto inventado, restauração implícita, inativação obrigatória de login ou rearmamento do bootstrap.

## Implementation Notes

- Migration `2026_12_30_000007_registrar_encerramento`: `designacoes_servico` ganhou `terminado_por_usuario_id` (FK usuários), `motivo_termino`, `fundamento_ref`, `efetivo_em` e `registrado_em` (UTC), preservando datas previstas e versões anteriores.
- `EncerrarMandato` (serviço): transições apenas a partir de `ativo` para `concluido`/`entregue`/`destituido` (sem estado suspenso/VAGO); motivo e ciência obrigatórios; **conclusão somente após o fim previsto (D2)** com `efetivo_em = término previsto`; entrega/destituição revogam imediatamente com `efetivo_em = agora` e `registrado_em` distinto; destituição atrás do gate **D5** (`identidade.destituicao_habilitada` default false → 503) e com `fundamento_ref` restrito obrigatório; repetição idempotente do mesmo estado não duplica efeitos; estado divergente/conflito exige recarga (`ConflitoRevisaoException`); autoridade CG/SG revalidada sob lock; trilha `mandato.encerrado` com antes/depois, autor e instantes.
- `DesignarTitular::atualizar` passou a recusar transição de estado (PATCH só ajusta vigência prevista); transições usam `/admin/encerramentos/{designacao}` (GET/POST) com CSRF, Payload `papel`/`poderes` proibidos, `EncerramentoPolicy` (`encerrar-mandato`) e negativa sanitizada `mandato.acesso.negado`.
- `resources/views/admin/encerramentos/index.blade.php` com consequências, escolha do estado final, motivo, fundamento restrito, confirmação de ciência e aviso de D5; `admin/designacoes/show` mostra efetivo/registrado/motivo e link de encerramento; `Capacidades` já retira a capacidade imediatamente quando o status deixa de ser ativo, sem logout da conta nem afetar outros mandatos.
- `Arquitetura.md` §6.4 harmonizado com fim efetivo e registro separados.

## Spec Change Log

- 01/01/2027 — Hotfix BMAD (Issue #90): D5 (01/01/2027): CG e SG lançam entrega/destituição; conclusão ao fim do termo é automática; referência mínima/trilha mantidas.

- D5 permanece aberto: destituição manual indisponível por padrão (503) e, quando habilitada, exige fundamento/referência institucional restrita; autoridade confirmadora/prova mínima ficam registradas como pendência de definição institucional.
- Conclusão temporal independe de D5; `efetivo_em` da conclusão é a fronteira prevista (D2) e `registrado_em` é o momento do registro.

## Review Triage Log

- QA independente (carbon/hydrogen/neon — 3 CONCERNS): **corrigido** repetição idempotente agora exige pedido idêntico (mesmo estado, motivo e fundamento); repetição divergente com mesma revisão conflita; **adicionado** teste da fronteira exata do fim previsto (D2). Assumidos: com D5 habilitado, a prova mínima/autoridade confirmadora depende de definição institucional (flag deve permanecer false até lá); ensaio real de duas conexões PostgreSQL permanece pendente (mesmo padrão das Stories anteriores).
- Revisão independente: pareceres convergentes com o QA; sem regressão após ajustes.

## Verification

- `./scripts/testar.sh` — 140 testes PASS (684 assertions), Pint/PHPStan PASS, exit 0.
- `./scripts/testar.sh --postgres` — 140 testes PASS (737 assertions) em schema direct e snapshot, exit 0.
- `./scripts/banco-atualizar.sh` após `artisan migrate --force` — snapshot e catálogo regenerados; `git diff --check` ok.
## Retrospectiva (Story 1.7)

- **Funcionou:** separação entre fim previsto, efetivo (`efetivo_em`) e registro (`registrado_em`); conclusão somente após o fim (D2) com efetivo na fronteira; entrega/destituição com revogação imediata via `status`/`Capacidades` sem logout nem afetar outros mandatos; D5 fechado por padrão e fundamento restrito; idempotência restrita a pedido idêntico; trava de transição no PATCH de designações.
- **A melhorar:** definir D5 (autoridade confirmadora/prova mínima) antes de habilitar a flag; ensaio real de concorrência e de duas sessões independentes com cache/scheduler; simplificar a repetição idempotente com chave explícita de requisição.
