# Epic 2 Context: Encontrar a reunião, organizar a dupla e solicitar atendimento

## Goal

Permitir que qualquer pessoa encontre a reunião e peça atendimento pelo celular sem conta. A gestão mantém uma agenda confiável, organiza a dupla de cada encontro e acompanha pedidos até a decisão humana, preservando anonimato e acesso restrito aos dados privados.

## Stories

- Story 2.1: Informações institucionais e referências públicas
- Story 2.2: Agenda recorrente e identidade das ocorrências
- Story 2.3: Escala da dupla, alternância e substituição
- Story 2.4: Portal público e acesso à reunião
- Story 2.5: Solicitação, protocolo e intenção de aviso
- Story 2.6: Triagem, encaminhamento, decisão e resposta

## Requirements & Constraints

Coordenador Geral e Secretário Geral vigentes mantêm conteúdo, agenda e escala. Publicar somente contatos institucionais e referências conferidas. Validar destinos sem consultar endereços arbitrários. Retirar links quando a fonte perder sua classificação pública. Separar credenciais de anfitrião das instruções autorizadas para visitantes.

A reunião regular diária das 20h às 22h convive com outros horários. Cada ocorrência admite duas pessoas distintas com aptidão humana comprovada para configurar o Zoom, coordenar a fala e secretariar pelo chat. Elas podem trocar as funções daquele encontro. A substituição por outra pessoa exige ação do gestor e preserva o outro integrante e o histórico. Mostrar vagas quando faltar cobertura.

Aceitar dúvidas, sugestões, reclamações, problemas e pedidos de correção ou ocultação sem exigir contato ou registro de destino. A administração acompanha todos os protocolos por metadados mínimos e projeções liberadas. Mesmo o assunto de uma dúvida pode conter dados do Kit. Manter a recepção real desabilitada até homologar e ensaiar quem pode conferir o original, como liberar uma versão segura e como encaminhar casos mistos ou duvidosos. Reservar dados do Kit ao coordenador competente, salvo elevação excepcional auditada quando disponível.

## Technical Decisions

A agenda é a fonte única para portal e operações. Preservar identidade estável por ocorrência com unicidade no PostgreSQL. Calcular em America/Bahia e armazenar instantes UTC. Para vigências civis incluir a meia-noite inicial e excluir a meia-noite seguinte ao último dia. Contar meses e anos pelo calendário civil. Homologar separadamente recorrência, sobreposições, cancelamentos e janelas de atuação.

Verificar pessoa, conta, encargo e escopo do recurso a cada operação protegida, inclusive sob bloqueio antes da gravação. Comparar versões e confirmar negócio, auditoria mínima e intenções externas na mesma transação. Recusar leituras sensíveis quando falhar a auditoria. Ensaiar concorrência com duas conexões e revogação sem agendador.

Cifrar originais e contatos. Aplicar finalidade, acesso, custódia, retenção, expurgo e recuperação por classe. A retenção padrão do Zoom é de 365 dias, configurável pela gestão geral. Os prazos iniciais de 90 dias para logs e 30 para backups exigem homologação operacional. Demonstrar restauração isolada antes de usar dados reais.

Reenvios da mesma operação anônima recuperam apenas o próprio protocolo. Persistir um evento sanitizado com duas obrigações privadas, uma por encargo geral. Separar recebimento, aviso institucional, decisão, efeito na fonte e retorno ao solicitante. Reconciliar resultados incertos antes de repetir ações.

## UX & Interaction Patterns

Renderizar no servidor a agenda semanal, o contexto atual ou próximo e uma ação principal de entrada. Garantir orientação local sem JavaScript ou serviços externos. Distinguir cancelamento, ausência de horário e informação indisponível. Evitar prometer sala aberta. Manter acesso secundário ao painel.

Priorizar uma coluna, foco visível, teclado, leitor de tela, erros anunciados e ampliação de 200%. Confirmar protocolo somente após persistência. Na caixa, distinguir pendências de conferência, efeito, encaminhamento e resposta. Evitar conteúdo sensível em listas, mensagens de erro e caches.

## Cross-Story Dependencies

A gestão institucional depende das capacidades de identidade e auditoria. A configuração precede a agenda. Escala e portal consomem a agenda independentemente, e a escala também depende da revogação de mandatos. O portal dá acesso à recepção, que alimenta a triagem. O transporte posterior comprovará os dois avisos. Os responsáveis pelas fontes de Kit e publicação completarão os efeitos correspondentes. O domínio oficial exige homologação de origem e implantação autorizada. O planejamento condicionado exige autorização expressa antes de implementar qualquer Story deste Epic.
