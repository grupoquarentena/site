---
title: 'Preparar fork limpo sem herdar dados, sessões ou segredos'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Como responsável técnico por reutilização da plataforma,  quero instalar uma instância de outro grupo,  para reproduzir produto sem vazamento do QuarenteNA.

**Approach:** Inspecionar antes do bootstrap a identidade independente, volumes, banco, sessões, cache, filas, credenciais e destinos. Exigir emissão própria e bloquear saídas herdadas. Documentar nome, domínio, e-mail, links, textos, cores, logo, .env local, Zoom, ASAAS, Evolution API e configuração inicial da contingência pessoal. O objetivo é permitir uma instalação por grupo sem transportar acesso da origem.

## Boundaries & Constraints

**Always:** [Story 14.6](../planning-artifacts/epics/epic-14.md#story-14-6) — `RF-DOCUMENTACAO-005`. Contratos dos quatro ACs conforme [índice](../planning-artifacts/epics.md), PRD e UX — RNF-01/03–05/11/18, RB-05/06/17/18, CA-15, UX-DR52. Dependências diretas — 14.4 e 14.2; identidade de instalação/bootstrap 1.1/1.11.

Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog condicionado. Parecer CONCERNS aceito na Issue #36, somente 1.1 autorizada.

Gate: isolamento, marca e custódia das novas chaves — permanece aberto (aplica-se antes de distribuição do fork). Enquanto faltar prova, registrar “Pendente de homologação operacional”.
Gate: D7 e continuidade administrativa — permanece aberto (aplica-se antes de ativar contingência ou recuperação administrativa).

- D1 — decidido em 30/12/2026 (Issue #36). Prova institucional independente do solicitante e do banco restaurável. Restore conserva consumo do bootstrap e fork exige nova identidade.
- D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia, incluir 00:00 inicial e excluir 00:00 do dia posterior à data final inclusiva. Converter limites para UTC e calcular seis meses ou um ano no calendário civil.
- Política definida por classe — aplicar finalidade, acesso, retenção, custódia, chaves, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- Verificar autoridade técnica e ACL antes da execução. Na aplicação, revalidar mandato e Policy do produtor no backend e na tela, inclusive filtros e exportações. Root apenas pessoal, elevado, justificado, temporário e auditado.

**Never:** Fork é uma instância por grupo, não SaaS/multi-tenancy. Não versionar dados, dumps ou segredos, revelar PII em diagnóstico ou cruzar Kit e tesouraria. Não inferir pessoas pelo Zoom nem unir homônimos. Quando houver mutação de domínio, manter evento, auditoria e intenção outbox na mesma transação, sem HTTP externo antes do commit.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Instalação nova | Grupo sintético sem opcionais | Inicialização própria elegível | Recusar prova ausente |
| Herança | Dump, volume ou segredo anterior | Bloquear bootstrap e replay | Exigir ambiente limpo |
| Destino antigo | Tunnel ou webhook da origem | Zero envios | Registrar bloqueio sem token |

</frozen-after-approval>

## Code Map

- `docker/stack.yml`, `app/Console/Commands/CriarUsuario.php` e `config/app.php` -- referências de integração. Scripts de Stories anteriores dependem da entrega do produtor.
- `database/schema/pgsql-schema.sql` e `app/Models/Usuario.php` -- conferir pessoas, usuarios.pessoa_id obrigatório e único, sessions e jobs no snapshot. Sem nova tabela, coluna, migration ou Model.
- `routes/web.php` e `resources/views/inicio.blade.php` -- / público e /admin protegido por auth e usuario.ativo. Sem nova rota, view ou Policy nesta entrega.
- `tests/Feature/AmbienteTest.php` -- padrão de testes de ambiente e processos na suíte Feature.

## Tasks & Acceptance

**Execution:**

- [ ] `scripts/verificar-fork.sh` [novo] -- Inspecionar antes do bootstrap a identidade independente, volumes, banco, sessões, cache, filas, credenciais e destinos. Exigir emissão própria e bloquear saídas herdadas. Documentar nome, domínio, e-mail, links, textos, cores, logo, .env local, Zoom, ASAAS, Evolution API e configuração inicial da contingência pessoal -- permitir uma instalação por grupo sem transportar acesso da origem.
- [ ] `README.md` -- documentar pré-requisitos, execução de verificar-fork.sh, saída, falhas e retorno seguro sem segredos -- permitir repetição por outro responsável
- [ ] `tests/Feature/ForkIsoladoTest.php` [novo] -- exercitar cada linha da matriz com fixtures sintéticas, caso autorizado e negativa de acesso, sem rede real -- detectar regressões e vazamento em erros.
- [ ] `CHANGELOG.md` -- resumir a capacidade efetivamente entregue -- manter histórico único.

**Acceptance Criteria:**

- **AC-01.** **Given** fork em ambiente isolado com dados sintéticos ou instalação nova; **When** parametrizar nome, domínio, e-mail, Zoom, ASAAS, Evolution, textos, marca e configurações; **Then** gerar instância própria sem usuários, dados, tokens, sessões ou chaves da origem.
- **AC-02.** **Given** cópia acidental de volume/dump/segredo antigo; **When** executar verificação de fork; **Then** impedir bootstrap/replay e exigir identidade/chaves novas com prova de isolamento.
- **AC-03.** **Given** customizações ou módulos opcionais desabilitados; **When** seguir instalação; **Then** manter funcionamento essencial sem Redis/MinIO ou IA obrigatórios.
- **AC-04.** **Given** fork tenta acessar rede/túnel/webhook do grupo de origem; **When** verificar endpoints; **Then** bloquear destinos/segredos herdados e registrar teste de não envio.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde, incluindo ForkIsoladoTest.
- `./scripts/testar.sh --postgres` -- suíte verde no PostgreSQL de teste isolado, sem tocar a origem.
- `git diff --check` -- saída vazia e código zero.

**Ensaio complementar:** Usar dois grupos fictícios com identidades distintas e transporte interceptado. Testar cópia anterior ao bootstrap, segredo reutilizado e endpoint herdado sem conexão real. Repetir sem Redis, MinIO e IA e verificar funções essenciais. Registrar resultado sanitizado. Simulações não substituem prova operacional nem homologação de provedor.
