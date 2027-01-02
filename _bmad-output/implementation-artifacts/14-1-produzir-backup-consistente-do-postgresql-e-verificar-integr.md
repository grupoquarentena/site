---
title: 'Produzir backup consistente do PostgreSQL e verificar integridade'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Como responsável técnico autorizado,  quero obter backup restaurável de dados críticos,  para não depender de um volume ou snapshot estrutural.

**Approach:** Executar pg_dump em formato customizado sobre snapshot consistente. Associar versões privadas e Drive ao mesmo corte, rejeitar divergência, cifrar em área restrita e conferir hash e catálogo com pg_restore --list antes de promover a cópia. Registrar instante UTC, versão, escopo e referências de chaves. O objetivo é separar cópia candidata da última íntegra e permitir restauração independente.

## Boundaries & Constraints

**Always:** [Story 14.1](../planning-artifacts/epics/epic-14.md#story-14-1) — `RF-BACKUP-001`. Contratos dos quatro ACs conforme [índice](../planning-artifacts/epics.md), PRD e UX — RNF-01/03–05/11/16, RB-17, CA-12, UX-DR49/52. Dependências diretas — BASE PostgreSQL 17 e ambiente autorizado.

Gate: autorização expressa do responsável — permanece aberto (aplica-se antes de implementar esta Story). Backlog condicionado. Parecer CONCERNS aceito na Issue #36, somente 1.1 autorizada.

Gate: destino, custódia operacional, homologação dos prazos e RTO/RPO após medição — permanece aberto (aplica-se antes de adoção operacional da rotina). Enquanto faltar prova, registrar “Pendente de homologação operacional”.


- D1 — decidido em 30/12/2026 (Issue #36). Prova institucional independente do solicitante e do banco restaurável. Restore conserva consumo do bootstrap e fork exige nova identidade.
- D2 — decidido em 30/12/2026 (Issue #36). Em America/Bahia, incluir 00:00 inicial e excluir 00:00 do dia posterior à data final inclusiva. Converter limites para UTC e calcular seis meses ou um ano no calendário civil.
- Política definida por classe — aplicar finalidade, acesso, retenção, custódia, chaves, expurgo e recuperação. Zoom 365 dias configuráveis por CG/SG. Logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.
- Verificar autoridade técnica e ACL antes da execução. Na aplicação, revalidar mandato e Policy do produtor no backend e na tela, inclusive filtros e exportações. Root apenas pessoal, elevado, justificado, temporário e auditado.

**Never:** Não confundir schema snapshot da fundação com backup de dados operacionais. Não versionar dados, dumps ou segredos, revelar PII em diagnóstico ou cruzar Kit e tesouraria. Não inferir pessoas pelo Zoom nem unir homônimos. Quando houver mutação de domínio, manter evento, auditoria e intenção outbox na mesma transação, sem HTTP externo antes do commit.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Corte concorrente | Pessoa sintética e PDF versionado | Manifesto confere com o corte | Rejeitar versão divergente |
| Falha de escrita | Disco cheio ou dump truncado | Última cópia preservada | Sair com erro sem promover |
| Acesso | Credencial inválida ou ACL insuficiente | Nenhum dump acessível | Registrar negativa mínima |

</frozen-after-approval>

## Code Map

- `scripts/compose.sh` -- referências de integração. Scripts de Stories anteriores dependem da entrega do produtor.
- `database/schema/pgsql-schema.sql` e `app/Models/Usuario.php` -- conferir pessoas, usuarios.pessoa_id obrigatório e único, sessions e jobs no snapshot. Sem nova tabela, coluna, migration ou Model.
- `routes/web.php` e `resources/views/inicio.blade.php` -- / público e /admin protegido por auth e usuario.ativo. Sem nova rota, view ou Policy nesta entrega.
- `tests/Feature/AmbienteTest.php` -- padrão de testes de ambiente e processos na suíte Feature.

## Tasks & Acceptance

**Execution:**

- [ ] `scripts/backup.sh` [novo] -- Executar pg_dump em formato customizado sobre snapshot consistente. Associar versões privadas e Drive ao mesmo corte, rejeitar divergência, cifrar em área restrita e conferir hash e catálogo com pg_restore --list antes de promover a cópia. Registrar instante UTC, versão, escopo e referências de chaves -- separar cópia candidata da última íntegra e permitir restauração independente.
- [ ] `README.md` -- documentar pré-requisitos, execução de backup.sh, saída, falhas e retorno seguro sem segredos -- permitir repetição por outro responsável
- [ ] `tests/Feature/BackupConsistenteTest.php` [novo] -- exercitar cada linha da matriz com fixtures sintéticas, caso autorizado e negativa de acesso, sem rede real -- detectar regressões e vazamento em erros.
- [ ] `CHANGELOG.md` -- resumir a capacidade efetivamente entregue -- manter histórico único.

**Acceptance Criteria:**

- **AC-01.** **Given** banco de teste com registros e alterações concorrentes e dependências do escopo identificadas; **When** executar procedimento de backup consistente; **Then** produzir conjunto recuperável com manifesto de data/versão/hash, ponto consistente do banco, arquivos privados/documentos Drive e referências às versões das chaves necessárias à decifragem. Proteger cópias e custódia fora do volume único, sem colocar chave em claro junto ao dump; incluir documentos produzidos cotidianamente, não somente snapshots de migração. Antes do primeiro dado operacional e de cada ampliação de classe, comprovar o conjunto correspondente, sem exigir módulos ainda inexistentes.
- **AC-02.** **Given** backup truncado, processo falha ou disco indisponível; **When** verificar integridade; **Then** marcar falha e não publicar cópia como recuperável; nunca apagar último backup íntegro.
- **AC-03.** **Given** segredo ou PII nos dumps; **When** armazenar/transferir; **Then** aplicar cifra/ACL e excluir segredos dos logs, sem versionar dump em Git.
- **AC-04.** **Given** operador sem autoridade e credenciais inadequadas; **When** tentar backup; **Then** negar acesso e preservar evidência mínima da execução.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/testar.sh` -- suíte Feature verde, incluindo BackupConsistenteTest.
- `./scripts/testar.sh --postgres` -- suíte verde no PostgreSQL de teste isolado, sem tocar a origem.
- `git diff --check` -- saída vazia e código zero.

**Ensaio complementar:** Simular processo interrompido e duas execuções simultâneas. Conferir ausência de PII e chave em saída e logs. Recuperar o candidato em 14.2 antes de admitir dados reais. Registrar resultado sanitizado. Simulações não substituem prova operacional nem homologação de provedor.
