# Retrospectiva do Epic 1 — Fundação institucional (Stories 1.1–1.12)

## Resultado

- **12/12 Stories concluídas** e integradas em `dev` via PRs squash (Issues #46, #50, #54, #56, #58, #60, #62, #64, #66, #68 e anteriores), cada uma com issue, branch, implementação, migration, testes SQLite e PostgreSQL, QA independente (3 modelos), revisão independente (modelos gemini-web2api-go + herdr GPT-6.3-Astra low), PR com CI verde, merge e retrospectiva.
- **Entrega:** bootstrap/instalação com evidência HMAC e prova Ed25519; proteção de pessoas/contas; catálogo de encargos; designações versionadas com capacidades por código; encerramento/entrega/destituição com revogação imediata; manutenção de términos e confirmações D5 com job agendado; delegações excepcionais (D6, escopo fechado `leitura`); consulta da trilha com projeção segregada e append-only real (trigger PostgreSQL); custódia da contingência (D7, CLI oculto, verificador HMAC); elevação pessoal excepcional (root) vinculada à sessão com poder transversal sob auditoria.
- **Suíte final:** 191 testes PASS em SQLite (1152 assertions) e PostgreSQL (1260 assertions), Pint/PHPStan verdes.

## O que funcionou bem

- Fluxo BMAD story a story com spec detalhada, correções de QA antes do review e merge automatizado com watch de CI.
- Regra conservadora diante de gates abertos (D3/D5/D6/D7 desligados por padrão, 503/403 sanitizados, negativas auditadas).
- Append-only provado no banco (trigger) em vez de apenas rota ausente/callback.
- Vínculo exclusivo por sessão (token pós-rotação) e revalidação em cada operação sem depender de scheduler.

## Dívidas e próximos passos

- Homologar decisões abertas: D3 (contas), D5 (autoridades confirmadoras/destituição), D6 (allowlist de delegação, escopo de escrita), D7 (elegíveis, cofre real, segredo institucional, TTL/inatividade, prova de recuperação) e worker/scheduler no runtime.
- Ensaios reais com duas conexões/sessões concorrentes (designações, confirmações, delegações, custódia, elevação) e privilégios de DDL/role no PostgreSQL.
- Provar ponta a ponta nos consumidores futuros (Kit, Tesouraria, Zoom, atas oficiais) — Epics 5/6/7/8.
- Acessibilidade/CT-05 (teclado, leitor, 360/375 px, zoom 200%) e revisão de PII de identidade/auditoria anual.
