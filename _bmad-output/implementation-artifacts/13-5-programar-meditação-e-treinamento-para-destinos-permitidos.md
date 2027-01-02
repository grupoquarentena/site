---
title: 'Programar meditação e treinamento para destinos permitidos'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Como gestor da comunicação autorizada, quero agendar conteúdo a grupos aprovados, para apoiar atividades sem mensagens não solicitadas.

**Approach:** Programar cada finalidade no scheduler compartilhado com revisão editorial e outbox.

## Boundaries & Constraints

**Always:** [Story 13.5](../planning-artifacts/epics/epic-13.md#story-13-5). **Dependências diretas/capacidades:** 13.3 e transporte 4.2; reutilizar contratos de agenda/flag/idempotência por rotina já exercitados em 4.4/4.7, sem depender de mandato a vencer ou executar sua rotina de avisos. Materializar somente agenda da finalidade IA, não segunda engine. **RF principais:** `RF-IA-004`. Confirmar produtores reais antes de consumir. 13.5 → RNF-03–06/08–10, RB-09/10/13/23, CA-25/32, UX-DR43/44/61. Aplicar [contratos comuns](../planning-artifacts/epics.md) CL-01–05.

**Never:** Não disparar para grupos não aprovados nem substituir decisão humana de publicação. Não ativar IA por cadastro ou teste, bloquear serviços essenciais ou simular contrato externo.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog condicionado, parecer CONCERNS aceito e somente 1.1 autorizada na Issue #36.
- Gate: horários, grupos WhatsApp, consentimento e regras editoriais do parâmetro 08, compatibilidade do modelo — permanece aberto (aplica-se antes de habilitar a finalidade). Sem decisão, exibir “Recurso desabilitado. Aguarda autorização.”
- Gate: provas operacionais de proteção, expurgo e restore isolado de E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais).
- Gate: homologação do contrato real, autenticação, limites, termos, direitos, transferência e documentação aplicáveis — permanece aberto (aplica-se antes de ativar em produção ou aceitar o RF composto). Conferir parâmetros 03 e 08 conforme fornecedor e canal.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inicial inclusive até 00:00 do dia após o final inclusive, limite superior exclusivo. Converter a UTC e calcular seis meses ou um ano em calendário civil.

Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e backup/restore. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. O padrão Zoom de 365 dias configurável por CG/SG não define retenção de IA.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Agenda | Meditação aprovada sem vencimento de mandato | Prévia e intenção única | Bloquear incompatibilidade de modelo |
| Suspensão | Flag ausente ou hora inválida | Nenhuma geração | Registrar impedimento |
| Retomada | Dois schedulers após falha | Uma saída por chave | Conciliar retorno incerto |
| Privacidade | Telefone fictício no texto | Não publicar | Alerta mínimo |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- entrada pública e sessão administrativa da fundação.
- `resources/views/layouts/base.blade.php`, `tests/Feature/CsrfTest.php` -- layout SSR e referência de proteção de formulários.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Estruturas dos produtores são previstas, ausentes na base atual. Sem migration própria.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/AgendaIaPolicy.php` [novo] -- exigir auth e usuario.ativo, validar capacidade por ação, mandato e escopo na tela e no servidor -- limitar acesso a programar, revisar e habilitar.
- [ ] `app/Providers/AppServiceProvider.php` -- registrar Gate ia.agenda encaminhando à Policy por ação e recurso -- aplicar a mesma decisão no Blade e no controlador.
- [ ] `app/Funcionalidades/Comunicacao/AgendaIa.php` [novo] -- Usar rotinas_programadas.agenda jsonb para horário local, finalidade, revisão do notebook, referência de modelo ou herança, grupos e revisão editorial. Resolver versão efetiva e gravá-la em mensagens_saida.origem_versao com chave_idempotencia única por ocorrência/tipo/destino/versão. Conferir grupos_mensagem e registrar bloqueios em execucoes_rotinas -- cumprir finalidade e matriz.
- [ ] `routes/console.php` -- ligar ao scheduler existente o comando ia:agenda -- usar janela em America/Bahia.
- [ ] `app/Console/Commands/ExecutarAgendaIa.php` [novo] -- selecionar ocorrências autorizadas e despachar por chave estável -- permitir retomada segura.
- [ ] `app/Jobs/ProcessarAgendaIa.php` [novo] -- revalidar autorização institucional e versão, reservar efeito único e executar após commit -- evitar duplicação em replay.
- [ ] `routes/web.php` -- registrar GET /admin/ia/agenda para leitura e POST /admin/ia/agenda para programar, revisar e habilitar com CSRF e Policy -- separar leitura de efeitos.
- [ ] `app/Http/Controllers/AgendaIaController.php` [novo] -- validar entrada e ação permitida, delegar ao domínio e devolver estado mínimo sem cache sensível -- evitar vazamento por erro ou sessão.
- [ ] `resources/views/admin/ia/agenda.blade.php` [novo] -- renderizar formulário para programar, revisar e habilitar, estados da matriz, rótulos, erros anunciados e foco após retorno -- orientar em coluna única sem guardar dados sensíveis no navegador.
- [ ] `tests/Feature/AgendaIaTest.php` [novo] -- usar fixtures sintéticas da matriz, testar isoladamente cada ramo e via HTTP os quatro ACs, incluindo gestor permitido, anônimo, outro encargo, ID adulterado e sessão dormente com mandato expirado e cache quente. Simular indisponibilidade e verificar ausência de segredos em respostas e logs -- provar positivos e negativos.
- [ ] `tests/Feature/AgendaIaPostgresTest.php` [novo] -- usar duas conexões reais, disputar mesma ocorrência em dois schedulers, injetar falha de auditoria, rollback e repetição, parar fila e reiniciar -- verificar atomicidade e ausência de efeito indevido.

No domínio, revalidar autoridade antes da entrega. Root só via 1.12 disponível, sessão pessoal elevada, temporária, justificada e auditada. Atores técnicos sem usuário fictício. Comparar versão atomicamente. Confirmar alteração, evento e outbox aplicáveis com auditoria redigida (ator, origem, entidade, ação, correlação, UTC e motivo). Negar leitura sensível sem trilha. Cifrar dados privados e preservar histórico até expurgo. Chamar externos só após commit, revalidando credenciais, flags e destino. Distinguir solicitação, aceite, entrega comprovada, falha e resultado incerto sujeito a conciliação sem retry cego.

**Acceptance Criteria:**

**AC-01.** **Given** notebook de treinamento/meditação aprovado, destino e flag habilitados; **When** configurar modelo/provedor aplicável, prompt/formato, destinatários, horário e execução por rotina/finalidade e agendar; **Then** registrar a versão efetivamente resolvida (inclusive herança explícita da configuração geral), produzir conteúdo apenas na finalidade declarada e usar prévia/outbox/destino autorizado. Distinguir modelo OpenAI compatível da configuração do adaptador NotebookLM: não inventar seleção de modelo que sua API não ofereça. Limitação real exige decisão/harmonização antes de aceitar a capacidade, nunca sucesso fictício.

O agendamento específico por finalidade/horário é entregue em 13.5, não presumido em 4.4: demonstrar execução sem qualquer designação a vencer, flag desligada, retomada e dois schedulers concorrentes sem duplicação. Reutilizar os contratos de transporte/flags/templates, sem ampliar retroativamente avisos de mandato nem duplicar engine.

**AC-02.** **Given** flag desligada, ausência de revisão ou horário inválido; **When** scheduler executar; **Then** não coletar nem enviar conteúdo e deixar estado verificável.

**AC-03.** **Given** falha de geração/envio, replay ou execução paralela; **When** reprocessar; **Then** deduplicar efeito por ocorrência/tipo/destino/versão, sem mensagens em duplicata.

**AC-04.** **Given** destino grupal incluir material restrito ou dados pessoais; **When** validar conteúdo; **Then** bloquear envio e proteger fonte, logs e mensagens; operador recebe alerta mínimo.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e negações.
- `./scripts/testar.sh --postgres` -- testes PostgreSQL reais passam sem perda de revisão ou efeito duplicado.
- `git diff --check` -- saída vazia e código zero.

Validar com servidor leigo em 360/375/768/1024/1440 px e zoom 200%, teclado, leitor, contraste AA e movimento reduzido. Conferir vazio, carregamento, erro e sucesso após commit sem rolagem horizontal essencial. Mocks não comprovam homologação.
