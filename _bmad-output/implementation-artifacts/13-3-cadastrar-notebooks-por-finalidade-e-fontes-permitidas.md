---
title: 'Cadastrar notebooks por finalidade e fontes permitidas'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Como servidor responsável pelas fontes do grupo, quero catalogar notebooks, versões de prompt e finalidades, para separar literatura pública, treinamento e meditação.

**Approach:** Manter catálogo manual por finalidade com revisões imutáveis e prévia.

## Boundaries & Constraints

**Always:** [Story 13.3](../planning-artifacts/epics/epic-13.md#story-13-3). **Dependências diretas/capacidades:** 13.2. **RF principais:** `RF-IA-002`. Confirmar produtores reais antes de consumir. 13.3 → RNF-03–06/17, RB-10/13/17, CA-32, UX-DR61. Aplicar [contratos comuns](../planning-artifacts/epics.md) CL-01–05.

**Never:** Não coletar novas fontes automaticamente nem autorizar uso pelo simples cadastro. Não ativar IA por cadastro ou teste, bloquear serviços essenciais ou simular contrato externo.

- Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog condicionado, parecer CONCERNS aceito e somente 1.1 autorizada na Issue #36.
- Gate: direitos, autorização das fontes e segregação dos notebooks — permanece aberto (aplica-se antes de habilitar a finalidade). Sem decisão, exibir “Recurso desabilitado. Aguarda autorização.”
- Gate: provas operacionais de proteção, expurgo e restore isolado de E14-recuperacao — permanece aberto (aplica-se antes de usar dados reais).
- Gate: homologação do contrato real, autenticação, limites, termos, direitos, transferência e documentação aplicáveis — permanece aberto (aplica-se antes de ativar em produção ou aceitar o RF composto). Conferir parâmetros 03 e 08 conforme fornecedor e canal.

D1 (prova independente e identidade da instalação) — decidido em 30/12/2026 (Issue #36). D2 — decidido em 30/12/2026 (Issue #36). Vigência civil em America/Bahia de 00:00 inicial inclusive até 00:00 do dia após o final inclusive, limite superior exclusivo. Converter a UTC e calcular seis meses ou um ano em calendário civil.

Aplicar política definida por classe para finalidade, acesso, custódia, cifra, chaves, retenção, expurgo e backup/restore. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional. O padrão Zoom de 365 dias configurável por CG/SG não define retenção de IA.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Cadastro | Livro sintético público aprovado | Prévia e revisão inativa | Recusar ID duplicado |
| Troca | Fonte interna para literatura | Preservar escopo anterior | Informar incompatibilidade |
| Corrida | Versão antiga ou remoção remota | Impedir uso da revisão inválida | Pedir reconferência |

</frozen-after-approval>

## Code Map

- `routes/web.php`, `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php` -- entrada pública e sessão administrativa da fundação.
- `resources/views/layouts/base.blade.php`, `tests/Feature/CsrfTest.php` -- layout SSR e referência de proteção de formulários.
- `database/migrations/2026_10_20_000003_create_laravel_runtime_tables.php`, `database/schema/pgsql-schema.sql` -- filas e locks existentes. Estruturas dos produtores são previstas, ausentes na base atual. Extensão proposta abaixo.

## Tasks & Acceptance

**Execution:**
- [ ] `database/migrations/2026_12_30_000001_criar_notebooks_ia.php` [novo] -- criar notebooks_ia (notebook_externo_id varchar UNIQUE, finalidade, ativo default false, fontes_geridas_manualmente default true, versao, configuracao_id FK) e revisoes_notebooks_ia (notebook_id FK, versao, notebook_externo_id, finalidade, fontes jsonb com referência e classe, escopo, prompt_cifrado, formato, responsavel_id FK usuarios, criado_em, UNIQUE(notebook_id,versao)). Usar id bigint PK, obrigatórios NOT NULL, CHECK de domínio e timestamptz UTC -- proteger consistência sob concorrência.
- [ ] `app/Models/NotebookIa.php` [novo] -- mapear notebooks_ia com casts e campos protegidos ocultos -- evitar serialização indevida.
- [ ] `app/Models/RevisaoNotebookIa.php` [novo] -- mapear revisoes_notebooks_ia com casts e campos protegidos ocultos -- evitar serialização indevida.
- [ ] `_bmad-output/planning-artifacts/Arquitetura.md` -- na implementação, harmonizar a extensão proposta após decisão de persistência -- manter dicionário coerente.
- [ ] `scripts/banco-atualizar.sh` -- executar `./scripts/banco-atualizar.sh` e revisar `database/schema/pgsql-schema.sql` e `docs/banco/db.md` -- sincronizar snapshot e catálogo.
- [ ] `app/Policies/CatalogoIaPolicy.php` [novo] -- exigir auth e usuario.ativo, validar capacidade por ação, mandato e escopo na tela e no servidor -- limitar acesso a consultar, cadastrar, revisar e habilitar.
- [ ] `app/Providers/AppServiceProvider.php` -- registrar Gate ia.notebooks encaminhando à Policy por ação e recurso -- aplicar a mesma decisão no Blade e no controlador.
- [ ] `app/Funcionalidades/Integracoes/CatalogoIa.php` [novo] -- Conferir ID no adaptador autorizado e comparar classe de todas as fontes manuais com audiência e finalidade. Bloquear linha e comparar versão esperada antes de anexar revisão com instantâneo de ID, fontes, prompt e formato. Invalidar uso se mudar escopo ou perder acesso -- cumprir finalidade e matriz.
- [ ] `routes/web.php` -- registrar GET /admin/ia/notebooks para leitura e POST /admin/ia/notebooks para consultar, cadastrar, revisar e habilitar com CSRF e Policy -- separar leitura de efeitos.
- [ ] `app/Http/Controllers/CatalogoIaController.php` [novo] -- validar entrada e ação permitida, delegar ao domínio e devolver estado mínimo sem cache sensível -- evitar vazamento por erro ou sessão.
- [ ] `resources/views/admin/ia/notebooks.blade.php` [novo] -- renderizar formulário para consultar, cadastrar, revisar e habilitar, estados da matriz, rótulos, erros anunciados e foco após retorno -- orientar em coluna única sem guardar dados sensíveis no navegador.
- [ ] `tests/Feature/CatalogoIaTest.php` [novo] -- usar fixtures sintéticas da matriz, testar isoladamente cada ramo e via HTTP os quatro ACs, incluindo gestor permitido, anônimo, outro encargo, ID adulterado e sessão dormente com mandato expirado e cache quente. Simular indisponibilidade e verificar ausência de segredos em respostas e logs -- provar positivos e negativos.
- [ ] `tests/Feature/CatalogoIaPostgresTest.php` [novo] -- usar duas conexões reais, disputar revisão do notebook, injetar falha de auditoria, rollback e repetição, testar FK quando aplicável, CHECK, NOT NULL e UNIQUE -- verificar atomicidade e ausência de efeito indevido.

No domínio, revalidar autoridade antes da entrega. Root só via 1.12 disponível, sessão pessoal elevada, temporária, justificada e auditada. Atores técnicos sem usuário fictício. Comparar versão atomicamente. Confirmar alteração, evento e outbox aplicáveis com auditoria redigida (ator, origem, entidade, ação, correlação, UTC e motivo). Negar leitura sensível sem trilha. Cifrar dados privados e preservar histórico até expurgo. Chamar externos só após commit, revalidando credenciais, flags e destino. Distinguir solicitação, aceite, entrega comprovada, falha e resultado incerto sujeito a conciliação sem retry cego.

**Acceptance Criteria:**

**AC-01.** **Given** notebook com ID legítimo, finalidade e fontes autorizadas; **When** configurar prompt e forma/formato permitido de resposta; **Then** versionar ambos com metadados, responsável, escopo, prévia sanitizada e trilha; fontes continuam geridas manualmente. Formato por finalidade não amplia fonte/audiência e não cria parâmetro externo que o adaptador não suporte.

**AC-02.** **Given** fonte interna/restrita recebe finalidade pública por engano; **When** tentar atribuir; **Then** rejeitar vínculo de classe incompatível e impedir exposição por troca de configuração.

**AC-03.** **Given** alterações simultâneas de prompt/formato/ID ou notebook removido; **When** salvar; **Then** comparar versão, preservar revisão anterior de prompt/formato e não enviar para fonte inacessível ou audiência incompatível.

**AC-04.** **Given** gestor não autorizado ou IA desligada; **When** consultar notebooks; **Then** não exibir conteúdo interno fora da Policy e não executar processamento por cadastro.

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
