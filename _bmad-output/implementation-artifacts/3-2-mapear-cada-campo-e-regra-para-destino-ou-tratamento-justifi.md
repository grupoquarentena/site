---
title: 'Mapear cada campo e regra para destino ou tratamento justificado'
type: 'feature'
created: '2026-12-30'
status: 'ready-for-dev'
route: 'dispatch'
review_loop_iteration: 0
context: []
---

<frozen-after-approval reason="human-owned intent — do not modify unless human renegotiates">

## Intent

**Problem:** Sem destino ou justificativa por item, uma carga pode perder regras e relações.

**Approach:** Editar e conferir revisões declarativas contra o hash do inventário.

## Boundaries & Constraints

**Always:** [Story 3.2](../planning-artifacts/epics/epic-03.md#story-3-2). **Dependência direta:** 3.1. **RF:** RF-MIGRACAO-006/012. **RNF:** 05/12/16; **RB:** 07/12/13/20; **CA:** 18 preparatório; **UX:** DR50/52/63.

Parecer CONCERNS aceito. Só 1.1 está autorizada. Esta Story segue em backlog e depende de autorização expressa do responsável. D1 (prova independente e identidade da instalação) e D2 (datas civis), cada um decidido em 30/12/2026 (Issue #36). Aplicar America/Bahia de 00:00 inclusiva até 00:00 exclusiva do dia seguinte à data final inclusiva, converter a UTC e contar 6 meses/1 ano no calendário civil. D3–D7, continuidade administrativa e E2-K seguem nos respectivos consumidores.

Aplicar CL-02/03 ao registro privado isolado. Persistir alteração e trilha redigida juntas com revisão esperada, ator, ação, origem, entidade, correlação, motivo e instante UTC. Registrar negativas e leituras sensíveis separadamente, negar leitura obrigatoriamente auditada se a trilha falhar. Reutilizar trilha de 1 se disponível sem duplicar autoridade. Minimizar e cifrar dados privados, preservar histórico e distinguir expurgo de exclusão lógica. Política por classe definida para finalidade, acesso, retenção, custódia, chaves, expurgo e backup/restore. Zoom 365 dias configuráveis por CG/SG, logs 90 dias e backups 30 dias iniciais sujeitos a homologação operacional.

**Never:** Não exigir login, mandato ou Epic 1 concluído. Shell e referência digitada não comprovam autorização. Sem conta fictícia, rede, IA obrigatória, conectores, execução de conteúdo, ETL, carga, fusão, publicação ou desligamento. Não gravar PII em Git, terminal ou logs.

Registrar decisão e evidência na Issue/PR por parte afetada. Ensaios sintéticos isolados independem da homologação operacional.
- Gate: E3-A — permanece aberto (aplica-se antes de implementar a verificação e de ler ou decidir sobre dados reais). Mesa, donos e técnico validam prova externa independente de identidade, aprovador, finalidade, fonte, classe, ação, vigência e revogação. Negar sem prova válida também ao gravar. CG/SG não ganham Kit.
- Gate: E3-F — permanece aberto (aplica-se antes de implementar o parser afetado). Consumir o leitor de 3.1 sem ampliar formatos. Dono e técnico homologam formatos, dialetos, charset e limites de bytes, linhas, célula e profundidade. Sem suporte, registrar lacuna.
- Gate: E3-P — permanece aberto (aplica-se antes de usar dados ou pacotes reais). Donos, Mesa/privacidade e técnico comprovam ACL por classe, isolamento, proteção, backup, restauração e descarte. Até lá, somente fixtures.
- Gate: E3-T — permanece aberto (aplica-se antes de implementar persistência). Técnico e custodiante homologam exclusão mútua, gerações imutáveis, commit atômico e cabeça sob custódia independente. Testar disputa, corrupção, interrupção e recuperação. Sem garantia ou autoria verificada, não confirmar.
- Gate: E3-H — permanece aberto (aplica-se antes de exportar para entrega). Técnico e responsáveis pela carga e reconciliação validam compatibilidade e reabertura. Sem aceite, diagnóstico parcial e carga bloqueada no escopo.

Atividade desconhecida bloqueia completude e virada do escopo até classificação humana documentada. Preservar pendência no mapa e pacote. Escopos comprovadamente independentes podem prosseguir conforme seus próprios gates. RF-MIGRACAO-012 continua parcial até o Epic 15, sujeito aos gates M-1–8 e à revalidação de destinos, autoridade, backup/restore, paridade e aceite.

## I/O & Edge-Case Matrix

| Scenario | Input / State | Expected Output / Behavior | Error Handling |
|----------|---------------|----------------------------|----------------|
| Colunas homônimas | índices distintos | mapear cada origem | bloquear omissão |
| Destino proposto | sem tabela | preservar proposta | impedir homologação implícita |
| Versão antiga | edição simultânea | reter revisão vencedora | recusar sobrescrita |

</frozen-after-approval>

## Code Map

- `app/Console/Commands/CriarUsuario.php` e `tests/Feature/CriarUsuarioTest.php` -- referências de comando e teste Artisan. Não copiar acesso ao banco.
- `routes/console.php`, `routes/web.php` e `resources/views/admin/inicio.blade.php` -- manter intactos, sem agendamento, rota ou menu.
- `database/migrations/` e `database/schema/pgsql-schema.sql` -- sem alterações, tabelas, colunas, migrations ou Models novos.
- `app/Policies/DiagnosticoLegadoPolicy.php` e `app/Funcionalidades/Integracoes/Legado/RegistroDiagnostico.php` -- reutilizar de 3.1 para autorização e persistência offline.
- `app/Funcionalidades/Integracoes/Legado/InventarioLegado.php` -- consumir produtos das predecessoras pelo contrato versionado.

Contrato proposto E3-T/H de [Epic 3](../planning-artifacts/epics/epic-03.md). Usar manifesto.json e coleções JSONL UTF-8, IDs locais opacos estáveis, ISO-8601 UTC, SHA-256 dos bytes e serialização canônica versionada dos registros. Hash exige âncora independente e não prova autoria. Em 3.1 tipar produtos posteriores ausentes sem versões fictícias. Exigir mapa versionado em 3.2 e versões efetivas de mapa e regras na análise e entrega conferida. Identificar ausências em pacote parcial.

- **Mapa:** `mapa_id`, `versao`, `item_origem_ids[]`, `tipo`, `nulidade`, `unidade`, `fuso`, `destinos_logicos[]`, `destino_status` (`proposto`/`homologado`/`sem_destino`), `transformacao_regra_id`, `transformacao_versao`, `parametros`, `referencia_normativa`, `tratamento` (`mapear`/`descarte_proposto`/`descarte_aceito`/`pendente`), `justificativa`, `aceite_ref`, `caso_sintetico_ref`; campos condicionais nulos somente com regra explícita, não perda silenciosa.
- **Contagens e compatibilidade:** por fonte informar `linhas_lidas`, `linhas_analisadas`, `linhas_com_erro`, `linhas_nao_analisadas`, `achados`, `decisoes`, `pendencias` e cobertura declarada com unidade; não chamar nenhuma linha de importada. Validar partição analisadas/não analisadas e erro como subconjunto explícito, sem somar achados como linhas. Versão major desconhecida é rejeitada; adição minor só se schema declarar campo opcional compatível; campos críticos/enums desconhecidos bloqueiam, nunca são ignorados. 15 deverá validar referências/hash/autoridade/versões e revalidar destinos físicos, bloqueios, backup/paridade/aceite antes de qualquer carga; este pacote não fornece migração nem libera publicação de legado em triagem.

## Tasks & Acceptance

**Execution:**
- [ ] `app/Console/Commands/MapearLegado.php` -- [novo] implementar `legado:mapear` com referências privadas, autorização por ação e resumo sanitizado -- separar entrada CLI do domínio.
- [ ] `app/Funcionalidades/Integracoes/Legado/MapaLegado.php` -- [novo] confrontar IDs e índices com inventário, validar cobertura e salvar por revisão esperada -- rastrear relações múltiplas e aceites.
- [ ] `app/Funcionalidades/Integracoes/Legado/TransformacaoDeclarativa.php` -- [novo] validar somente regras catalogadas, tipos e exemplos -- impedir execução livre.
- [ ] `tests/Feature/MapearLegadoTest.php` -- [novo] exercitar via Artisan cada AC com diretórios temporários privados e fixtures sintéticas, testar permissão válida, vencida, revogada e de outra classe -- comprovar isolamento, ausência de SQL, rede e vazamentos.
- [ ] `tests/Feature/MapearLegadoCasosLimiteTest.php` -- [novo] testar isoladamente cada linha da matriz, falha de trilha e duas escritas concorrentes -- verificar integridade e negativas.

Cobertura sintética complementar — fixtures com coluna/cabeçalho duplicado, relacionamento omitido, fórmula ativa/atividade desconhecida, descarte não aceito, regra inválida e nulo/zero/decimal/data/fuso. Testar reabrir versões, colisão e concorrência com expected version, nenhuma execução de transformação arbitrária e nenhum acesso ao banco; mapa sem tabela existente continua utilizável e explicitamente preparatório.

**Acceptance Criteria:**

RF-MIGRACAO-006/012 em AC-01–05 e RF-AUTOMACOES-001 em AC-01/02/05.

**AC-01.** **Given** inventário com hash estável; **When** mapear coluna/fórmula/relacionamento; **Then** registrar origem exata, tipo/nulidade/unidade/fuso, transformação declarativa permitida, destino lógico e regra/justificativa; **And** manter rastreabilidade de um-para-muitos/muitos-para-um, referência à regra normativa e à versão do mapa, sem executar código de transformação arbitrário.

**AC-02.** **Given** abas/colunas/fórmulas ativas, relacionamentos relevantes ou campo novo não mapeado; **When** validar completude; **Then** cada item recebe destino lógico, descarte fundamentado aceito ou pendência bloqueante explícita; **And** não declarar mapa completo com pendência/descarte sem aceite humano, inclusive fixture com relacionamento inventariado omitido do mapa. Fórmulas operacionais têm expressão/regra de cálculo e caso de comparação, não apenas nome de tabela.

**AC-03.** **Given** campos históricos de ata, serviço, Kit e finanças; **When** conferir mapa; **Then** distinguir nulo de zero, total declarado de detalhes, pessoa/usuario/identidade Zoom, nome histórico de vínculo confirmado, valor declarativo de lançamento real e contato Z exclusivamente Kit; **And** legado nominal permanece em_triagem para futura publicação, sem autor fictício, fusão ou conta automática. Mapa não efetua a carga nem reivindica RF de importação/paridade do Epic 15.

**AC-04.** **Given** mapa alterado, fonte divergente ou concorrência sobre versão; **When** salvar/revalidar; **Then** preservar versões/autor/motivo e rejeitar revisão obsoleta/hash incompatível sem sobrescrita; **And** produzir saída minimizada reabrível em formato aberto que o Epic 15 possa consumir, com entradas/saídas esperadas sintéticas e pendências por regra.

**AC-05.** **Given** mapa válido e operador autorizado segundo E3-A; **When** criar transformação ou atualizar versão; **Then** validar catálogo fechado de transformações declarativas, parâmetros tipados e versão das regras, com exemplos sintéticos de entrada/saída e rastreio de toda origem/destino múltiplo; **And** recusar PHP/SQL/shell/eval, expressão executável livre, acesso a arquivo/rede, destino desconhecido não marcado como proposto, alteração sem autoria/trilha e mapa de outra fonte. Destino lógico proposto pode ser documentado sem existir fisicamente, mas não será tratado como destino homologado para carga.

## Implementation Notes

- **CLI:** `legado:mapear` (`--saida`, `--ancora`, `--pacote`, `--autorizacoes`, `--operador`, `--mapa`, `--revisao-esperada`, `--motivo`) delega ao domínio `MapaLegado`, exige gates abertos/sintéticos, autorização E3-A `mapear` para bootstrap `fontes.json|metadados` e para cada fonte/classe declarada antes de abrir o pacote, e revalida provas/autorizações/versão esperada/arquivo de mapa sob lock no commit. Ação `aceitar` é exigida para `descarte_aceito` com aprovador diferente do operador.
- **Mapa/contrato:** mapa JSON declarativo com `mapa_id`, `versao` sequencial, fontes exatamente iguais às do inventário, cobertura de todos os itens (inclusive containers fonte/arquivo/aba), `tipo`, `nulidade` (`obrigatorio`/`opcional`/`nulo_como_zero`), unidade obrigatória em decimal, fuso `America/Bahia` em data (D1/D2), destinos lógicos propostos (homologado recusado no preparatório), `referencia_normativa`, `justificativa`, `categoria_semantica` obrigatória (contato Z só Kit), aceite verificado, fórmula com `regra_calculo`, expressão/critério de origem e `caso_comparacao` entrada/saída conferida pela regra declarativa.
- **Transformações:** catálogo fechado `identidade`, `texto_aparado`, `data_civil_bahia`, `decimal_ponto_virgula`, `inteiro_sinal`, `booleano_sn`, `soma_simples`, `nulo_para_zero`; versão `1.0.0`; parâmetros tipados/limitados; exemplos sintéticos fixos; sem expressão/PHP/SQL/shell/arquivo/rede.
- **Completude/pendências:** pendências do mapa (`ITEM_NAO_MAPEADO`, `DESTINO_NAO_DECLARADO`, `REFERENCIA_NORMATIVA_AUSENTE`, `JUSTIFICATIVA_AUSENTE`, `DESCARTE_PROPOSTO_SEM_ACEITE`, `ACEITE_NAO_VERIFICADO`, `ITEM_PENDENTE`, `FORMULA_SEM_REGRA_OU_CASO`, `FORMULA_SEM_EXPRESSAO_ORIGEM`, `FORMULA_SEM_CASO_COMPARACAO`, `FORMULA_CASO_DIVERGENTE`, `NULIDADE_SEM_REGRA`) e `PENDENCIA_PACOTE` de pendências abertas do inventário bloqueiam `mapa_completo`. Mapa permanece `estado: preparatorio`; sem carga, fusão ou homologação implícita.
- **Persistência:** nova geração imutável no mesmo pacote via `RegistroDiagnostico::publicar` mantendo inventário/pendências/resumo verificados e acrescentando `mapa.json`; `mapa_versao` e `regras_versao` no manifesto; `versao_anterior_sha256` preserva histórico; `abrir` retorna conteúdos verificados; revisão obsoleta/concorrência/versão inválida recusadas sem sobrescrita.
- **Revisão independente (Codex GPT-6.3-Astra low, rodada 2):** achados procedentes corrigidos: vínculo assinado do mapa ao `pacote_sha256` do manifesto do pacote e verificação de classes extras consumidas do inventário; aceite externo `aceitar` vinculado por `aceite_hash` a fonte/itens/justificativa/mapa/versão e aprovador diferente do operador; fórmula restrita a `soma_simples` com `regra_calculo` `=SOMA(...)`, expressões/critérios de todas as origens preservados e caso conferido pela aplicação declarativa; exemplos de `texto_aparado` ajustados aos parâmetros e overflow rejeitado; `em_triagem` obrigatório para categorias nominais; categorias `total_declarado`/`detalhe` adicionadas.
- **QA independente (3 modelos, branch inicial):** carbon CONCERNS, neon FAIL, hydrogen FAIL — lacunas de completude (pendências do pacote/atividade desconhecida), aceite/homologação sem prova, justificativa ausente em mapear, fórmula com exemplo genérico, categoria opcional e concorrência. Todas corrigidas com testes adicionais; mapa não homologa destinos (`homologado` recusado) e aceite exige prova externa `aceitar` com aprovador independente.


## Spec Change Log

## Review Triage Log

## Verification

**Commands:**
- `./scripts/testar.sh` -- 280 testes PASS, incluindo `MapearLegadoTest` (4) e `MapearLegadoCasosLimiteTest` (8); Pint/PHPStan PASS.
- `./scripts/testar.sh --postgres` -- 280 testes PASS nos dois esquemas.
- `git diff --check` -- saída vazia e código zero.
