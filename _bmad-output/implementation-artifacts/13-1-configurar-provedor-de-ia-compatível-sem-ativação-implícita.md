---
title: 'Configurar provedor de IA compatível sem ativação implícita'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Como gestor autorizado de integrações, quero manter endpoint, modelo, limite e segredo de IA protegidos, para preparar assistência opcional sem bloquear serviços essenciais.

**Approach:** Separar configuração, diagnóstico e autorização de uso em ações auditáveis.

## Boundaries & Constraints

**Always:** [Story 13.1](../planning-artifacts/epics/epic-13.md#story-13-1). **Dependências diretas/capacidades:** 1.6 autorização e configuração segura de 4.1 quando disponível. **RF principais:** `RF-AUTOMACOES-021`. Confirmar produtores reais antes de consumir. 13.1 → RNF-01/03–05/09, RB-13/17/23, CA-23/32, UX-DR60. Aplicar [contratos comuns](../planning-artifacts/epics.md) CL-01–05.

**Never:** IA não substitui autoria humana ou decisões institucionais; sem cobrança/limite inventados. Não ativar IA por cadastro ou teste, bloquear serviços essenciais ou simular contrato externo.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog condicionado, parecer CONCERNS aceito e somente 1.1 autorizada na Issue #36.
- Gate: modelos, termos, privacidade, custo/quota e destinos do parâmetro 03 — permanece aberto (aplica-se antes de habilitar a finalidade). Sem decisão, exibir “Recurso desabilitado. Aguarda autorização.”
- Gate: provas operacionais de proteção, expurgo e restore isolado de E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais).
- Gate: homologação do contrato real, autenticação, limites, termos, direitos, transferência e documentação aplicáveis — permanece aberto (aplica-se antes de ativar em produção ou aceitar o RF composto). Conferir parâmetros 03 e 08 conforme fornecedor e canal.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inicial inclusive até 00:00 do dia após o final inclusive, limite superior exclusivo. Converter a UTC e calcular seis meses ou um ano em calendário civil.

Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e backup/restore. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. O padrão Zoom de 365 dias configurável por CG/SG não define retenção de IA.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Contrato aceito | Host e modelo sintéticos | Salvar inativo e testar | Mascarar chave |
| Recusa | Quota ausente ou host inválido | Bloquear ativação | Explicar pendência |
| Falha | Timeout ou limite | Preservar operação essencial | Diagnóstico redigido |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- entrada pública e sessão administrativa da fundação.
- `resources/views/layouts/base.blade.php`, `tests/Feature/CsrfTest.php` -- layout SSR e referência de proteção de formulários.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Estruturas dos produtores são previstas, ausentes na base atual. Sem migration própria.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/ProvedorIaPolicy.php` [novo] -- exigir auth e usuario.ativo, validar capacidade por ação, mandato e escopo na tela e no servidor -- limitar acesso a salvar, testar e habilitar.
- [ ] `app/Providers/AppServiceProvider.php` -- registrar Gate ia.provedor encaminhando à Policy por ação e recurso -- aplicar a mesma decisão no Blade e no controlador.
- [ ] `app/Funcionalidades/Integracoes/ProvedorIa.php` [novo] -- Usar configuracoes.valor para endpoint base, modelo, limite, quota e ativo=false, com revisao e credenciais_integracao.segredo_ref de 4.1. Validar host permitido e contrato antes de transmitir a chave. Separar teste explícito de ativação e impedir flash de campos secretos -- cumprir finalidade e matriz.
- [ ] `routes/web.php` -- registrar GET /admin/ia/provedor para leitura e POST /admin/ia/provedor para salvar, testar e habilitar com CSRF e Policy -- separar leitura de efeitos.
- [ ] `app/Http/Controllers/ProvedorIaController.php` [novo] -- validar entrada e ação permitida, delegar ao domínio e devolver estado mínimo sem cache sensível -- evitar vazamento por erro ou sessão.
- [ ] `resources/views/admin/ia/provedor.blade.php` [novo] -- renderizar formulário para salvar, testar e habilitar, estados da matriz, rótulos, erros anunciados e foco após retorno -- orientar em coluna única sem guardar dados sensíveis no navegador.
- [ ] `tests/Feature/ProvedorIaTest.php` [novo] -- usar fixtures sintéticas da matriz, testar isoladamente cada ramo e via HTTP os quatro ACs, incluindo gestor permitido, anônimo, outro encargo, ID adulterado e sessão dormente com mandato expirado e cache quente. Simular indisponibilidade e verificar ausência de segredos em respostas e logs -- provar positivos e negativos.
- [ ] `tests/Feature/ProvedorIaPostgresTest.php` [novo] -- usar duas conexões reais, disputar revisão do provedor, injetar falha de auditoria, rollback e repetição -- verificar atomicidade e ausência de efeito indevido.

No domínio, revalidar autoridade antes da entrega. Root só via 1.12 disponível, sessão pessoal elevada, temporária, justificada e auditada. Atores técnicos sem usuário fictício. Comparar versão atomicamente. Confirmar alteração, evento e outbox aplicáveis com auditoria redigida (ator, origem, entidade, ação, correlação, UTC e motivo). Negar leitura sensível sem trilha. Cifrar dados privados e preservar histórico até expurgo. Chamar externos só após commit, revalidando credenciais, flags e destino. Distinguir solicitação, aceite, entrega comprovada, falha e resultado incerto sujeito a conciliação sem retry cego.

**Acceptance Criteria:**

**AC-01.** **Given** endpoint compatível OpenAI e segredo sob cofre/autorização; **When** salvar configurações e teste técnico; **Then** validar host/contrato, mascarar chave, registrar auditoria e estado inicialmente desabilitado.

**AC-02.** **Given** serviço retorna erro/limite ou modelo indisponível; **When** testar conexão; **Then** mostrar diagnóstico sanitizado sem bloquear site, ata, tesouraria ou serviço.

**AC-03.** **Given** parâmetro de custo/quota não definido ou destino não autorizado; **When** ativar provedor; **Then** bloquear habilitação real e manter serviço desligado até decisão operacional.

**AC-04.** **Given** visitante ou usuário sem gestão; **When** consultar/editar segredo por rota; **Then** negar acesso e não expor token em HTML, logs, preview ou erro.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e negações.
- `./scripts/testar.sh --postgres` -- testes PostgreSQL reais passam sem perda de revisão ou efeito duplicado.
- `git diff --check` -- saída vazia e código zero.

Validar com servidor leigo em 360/375/768/1024/1440 px e zoom 200%, teclado, leitor, contraste AA e movimento reduzido. Conferir vazio, carregamento, erro e sucesso após commit sem rolagem horizontal essencial. Mocks não comprovam homologação.
