# Retrospectiva — Epic 4: Comunicação institucional

**Status:** concluído em 2027-01-02 (America/Bahia)

## Histórico
- **Story 4.1** — Issue #94 / PR #95 / merge `4b3a0e0`. Integrações de saída (`integracoes`, `credenciais_integracao`), `ValidarIntegracao` com allowlist https/DNS/anti-SSRF e credencial cifrada versionada, Policy CG/SG e `/admin/integracoes` no-store. Testes dedicados e suíte PostgreSQL direct+snapshot verdes.
- **Story 4.2** — Issue #96 / PR #97 / merge `7454a21`. Outbox de mensagens/grupos/rotinas/execuções, adaptador Evolution, worker/job por ID, estados honestos, rate limit/circuit breaker/backoff, destinos `@g.us` com finalidade allowlist e revalidação antes do efeito. QA 3 modelos e correções triadas.
- **Story 4.3** — Issue #98 / PR #99 / merge `5b0ba2d`. Modelos versionados com `versoes_modelo` imutável (trigger PostgreSQL), prévia de uso único emitida pelo servidor, validação de texto puro/variáveis allowlist e aprovação vinculada à prévia conferida. QA 3 modelos, Herdr PASS após correção do formulário.
- **Story 4.4** — Issue #100 / PR #101 / merge `51db5aa`. Lembretes de mandato com marcos D2, autorização/consentimento privado e revalidação no worker; `/admin/lembretes` no-store. QA 3 modelos e Herdr PASS.
- **Hotfix #102** — PR #103 / merge `212767b`. Correções do review independente 4.1–4.4 (carbon/neon-high): consentimento somente pelo próprio titular com evidência versionada, `registrarPrevia` com autoridade/trilha na transação e leitura de integrações auditada.
- **Story 4.5** — Issue #104 / PR #105 / merge `c4c6f45`. Divulgação independente de ocorrências da agenda (America/Bahia/UTC), janela em minuto cheio, idempotência por ocorrência/versão/destino, revalidação de cancelamento/versão/início e tolerância explícita de atraso; QA 3 modelos e Herdr PASS.
- **Story 4.6** — Issue #106 / PR #107 / merge `c6994f1`. Diagnóstico operacional sanitizado (`ConsultarExecucoes`), `gestao_diagnostico`, heartbeat desconhecido explícito, reprocessamento reutilizando chave e reconciliação com referência de evidência; QA 3 modelos e Herdr PASS.
- **Story 4.7** — Issue #108 / PR #109 / merge `2f2d6d1`. Rotinas por dono de módulo e ação separada (`RotinaPolicy`/`AdministrarRotina`), sem herança CG/SG para financeiro/Kit, agenda com marcos 4.4 e pré-condições de habilitação; Herdr PASS.
- **Story 4.8** — Issue #110 / PR #111 / merge `7fea73d`. Avisos privados de protocolo CG/SG com obrigações lógicas no envelope 2.5, e-mail SMTP sanitizado com reserva/TTL e revalidação de destinatário/gate, aviso sanitizado à Mesa pela outbox 4.2 e worker com gate; Herdr PASS após rodadas de correção.

## Verificação final
- `./scripts/testar.sh` — 353 passed (3154 assertions); `./scripts/testar.sh --postgres` — 353 passed (3358 assertions) direct+snapshot; Pint/PHPStan `[OK] No errors`.
- Revisões independentes registradas nas Stories/PRs: review 4.1–4.4 (carbon/neon-high), QA 3 modelos nas Stories 4.5/4.6 e revisões finais Herdr GPT-6.3-Astra low; achados procedentes corrigidos antes dos merges.
- Issues #94, #96, #98, #100, #102, #104, #106, #108 e #110 fechadas; `sprint-status.yaml` com `epic-4: done` e `epic-4-retrospective: done`.

## Lições
- Consentimento e comunicações privadas exigem evidência do próprio titular, revalidação no worker e suspensão de intenções pendentes quando autoridade/consentimento/destino/gate mudam.
- Outbox com chave idempotente por consequência nunca deve executar SMTP dentro da transação do lote: reservar antes, registrar resultado individualmente e tratar interrupção/expiração como desconhecido sem retry cego.
- Diagnóstico de operação precisa selecionar apenas metadados explícitos; heartbeat ausente, fila vazia e serviço opcional desligado não são sucesso.
- Policy por dono de módulo e ação separada deve usar catálogo fechado no servidor, com allowlist de campos e revalidação sob lock.

## Riscos residuais / próximos passos
- Gates operacionais permanecem abertos (homologação operacional, E14-recuperação, E2-K, D6, continuidade/vacância/deduplicação física e paridade n8n); flags de envio real (`QUARENTENA_MENSAGENS_HABILITADA`, `QUARENTENA_AVISOS_PROTOCOLO_HABILITADO`) continuam desligadas por padrão.
- Acessibilidade visual manual 360–1440 px/zoom 200% e provas de falha/recuperação com Redis/MinIO/integrações reais ficam para homologação.
- Próximo Epic do backlog é o Epic 5 (Atas), ainda não autorizado neste incremento.
