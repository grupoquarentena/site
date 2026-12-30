---
title: 'Integrar NotebookLM-py privado e observar disponibilidade'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Como servidor responsável por acervo autorizado, quero conectar notebook privado sem disponibilizar o perfil Google, para consultar fontes quando o serviço estiver permitido.

**Approach:** Coordenar chamadas ao serviço privado e mostrar saúde sem revelar o perfil.

## Boundaries & Constraints

**Always:** [Story 13.2](../planning-artifacts/epics/epic-13.md#story-13-2). **Dependências diretas/capacidades:** 13.1 apenas para configuração geral, adapter NotebookLM separado. **RF principais:** `RF-IA-001`. Confirmar produtores reais antes de consumir. 13.2 → RNF-01/03–05/09, RB-13/17, CA-32, UX-DR60/61. Aplicar [contratos comuns](../planning-artifacts/epics.md) CL-01–05.

**Never:** Não embutir NotebookLM em PHP nem obrigar IA à migração/ata. Não ativar IA por cadastro ou teste, bloquear serviços essenciais ou simular contrato externo.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog condicionado, parecer CONCERNS aceito e somente 1.1 autorizada na Issue #36.
- Gate: termos, disponibilidade, versão, protocolo, custódia Google e limite operacional — permanece aberto (aplica-se antes de habilitar a finalidade). Sem decisão, exibir “Recurso desabilitado. Aguarda autorização.”
- Gate: provas operacionais de proteção, expurgo e restore isolado de E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais).
- Gate: homologação do contrato real, autenticação, limites, termos, direitos, transferência e documentação aplicáveis — permanece aberto (aplica-se antes de ativar em produção ou aceitar o RF composto). Conferir parâmetros 03 e 08 conforme fornecedor e canal.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inicial inclusive até 00:00 do dia após o final inclusive, limite superior exclusivo. Converter a UTC e calcular seis meses ou um ano em calendário civil.

Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e backup/restore. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. O padrão Zoom de 365 dias configurável por CG/SG não define retenção de IA.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Diagnóstico | Perfil sintético válido | Registrar contrato e versão | Recusar versão divergente |
| Disputa | Dois workers no mesmo perfil | Serializar e conferir efeito | Não repetir chamada incerta |
| Falha | Sessão expirada ou timeout | Indicar indisponibilidade | Não fabricar resposta |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- entrada pública e sessão administrativa da fundação.
- `resources/views/layouts/base.blade.php`, `tests/Feature/CsrfTest.php` -- layout SSR e referência de proteção de formulários.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Estruturas dos produtores são previstas, ausentes na base atual. Sem migration própria.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Policies/NotebookLmPolicy.php` [novo] -- exigir auth e usuario.ativo, validar capacidade por ação, mandato e escopo na tela e no servidor -- limitar acesso a diagnosticar e habilitar.
- [ ] `app/Providers/AppServiceProvider.php` -- registrar Gate ia.notebooklm encaminhando à Policy por ação e recurso -- aplicar a mesma decisão no Blade e no controlador.
- [ ] `app/Funcionalidades/Integracoes/NotebookLm.php` [novo] -- Isolar cliente HTTP do proxy REST privado se homologado ou usar contrato CLI/MCP comprovado. Em configuracoes.valor guardar versão fixada, estado, instante UTC e resultado redigido. Usar lock compartilhado por perfil em cache_locks e correlação da operação. Verificar expiração e orientar reautenticação privada -- cumprir finalidade e matriz.
- [ ] `docker/stack.yml` -- fixar imagem homologada em rede privada sem porta publicada, volume do perfil separado do segredo e monitoramento -- isolar credenciais fora do PHP.
- [ ] `routes/web.php` -- registrar GET /admin/ia/notebooklm para leitura e POST /admin/ia/notebooklm para diagnosticar e habilitar com CSRF e Policy -- separar leitura de efeitos.
- [ ] `app/Http/Controllers/NotebookLmController.php` [novo] -- validar entrada e ação permitida, delegar ao domínio e devolver estado mínimo sem cache sensível -- evitar vazamento por erro ou sessão.
- [ ] `resources/views/admin/ia/notebooklm.blade.php` [novo] -- renderizar formulário para diagnosticar e habilitar, estados da matriz, rótulos, erros anunciados e foco após retorno -- orientar em coluna única sem guardar dados sensíveis no navegador.
- [ ] `tests/Feature/NotebookLmTest.php` [novo] -- usar fixtures sintéticas da matriz, testar isoladamente cada ramo e via HTTP os quatro ACs, incluindo gestor permitido, anônimo, outro encargo, ID adulterado e sessão dormente com mandato expirado e cache quente. Simular indisponibilidade e verificar ausência de segredos em respostas e logs -- provar positivos e negativos.
- [ ] `tests/Feature/NotebookLmPostgresTest.php` [novo] -- usar duas conexões reais, disputar lock do perfil, injetar falha de auditoria, rollback e repetição -- verificar atomicidade e ausência de efeito indevido.

No domínio, revalidar autoridade antes da entrega. Root só via 1.12 disponível, sessão pessoal elevada, temporária, justificada e auditada. Atores técnicos sem usuário fictício. Comparar versão atomicamente. Confirmar alteração, evento e outbox aplicáveis com auditoria redigida (ator, origem, entidade, ação, correlação, UTC e motivo). Negar leitura sensível sem trilha. Cifrar dados privados e preservar histórico até expurgo. Chamar externos só após commit, revalidando credenciais, flags e destino. Distinguir solicitação, aceite, entrega comprovada, falha e resultado incerto sujeito a conciliação sem retry cego.

**Acceptance Criteria:**

**AC-01.** **Given** instância privada NotebookLM-py autenticada e versão homologada fixada no componente/adaptador executável; **When** consultar diagnóstico e contrato REST/CLI/MCP efetivamente oferecido; **Then** registrar versão/resultado e usar somente rede privada com credenciais protegidas. Atualização não homologada permanece desabilitada até reconferir contrato/rotas/autenticação/diagnóstico; não presumir endpoint health ou seleção de modelo inexistentes no fornecedor.

**AC-02.** **Given** serviço indisponível, credencial expirada ou timeout; **When** iniciar consulta; **Then** falhar de modo controlado, sem impedir rotinas críticas ou retornar resposta inventada.

**AC-03.** **Given** duas execuções disputam perfil Google/sessão; **When** coordenar chamadas; **Then** limitar concorrência para proteger sessão e detectar falhas sem duplicar processamento.

**AC-04.** **Given** acesso externo ao perfil ou endpoint privado; **When** tentar conexão sem permissão; **Then** negar e não registrar cookies/tokens em logs ou documentos do projeto.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e negações.
- `./scripts/testar.sh --postgres` -- testes PostgreSQL reais passam sem perda de revisão ou efeito duplicado.
- `git diff --check` -- saída vazia e código zero.

Validar com servidor leigo em 360/375/768/1024/1440 px e zoom 200%, teclado, leitor, contraste AA e movimento reduzido. Conferir vazio, carregamento, erro e sucesso após commit sem rolagem horizontal essencial. Mocks não comprovam homologação.
