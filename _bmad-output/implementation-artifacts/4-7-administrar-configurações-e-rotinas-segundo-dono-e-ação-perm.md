---
title: 'Administrar configurações e rotinas segundo dono e ação permitida'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Falta garantir que a autonomia de comunicação não rompa a segregação do Kit e da Tesouraria.

**Approach:** responsável vigente por um módulo precisa configurar somente as rotinas e ações autorizadas ao meu encargo. Implementar AdministrarRotina sob Policy explícita.

## Boundaries & Constraints

**Always:** [Story 4.7](../planning-artifacts/epics/epic-04.md#story-4-7). **Dependências diretas:** 1.6 e 4.2/4.3; 4.4/4.5 agregam ações comuns existentes quando disponíveis. **RF:** RF-AUTOMACOES-018/022; parcela RF-AUTOMACOES-011. **RNF:** 03–06/09/10/13/15/17; **RB:** 05/07/16–18/23; **CA:** 05/23/25 parciais; **UX:** DR5/18/43–44/49/51–52 (DR59 é editor de 12, não este incremento). **Fatia:** controle por escopo/ação e tela sobre catálogo real mínimo, com testes de contrato financeiro/Kit sintéticos sem criar seus handlers/entidades.

Planejamento condicionado em backlog. Só 1.1 foi autorizada na Issue #36. Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar 4.7).

- CL-01 — Revalidar pessoa, conta, mandato, recurso e ação em HTTP, CLI e job. Root excepcional somente após 1.12 com motivo, modo, autoria e TTL.
- CL-02 — Comparar revisão atomicamente. Confirmar negócio, trilha redigida e intenção aplicável juntos. Registrar ator, origem, módulo, entidade/ID, ação, correlação, UTC, IP/agente disponíveis e motivo aplicável. Eventos próprios para negação, segurança e leitura sensível, sem recursão. Se auditoria obrigatória falhar, reverter ou negar leitura.
- CL-03 — Cifrar referências sensíveis, minimizar projeções, preservar versões e separar exclusão lógica de expurgo conforme política por classe decidida na #36.
- CL-04 — Mobile-first, coluna única, estados vazio/carregando/erro e sucesso só após commit. Instrução curta, foco, rótulos e erros anunciados.
- CL-05 — Efeito após commit com autoridade institucional, flag, versão, segredo e destino revalidados. Limitar tentativas, correlacionar e reconciliar incerteza sem retry cego.

Gate: D6, delegação — permanece aberto (aplica-se antes de aplicar qualquer delegação).

Gate: E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais, com prova de chaves, expurgo e restore isolado).

Gate: homologação operacional — permanece aberto (aplica-se antes de envio real, com contrato autenticado, canal, autoridade, contatos, consentimento, flags, parâmetros 03/08/13, worker, scheduler e locks comprovados).

**Never:** Criar usuário técnico fictício, expor conteúdo privado em log, cache, navegador persistente ou exportação comum, inferir entrega por HTTP 200 ou antecipar módulos privados e editor visual.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|---|---|---|---|
| Fluxo autorizado | gestor comum altera intervalo permitido | versionar configuração e conferir flag no worker | Falha de trilha impede confirmação |
| Exceção | CG ordinário troca ID para Kit | negar inclusive prévia e teste | Orientar sem expor dados |
| Acesso revogado | Mandato expirado | Negar sem efeito | Registrar evento próprio |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- sessão pessoal e vínculo com pessoa.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Reusar tabelas de 4.2 e seus Models, sem migration nova.
- `resources/views/layouts/base.blade.php`, `tests/Feature/AutenticacaoTest.php` -- layout e padrão de teste da fundação. Caminhos futuros propostos na execução.

| RF principal | Story / AC | Limite de aceite |
|---|---|---|
| RF-ADMINISTRACAO-008 | 4.1 AC-01–05; 4.7 AC-01/04 | Configuração/teste auditados e root condicional. |
| RF-AUTOMACOES-011 | 4.2 AC-01–05; 4.4 AC-02; 4.7 AC-01/02 | Mensagens individuais/grupo autorizadas, consentimento/limites/histórico. |
| RF-AUTOMACOES-018 | 4.4 AC-01; 4.5 AC-05; 4.7 AC-01–05 | Contrato e rotinas comuns; específicas integram donos 6/7. |
| RF-AUTOMACOES-022 | 4.1 AC-05; 4.2 AC-02; 4.7 AC-01–05 | Separação por ação/encargo, consumidores privados completam. |

## Tasks & Acceptance

**Execution:**

- [ ] `app/Policies/RotinaPolicy.php` [novo] -- verificar separadamente editarAgenda, editarModelo, editarDestino, habilitar, disparar por dono, recurso e vigência via 1.6. Registrar Policy explicitamente em `app/Providers/AppServiceProvider.php` quando sem descoberta automática -- negar por padrão inclusive IDs adulterados.
- [ ] `app/Funcionalidades/Comunicacao/AdministrarRotina.php` [novo] -- versionar configuração e conferir flag no worker. Determinar dono no catálogo do servidor. Aplicar revisão e flag em rotinas_programadas inclusive no envio pendente -- evitar efeitos indevidos.
- [ ] `app/Funcionalidades/Comunicacao/EnviarMensagem.php` -- integrar AdministrarRotina ao contrato de 4.2 com revalidação antes do efeito -- reutilizar estados, trilha e deduplicação.
- [ ] `routes/web.php` -- adicionar GET /admin/rotinas e POST /admin/rotinas/{acao} limitado às mutações listadas na Policy, com CSRF no grupo auth e usuario.ativo -- proteger entrada.
- [ ] `app/Http/Controllers/RotinaController.php` [novo] -- autorizar ação na Policy, validar escopo e devolver projeção mínima com no-store -- evitar vazamento.
- [ ] `resources/views/admin/rotinas.blade.php` [novo] -- usar layouts.base e apresentar estado autorizado de rotinas e orientação para CG ordinário troca ID para Kit -- distinguir pendência de sucesso.
- [ ] `tests/Feature/RotinaTest.php` [novo] -- usar pessoa e conta sintéticas, relógio fixo e provedor fake. Cobrir cada AC e matriz, inclusive CG ordinário troca ID para Kit, anônimo, outro encargo, expiração com scheduler parado, cache aquecido, revogação concorrente e falha de auditoria. No PostgreSQL usar duas conexões, verificar constraints, rollback e retomada após parada -- provar permissões e integridade.

