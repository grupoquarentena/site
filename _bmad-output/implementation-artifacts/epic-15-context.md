# Epic 15 Context: Migrar o acervo e realizar a virada assistida com reconciliação

## Goal

Preservar a memória do grupo e transferir gradualmente cada rotina ativa para a aplicação. O responsável deve conseguir explicar a origem de cada registro, reproduzir os totais e retornar à operação anterior sem perder decisões ou movimentos. A aprovação do planejamento ainda exige autorização expressa para implementar cada Story deste Epic.

## Stories

- Story 15.1: Lotes rastreáveis e retomada segura
- Story 15.2: Atas regulares e versões
- Story 15.3: Histórico privado do Kit
- Story 15.4: Tesouraria e reserva prudente
- Story 15.5: Quadro de serviço, escalas e acervo documental
- Story 15.6: Equivalência das automações e visões
- Story 15.7: Revisão humana, paridade e liberação editorial
- Story 15.8: Virada gradual e retorno ensaiado

## Requirements & Constraints

Exigir finalidade, autorização por fonte, classe e ação, custódia, chaves e recuperação comprovada para o escopo real. Conferir mandato e capacidade no momento da operação. O acesso ao terminal não concede poderes administrativos. Reservar qualquer exceção de contingência à sessão pessoal elevada com justificativa, prazo e auditoria.

Manter nomes originais, campos históricos e totais conhecidos. Ausência de informação difere de zero. A equipe de servidores antigos revisa sugestões com evidências autorizadas. Nunca deduzir identidade por grafia ou presença no Zoom. Proteger contatos e remessas do Kit e separar decisões do Tesoureiro. Uma referência financeira em ata não movimenta o livro. Conservar agregados sem criar presenças individuais.

Toda publicação histórica começa em triagem. Exigir saneamento e decisão editorial explícita, preservar recusas de publicação nas recargas e impedir exposição de pagadores ou dados privativos. Aplicar os mesmos limites a consultas, filtros e exportações.

## Technical Decisions

Usar cópias imutáveis e validar manifesto, hashes, versões, referências e autoria das decisões antes de escrever. Ligar cada linha ao lote e ao resultado, conservando transformações e avisos. Isolar erros para revisão. A chave do efeito pertence ao domínio e continua válida quando o arquivo muda de ordem ou reaparece em outro lote. Verificar concorrência com duas conexões PostgreSQL e proteger correções mais recentes.

Reutilizar serviços, livro e projeções oficiais. Persistir alteração, auditoria e eventual intenção de envio na mesma transação. Contatos externos só podem ocorrer após confirmação e autorização própria. Interpretar períodos no calendário de America/Bahia, com início à meia-noite e fim exclusivo à meia-noite seguinte ao último dia incluído. Armazenar instantes em UTC e calcular dinheiro em decimal.

## UX & Interaction Patterns

Conduzir a migração extraordinária por linha de comando privada, sem painel web de lotes. Apresentar relatório legível com totais, erros, duplicidades, avisos e decisões. Permitir revisar evidências mínimas, justificar confirmação, rejeição ou adiamento e identificar bloqueios sem revelar dados protegidos. Diferenciar aceite técnico, aprovação financeira e autorização editorial. Nas consultas existentes, conferir navegação por teclado, leitor de tela e uso em celular.

## Cross-Story Dependencies

Partir do inventário, mapeamento e diagnóstico autorizados. Cada carga usa o mecanismo comum, o destino disponível e o ensaio de recuperação correspondente. Mandatos podem avançar independentemente do arquivo documental. Usar indicadores apenas quando necessários à comparação. A equivalência funcional parte do inventário e das implementações reais, sem exigir todos os lotes ou assistência de IA.

Confrontar resultados do mesmo período e definição, registrar diferenças e obter aceite do dono da rotina. Antes da virada, comprovar reprocessamento, backup, restauração e retorno, homologar parâmetros e testar os provedores envolvidos. Desligar apenas o gatilho aprovado. O encerramento global exige conciliar todas as fontes e funções aplicáveis ou registrar descontinuação humana formal, incluindo o motivo.
