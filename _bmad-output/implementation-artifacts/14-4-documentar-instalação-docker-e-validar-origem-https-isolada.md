---
title: 'Documentar instalação Docker e validar origem HTTPS isolada'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Como responsável técnico por operação,  quero reproduzir ambiente e conferir entrada segura,  para evitar host exposto e configurações implícitas.

**Approach:** Conferir configuração efetiva de host, proxies confiáveis, HTTPS, cookies Secure/HttpOnly/SameSite, headers, cache privado, webhook entregue e portas publicadas. Documentar Docker, composer.lock, variáveis sem valores secretos, Laravel/PHP, PostgreSQL, workers, scheduler, integrações, diagnóstico, backup e restore. O objetivo é permitir reprodução por outro técnico e detectar exposição antes da liberação.

## Boundaries & Constraints

**Always:** [Story 14.4](../planning-artifacts/epics/epic-14.md#story-14-4) — `RF-BACKUP-004`, `RF-BACKUP-006`, `RF-DOCUMENTACAO-004`. Contratos dos quatro ACs conforme [índice](../planning-artifacts/epics.md), PRD e UX — RNF-01/03/07/09/11/16/18, RB-17/23, CA-01/12/35, UX-DR19/49/52. Dependências diretas — BASE Docker; landing 2 para homologar domínio de produção.

Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog condicionado. Parecer CONCERNS aceito na Issue #36, somente 1.1 autorizada.

Gate: parâmetros 10/11, titularidade do domínio, #30 para marca pública e autorização de infraestrutura/deploy — permanece aberto (aplica-se antes de homologação produtiva correspondente). Enquanto faltar prova, registrar “Pendente de homologação operacional”.
Gate: parâmetros 03/04/10/11, restore do escopo e segurança por rota — permanece aberto (aplica-se antes de promover produção). Publicação de imagem, rede e migration exigem permissões próprias.

- D1 — decidido em 30/12/2026 (Issue #36). Prova institucional independente do solicitante e do banco restaurável. Restore conserva consumo do bootstrap e fork exige nova identidade.
- D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia, incluir 00:00 inicial e excluir 00:00 do dia posterior à data final inclusiva. Converter limites para UTC e calcular seis meses ou um ano no calendário civil.
- Política definida por classe — aplicar finalidade, acesso, retenção, custódia, chaves, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- Verificar autoridade técnica e ACL antes da execução. Na aplicação, revalidar mandato e Policy do produtor no backend e na tela, inclusive filtros e exportações. Root apenas pessoal, elevado, justificado, temporário e auditado.

**Never:** Instalação de referência não é permissão de produção nem atualização do Proxmox/Swarm. Não versionar dados, dumps ou segredos, revelar PII em diagnóstico ou cruzar Kit e tesouraria. Não inferir pessoas pelo Zoom nem unir homônimos. Quando houver mutação de domínio, manter evento, auditoria e intenção outbox na mesma transação, sem HTTP externo antes do commit.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Origem privada | Tunnel autorizado e landing do Epic 2 | HTTPS e admin sem cache compartilhado | Rejeitar host indevido |
| Configuração inválida | Proxy incorreto ou segredo ausente | Preflight falha | Omitir valores sensíveis |
| Queda | DNS, Tunnel ou backend offline | Indicar serviço afetado | Manter portas privadas |

</frozen-after-approval>

## Code Map

- `docker/compose.yml`, `docker/stack.dev.yml`, `docker/stack.yml` e `scripts/instalar.sh` -- referências de integração. Scripts de Stories anteriores dependem da entrega do produtor.
- `database/schema/pgsql-schema.sql` e `app/Models/Usuario.php` -- conferir pessoas, usuarios.pessoa_id obrigatório e único, sessions e jobs no snapshot. Sem nova tabela, coluna, migration ou Model.
- `routes/web.php` e `resources/views/inicio.blade.php` -- / público e /admin protegido por auth e usuario.ativo. Sem nova rota, view ou Policy nesta entrega.
- `tests/Feature/AmbienteTest.php` -- padrão de testes de ambiente e processos na suíte Feature.

## Tasks & Acceptance

**Execution:**

- [ ] `scripts/preflight-origem.sh` [novo] -- Conferir configuração efetiva de host, proxies confiáveis, HTTPS, cookies Secure/HttpOnly/SameSite, headers, cache privado, webhook entregue e portas publicadas. Documentar Docker, composer.lock, variáveis sem valores secretos, Laravel/PHP, PostgreSQL, workers, scheduler, integrações, diagnóstico, backup e restore -- permitir reprodução por outro técnico e detectar exposição antes da liberação.
- [ ] `README.md` -- documentar pré-requisitos, execução de preflight-origem.sh, saída, falhas e retorno seguro sem segredos -- permitir repetição por outro responsável
- [ ] `tests/Feature/OrigemHttpsTest.php` [novo] -- exercitar cada linha da matriz com fixtures sintéticas, caso autorizado e negativa de acesso, sem rede real -- detectar regressões e vazamento em erros.
- [ ] `CHANGELOG.md` -- resumir a capacidade efetivamente entregue -- manter histórico único.

**Acceptance Criteria:**

- **AC-01.** **Given** checkout aprovado e configuração sem segredos no Git; **When** seguir instruções versionadas de instalação Docker; **Then** reproduzir ambiente controlado com Laravel/PHP/PostgreSQL/worker/scheduler quando necessários, lockfiles e variáveis documentadas. Material técnico existente cobre arquitetura, ambiente, jobs, webhooks, integrações, backup/restore, deploy/rollback e diagnóstico do escopo efetivo; outro responsável reproduz uma tarefa técnica apenas com esse material, sem depender de instrução oral ou manual paralelo por Story.
- **AC-02.** **Given** Cloudflare Tunnel/domínio/HTTPS e proxy configurados com autorização; **When** testar origem da landing/admin; **Then** verificar trusted hosts/proxies, cookies, headers, cache, webhook e ausência de portas privadas expostas.
- **AC-03.** **Given** origem offline, proxy mal configurado ou segredo ausente; **When** executar preflight; **Then** falhar fechado, sem anunciar release autorizado nem abrir porta pública como atalho.
- **AC-04.** **Given** autorização específica para ensaio de infraestrutura/release; **When** exercitar deploy/rollback por imagem imutável e perda/retomada de Tunnel/DNS, rotação/revogação de token e falha/retorno do backend; **Then** demonstrar recuperação do escopo com procedimento versionado, origem privada e sem abrir portas como atalho ou revelar credenciais. Mock/preflight não comprova recuperação real; esta Story não autoriza implantação nem migração de banco real por inferência.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde, incluindo OrigemHttpsTest.
- `./scripts/testar.sh --postgres` -- suíte verde no PostgreSQL de teste isolado, sem tocar a origem.
- `git diff --check` -- saída vazia e código zero.

**Ensaio complementar:** Simular headers encaminhados por origem não confiável. Com autorização separada, observar outro técnico instalar, implantar e reverter imagem por digest, perder e recuperar DNS/Tunnel e backend, rotacionar token e confirmar revogação do anterior. Fornecer evidência ao RF-PUBLICO-001 do Epic 2. Registrar resultado sanitizado. Simulações não substituem prova operacional nem homologação de provedor.
