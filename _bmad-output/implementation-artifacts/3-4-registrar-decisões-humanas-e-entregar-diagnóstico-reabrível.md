---
title: 'Registrar decisões humanas e entregar diagnóstico reabrível'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Uma confirmação ambígua pode atingir candidatos que o revisor não selecionou.

**Approach:** Registrar decisões sobre propostas específicas e reconstruir as relações ao reabrir o pacote.

## Boundaries & Constraints

**Always:** [Story 3.4](../planning-artifacts/epics/epic-03.md#story-3-4). **Dependências diretas:** 3.2/3.3. **RF:** RF-MIGRACAO-009; complemento 006/007/008/012. **RNF:** 04/05/12/16; **RB:** 12–14/20/21; **CA:** 09/14/18 preparatórios; **UX:** DR50/52/63.

Parecer CONCERNS aceito. Só 1.1 está autorizada. Esta Story segue em backlog e depende de autorização expressa do responsável. D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Aplicar America/Bahia de 00:00 inclusiva até 00:00 exclusiva do dia seguinte à data final inclusiva, converter a UTC e contar 6 meses/1 ano no calendário civil. D3–D7, continuidade administrativa e E2-K seguem nos respectivos consumidores.

Aplicar CL-02/03 ao registro privado isolado. Persistir alteração e trilha redigida juntas com revisão esperada, ator, ação, origem, entidade, correlação, motivo e instante UTC. Registrar negativas e leituras sensíveis separadamente, negar leitura obrigatoriamente auditada se a trilha falhar. Reutilizar trilha de 1 se disponível sem duplicar autoridade. Minimizar e cifrar dados privados, preservar histórico e distinguir expurgo de exclusão lógica. Política por classe definida para finalidade, acesso, retenção, custódia, chaves, expurgo e backup/restore. Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.

**Never:** Não exigir login, mandato ou Epic 1 concluído. Shell e referência digitada não comprovam autorização. Sem conta fictícia, rede, IA obrigatória, conectores, execução de conteúdo, ETL, carga, fusão, publicação ou desligamento. Não gravar PII em Git, terminal ou logs.

Registrar decisão e evidência na Issue/PR por parte afetada. Ensaios sintéticos isolados independem da homologação operacional.
- Gate: E3-A — permanece aberto (aplica-se antes de implementar a verificação e de ler ou decidir sobre dados reais). Mesa, donos e técnico validam prova externa independente de identidade, aprovador, finalidade, fonte, classe, ação, vigência e revogação. Negar sem prova válida também ao gravar. CG/SG não ganham Kit.
- Gate: E3-P — permanece aberto (aplica-se antes de usar dados ou pacotes reais). Donos, Mesa/privacidade e técnico comprovam ACL por classe, isolamento, proteção, backup, restauração e descarte. Até lá, somente fixtures.
- Gate: E3-T — permanece aberto (aplica-se antes de implementar persistência). Técnico e custodiante homologam exclusão mútua, gerações imutáveis, commit atômico e cabeça sob custódia independente. Testar disputa, corrupção, interrupção e recuperação. Sem garantia ou autoria verificada, não confirmar.
- Gate: E3-N — permanece aberto (aplica-se antes de implementar regras afetadas e da revisão real). Donos, servidores antigos legitimados e Mesa homologam rubrica qualitativa versionada, evidência e autoridade de revisão. Sem prova, adiar e manter separados.
- Gate: E3-H — permanece aberto (aplica-se antes de exportar para entrega). Técnico e responsáveis pela carga e reconciliação validam compatibilidade e reabertura. Sem aceite, diagnóstico parcial e carga bloqueada no escopo.

Atividade desconhecida bloqueia completude e virada do escopo até classificação humana documentada. Preservar pendência no mapa e pacote. Escopos comprovadamente independentes podem prosseguir conforme seus próprios gates. RF-MIGRACAO-012 continua parcial até o Epic 15, sujeito aos gates M-1–8 e à revalidação de destinos, autoridade, backup/restore, paridade e aceite.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Três candidatos | um escolhido | reabrir apenas o vínculo proposto selecionado | negar alvo estranho |
| Mesma chave | mesmo conteúdo | retornar decisão existente | recusar divergência |
| Cabeça adulterada | cadeia local válida | reter último estado íntegro | exigir recuperação autorizada |

</frozen-after-approval>

## Code Map

- `app/Console/Commands/CriarUsuario.php` e `tests/Feature/CriarUsuarioTest.php` -- referências de comando e teste Artisan. Não copiar acesso ao banco.
- `routes/console.php`, `routes/web.php` e `resources/views/admin/inicio.blade.php` -- manter intactos, sem agendamento, rota ou menu.
- `database/migrations/` e `database/schema/pgsql-schema.sql` -- sem alterações, tabelas, colunas, migrations ou Models novos.
- `app/Policies/DiagnosticoLegadoPolicy.php` e `app/Funcionalidades/Integracoes/Legado/RegistroDiagnostico.php` -- reutilizar de 3.1 para autorização e persistência offline.
- `app/Funcionalidades/Integracoes/Legado/MapaLegado.php` e `app/Funcionalidades/Integracoes/Legado/VarreduraLegado.php` -- consumir produtos das predecessoras pelo contrato versionado.

Contrato proposto E3-T/H de [Epic 3](../planning-artifacts/epics/epic-03.md). Usar manifesto.json e coleções JSONL UTF-8, IDs locais opacos estáveis, ISO-8601 UTC, SHA-256 dos bytes e serialização canônica versionada dos registros. Hash exige âncora independente e não prova autoria. Em 3.1 tipar produtos posteriores ausentes sem versões fictícias. Exigir mapa versionado em 3.2 e versões efetivas de mapa e regras na análise e entrega conferida. Identificar ausências em pacote parcial.

- **Envelope/manifesto:** `schema_version` (semver), `pacote_id`, `execucao_id`, `revisao` (inteiro positivo), `anterior_hash` (nulo na primeira), `criado_em`, `operador_ref`, `autorizacao_refs[]`, `inventario_versao`, `mapa_versao`, `regras_versao`, `parametros_hash`, `estado` (`parcial`/`diagnostico_conferido`, nunca `migrado`), `artefatos[]` (`id`, `tipo`, `localizador_relativo`, `sha256`, `bytes`, `registros`), `pendencias_ids[]` e `contagens_por_fonte[]`. Referência a prova de autoria/autorização e âncora externa protegida é identificador verificável, não segredo/autodeclaração. Se houver assinatura homologada, registrar método/algoritmo, chave referenciada e resultado de verificação separadamente de hashes; não inventar assinatura agora.
- **Decisão/cadeia:** `decisao_id`, `chave_idempotencia`, `achado_id`, `proposta_ref`, `candidatos_selecionados_refs[]`, `sequencia`, `anterior_hash`, `versao_esperada`, `decisao` (`confirmar`/`rejeitar`/`manter_distinto`/`adiar`), `autor_ref`, `autorizacao_ref`, `ocorrido_em`, `motivo`, `evidencia_refs[]`, `snapshot_sha256`, `mapa_versao`, `regras_versao`, `substitui_decisao_id` (nulo se inicial), `registro_hash`; a proposta e conjunto selecionado são estáveis, pertencem ao achado/versionamento indicado e tornam inequívoca a correspondência decidida, sem confirmar todos os candidatos implicitamente. Corrigir decisão adiciona sucessor, nunca sobrescreve histórico. Pendência tem `pendencia_id`, `item_refs[]`, `motivo`, `escopo_bloqueado`, `estado`, `evidencia_ref`.
- **Contagens e compatibilidade:** por fonte informar `linhas_lidas`, `linhas_analisadas`, `linhas_com_erro`, `linhas_nao_analisadas`, `achados`, `decisoes`, `pendencias` e cobertura declarada com unidade; não chamar nenhuma linha de importada. Validar partição analisadas/não analisadas e erro como subconjunto explícito, sem somar achados como linhas. Versão major desconhecida é rejeitada; adição minor só se schema declarar campo opcional compatível; campos críticos/enums desconhecidos bloqueiam, nunca são ignorados. 15 deverá validar referências/hash/autoridade/versões e revalidar destinos físicos, bloqueios, backup/paridade/aceite antes de qualquer carga; este pacote não fornece migração nem libera publicação de legado em triagem.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Console/Commands/RevisarLegado.php` -- [novo] implementar `legado:revisar` com referências privadas, autorização por ação e resumo sanitizado -- separar entrada CLI do domínio.
- [ ] `app/Funcionalidades/Integracoes/Legado/DecisaoLegado.php` -- [novo] validar alvo, autorização, evidência e idempotência antes do commit -- preservar sucessão de decisões.
- [ ] `app/Funcionalidades/Integracoes/Legado/PacoteDiagnostico.php` -- [novo] exportar e reabrir manifesto e coleções de 3.1–3.4, validando referências e totais -- detectar adulteração e identificar bloqueios.
- [ ] `tests/Feature/RevisarLegadoTest.php` -- [novo] exercitar via Artisan cada AC com diretórios temporários privados e fixtures sintéticas, testar permissão válida, vencida, revogada e de outra classe -- comprovar isolamento, ausência de SQL, rede e vazamentos.
- [ ] `tests/Feature/RevisarLegadoCasosLimiteTest.php` -- [novo] testar isoladamente cada linha da matriz, falha de trilha e duas escritas concorrentes -- verificar integridade e negativas.

Cobertura sintética complementar — exercitar quatro decisões com motivo/evidência e matriz de revisores por fonte, negativa sem autoridade, correção/adiamento, autorização vencida na gravação, disputas/replay/falha atômica/cadeia corrompida e referência externa adulterada. Round-trip de fixture JSON/JSONL, campos ausentes/versões incompatíveis, pendências por lote, reconstrução de relações e conteúdo determinístico; não confundir resumo diagnóstico com relatório de importação RF-MIGRACAO-010/paridade RF-MIGRACAO-011.

**Acceptance Criteria:**

RF-MIGRACAO-009 em AC-01–07, RF-MIGRACAO-006 em AC-04/07, RF-MIGRACAO-008 em AC-01/02, RF-MIGRACAO-012 em AC-04–07 e complemento RF-MIGRACAO-007 pelos achados.

**AC-01.** **Given** achado pendente e revisor identificado com autorização verificável à fonte/classe; **When** conferir candidatos/contexto e decidir `confirmar` sugestão de vínculo/mesclagem, `rejeitar` sugestão, `manter_distinto` ou `adiar`; **Then** registrar decisão/autor/instante/motivo/evidência mínima e origem/hash/linha/versões, distinguindo rejeição de uma sugestão de prova de identidade distinta; **And** adiar mantém pendência, confirmar só aprova proposta diagnóstica e nunca executa merge nem grava banco operacional. Corrigir mapa gera revisão de 3.2 e reanálise, não decisão que sobrescreva a origem. Autoridade e procedimento de revisão de servidores antigos/parâmetros 05/09 são homologados antes da revisão real, sem identidade ou quórum inventados.

**AC-02.** **Given** conflito sem prova suficiente, decisão sem motivo/autor autorizado ou sugestão de IA; **When** tentar marcar resolvido; **Then** recusar resolução ilegítima e preservar ambiguidade; **And** diagnóstico distingue sugestão de confirmação humana, sem promover confiança algorítmica a autorização.

**AC-03.** **Given** decisões simultâneas divergentes, mudança de mapa/snapshot ou revisão posterior; **When** salvar/reabrir; **Then** rejeitar versão obsoleta, preservar cadeia imutável de decisões e invalidar explicitamente decisão incompatível, exigindo nova conferência; **And** falha de gravação/trilha não perde decisão anterior nem anuncia confirmação inexistente.

**AC-04.** **Given** diagnóstico finalizado ou parcial; **When** entregar pacote protegido ao responsável pela carga; **Then** incluir manifesto/hashes, mapa versionado, achados/decisões e contagens por fonte/linha, pendências e destinos/descarte aceitos ou propostos, com resumo sanitizado separado; **And** reabrir o pacote reproduz as mesmas relações e identifica adulteração. Testar formato aberto com fixture, sem expor PII em Git/relatório comum.

**AC-05.** **Given** destino ainda inexistente ou conflito pendente; **When** avaliar diagnóstico; **Then** permitir seu uso preparatório e listar bloqueios do lote correspondente sem afirmar importação/paridade/aprovação para virada; **And** RF-MIGRACAO-012 permanece composto/parcial até migração efetiva de todas fontes aplicáveis no Epic 15, com backup/restore/aceite antes de desligar qualquer legado.

**AC-06.** **Given** pacote e cadeia de decisões confirmados; **When** reabrir, repetir decisão, salvar concorrente ou detectar truncamento/corrupção/reordenação de registro; **Then** conferir sequência/hash anterior/versão esperada e hash de cada artefato, rejeitar disputa ou cadeia inválida sem repará-la automaticamente, preservar último estado íntegro e exigir recuperação autorizada; **And** repetição idêntica da chave de decisão é idempotente, repetição divergente é conflito, retificação cria evento sucessor com referência ao anterior e só informa sucesso após decisão/trilha/cabeça persistidas atomicamente no armazenamento isolado homologado. Hash/cadeia detectam alteração frente à referência confiável, não provam autoria nem impedem reescrita por quem controla todos os arquivos.

**AC-07.** **Given** contrato mínimo E3-H e pacote íntegro de exemplo sintético; **When** exportar/reabrir para handoff ao Epic 15; **Then** validar campos obrigatórios, tipos, referências, versões compatíveis, totais e hashes definidos abaixo, preservando itens pendentes e classificações desconhecidas; **And** negar pacote incompleto, major version não suportada, referência órfã ou hash divergente sem convertê-lo silenciosamente, produzir resumo sanitizado separado e não produzir SQL, migration, ETL, comando de carga ou declaração de importação efetiva. No round-trip com vários candidatos por achado, reconstruir exatamente a proposta/conjunto selecionado da decisão; rejeitar candidato estranho ou confirmação sem alvo inequívoco, sem estender decisão aos demais.

## Implementation Notes

- **CLI:** `legado:revisar` (`--saida --ancora --pacote --pacote-sha256 --autorizacoes --operador --revisao-esperada --achado --decisao --motivo --evidencia* --candidato* --chave --substitui`) grava decisões humanas em nova geração imutável do pacote; autorização E3-A `revisar` vinculada ao manifesto e revalidada sob lock; negativa registrada.
- **`DecisaoLegado`:** valida achado na análise, alvo selecionado dentro dos localizadores do achado (recusa alvo estranho), motivo/evidência obrigatórios, decisões `confirmar|rejeitar|manter_distinto|adiar`, `confirmar` apenas aprova diagnóstico sem merge/banco; cadeia com `sequencia`, `anterior_hash`, `registro_hash`, `chave_idempotencia` (repetição idêntica idempotente, divergente conflita), retificação por `substitui_decisao_id`, estado final `diagnostico_conferido` somente com mapa completo e todos os achados decididos (adiar mantém parcial).
- **`PacoteDiagnostico`:** reabre manifesto/artefatos/decisões pela custódia 3.1, valida a cadeia e reconstrói relações propostas selecionadas por achado; `exportar` exige autorização `entregar`, destino externo privado, grava manifesto + artefatos + `resumo.json` sanitizado em formato aberto, sem PII/segredos.
- **Limites:** gates E3-A/P/T/N/H seguem abertos; somente fixtures sintéticas; sem banco/rede/migrations/rotas/admin.

## Verification

**Commands:**
- `./scripts/testar.sh` — 287 testes PASS (2442 assertions); Pint/PHPStan PASS.
- `./scripts/testar.sh --postgres` — 287 testes PASS nos dois esquemas (CI).
- `git diff --check` — saída vazia e código zero.
- Evidência dedicada: `RevisarLegadoTest` (1 fluxo completo com idempotência, alvo estranho, exportação/reabertura sem PII, SQL zero) e `RevisarLegadoCasosLimiteTest` (negativa sem autoridade e cadeia corrompida/reordenada).

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e acessos negados.
- `./scripts/testar.sh --postgres` -- suíte verde no ambiente PostgreSQL, sem consultas operacionais pelo diagnóstico.
- `git diff --check` -- saída vazia e código zero.