**Acceptance Criteria:**

- **AC-01.** **Given** CG/SG vigente, Tesoureiro ou Coordenador Kit; **When** resolver acesso às rotinas; **Then** CG/SG gerem comuns, Tesoureiro específicas financeiras e Coordenador Kit específicas Kit, sem herança ordinária pelos administradores; **And** configurar API geral/URL/segredo, editar modelo/destino/agenda, habilitar e disparar são permissões separadas verificadas no servidor, com nenhuma delas concedida só por outra. Não pressupor delegação D6 homologada; só aplicá-la se aprovada/disponível e sem romper exclusividades.
- **AC-02.** **Given** rotina existente dentro do escopo permitido; **When** autorizado manter ativação/desativação, agenda/intervalo, destino e modelo; **Then** versionar/trilhar e validar parâmetros/consentimento/audiência, com prévia/efeitos claros e flag revalidada também em trabalho já pendente; **And** campos/payload não aceitam código nem dono_modulo arbitrário para migrar escopo.
- **AC-03.** **Given** usuário expirado, de outro módulo ou CG/SG em modo ordinário; **When** manipular ID para template/destino/envio privado Kit/financeiro; **Then** negar sem dados/efeito, inclusive em preview/teste/log/retry; **And** testes de matriz sintética comprovam contrato, mas cobertura integral 018/022 nos módulos privados exige integração pelos donos 6/7 quando existirem. Não oferecer ação falsa para alegar completude.
- **AC-04.** **Given** root de 1.12 aprovado/disponível; **When** operar excepcionalmente em escopo restrito; **Then** permitir com autoria/motivo/modo/TTL e trilha reforçados; **And** saída/expiração remove exceção sem alterar dono ou matriz ordinária. Antes dessa disponibilidade não existe bypass root nem bloqueio do caminho ordinário.
- **AC-05.** **Given** alteração concorrente/revogação/falha da trilha e rotina pendente; **When** salvar/enviar; **Then** CL-01/02/05 garantem revalidação de estado/autoridade, rollback de negócio e cancelamento/suspensão do efeito inelegível; **And** UI CL-04 expõe somente catálogo funcional e dono/escopo, sem editor composto de 12 ou obrigação de concluir módulos inteiros para enviar aviso comum.

## Implementation Notes

- `RotinaPolicy` explícita por dono de módulo (catálogo servidor: `comunicacao` CG/SG, `financeiro` TR, `kit` CKI) e ações separadas `rotina_{dono}_{agenda|modelo|destino|habilitar|disparar}` na matriz de capacidades, sem herança ordinária entre donos; `viewAny` exige leitura de comunicação com vigência; revalida encargo sob lock via `travarEConfirmarEncargo`.
- `AdministrarRotina` versiona sob lock, revalida autoridade/dono/encargo e flag de envio, bloqueia `dono_modulo`/`chave` e campos arbitrários, allowlist de agenda por rotina (antecedencia_minutos/dias_aviso), destino de grupo autorizado de serviço, modelo próprio aprovado, habilitação condicionada ao gate persistido e disparo só para handlers reais (financeiro/Kit permanecem contrato sintético via Policy). Trilha redigida na mesma transação; falha reverte.
- `/admin/rotinas` no-store com catálogo/donos/permissões da sessão, formulários apenas das ações permitidas, orientação de negação a CG ordinário em Kit/financeiro e gates D6/homologação pendentes; leitura auditada `rotina.listada` com 503 em falha; negativas auditadas. Testes `RotinaTest` 4/48; `EnviarMensagem` já revalidava rotina/versão/modelo/flag/destino antes do efeito.


## Spec Change Log

## Review Triage Log

- Herdr rodada 1: `lembretes_mandato` passou a usar marcos do catálogo 4.4 na agenda (UI checkboxes, validação e teste), em vez de dias_aviso sem efeito; habilitação de divulgação exige destino e modelo próprio aprovado, e de lembretes exige marcos válidos; leitura filtrada por dono para TR/CKI permanece dependência dos módulos privados (MINOR).


## Verification

- `RotinaTest` 4/48; suíte SQLite **342 passed (3086 assertions)**; PostgreSQL direct+snapshot **342 passed (3290 assertions)**; Pint/PHPStan OK.


**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde incluindo RotinaTest e negativas sem chamadas reais.
- `./scripts/testar.sh --postgres` -- duas conexões sem perda de revisão, duplicação ou commit parcial.
- `git diff --check` -- saída vazia e código zero.

Observar servidor leigo a 360/375/768/1024/1440 px e zoom 200%, teclado e leitor, contraste AA, movimento reduzido e ausência de rolagem horizontal essencial.

## Retrospectiva (Story 4.7)

- **Funcionou:** catálogo de donos no servidor, capacidades separadas por ação, revalidação sob lock, bloqueio de payload arbitrário e alinhamento da agenda de lembretes aos marcos 4.4.
- **A melhorar:** leitura filtrada por dono para TR/CKI quando os módulos privados existirem e pré-condições de habilitação revalidadas também no serviço de cada rotina.
