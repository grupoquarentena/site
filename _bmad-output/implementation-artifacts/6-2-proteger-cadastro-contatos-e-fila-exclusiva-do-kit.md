---
title: 'Proteger cadastro, contatos e fila exclusiva do Kit'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O Coordenador Kit vigente precisa consultar e manter os detalhes necessários de cada pendência para tratar o ingresso com sigilo e autoria verificável.

**Approach:** Conferir versão, cifrar observações e contato, restringir busca exata por HMAC normalizado e impedir serialização dos índices. Testar root válido, expirado e sem justificativa, Mesa, moderador e tesouraria.

## Boundaries & Constraints

**Always:** Aplicar os [contratos CL-01–05](../planning-artifacts/epics.md) e a [Story 6.2](../planning-artifacts/epics/epic-06.md#story-6-2). RNF-01/03–06/17, RB-07/17, CA-05/22, UX-DR34/49–52.

**Never:** Sem banco paralelo de contatos; login e vínculo pessoa são pré-existentes. Não inferir identidade pelo Zoom, unir homônimos ou expor PII em grupo, navegador persistente, logs, cache, analytics ou export comum.

**Dependências diretas/capacidades:** 6.1 e controles da 1.6/1.10; 1.12 somente na exceção. **RF principais:** `RF-KIT-003`, `RF-KIT-012`, `RF-KIT-013`, `RF-KIT-014`, `RF-KIT-018`.

**Matriz de cobertura:** RF-KIT-003 AC-01–04, RF-KIT-012 AC-01–04, RF-KIT-013 AC-01–04, RF-KIT-014 AC-01–04, RF-KIT-018 AC-01–04.

- Revalidar pessoa, conta e mandato exclusivo do Coordenador Kit antes do commit e da entrega. Rotina exige autoridade institucional própria. Root somente via 1.12 com elevação pessoal, MFA, motivo, TTL e auditoria reforçada.
- Auditar leitura sensível antes de liberar dados e negar se falhar. Comparar versão atomicamente. Gravar alteração, trilha sem conteúdo privado (autor, ação, origem, recurso, correlação, motivo e instante UTC), evento e intenção aplicáveis na mesma transação. Preservar histórico e NULL distinto de zero.
- HTTP externo só após commit. Revalidar flag, segredo, canal e destino, limitar tentativas e distinguir solicitação, aceite, entrega comprovada, falha e incerteza. Reconciliar resultado incerto sem retry cego.

Parecer CONCERNS aceito. Só 1.1 autorizada. Esta Story continua em backlog e depende de autorização expressa do responsável e dos produtores reais da capacidade.

D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Usar America/Bahia de 00:00 inicial inclusivo a 00:00 exclusivo do dia seguinte ao fim inclusivo, converter a UTC e contar seis meses ou um ano no calendário civil. Política por classe definida, com Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.

Gate: parâmetros 03/06/13 pertinentes e recuperação isolada E14-recuperacao — permanece aberto (aplica-se antes de produção, com prova de custódia, chaves, expurgo e restore antes de dados reais). Usar somente dados sintéticos até a comprovação.

Gate: D7 — permanece aberto (aplica-se antes de habilitar intervenção root). Manter exceção desabilitada até 1.12.

Gate: prova de finalidade, cifra, custódia, expurgo e isolamento entre usuários — permanece aberto (aplica-se antes de dados reais).

Gate: E2-K — permanece aberto (aplica-se antes de implementar a liberação do original misto ou habilitar recepção real). Definir autoridade, percurso protegido, projeção saneada e tratamento de dúvida, revogação e falha de trilha. Manter recepção real desabilitada.

**Integração consumidora de RF-ATENDIMENTO-002 (compõe 6.2 AC-01/04):** quando o atendimento 2.6 já existir e houver decisão procedente relativa ao Kit, o Coordenador vigente vincula alvo permitido ao protocolo no mesmo atendimento, executa a alteração pela Policy Kit com versão esperada e motivo e registra efeito/trilha/correlação e conclusão consistente. Falha/interrupção mantém pendência durável e reconciliação sem repetir alteração; somente efeito comprovado permite concluir a providência. Original/contato/resposta privativos continuam inacessíveis a CG/SG, inclusive listas/exports/diagnóstico; usar o percurso E2-K e a resposta autorizada de 2.6, sem outra caixa. Esse adaptador completa o encaminhamento quando disponível, não bloqueia o cadastro manual anterior nem amplia autoridade técnica.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|--------------|---------------------------|----------------|
| Leitura legítima | Mandato ativo | Detalhe auditado | Ocultar se auditoria falhar |
| Conflito | Versão antiga ou revogação | Anterior intacto | Negar sem ecoar PII |

</frozen-after-approval>

## Code Map

- `app/Http/Middleware/UsuarioAtivo.php`, `app/Models/Usuario.php`, `app/Models/Pessoa.php` -- identidade da fundação em `routes/web.php`. Acrescentar Policy ao controle de atividade.
- `database/migrations/2026_10_20_000002_create_usuarios_table.php` e `database/schema/pgsql-schema.sql` -- vínculo pessoal existente. Confirmar estruturas predecessoras antes de implementar.
- `resources/views/layouts/base.blade.php` e `tests/Feature/AutenticacaoTest.php` -- layout e referência para sessão na suíte Feature.
- `app/Funcionalidades/KitIngresso/ManterKit.php` [novo] -- operação prevista. Os caminhos novos abaixo são propostas de implementação.

## Tasks & Acceptance

**Execution:**

- [ ] `database/migrations/2026_12_30_000002_proteger_dados_kit.php` -- [novo] Implementar adicionar a kits_ingresso atribuido_a FK opcional e observacoes TEXT cifrado. Criar contatos_kit(id PK, kit_id FK, telefone_cipher, telefone_hash CHAR(64), canal, consentimento_em) e enderecos_kit(id PK, kit_id FK, cep_cipher, logradouro_cipher, numero_cipher, complemento_cipher, cidade, uf, atualizado_em). Proteger o endereço integral e usar TEXT para casts cifrados -- garantir integridade no PostgreSQL.
- [ ] `app/Models/ContatoKit.php` -- [novo] Mapear tabela, FKs, casts e campos ocultos -- restringir a projeção de dados.
- [ ] `app/Models/EnderecoKit.php` -- [novo] Mapear tabela, FKs, casts e campos ocultos -- restringir a projeção de dados.
- [ ] `app/Models/KitIngresso.php` -- Atualizar casts e relações da migration -- preservar o contrato anterior.
- [ ] `database/schema/pgsql-schema.sql` -- Executar `./scripts/banco-atualizar.sh` e conferir snapshot -- validar DDL real.
- [ ] `docs/banco/db.md` -- Atualizar catálogo e harmonizar `_bmad-output/planning-artifacts/Arquitetura.md` se a decisão alterar o modelo -- documentar restrições e classificação.
- [ ] `app/Funcionalidades/KitIngresso/ManterKit.php` -- [novo] Conferir versão, cifrar observações e contato, restringir busca exata por HMAC normalizado e impedir serialização dos índices. Testar root válido, expirado e sem justificativa, Mesa, moderador e tesouraria -- cumprir a matriz sem efeitos duplicados.
- [ ] `app/Funcionalidades/KitIngresso/AplicarProvidenciaKit.php` -- [novo] integrar 2.6 quando disponível e testar interrupção entre efeito e conclusão -- isolar a integração da operação principal.
- [ ] `app/Policies/KitIngressoPolicy.php` -- Aplicar viewAny, view e update por recurso, inclusive chamadas diretas -- impedir acesso por herança.
- [ ] `routes/web.php` -- GET e PATCH /admin/kits/{kit} sob auth e usuario.ativo, com CSRF nas mutações e rotas literais antes das dinâmicas -- proteger entradas web.
- [ ] `app/Http/Controllers/ManterKitController.php` -- [novo] Validar entrada, autorizar, chamar domínio e responder sem cache -- evitar exposição em erros e sessão.
- [ ] `resources/views/kit/detalhe.blade.php` -- [novo] Usar layout base e Policy, mostrar estados da matriz e instrução curta -- orientar com foco e erros anunciados.
- [ ] `tests/Feature/ManterKitTest.php` -- [novo] Cobrir cada linha da matriz e os quatro AC com fixtures sintéticas, Coordenador vigente, anônimo, CG/SG, ID trocado, sessão dormente e cache aquecido. Simular falha de auditoria, rollback, replay, fila parada e revogação concorrente em duas conexões PG -- verificar ausência de PII, efeitos parciais e duplicação.

**Acceptance Criteria:**

- **AC-01.** **Given** Coordenador Kit vigente e pendência válida; **When** abrir detalhes ou editar telefone/endereço/observação/responsável; **Then** cifrar PII em repouso e auditar leituras sensíveis e alterações com autor e finalidade.
- **AC-02.** **Given** CG/SG, moderador, Tesoureiro ou usuário inativo sem elevação; **When** pedir listagem/detalhe/API/exportação ou filtrar por telefone; **Then** negar dados e não revelá-los em contagens, caches, mensagens ou logs; menus igualmente restritos.
- **AC-03.** **Given** sessão root pessoal elevada válida e justificada; **When** realizar leitura/mutação excepcional; **Then** registrar identidade, modo elevado, motivo e operação; sem ampliar permissão ordinária da Mesa.
- **AC-04.** **Given** dois editores ou revogação do mandato durante a ação; **When** salvar a mesma pendência; **Then** comparar versão e revalidar mandato no commit, preservando anterior diante de conflito.

## Implementation Notes

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**

- `./scripts/banco-atualizar.sh` -- migration aplicada sem erro e snapshot coerente com o catálogo.
- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e negativas.
- `./scripts/testar.sh --postgres` -- constraints, concorrência e rollback comprovados no banco real.
- `git diff --check` -- saída vazia e código zero.

Ensaiar coluna única, teclado, leitor de tela, contraste AA, movimento reduzido, zoom 200% e 360/375/768/1024/1440 px com servidor leigo. Conferir vazio, carregamento, erro e sucesso pós-commit. Para integrações, comprovar autenticação e limites reais antes do aceite. Mocks não bastam.
