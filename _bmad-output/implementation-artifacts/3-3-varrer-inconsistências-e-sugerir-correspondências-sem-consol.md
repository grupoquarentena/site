---
title: 'Varrer inconsistências e sugerir correspondências sem consolidar identidades'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Inconsistências e homônimos podem induzir consolidações erradas.

**Approach:** Varrer cópias localmente e produzir achados reproduzíveis com candidatos explicáveis.

## Boundaries & Constraints

**Always:** [Story 3.3](../planning-artifacts/epics/epic-03.md#story-3-3). **Dependências diretas:** 3.1/3.2. **RF:** RF-MIGRACAO-007/008. **RNF:** 05/12/15/16; **RB:** 05/07/13/14/20/21; **CA:** 09/18 preparatórios; **UX:** DR50/52/63.

Parecer CONCERNS aceito. Só 1.1 está autorizada. Esta Story segue em backlog e depende de autorização expressa do responsável. D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Aplicar America/Bahia de 00:00 inclusiva até 00:00 exclusiva do dia seguinte à data final inclusiva, converter a UTC e contar 6 meses/1 ano no calendário civil. D3–D7, continuidade administrativa e E2-K seguem nos respectivos consumidores.

Aplicar CL-02/03 ao registro privado isolado. Persistir alteração e trilha redigida juntas com revisão esperada, ator, ação, origem, entidade, correlação, motivo e instante UTC. Registrar negativas e leituras sensíveis separadamente, negar leitura obrigatoriamente auditada se a trilha falhar. Reutilizar trilha de 1 se disponível sem duplicar autoridade. Minimizar e cifrar dados privados, preservar histórico e distinguir expurgo de exclusão lógica. Política por classe definida para finalidade, acesso, retenção, custódia, chaves, expurgo e backup/restore. Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.

**Never:** Não exigir login, mandato ou Epic 1 concluído. Shell e referência digitada não comprovam autorização. Sem conta fictícia, rede, IA obrigatória, conectores, execução de conteúdo, ETL, carga, fusão, publicação ou desligamento. Não gravar PII em Git, terminal ou logs.

Registrar decisão e evidência na Issue/PR por parte afetada. Ensaios sintéticos isolados independem da homologação operacional.
- Gate: E3-A — permanece aberto (aplica-se antes de implementar a verificação e de ler ou decidir sobre dados reais). Mesa, donos e técnico validam prova externa independente de identidade, aprovador, finalidade, fonte, classe, ação, vigência e revogação. Negar sem prova válida também ao gravar. CG/SG não ganham Kit.
- Gate: E3-F — permanece aberto (aplica-se antes de implementar o parser afetado). Consumir o leitor de 3.1 sem ampliar formatos. Dono e técnico homologam formatos, dialetos, charset e limites de bytes, linhas, célula e profundidade. Sem suporte, registrar lacuna.
- Gate: E3-P — permanece aberto (aplica-se antes de usar dados ou pacotes reais). Donos, Mesa/privacidade e técnico comprovam ACL por classe, isolamento, proteção, backup, restauração e descarte. Até lá, somente fixtures.
- Gate: E3-T — permanece aberto (aplica-se antes de implementar persistência). Técnico e custodiante homologam exclusão mútua, gerações imutáveis, commit atômico e cabeça sob custódia independente. Testar disputa, corrupção, interrupção e recuperação. Sem garantia ou autoria verificada, não confirmar.
- Gate: E3-N — permanece aberto (aplica-se antes de implementar regras afetadas e da revisão real). Donos, servidores antigos legitimados e Mesa homologam rubrica qualitativa versionada, evidência e autoridade de revisão. Sem prova, adiar e manter separados.

Atividade desconhecida bloqueia completude e virada do escopo até classificação humana documentada. Preservar pendência no mapa e pacote. Escopos comprovadamente independentes podem prosseguir conforme seus próprios gates. RF-MIGRACAO-012 continua parcial até o Epic 15, sujeito aos gates M-1–8 e à revalidação de destinos, autoridade, backup/restore, paridade e aceite.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Homônimos | telefone comum | sugestão pendente | impedir vínculo |
| Telefone vedado | sem escopo | indicar indisponibilidade | omitir até a existência |
| Replay | ordem invertida | mesmo conteúdo | invalidar se mudar regra |

</frozen-after-approval>

## Code Map

- `app/Console/Commands/CriarUsuario.php` e `tests/Feature/CriarUsuarioTest.php` -- referências de comando e teste Artisan. Não copiar acesso ao banco.
- `routes/console.php`, `routes/web.php` e `resources/views/admin/inicio.blade.php` -- manter intactos, sem agendamento, rota ou menu.
- `database/migrations/` e `database/schema/pgsql-schema.sql` -- sem alterações, tabelas, colunas, migrations ou Models novos.
- `app/Policies/DiagnosticoLegadoPolicy.php` e `app/Funcionalidades/Integracoes/Legado/RegistroDiagnostico.php` -- reutilizar de 3.1 para autorização e persistência offline.
- `app/Funcionalidades/Integracoes/Legado/InventarioLegado.php` e `app/Funcionalidades/Integracoes/Legado/MapaLegado.php` -- consumir produtos das predecessoras pelo contrato versionado.

Contrato proposto E3-T/H de [Epic 3](../planning-artifacts/epics/epic-03.md). Usar manifesto.json e coleções JSONL UTF-8, IDs locais opacos estáveis, ISO-8601 UTC, SHA-256 dos bytes e serialização canônica versionada dos registros. Hash exige âncora independente e não prova autoria. Em 3.1 tipar produtos posteriores ausentes sem versões fictícias. Exigir mapa versionado em 3.2 e versões efetivas de mapa e regras na análise e entrega conferida. Identificar ausências em pacote parcial.

- **Achado/candidato:** `achado_id`, `fonte_id`, `snapshot_sha256`, `localizadores_origem[]` (linha lógica CSV e campo/índice; intervalo físico quando aplicável), `mapa_versao`, `regras_versao`, `parametros_hash`, `regra_id`, `severidade`, `categoria`, `candidato_refs[]`, `atributos_permitidos_comparados[]`, `razoes`, `confianca_qualitativa`, `estado`, `pendencia_id`. Detalhes autorizados ficam restritos à classe; resumo só referências opacas/totais, sem telefone/nome/segredo ou hash simples de telefone.
- **Contagens e compatibilidade:** por fonte informar `linhas_lidas`, `linhas_analisadas`, `linhas_com_erro`, `linhas_nao_analisadas`, `achados`, `decisoes`, `pendencias` e cobertura declarada com unidade; não chamar nenhuma linha de importada. Validar partição analisadas/não analisadas e erro como subconjunto explícito, sem somar achados como linhas. Versão major desconhecida é rejeitada; adição minor só se schema declarar campo opcional compatível; campos críticos/enums desconhecidos bloqueiam, nunca são ignorados. 15 deverá validar referências/hash/autoridade/versões e revalidar destinos físicos, bloqueios, backup/paridade/aceite antes de qualquer carga; este pacote não fornece migração nem libera publicação de legado em triagem.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Console/Commands/AnalisarLegado.php` -- [novo] implementar `legado:analisar` com referências privadas, autorização por ação e resumo sanitizado -- separar entrada CLI do domínio.
- [ ] `app/Funcionalidades/Integracoes/Legado/VarreduraLegado.php` -- [novo] correlacionar linhas e regras, contabilizar cobertura e ordenar achados por referências estáveis -- permitir retomada sem duplicação.
- [ ] `app/Funcionalidades/Integracoes/Legado/CorrespondenciaLegado.php` -- [novo] filtrar atributos autorizados antes de normalizar e ordenar candidatos -- explicar ambiguidades sem cruzamento indevido.
- [ ] `tests/Feature/AnalisarLegadoTest.php` -- [novo] exercitar via Artisan cada AC com diretórios temporários privados e fixtures sintéticas, testar permissão válida, vencida, revogada e de outra classe -- comprovar isolamento, ausência de SQL, rede e vazamentos.
- [ ] `tests/Feature/AnalisarLegadoCasosLimiteTest.php` -- [novo] testar isoladamente cada linha da matriz, falha de trilha e duas escritas concorrentes -- verificar integridade e negativas.

Cobertura sintética complementar — fixtures de NFKC, espaços Unicode, caixa/acentos, homônimos, telefone autorizado/negado/compartilhado, datas/valores quebrados, colunas inesperadas, códigos/IDs inconsistentes, erro de fórmula/referência e relações faltantes. Conferir divergências entre total declarado e detalhes sem somá-los novamente, corrigir automaticamente ou executar fórmulas/scripts legados; isso é diagnóstico, não paridade integral de 15. Comparar dois resultados pelos mesmos hashes de snapshot/mapa/regras/parametrização, inclusive retomada e ordem de leitura diferente; tempos/IDs de tentativa ficam fora do conteúdo determinístico. Mudança de regras cria nova análise e exige revalidação, sem reutilizar confirmação anterior silenciosamente.

**Acceptance Criteria:**

RF-MIGRACAO-007 em AC-01/04/05/06 e RF-MIGRACAO-008 em AC-02/03/06.

**AC-01.** **Given** snapshot íntegro e mapa versionado; **When** executar varredura; **Then** apontar linhas/campos de datas ausentes/inválidas, campos quebrados, relações inconsistentes, valores/contagens inválidos, duplicidades e conflitos; **And** classificar erro/aviso/ambiguidade com origem/hash/linha/regra, sem preencher ausências como zero ou alterar o original.

**AC-02.** **Given** variações de apelido/nome/acento/caixa/espaços e telefone autorizado disponível; **When** buscar possíveis correspondências; **Then** sugerir candidatos e explicar os atributos comparados usando normalização NFKC/trim/espaços/casefold e chave auxiliar de acento quando usada; **And** telefone só é comparado no escopo legitimado, nunca exibido integralmente no resumo comum nem usado como PK/unicidade de identidade. Mesmo nome/telefone não confirma a mesma pessoa.

**AC-03.** **Given** homônimos distintos ou grafia idêntica sem evidência suficiente; **When** gerar sugestões; **Then** manter registros separados com estado pendente e texto nominal original; **And** nenhuma sugestão/IA funde, apaga, vincula pessoa/conta ou publica registro, incluindo correspondência cruzada entre ficha/ingresso/serviço ainda não confirmada.

**AC-04.** **Given** erro parcial, interrupção ou replay da mesma execução/mapa; **When** retomar análise; **Then** retomar deterministicamente sem duplicar achados confirmados nem omitir pendências, registrando totais lidos/analisados/com erro e cobertura; **And** mudança de snapshot/mapa invalida resultados incompatíveis explicitamente, sem selo de migração pronta.

**AC-05.** **Given** operador não autorizado à classe ou tentativa de saída em log/pasta pública; **When** consultar detalhe/exportar diagnóstico; **Then** negar/redigir a informação e registrar tentativa mínima protegida, sem PII/segredos em stdout/stderr; **And** saída detalhada restrita mantém correlação suficiente para revisão e não concede acesso operacional futuro a Kit/tesouraria.

**AC-06.** **Given** candidatos de nomes semelhantes, homônimos, telefone compartilhado/ausente e política E3-N; **When** ordenar sugestões; **Then** apresentar regra/versão, atributos permitidos concordantes/divergentes/ausentes e confiança qualitativa explicável segundo rubrica homologada, sem percentual/probabilidade inventada; **And** ausência de telefone ou de permissão de uso não o infere nem amplia acesso, e igualdade de telefone/nome não resolve identidade. Proibir comparação cruzada fora da autorização por fonte/finalidade; sem autorização específica, excluir o atributo e explicar apenas sua indisponibilidade, sem revelar valor ou existência privada.

## Implementation Notes

- **CLI:** `legado:analisar` (`--saida --ancora --pacote --entrada --pacote-sha256 --autorizacoes --operador --revisao-esperada`) lê o pacote (3.1+3.2) e as cópias autorizadas offline; autorização E3-A ação `analisar` para bootstrap `fontes.json|metadados` e cada fonte/classe do mapa, vinculada ao `pacote_sha256`; revalidação sob lock; negativa registrada.
- **`VarreduraLegado`:** exige mapa versionado e inventário; lê CSV com os metadados do inventário (dialeto/limite), valida obrigatoriedade/tipo data/decimal/inteiro/booleano, relação incompleta, fórmula sem expressão/critério, linha duplicada e homônimos; achados determinísticos (`ACH-*`, `PEN-*`, ordenados por id) com origem/hash/linha/campo/índice, mapa/regras/parâmetros; nova geração imutável com `analise.jsonl` e contagens por fonte; replay idêntico reproduz o mesmo artefato; revisão obsoleta/hash divergente recusados.
- **`CorrespondenciaLegado`:** NFKC/trim/espaços/casefold, chave sem acento, telefone normalizado só quando atributo permitido, candidatos com refs opacas, atributos comparados, razões e confiança qualitativa `baixa`, estado `pendente`; nenhum telefone/nome integral no resumo; sem fusão/vínculo/publicação.
- **Limites:** somente fixtures sintéticas; gates E3-A/F/P/T/N/H seguem abertos; sem banco, rede, migrations, rotas ou admin.

## Verification

**Commands:**
- `./scripts/testar.sh` — 284 testes PASS (2406 assertions); Pint/PHPStan PASS.
- `./scripts/testar.sh --postgres` — 284 testes PASS nos dois esquemas (CI).
- `git diff --check` — saída vazia e código zero.
- Evidência dedicada: `AnalisarLegadoTest` (2) e `AnalisarLegadoCasosLimiteTest` (2), cobrindo achados, determinismo, negativa, ausência de mapa e correspondência sem PII.

## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- suíte Feature verde, incluindo matriz e acessos negados.
- `./scripts/testar.sh --postgres` -- suíte verde no ambiente PostgreSQL, sem consultas operacionais pelo diagnóstico.
- `git diff --check` -- saída vazia e código zero.
