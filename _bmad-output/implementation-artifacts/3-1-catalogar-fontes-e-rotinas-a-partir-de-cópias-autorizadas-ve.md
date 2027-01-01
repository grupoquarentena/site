---
title: 'Catalogar fontes e rotinas a partir de cópias autorizadas verificáveis'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** O inventário histórico não comprova quais rotinas ainda sustentam a operação.

**Approach:** Ler cópias autorizadas e vincular cada item à evidência atual em manifesto reabrível.

## Boundaries & Constraints

**Always:** [Story 3.1](../planning-artifacts/epics/epic-03.md#story-3-1). **Dependência:** BASE, acesso/autorização das fontes e ambiente isolado protegido; não Epic 1. **RF:** RF-AUTOMACOES-001, inventário de RF-MIGRACAO-012. **RNF:** 01/05/12/15/16; **RB:** 05/07/12–14/17/21/23; **CA:** 17/18 preparatórios; **UX:** DR50/52/63.

Parecer CONCERNS aceito. Só 1.1 está autorizada. Esta Story segue em backlog e depende de autorização expressa do responsável. D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Aplicar America/Bahia de 00:00 inclusiva até 00:00 exclusiva do dia seguinte à data final inclusiva, converter a UTC e contar 6 meses/1 ano no calendário civil. D3–D7, continuidade administrativa e E2-K seguem nos respectivos consumidores.

Aplicar CL-02/03 ao registro privado isolado. Persistir alteração e trilha redigida juntas com revisão esperada, ator, ação, origem, entidade, correlação, motivo e instante UTC. Registrar negativas e leituras sensíveis separadamente, negar leitura obrigatoriamente auditada se a trilha falhar. Reutilizar trilha de 1 se disponível sem duplicar autoridade. Minimizar e cifrar dados privados, preservar histórico e distinguir expurgo de exclusão lógica. Política por classe definida para finalidade, acesso, retenção, custódia, chaves, expurgo e backup/restore. Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.

**Never:** Não exigir login, mandato ou Epic 1 concluído. Shell e referência digitada não comprovam autorização. Sem conta fictícia, rede, IA obrigatória, conectores, execução de conteúdo, ETL, carga, fusão, publicação ou desligamento. Não gravar PII em Git, terminal ou logs.

Registrar decisão e evidência na Issue/PR por parte afetada. Ensaios sintéticos isolados independem da homologação operacional.
- Gate: E3-A — permanece aberto (aplica-se antes de implementar a verificação e de ler ou decidir sobre dados reais). Mesa, donos e técnico validam prova externa independente de identidade, aprovador, finalidade, fonte, classe, ação, vigência e revogação. Negar sem prova válida também ao gravar. CG/SG não ganham Kit.
- Gate: E3-F — permanece aberto (aplica-se antes de implementar o parser afetado). Dono e técnico homologam formatos, dialetos, charset e limites de bytes, linhas, célula e profundidade. Sem suporte, registrar lacuna.
- Gate: E3-P — permanece aberto (aplica-se antes de usar dados ou pacotes reais). Donos, Mesa/privacidade e técnico comprovam ACL por classe, isolamento, proteção, backup, restauração e descarte. Até lá, somente fixtures.
- Gate: E3-T — permanece aberto (aplica-se antes de implementar persistência). Técnico e custodiante homologam exclusão mútua, gerações imutáveis, commit atômico e cabeça sob custódia independente. Testar disputa, corrupção, interrupção e recuperação. Sem garantia ou autoria verificada, não confirmar.

Atividade desconhecida bloqueia completude e virada do escopo até classificação humana documentada. Preservar pendência no mapa e pacote. Escopos comprovadamente independentes podem prosseguir conforme seus próprios gates. RF-MIGRACAO-012 continua parcial até o Epic 15, sujeito aos gates M-1–8 e à revalidação de destinos, autoridade, backup/restore, paridade e aceite.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| CSV citado | cabeçalhos iguais | dois índices distintos | localizar largura irregular |
| Rotina inativa | prova atual | preservar para reavaliação | bloquear descarte automático |
| Troca de symlink | saída existente | preservar origem e destino | abortar sem revelar caminho |

</frozen-after-approval>

## Code Map

- `app/Console/Commands/CriarUsuario.php` e `tests/Feature/CriarUsuarioTest.php` -- referências de comando e teste Artisan. Não copiar acesso ao banco.
- `routes/console.php`, `routes/web.php` e `resources/views/admin/inicio.blade.php` -- manter intactos, sem agendamento, rota ou menu.
- `database/migrations/` e `database/schema/pgsql-schema.sql` -- sem alterações, tabelas, colunas, migrations ou Models novos.
- `app/Policies/DiagnosticoLegadoPolicy.php` e `app/Funcionalidades/Integracoes/Legado/RegistroDiagnostico.php` -- [novo] nesta Story para autorização e persistência offline.
- `app/Models/Pessoa.php` e `app/Models/Usuario.php` -- identidade operacional fora da CLI.

Contrato proposto E3-T/H de [Epic 3](../planning-artifacts/epics/epic-03.md). Usar manifesto.json e coleções JSONL UTF-8, IDs locais opacos estáveis, ISO-8601 UTC, SHA-256 dos bytes e serialização canônica versionada dos registros. Hash exige âncora independente e não prova autoria. Em 3.1 tipar produtos posteriores ausentes sem versões fictícias. Exigir mapa versionado em 3.2 e versões efetivas de mapa e regras na análise e entrega conferida. Identificar ausências em pacote parcial.

- **Envelope/manifesto:** `schema_version` (semver), `pacote_id`, `execucao_id`, `revisao` (inteiro positivo), `anterior_hash` (nulo na primeira), `criado_em`, `operador_ref`, `autorizacao_refs[]`, `inventario_versao`, `mapa_versao`, `regras_versao`, `parametros_hash`, `estado` (`parcial`/`diagnostico_conferido`, nunca `migrado`), `artefatos[]` (`id`, `tipo`, `localizador_relativo`, `sha256`, `bytes`, `registros`), `pendencias_ids[]` e `contagens_por_fonte[]`. Referência a prova de autoria/autorização e âncora externa protegida é identificador verificável, não segredo/autodeclaração. Se houver assinatura homologada, registrar método/algoritmo, chave referenciada e resultado de verificação separadamente de hashes; não inventar assinatura agora.
- **Fonte/item inventariado:** `fonte_id`, `item_id`, `classe_acesso`, `origem_ref`, `snapshot_id`, `snapshot_sha256`, `versao_origem`, `exportado_em` (nulo se desconhecido, com pendência), `formato`, `encoding`, `dialeto_csv` (delimitador/aspas/escape/cabeçalho ou nulo), `localizador` (aba/índice/nome de coluna ou regra/rotina/relação), `atividade` (`confirmada_ativa`/`confirmada_inativa`/`desconhecida`/`descontinuacao_proposta`/`descontinuacao_aceita`), `conferido_em`, `evidencia_ref`, `responsavel_ref`, `autorizacao_ref`; para rotina: `gatilho`, `entradas_schema`, `saidas_destinos_refs[]`, `dependencias_refs[]`, `credencial_refs[]` sem valores, `criterio_equivalencia`, `criterio_aceite`. Ausência não vira valor inventado: campo necessário desconhecido gera pendência; inatividade não equivale a descontinuação nem autoriza descarte.
- **Contagens e compatibilidade:** por fonte informar `linhas_lidas`, `linhas_analisadas`, `linhas_com_erro`, `linhas_nao_analisadas`, `achados`, `decisoes`, `pendencias` e cobertura declarada com unidade; não chamar nenhuma linha de importada. Validar partição analisadas/não analisadas e erro como subconjunto explícito, sem somar achados como linhas. Versão major desconhecida é rejeitada; adição minor só se schema declarar campo opcional compatível; campos críticos/enums desconhecidos bloqueiam, nunca são ignorados. 15 deverá validar referências/hash/autoridade/versões e revalidar destinos físicos, bloqueios, backup/paridade/aceite antes de qualquer carga; este pacote não fornece migração nem libera publicação de legado em triagem.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Console/Commands/CatalogarLegado.php` -- [novo] implementar `legado:catalogar` com referências privadas, autorização por ação e resumo sanitizado -- separar entrada CLI do domínio.
- [ ] `app/Policies/DiagnosticoLegadoPolicy.php` -- [novo] receber operador real e prova externa sem exigir User autenticado, verificar escopo na abertura e no commit -- negar por padrão inclusive prova vencida ou adulterada.
- [ ] `app/Funcionalidades/Integracoes/Legado/LeitorSnapshot.php` -- [novo] validar raízes, bytes e dialeto antes de interpretar dados passivos -- preservar índices e localizar falhas.
- [ ] `app/Funcionalidades/Integracoes/Legado/InventarioLegado.php` -- [novo] enumerar itens, dependências e estados de atividade -- reter lacunas e evidência.
- [ ] `app/Funcionalidades/Integracoes/Legado/RegistroDiagnostico.php` -- [novo] validar envelope e publicar geração com trilha e cabeça -- retomar sem misturar execuções.
- [ ] `tests/Feature/CatalogarLegadoTest.php` -- [novo] exercitar via Artisan cada AC com diretórios temporários privados e fixtures sintéticas, testar permissão válida, vencida, revogada e de outra classe -- comprovar isolamento, ausência de SQL, rede e vazamentos.
- [ ] `tests/Feature/CatalogarLegadoCasosLimiteTest.php` -- [novo] testar isoladamente cada linha da matriz, falha de trilha e duas escritas concorrentes -- verificar integridade e negativas.

Cobertura sintética complementar — cobrir todas as famílias de fontes, autorização adulterada, inventário parcial, atividade desconhecida, casos CSV/encoding/limites e ataques a caminhos/saídas de AC-06/07; simular interrupção, duas execuções, escrita/trilha falhando e reabertura íntegra. Verificar filesystem/ACL/backup isolado, ausência de rede/execução e de PII em saídas.

**Acceptance Criteria:**

RF-AUTOMACOES-001 e RF-MIGRACAO-012 em AC-01–07.

**AC-01.** **Given** cópias exportadas autorizadas, operador identificado e autorização verificável por fonte; **When** iniciar diagnóstico offline; **Then** registrar ID da execução, origem/versão/data, SHA-256 dos arquivos, responsável/autorização e localização protegida, sem modificar a fonte; **And** recusar fonte sem autorização/integridade, path fora do escopo e alteração do snapshot após catalogação. Shell isoladamente não prova autorização institucional.

**AC-02.** **Given** inventário atual de Sheets/Forms/Docs/Looker/Apps Script/n8n e demais fontes aplicáveis; **When** catalogar; **Then** listar cada planilha/aba/coluna/fórmula/relacionamento e cada rotina com origem, gatilho, entradas/payload mínimo, saídas/destinos, dependências, referência de credencial sem valor, dono e critério de equivalência/aceite; **And** distinguir atividade confirmada ativa, confirmada inativa, desconhecida e descontinuação proposta/aceita, com evidência e data de conferência, sem inferir atualidade do inventário histórico. Inatividade comprovada pode ser temporária: não significa obsolescência, descarte aceito ou dispensa de investigar aplicabilidade. A classificação de descontinuação exige decisão humana, não apaga item; testar rotina inativa a preservar/reativar futuramente, sem a reativar neste diagnóstico.

**AC-03.** **Given** exportação ausente/parcial ou formato não suportado; **When** catalogar; **Then** identificar a lacuna/erro e impedir selo de inventário completo, mantendo itens conhecidos; **And** scripts/fórmulas/macros/URLs dos arquivos são dados de análise, nunca executados nem consultados automaticamente pela CLI. Credencial literal encontrada é protegida/redigida no diagnóstico, não copiada a logs.

Atividade desconhecida é pendência bloqueante do escopo afetado: testar que item assim classificado não desaparece do mapa/diagnóstico nem permite aceite de completude ou virada por 15 até investigação e classificação humana documentadas. Diagnóstico parcial e cargas de escopos comprovadamente independentes continuam possíveis. Esta condição integra também 3.2 AC-02 e 3.4 AC-04/05, sem alterar os Epics aprovados.

**AC-04.** **Given** duas execuções, interrupção ou falha da persistência do manifesto; **When** retomar; **Then** preservar manifesto confirmado, detectar colisão/versão/hash divergente e não misturar fontes sob a mesma proveniência; **And** saída não afirma conclusão antes de persistência íntegra de inventário/trilha. Guardar evidência mínima autorizada do operador real, sem criar usuario técnico fictício, expor PII no terminal ou gravar no banco operacional.

**AC-05.** **Given** fonte com dados Kit/financeiros/Zoom; **When** definir acesso/gerar resumo da execução; **Then** limitar análise e saída ao operador autorizado àquela classe, com artefatos privados e dados sintéticos nos testes; **And** política por classe, isolamento e backup protegido dos snapshots precedem dados reais, sem versionar exportações no Git.

**AC-06.** **Given** contrato de formatos aceito em E3-F; **When** abrir entradas ou produzir manifesto/resumo; **Then** aceitar somente formatos/versões declarados (inicialmente CSV para dados tabulares e JSON/texto UTF-8 para metadados/exportações analisáveis), validar bytes/encoding/BOM, delimitador explícito vírgula ou ponto e vírgula, aspas/escape e cabeçalho, conservando índice e nome de colunas repetidas; **And** CSV admite campo citado com delimitador/quebra de linha, mas byte inválido, aspas não fechadas, largura irregular, truncamento, tipo/versão inesperado e limites excedidos geram erro localizado e cobertura parcial, nunca conversão silenciosa ou perda de linha. XLS/XLSX/PDF/binário não homologado fica como referência inventariada/pendência, sem parser improvisado nem alegação de inspeção completa.

**AC-07.** **Given** raiz de entrada somente leitura e raiz de saída privada autorizadas; **When** receber caminho de entrada/saída, nome de artefato ou arquivo contendo fórmula, macro, link e segredo literal; **Then** validar caminho canônico e componentes, negar traversal, absoluto fora da raiz, symlink/junction/reparse point que escape do escopo e sobrescrita de fonte/arquivo existente, inclusive troca concorrente de caminho; **And** criar saída de forma exclusiva, revalidar destino e falhar fechada se não houver garantia no filesystem homologado; nunca executar fórmula/macro/script, seguir hyperlink, buscar URL/credencial ou acessar rede. CSV de resumo neutraliza células de fórmula sem alterar snapshot original; erro/stdout/stderr não copiam valor secreto, PII, nome de arquivo sensível ou conteúdo bruto.

## Implementation Notes

- **Comando/serviço:** `legado:catalogar` é a única entrada (sem rota, menu ou tela no `/admin`), delega a `CatalogarLegado` → `InventarioLegado`/`LeitorSnapshot`/`RegistroDiagnostico`; `DiagnosticoLegadoPolicy` implementa o gate E3-A e `TrilhaDiagnostico` mantém a trilha local encadeada. Nenhum Model, migration ou conexão ao banco operacional é usado; o teste registra zero consultas SQL.
- **Prova de autorização externa (E3-A):** registro JSON `versao 1.0.0`, `emissor_ref` (allowlist `LEGADO_EMISSORES_AUTORIZADOS`, vazia = nega), `autorizacoes[]` e `assinatura` HMAC-SHA256 sobre o JSON canônico (chave em `LEGADO_AUTORIZACAO_CHAVE`, ausente = nega tudo). Cada autorização vincula `operador_ref` real, `aprovador_ref` distinto, `finalidade=diagnostico_legado`, `fonte_id`, `classe_acesso`, `acoes`, vigência UTC e `revogada_em`; o registro precisa ser arquivo somente leitura (inclusive proprietário, sem links) fora das raízes de dados. Antes de ler `fontes.json`, exige-se autorização de bootstrap `fontes.json`/classe `metadados`/ação `catalogar`; depois, cada fonte/rotina/classe é autorizada. A verificação (id, hash da prova e hash dos metadados) é refeita sob lock antes do commit; recusas gravam negativa sanitizada em `negativas.jsonl` na custódia separada. `LEGADO_PRODUCAO_HABILITADA=false` por padrão bloqueia uso real (E3-A/F/P/T abertos); os testes ligam explicitamente em ensaio sintético.
- **Entrada sintética/homologável:** raiz somente leitura (sem escrita para grupo/outros) com `fontes.json` descrevendo fontes (`fonte_id`, tipo Sheets/Forms/Docs/Looker/Apps Script/n8n, classe, origem/versão/data, arquivos com formato/encoding/dialeto explícito, fórmulas com expressão/caso de comparação, relacionamentos, atividade com estado/conferência/evidência/responsável) e `rotinas[]` (gatilho, schema de entradas, saídas/destinos, dependências, referências de credencial sem valor, dono, critérios). Cópia não declarada gera pendência bloqueante; ausência de arquivo declarado, formato não homologado (xls/xlsx/pdf/binário) e atividade desconhecida/inatividade não descartam itens e impedem `inventario_completo=true`.
- **Formatos e limites (E3-F):** CSV/JSON/texto UTF-8 com limites versionados em `config/legado.php` (`bytes_arquivo`, `linhas`, `bytes_linha`, `bytes_celula`, `profundidade_json`, `arquivos`). CSV exige delimitador explícito `,` ou `;`, aspas `"`, escape `"` (duplicação RFC 4180; barra invertida é recusada) e cabeçalho declarado; preserva índice e nomes repetidos; campos citados aceitam delimitador/quebra de linha; BOM UTF-8 aceito, UTF-16/bytes inválidos/NUL, aspas não fechadas, largura irregular e limites geram erro localizado, contagens parciais (`lidas = analisadas + não analisadas`) e pendência. JSON precisa ser lista de objetos (objeto de topo = `JSON_NAO_TABULAR`) com limites de linha/célula; texto UTF-8 com limites de bytes/linhas. Células com fórmula são apenas detectadas/redigidas, nunca executadas; fórmulas de célula sem critério bloqueiam completude. Leitura usa handle estável com conferência de inode/tamanho/hash antes e depois.
- **Publicação/cadeia (E3-T/H):** `saida/geracoes/AAAA/manifesto.json` + `inventario.jsonl`, `pendencias.jsonl`, `resumo.csv` (sanitizado, células neutras) e `trilha.jsonl` (cadeia de hashes). Escrita sob `flock` na âncora, geração imutável criada exclusivamente em diretório temporário privado e renomeada só ao final; geração órfã não referenciada pela cabeça (interrupção entre rename e cabeça) é arquivada em `geracoes/.orfas/` sem sobrescrever e a revisão é retomada; a cabeça em `ancora/<pacote_id>.json` guarda revisão, `manifesto_sha256` e `anterior_hash`. Reabrir (`RegistroDiagnostico::abrir`/`verificarCadeia`) valida versão major 1, campos/enums, localizadores relativos sem traversal/symlink, hashes/bytes/registros de todos os artefatos, cadeia `anterior_hash` e trilha; adulteração/colisão insegura preservam a última geração confirmada e não anunciam sucesso. Snapshot alterado com a mesma `versao_origem` após catalogação é recusado (`SNAPSHOT_ALTERADO`); nova execução encadeia revisão com execução própria sem misturar fontes.
- **Defesas (AC-05/06/07):** raízes canônicas absolutas sem symlink/junction (todos os componentes), negação de traversal/absoluto fora da raiz/sobrescrita, saída/âncora privadas 0700 e arquivos 0600; `Redator` remove credenciais literais, tokens, URLs com senha/token, chave privada e PII comum (e-mail, telefone, CPF, CNPJ, CEP) de metadados/trilha/negativas; stdout/stderr só mostram resumo sanitizado (pacote/revisão/estado/contagens), nunca nome de arquivo sensível, valor de célula ou segredo.
- **Limites e gates abertos:** E3-A/F/P/T continuam abertos; a CLI opera em fixtures sintéticas e nega uso real sem prova/custódia homologadas. A política por classe/retenção/backup real permanece com os donos; `RF-MIGRACAO-012` segue parcial até o Epic 15. Redação por padrões não substitui a regra de não colar PII/Kit em campos livres; o resultado é catálogo/manifesto, não carga, fusão, publicação ou desligamento.

## Spec Change Log

- 01/01/2027 — Implementação inicial: formato de inventário local (`fontes.json` + cópias CSV/JSON/texto) e prova de autorização HMAC somente leitura documentados nas Implementation Notes; nenhuma alteração nas partes congeladas da Story/Epic. Decisão de manter `estado=parcial` no catálogo (3.1) com selo separado `inventario_completo` para não antecipar o `diagnostico_conferido` do handoff de 3.4.

## Review Triage Log

- **QA independente — 3 modelos `gemini-web2api-go` (01/01/2027):** carbon FAIL, neon FAIL, hydrogen FAIL. Achados procedentes corrigidos antes da revisão independente:
  - **E3-A antes da leitura (BLOCKER):** `InventarioLegado` agora exige autorização de bootstrap `fontes.json`/classe `metadados`/ação `catalogar` antes de ler o inventário; a prova é revalidada no commit (hash da prova e do arquivo de metadados estável). O registro de autorizações precisa ser somente leitura inclusive para o proprietário (máscara `0222`), sem links em nenhum componente, com emissor em allowlist `LEGADO_EMISSORES_AUTORIZADOS` (vazia = nega) e `LEGADO_PRODUCAO_HABILITADA=false` por padrão (gate E3-A/F/P/T aberto bloqueia uso real; testes sintéticos ligam explicitamente).
  - **Integridade de leitura (MAJOR):** `GuardaCaminhos::lerArquivoEstavel` abre um único handle, confere `dev/ino/tamanho` antes/depois, calcula SHA-256 dos mesmos bytes analisados e relê o hash para detectar alteração concorrente; `fontes.json` usa o hash dos bytes originais e é reconferido no commit (`ARQUIVO_ALTERADO`).
  - **Caminhos (MAJOR):** validação de todos os componentes existentes/inexistentes contra symlink em `validarRaizDestino`/`criarRaizPrivada`, conferindo que o `realpath` criado coincide com o caminho validado; limite total de arquivos da entrada (inclui não declarados) e limite de diretórios.
  - **Parser CSV/JSON (MAJOR):** dialeto aceita somente escape `"` (duplicação RFC 4180); `escape: "\\"` é recusado como `DIALETO_NAO_DECLARADO`. JSON de topo objeto é recusado (`JSON_NAO_TABULAR`); JSON tabular aplica limites de bytes por linha e por célula, além de linhas/profundidade, mantendo partição e cobertura parcial.
  - **Privacidade (MAJOR):** `Redator` agora cobre também e-mail, CPF, CNPJ, telefone brasileiro e CEP em todos os campos livres/metadados/trilha/negativas, além de segredos e URL com credenciais; testes cobrem PII em responsável, fórmula, relacionamento, gatilho e critério.
  - **Custódia/retomada (MAJOR):** geração órfã (interrupção entre rename e cabeça) é movida para `geracoes/.orfas/` preservando conteúdo, sem sobrescrever, e a publicação retoma a revisão; colisão insegura continua recusada. Documentação limita a alegação: custódia separada local, E3-T aberto, produção bloqueada por flag até homologação.
  - **Escopo e classificação (MINOR):** `--fonte` não marca arquivos de fontes declaradas excluídas como não declarados; `descontinuacao_aceita` sem evidência/conferência/responsável permanece com pendência bloqueante; a geração de resumo usa células neutras e saída sanitizada.
  - **Riscos residuais assumidos:** prova HMAC depende de chave/emissor homologados externamente (gate E3-A), custódia independente real e ACL/backup por classe dependem de homologação E3-P/T; o modo produção fica desligado por padrão. `RF-MIGRACAO-012` permanece parcial até o Epic 15.
- **Revisão independente:** pendente nesta rodada (todos os modelos + Herdr Codex GPT-6.3-Astra low) após o commit das correções de QA.

## Verification

**Commands:**
- `./scripts/testar.sh` — 261 testes PASS (2233 assertions), Pint/PHPStan PASS, exit 0 (pós-QA).
- `./scripts/testar.sh --postgres` — pendente para a rodada final.
- `git diff --check` — saída vazia e código zero.
- Evidência dedicada: `CatalogarLegadoTest` (9 testes) e `CatalogarLegadoCasosLimiteTest` (16 testes); 25 novos testes cobrindo autorização/bootstrap/emissor/produção, hash estável/metadados, CSV/JSON/limites, atividade/PII/segredos, seleção de fonte, concorrência, órfã/quarentena, colisão/adulteração, falha de trilha e limite total de arquivos.
