# Retrospectiva — Epic 3: Diagnosticar o legado e preparar uma migração sem perda

**Status:** concluído em 2027-01-01 (America/Bahia)

## Histórico
- **Story 3.1** — Issue #82 / PR #83 / merge `0a08b5f`. CLI `legado:catalogar`, gate E3-A, custódia E3-T, parser/limites e trilha. 32 testes dedicados. Revisão independente (modelos e Codex) com bloqueadores corrigidos; confirmação final Codex PASS.
- **Story 3.2** — Issue #84 / PR #85 / merge `0f175ae`. CLI `legado:mapear`, `MapaLegado`, `TransformacaoDeclarativa`, catálogo fechado de regras, versão esperada sob lock, aceite externo e completude com pendências do pacote. 12 testes dedicados; QA 3 modelos e revisão Codex com correções.
- **Story 3.3** — Issue #86 / PR #87 / merge `307bae3`. CLI `legado:analisar`, `VarreduraLegado`, `CorrespondenciaLegado`, achados determinísticos e correspondência sem consolidação/PII. 4 testes dedicados.
- **Story 3.4** — Issue #88 / PR #89 / merge `b154f23`. CLI `legado:revisar`, `DecisaoLegado`, `PacoteDiagnostico`, cadeia idempotente de decisões, exportação/reabertura sanitizada. 3 testes dedicados.

## Verificação final
- `./scripts/testar.sh` — 287 passed (2442 assertions), Pint/PHPStan `[OK] No errors`.
- CI do PR #89 (imagem e qualidade, incluindo PostgreSQL direto e snapshot) — PASS.
- `git diff --check` limpo; issues #82, #84, #86 e #88 fechadas; `sprint-status.yaml` com `epic-3: done` e `epic-3-retrospective: done`.

## Lições
- Vínculos de autorização precisam cobrir também o manifesto/inventário (`metadados_sha256`/`pacote_sha256`) e todo artefato lido, não apenas fonte/classe/ação.
- Completude de mapa deve incorporar pendências abertas do pacote e exigir prova externa vinculada ao item/justificativa/versão para descartes; nunca homologar destino implicitamente.
- Escritas concorrentes sob custódia exigem abertura de lock sem criação implícita e retomada quando a criação exclusiva perde a corrida; lock `xb` deve aceitar o vencedor e abrir `r+` em seguida.
- Análise determinística e decisões encadeadas precisam separar ids/instantes do conteúdo comparável, registrar negativas/leituras duráveis e manter o legado nominal em triagem sem fusão.
- Gates institucionais E3-A/F/P/T/N/H permanecem abertos; tudo opera somente com fixtures sintéticas e `producao_habilitada=false` por padrão.

## Riscos residuais / próximos passos
- Homologação institucional dos gates e execução com cópias reais permanece pendente de decisão humana.
- Formato do pacote preparado para o Epic 15 sujeito à validação E3-H e revalidação física de destinos/bloqueios/backup/paridade antes de carga.
- Revisão independente das Stories 3.3/3.4 limitada à suíte/CI e revisões codex parciais; recomenda-se rodada ampliada de modelos antes de uso real.
