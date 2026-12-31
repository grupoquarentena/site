# Operação de contingência — custódia (D7)

Procedimento protegido (somente CLI controlado; nenhuma rota web). **Nenhum segredo é aceito por argumento, exibido em tela ou registrado em trilha.**

## Pré-requisitos (D7 homologado)

- `QUARENTENA_CUSTODIA_HABILITADA=true`, `QUARENTENA_CUSTODIA_POLITICA_VERSAO` preenchida e `QUARENTENA_CUSTODIA_ELEGIVEIS` com os e-mails das contas pessoais elegíveis.
- Operador com conta/pessoa ativas e reautenticação pessoal (senha digitada em prompt oculto) no momento da operação.
- Evidência de instalação válida de 1.1 (o vínculo de custódia usa a mesma identidade homologada).
- Método de fator homologado (`QUARENTENA_CUSTODIA_METODOS`; padrão `totp_sintetico`).
- Prova independente de recuperação homologada (hash em `QUARENTENA_CUSTODIA_PROVA_RECUPERACAO_HASH`).
- Ensaio de recuperação demonstrado (`QUARENTENA_CUSTODIA_ENSAIO_OK=true`).
- TTL e inatividade definidos (`QUARENTENA_CUSTODIA_TTL_HORAS` > 0 e `QUARENTENA_CUSTODIA_INATIVIDADE_DIAS` > 0).

## Comandos

```bash
# Prontidão (mostra pendências específicas; contingência desabilitada por padrão)
./scripts/artisan.sh contingencia:preparar --acao=prontidao

# Preparar custódia (prompts ocultos: senha, fator; confirmação interativa)
./scripts/artisan.sh contingencia:preparar --usuario=email@exemplo --acao=preparar --cofre=REF-COFRE --motivo="..."

# Rotacionar (novo fator; material anterior rejeitado; versão incrementa)
./scripts/artisan.sh contingencia:preparar --usuario=email@exemplo --acao=rotacionar --custodia=ID --motivo="..."

# Recuperar (exige prova independente homologada; revoga o material comprometido e cria nova versão)
./scripts/artisan.sh contingencia:preparar --usuario=email@exemplo --acao=recuperar --custodia=ID --motivo="..."
```

## Regras

- O procedimento **não cria conta root, designação, capacidade permanente nem sessão elevada** (elevação é da Story 1.12).
- Somente referências e verificadores (HMAC) são persistidos: nunca o fator, o código ou a prova.
- Falha na trilha obrigatória reverte a operação (preparo/rotação/recuperação) — retry é seguro.
- Revogar/recuperar invalida o material anterior; rotação não restaura custódia revogada.
- Rotação/recuperação são restritas ao próprio custodiente pessoal da custódia.
