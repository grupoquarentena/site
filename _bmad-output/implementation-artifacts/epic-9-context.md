# Epic 9 Context: Conferir a presença sugerida pelo Zoom sem vigiar pessoas

## Goal

Ajudar a dupla responsável pela ata a conferir quantas pessoas participaram de uma reunião. O Zoom fornece uma estimativa revisável por ocorrência. A dupla mantém o controle do total registrado e pode concluir a ata manualmente mesmo durante falhas da integração. A conferência temporária deve preservar o anonimato e impedir o acompanhamento individual ao longo do tempo.

## Stories

- Story 9.1: Autenticar webhook Zoom e reconhecer eventos por ocorrência
- Story 9.2: Guardar identificadores temporários cifrados e sugerir duplicações
- Story 9.3: Sugerir e permitir corrigir total Zoom na ata
- Story 9.4: Restringir lista nominal e relatório de conferência Zoom
- Story 9.5: Expurgar eventos temporários e impedir vigilância individual

## Requirements & Constraints

- Receber entradas de participantes autenticadas e distinguir uma retransmissão técnica de uma reentrada legítima. A reunião recorrente pode ter o mesmo identificador em várias execuções. Uma entrada ambígua nunca deve aumentar o total de outra reunião.
- Coletar apenas o que tiver finalidade e acesso definidos por campo. Proteger dados desde a primeira gravação, inclusive em triagem e falhas. O nome exibido é temporário e cifrado. Proibir cruzamento com cadastros, criação de contas, fusão automática de homônimos e rankings.
- Separar permissão de conferir a quantidade da permissão de consultar nomes. Restringir a consulta nominal ao Coordenador Geral ou Secretário Geral vigente ou a quem tenha autorização específica no escopo. Revalidar a cada acesso, inclusive com sessão antiga, filtros, exportação e cache. Negar a leitura sensível quando não for possível auditá-la.
- Aplicar retenção inicial de 365 dias aos dados temporários do Zoom, configurável por Coordenador Geral ou Secretário Geral. Os prazos iniciais de logs e backups são respectivamente 90 e 30 dias, sujeitos a homologação operacional. Bloquear leitura no vencimento independentemente do agendador. Eliminar identificadores também das projeções e impedir a volta de dados expurgados por replay, importação ou restauração. Preservar somente agregados autorizados e evidência lícita mínima sem identificação.

## Technical Decisions

Validar o desafio do endpoint e verificar assinatura sobre os bytes recebidos, segredo e timestamp conforme o contrato vigente da conta. Homologar campos, eventos úteis, escopos, limites e retransmissões. Não presumir um identificador universal de evento. Quando necessário, comprovar uma chave determinística mínima que suporte concorrência sem descartar novas entradas legítimas.

Confirmar o recebimento somente após gravação durável na inbox. Retomar pendências mesmo se a fila falhar entre o commit e o despacho. Correlacionar conta, reunião, UUID da execução e intervalo com uma ocorrência local estável. Guardar instantes em UTC e calcular vigências civis em America/Bahia, da meia-noite inicial inclusiva até a meia-noite exclusiva após o último dia, com semestres e anos em calendário civil.

Separar evento temporário, resumo por ocorrência e total versionado da ata. Preservar valor desconhecido distinto de zero confirmado. Manter alteração, auditoria mínima e intenções de efeitos externos aplicáveis na mesma transação. Executar chamadas externas após confirmação. Exigir testes sintéticos de concorrência em PostgreSQL, revogação, indisponibilidade e recuperação. Antes de operar dados reais, demonstrar segurança da conta, custódia das chaves, descarte efetivo, restauração isolada e revisão de privacidade.

## UX & Interaction Patterns

Mostrar a estimativa editável e um aviso de possíveis duplicações sem transmitir nomes ou identificadores ocultos à dupla. Comunicar indisponibilidade e manter o preenchimento manual acessível. Registrar ajuste com motivo breve sem nomes e preservar a autoria. Uma entrada tardia não altera a ata enviada. Na página restrita, indicar o prazo vigente e apresentar grupos semelhantes como hipóteses para conferência. Priorizar coluna única, foco previsível, navegação por teclado e mensagens anunciadas por leitor de tela.

## Cross-Story Dependencies

A implementação depende de autorização expressa. Somente a primeira Story do Epic 1 foi liberada. Confirmar acesso e trilha do Epic 1, ocorrência do Epic 2 e ata manual do Epic 5 antes de integrar. A recepção protegida precede as hipóteses de duplicação. Ambas alimentam a sugestão na ata e depois a conferência restrita. O expurgo final amplia o descarte mínimo obrigatório desde a entrada. Retificações oficiais seguem o fluxo do Epic 5. A integração independe da mensageria e do editor do Epic 4 e dos indicadores globais. Relatórios e comandos posteriores só podem consumir contagens autorizadas.
