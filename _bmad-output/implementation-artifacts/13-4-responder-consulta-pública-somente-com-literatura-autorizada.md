---
title: 'Responder consulta pública somente com literatura autorizada'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Como visitante sem conta, quero perguntar sobre literatura permitida e receber referências, para ter resposta verificável sem acessar acervo interno.

**Approach:** Consultar somente literatura pública em ação independente da agenda.

## Boundaries & Constraints

**Always:** [Story 13.4](../planning-artifacts/epics/epic-13.md#story-13-4). **Dependências diretas/capacidades:** 13.2/13.3; portal 2. **RF principais:** `RF-IA-003`. Confirmar produtores reais antes de consumir. 13.4 → RNF-01/05–07/10/17, RB-10/13, CA-01/32, UX-DR60/61. Aplicar [contratos comuns](../planning-artifacts/epics.md) CL-01–05.

**Never:** Não indexar documentos internos por requisição pública; sem coleta permanente de perguntas por padrão. Não ativar IA por cadastro ou teste, bloquear serviços essenciais ou simular contrato externo.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog condicionado, parecer CONCERNS aceito e somente 1.1 autorizada na Issue #36.
- Gate: termos, direitos, fontes públicas, rate limit e aceite da retenção de perguntas — permanece aberto (aplica-se antes de habilitar a finalidade). Sem decisão, exibir “Recurso desabilitado. Aguarda autorização.”
- Gate: provas operacionais de proteção, expurgo e restore isolado de E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais).
- Gate: homologação do contrato real, autenticação, limites, termos, direitos, transferência e documentação aplicáveis — permanece aberto (aplica-se antes de ativar em produção ou aceitar o RF composto). Conferir parâmetros 03 e 08 conforme fornecedor e canal.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inicial inclusive até 00:00 do dia após o final inclusive, limite superior exclusivo. Converter a UTC e calcular seis meses ou um ano em calendário civil.

Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e backup/restore. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. O padrão Zoom de 365 dias configurável por CG/SG não define retenção de IA.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Consulta | Pergunta sintética e fonte pública | Resposta com obra e referência | Declarar falta de base se ausente |
| Abuso | ID interno ou injeção | Impedir mudança de contexto | Negar sem revelar prompt |
| Degradação | Sobrecarga ou flag inativa | Home e agenda disponíveis | Indicar indisponibilidade |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- entrada pública e sessão administrativa da fundação.
- `resources/views/layouts/base.blade.php`, `tests/Feature/CsrfTest.php` -- layout SSR e referência de proteção de formulários.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Estruturas dos produtores são previstas, ausentes na base atual. Sem migration própria.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/LiteraturaPolicy.php` [novo] -- permitir visitante apenas no acervo público ativo, negar seleção de ID e qualquer gestão -- limitar acesso a consultar.
- [ ] `app/Providers/AppServiceProvider.php` -- registrar Gate ia.literatura encaminhando à Policy por ação e recurso com usuário anulável -- aplicar a mesma decisão no Blade e no controlador.
- [ ] `app/Funcionalidades/Integracoes/Literatura.php` [novo] -- Resolver finalidade e notebook exclusivamente no servidor. Aplicar throttle homologado antes de chamar adaptador em POST separado do SSR. Validar cada referência contra fontes públicas ainda ativas e descartar saída não fundamentada. Não gravar pergunta em sessão, fila ou telemetria -- cumprir finalidade e matriz.
- [ ] `routes/web.php` -- registrar GET /literatura para leitura e POST /literatura para consultar com CSRF e Policy -- separar leitura de efeitos.
- [ ] `app/Http/Controllers/LiteraturaController.php` [novo] -- validar entrada e ação permitida, delegar ao domínio e devolver estado mínimo sem cache sensível -- evitar vazamento por erro ou sessão.
- [ ] `resources/views/literatura.blade.php` [novo] -- renderizar formulário para consultar, estados da matriz, rótulos, erros anunciados e foco após retorno -- orientar em coluna única sem guardar dados sensíveis no navegador.
- [ ] `resources/views/inicio.blade.php` -- indicar disponibilidade local e link opcional sem chamada remota na home ou agenda -- preservar SSR.
- [ ] `tests/Feature/LiteraturaTest.php` [novo] -- usar fixtures sintéticas da matriz, testar isoladamente cada ramo e via HTTP os quatro ACs, incluindo visitante permitido, injeção, falta de citação, limite e SSR sem rede. Simular indisponibilidade e verificar ausência de segredos em respostas e logs -- provar positivos e negativos.
- [ ] `tests/Feature/LiteraturaPostgresTest.php` [novo] -- usar duas conexões reais, disputar consulta e revogação da fonte, injetar falha de auditoria, rollback e repetição -- verificar atomicidade e ausência de efeito indevido.

No domínio, revalidar autoridade antes da entrega. Root só via 1.12 disponível, sessão pessoal elevada, temporária, justificada e auditada. Atores técnicos sem usuário fictício. Comparar versão atomicamente. Confirmar alteração, evento e outbox aplicáveis com auditoria redigida (ator, origem, entidade, ação, correlação, UTC e motivo). Negar leitura sensível sem trilha. Cifrar dados privados e preservar histórico até expurgo. Chamar externos só após commit, revalidando credenciais, flags e destino. Distinguir solicitação, aceite, entrega comprovada, falha e resultado incerto sujeito a conciliação sem retry cego.

**Acceptance Criteria:**

**AC-01.** **Given** notebook público habilitado com fontes autorizadas; **When** visitante formular pergunta dentro do limite; **Then** responder com citações identificáveis às fontes permitidas e declarar incerteza/ausência quando não houver base.

**AC-02.** **Given** resposta sem referência válida ou fonte indisponível; **When** concluir consulta; **Then** não apresentar afirmação como fonte verificada; oferecer ausência fundamentada/falha segura.

**AC-03.** **Given** solicitação tenta consultar notebook interno ou prompt injection; **When** processar entrada; **Then** isolar fontes/credenciais, aplicar rate limit e não revelar dados internos, system prompt ou chaves.

**AC-04.** **Given** IA desligada, fora ou em sobrecarga; **When** abrir home/agenda; **Then** mostrar recurso facultativo indisponível sem atrasar conteúdo crítico SSR.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e negações.
- `./scripts/testar.sh --postgres` -- testes PostgreSQL reais passam sem perda de revisão ou efeito duplicado.
- `git diff --check` -- saída vazia e código zero.

Validar com servidor leigo em 360/375/768/1024/1440 px e zoom 200%, teclado, leitor, contraste AA e movimento reduzido. Conferir vazio, carregamento, erro e sucesso após commit sem rolagem horizontal essencial. Mocks não comprovam homologação.
