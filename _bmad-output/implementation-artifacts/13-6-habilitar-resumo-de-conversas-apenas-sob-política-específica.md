---
title: 'Habilitar resumo de conversas apenas sob política específica'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Como gestor autorizado do grupo/canal, quero produzir resumo de conversas quando explicitamente permitido, para não confundir conversa com ata oficial nem coletar sem autorização.

**Approach:** Condicionar cada janela à política do canal e separar o resumo da ata.

## Boundaries & Constraints

**Always:** [Story 13.6](../planning-artifacts/epics/epic-13.md#story-13-6). **Dependências diretas/capacidades:** 13.1 e webhook/identificação de origem de 12.1. **RF principais:** `RF-AUTOMACOES-023`. Confirmar produtores reais antes de consumir. 13.6 → RNF-03–05/08–10/15/17, RB-10/13/23, CA-25/32, UX-DR52/60/61. Aplicar [contratos comuns](../planning-artifacts/epics.md) CL-01–05.

**Never:** Nenhum resumo de conversa vira ata oficial ou prova de presença. Não ativar IA por cadastro ou teste, bloquear serviços essenciais ou simular contrato externo.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog condicionado, parecer CONCERNS aceito e somente 1.1 autorizada na Issue #36.
- Gate: política específica de coleta, privacidade, consentimento, canal WhatsApp, audiência, transferência e expurgo comprovado — permanece aberto (aplica-se antes de captar qualquer mensagem). Sem decisão, exibir “Recurso desabilitado. Aguarda autorização.”
- Gate: provas operacionais de proteção, expurgo e restore isolado de E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais).
- Gate: homologação do contrato real, autenticação, limites, termos, direitos, transferência e documentação aplicáveis — permanece aberto (aplica-se antes de ativar em produção ou aceitar o RF composto). Conferir parâmetros 03 e 08 conforme fornecedor e canal.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inicial inclusive até 00:00 do dia após o final inclusive, limite superior exclusivo. Converter a UTC e calcular seis meses ou um ano em calendário civil.

Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e backup/restore. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. O padrão Zoom de 365 dias configurável por CG/SG não define retenção de IA.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Janela | Canal sintético aprovado | Resumo identificado como conversa | Recusar origem divergente |
| Bloqueio | Flag ausente ou revogada | Zero captura ou chamada | Descartar trabalho pendente |
| Conteúdo misto | Endereço e segredo fictícios | Reter original fora do provedor | Negar transferência insegura |
| Replay | Mesma janela em paralelo | Uma saída | Conciliar falha sem duplicar |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- entrada pública e sessão administrativa da fundação.
- `resources/views/layouts/base.blade.php`, `tests/Feature/CsrfTest.php` -- layout SSR e referência de proteção de formulários.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Estruturas dos produtores são previstas, ausentes na base atual. Extensão proposta abaixo.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000002_criar_conversas_ia.php` [novo] -- criar recortes_conversa (canal_ref, mensagem_ref, janela_inicio, politica_versao, trecho_minimo_cifrado, expira_em, UNIQUE(canal_ref,mensagem_ref)) e resumos_conversa (canal_ref, janela_inicio, janela_fim, politica_versao, audiencia_ref, resumo_cifrado anulável, estado, expira_em, UNIQUE(canal_ref,janela_inicio,janela_fim)). Usar id bigint PK, obrigatórios NOT NULL, CHECK de domínio e timestamptz UTC -- proteger consistência sob concorrência.
- [ ] `app/Models/RecorteConversa.php` [novo] -- mapear recortes_conversa com casts e campos protegidos ocultos -- evitar serialização indevida.
- [ ] `app/Models/ResumoConversa.php` [novo] -- mapear resumos_conversa com casts e campos protegidos ocultos -- evitar serialização indevida.
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- na implementação, harmonizar a extensão proposta após decisão de persistência -- manter dicionário coerente.
- [ ] `scripts/banco-atualizar.sh` -- executar `./scripts/banco-atualizar.sh` e revisar `database/schema/pgsql-schema.sql` e `docs/banco/db.md` -- sincronizar snapshot e catálogo.
- [ ] `app/Policies/ResumoConversaPolicy.php` [novo] -- exigir auth e usuario.ativo, validar capacidade por ação, mandato e escopo na tela e no servidor -- limitar acesso a configurar, revogar e consultar.
- [ ] `app/Providers/AppServiceProvider.php` -- registrar Gate ia.conversas encaminhando à Policy por ação e recurso -- aplicar a mesma decisão no Blade e no controlador.
- [ ] `app/Funcionalidades/Comunicacao/ResumoConversa.php` [novo] -- Ler política, canal, audiência, janela e flag em configuracoes.valor. Integrar à recepção autenticada de 12.1 antes de extrair corpo. Filtrar campos na entrada e saída. Revalidar versão da autorização antes de captar, transferir, persistir e entregar. Expurgar recortes vencidos e interromper captura na revogação -- cumprir finalidade e matriz.
- [ ] `routes/console.php` -- ligar ao scheduler existente o comando ia:conversas -- usar janela em America/Bahia.
- [ ] `app/Console/Commands/ExecutarResumoConversa.php` [novo] -- selecionar ocorrências autorizadas e despachar por chave estável e expurgar vencidos mesmo com captura desligada -- permitir retomada segura.
- [ ] `app/Jobs/ProcessarResumoConversa.php` [novo] -- revalidar autorização institucional e versão, reservar efeito único e executar após commit -- evitar duplicação em replay.
- [ ] `app/Funcionalidades/Comunicacao/CaptarRecorte.php` [novo] -- invocar no receptor de 12.1 após autenticar origem e antes de copiar corpo, sem novo webhook -- impedir coleta prévia e transcrição integral.
- [ ] `routes/web.php` -- registrar GET /admin/ia/conversas para leitura e POST /admin/ia/conversas para configurar, revogar e consultar com CSRF e Policy -- separar leitura de efeitos.
- [ ] `app/Http/Controllers/ResumoConversaController.php` [novo] -- validar entrada e ação permitida, delegar ao domínio e devolver estado mínimo sem cache sensível -- evitar vazamento por erro ou sessão.
- [ ] `resources/views/admin/ia/conversas.blade.php` [novo] -- renderizar formulário para configurar, revogar e consultar, estados da matriz, rótulos, erros anunciados e foco após retorno -- orientar em coluna única sem guardar dados sensíveis no navegador.
- [ ] `tests/Feature/ResumoConversaTest.php` [novo] -- usar fixtures sintéticas da matriz, testar isoladamente cada ramo e via HTTP os quatro ACs, incluindo gestor permitido, anônimo, outro encargo, ID adulterado e sessão dormente com mandato expirado e cache quente. Simular indisponibilidade e verificar ausência de segredos em respostas e logs -- provar positivos e negativos.
- [ ] `tests/Feature/ResumoConversaPostgresTest.php` [novo] -- usar duas conexões reais, disputar mesma janela e revogação durante processamento, injetar falha de auditoria, rollback e repetição, testar FK quando aplicável, CHECK, NOT NULL e UNIQUE, parar fila e reiniciar -- verificar atomicidade e ausência de efeito indevido.

No domínio, revalidar autoridade antes da entrega. Root só via 1.12 disponível, sessão pessoal elevada, temporária, justificada e auditada. Atores técnicos sem usuário fictício. Comparar versão atomicamente. Confirmar alteração, evento e outbox aplicáveis com auditoria redigida (ator, origem, entidade, ação, correlação, UTC e motivo). Negar leitura sensível sem trilha. Cifrar dados privados e preservar histórico até expurgo. Chamar externos só após commit, revalidando credenciais, flags e destino. Distinguir solicitação, aceite, entrega comprovada, falha e resultado incerto sujeito a conciliação sem retry cego.

**Acceptance Criteria:**

**AC-01.** **Given** política de coleta/retensão e canal específicos aprovados com flag habilitada; **When** executar janela de resumo; **Then** processar somente mensagens permitidas e produzir artefato claramente distinto de ata/resumo oficial.

**AC-02.** **Given** flag desligada ou falta política/autorização; **When** mensagem chegar; **Then** não captar corpo para resumo, não guardar transcrição nem disparar IA.

**AC-03.** **Given** conteúdo pode conter contato, endereço, segredo ou informação pessoal; **When** preparar entrada para qualquer provedor IA externo, antes da chamada e também ao montar resumo/entrega; **Then** minimizar por campo/finalidade e negar transferência de conteúdo sem autorização específica. Sanitizar apenas a saída é insuficiente: sem garantia homologada para conteúdo misto, não enviar o original ao provedor. Restringir destino e descartar dados além da finalidade, sem registrar transcrição/segredo em logs.

**AC-04.** **Given** falha do provedor, retry ou revogação da autorização; **When** processar janela; **Then** não duplicar saída nem manter captura após revogação; fluxos ordinários continuam operantes.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/banco-atualizar.sh` -- migration aplicada, snapshot e catálogo sincronizados.
- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e negações.
- `./scripts/testar.sh --postgres` -- testes PostgreSQL reais passam sem perda de revisão ou efeito duplicado.
- `git diff --check` -- saída vazia e código zero.

Validar com servidor leigo em 360/375/768/1024/1440 px e zoom 200%, teclado, leitor, contraste AA e movimento reduzido. Conferir vazio, carregamento, erro e sucesso após commit sem rolagem horizontal essencial. Mocks não comprovam homologação.
