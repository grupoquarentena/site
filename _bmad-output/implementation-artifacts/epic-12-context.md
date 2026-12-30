# Epic 12 Context: Consultar os serviços do grupo por comandos WhatsApp autorizados

## Goal

Permitir que membros e servidores consultem informações atuais pelo WhatsApp do próprio grupo. Cada resposta deve respeitar a origem, o público, a vigência e a capacidade disponível. O planejamento condicionado e o parecer com ressalvas aceito mantêm todas estas entregas em backlog até autorização expressa do responsável.

## Stories

- Story 12.1: Receber webhook Evolution e identificar audiência válida
- Story 12.2: Interpretar comandos e bloquear abuso por grupo
- Story 12.3: Servir catálogo informativo do grupo de serviço
- Story 12.4: Servir catálogo informativo para membros sem dados internos
- Story 12.5: Consultar ata, resumo, saldo e relatórios autorizados por comando
- Story 12.6: Restringir participantes e senha Zoom por audiência e segredo
- Story 12.7: Administrar flags, modelos e falhas de rotinas autorizadas
- Story 12.8: Montar fluxos declarativos com ações previamente permitidas

## Requirements & Constraints

Homologar separadamente os 19 comandos de serviço e os 13 de membros. A ajuda mostra apenas comandos habilitados naquele grupo. Cada literal exige prova positiva de conteúdo e negativa de audiência. Reformular um comando exige destino funcional e aceite explícito. Uma resposta de indisponibilidade protege o usuário, mas deixa a capacidade pendente.

Não oferecer comando de Kit. Consultas financeiras usam exclusivamente a projeção autorizada, sem pagadores, identificadores externos ou lançamentos privados. Atas e resumos exigem liberação editorial e respeito à opção de não divulgar nomes. Do Zoom só sai contagem agregada. Revelar senha de acesso depende de titular identificado, grupo de servidores permitido e autorização institucional específica. Proteger sempre as credenciais de anfitrião.

## Technical Decisions

Autenticar a Evolution e conferir instância e grupo antes de aceitar o evento. Persistir envelope mínimo com identidade única antes da confirmação e recuperar pendências mesmo após queda entre gravação e enfileiramento. Interpretar apenas comandos iniciados por exclamação. Validar argumentos e limitar frequência por origem, grupo e ação. Não confiar em cargos declarados na mensagem nem criar conta para o webhook.

Gravar mudança, auditoria e intenção de saída atomicamente quando aplicáveis. Usar o transporte compartilhado após commit e revalidar permissão, versão, destino e flag antes do efeito. Repetições concorrentes conservam uma identidade de negócio. Correlacionar entrada, comando e saída sem texto integral, contato ou segredo nos logs. Aplicar finalidade, custódia, chaves, expurgo e restauração por classe. O padrão do Zoom é de 365 dias ajustável pela Coordenação Geral ou Secretaria Geral. Os prazos iniciais de 90 dias para logs e 30 para backups dependem de homologação operacional.

Consultar vigências em America/Bahia, da meia-noite inicial até a meia-noite exclusiva posterior ao último dia. Converter instantes para UTC. Preservar valores monetários decimais e distinguir ausência de zero.

## UX & Interaction Patterns

Responder de modo conciso e indicar data e escopo de consultas dinâmicas. Orientar apenas sobre alternativas autorizadas. Na gestão, mostrar dono, estado, versão, execuções, falha sanitizada e intervenção permitida. Oferecer composição visual por campos com validação clara e prévia sem efeitos reais. Garantir uso em celular, teclado e leitor de tela. Manter Tesouraria e Kit segregados mesmo em visões integradas. Exceção administrativa exige sessão pessoal elevada, temporária, justificada e auditada.

## Cross-Story Dependencies

Começar com identidade, trilha, autorização, integração e transporte mínimos. O recebimento alimenta o interpretador comum. Conteúdo versionado, mandatos e escalas sustentam o catálogo de serviço e a relação publicável de membros. Liberar cada consulta dinâmica conforme disponibilidade de atas oficiais, livro financeiro e relatórios. Contagem e segredo dependem de fontes independentes.

Integrar rotinas existentes antes de compor ações verificadas. Preservar filas, modelos e agendamento compartilhados. Adiar somente consumidores sem produtor. Antes de ativar, comprovar parâmetros de canal, grupos, limites, proteção contra repetição, autoridade por comando e contrato real do provedor. Exigir ensaio por rotina e controle de fonte ativa na migração do Robô.
