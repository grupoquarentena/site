# Epic 4 Context: Programar avisos e mensagens institucionais com segurança

## Goal

Permitir que responsáveis configurem comunicações institucionais sem editar código, acompanhem falhas e intervenham sem expor destinatários. O mesmo transporte atende avisos de serviço, reuniões e protocolos privados. O planejamento condicionado foi aceito com ressalvas. Apenas a Story 1.1 tem autorização de implementação. Cada incremento deste Epic continua no backlog até autorização expressa do responsável.

## Stories

- Story 4.1: Configurar e testar uma integração sem revelar seus segredos
- Story 4.2: Enviar uma mensagem autorizada com resultado rastreável e falhas seguras
- Story 4.3: Versionar modelos de mensagem e textos de comandos com prévia segura
- Story 4.4: Programar lembretes de mandato sem prolongar acessos ou expor contatos
- Story 4.5: Divulgar cada ocorrência no horário configurado
- Story 4.6: Diagnosticar execuções e integrações sem acessar conteúdo privado
- Story 4.7: Administrar configurações e rotinas segundo dono e ação permitida
- Story 4.8: Notificar privadamente CG e SG de cada protocolo sem expor seu relato

## Requirements & Constraints

Separar gestão de conectividade, conteúdo, programação, destinos, ativação, envio e intervenção. Validar no servidor a pessoa, conta, encargo vigente, recurso e ação. Coordenador Geral e Secretário Geral administram rotinas comuns. Tesoureiro e Coordenador Kit respondem exclusivamente pelas respectivas rotinas específicas no uso ordinário. Elevação excepcional depende de suporte aprovado, sessão pessoal identificada, motivo, modo, prazo e auditoria reforçada.

Proteger credenciais com referência segura ou cifra. Limitar conexões a destinos homologados, inclusive após resolução e redirecionamento. Usar contatos operacionais consentidos e audiência explícita. Grupos recebem somente conteúdo sanitizado. Avisos de protocolo levam à caixa restrita sem carregar texto original. Preservar separadamente as obrigações dos dois encargos mesmo quando acumulados.

Aplicar a política por classe a finalidade, acesso, custódia, chaves, retenção, expurgo, backup e restauração. Zoom parte de 365 dias ajustáveis por CG/SG. Logs de 90 dias e backups de 30 dias são parâmetros iniciais sujeitos a homologação operacional. Antes de dados reais, comprovar recuperação isolada e descarte seguro.

## Technical Decisions

PostgreSQL mantém o estado autoritativo. Comparar revisão atomicamente e confirmar mudança, auditoria redigida e intenção durável na mesma transação. Registrar negações separadamente. Bloquear leitura sensível se falhar sua auditoria obrigatória. Jobs operam sob autoridade institucional identificada, sem conta humana fictícia.

Após commit, o worker verifica novamente origem, permissão, flag, versão, integração e destino. Deduplicar por efeito com restrição única e testar concorrência em conexões distintas. Aplicar limites, timeout, recuo e proteção contra falhas repetidas no adaptador Evolution. Registrar correlação, tentativas e instantes. Aceite técnico não comprova entrega. Reconciliar resultados incertos antes de repetir. Falha externa preserva o negócio confirmado.

Calcular marcos e ocorrências em America/Bahia e persistir instantes em UTC. Vigência civil começa à meia-noite inclusiva e termina à meia-noite exclusiva seguinte ao último dia válido. Usar calendário para semestres e anos. Revalidar alterações e cancelamentos sem despachar automaticamente o acervo atrasado.

## UX & Interaction Patterns

Priorizar uma coluna no celular, rótulos explícitos, teclado, foco previsível, erros anunciados, contraste AA e movimento reduzido. Diferenciar prévia sintética, teste restrito e envio real. Mostrar dono, versão, audiência, última e próxima execução quando conhecidas. Distinguir ausência de observação, carregamento, indisponibilidade, pendência, falha e confirmação com orientação curta. Evitar dados privados em cache, mensagens transitórias ou diagnósticos.

## Cross-Story Dependencies

A fundação de identidade, autorização e trilha precede conectividade. O primeiro envio usa modelo fixo versionado. A edição de modelos habilita os lembretes derivados de mandatos e ocorrências. Diagnóstico pode começar com o transporte e incorporar produtores reais gradualmente. A captura local do protocolo independe do transporte. O consumidor privado reúne os dois após commit e depende de saneamento aprovado para abrir a triagem.

Antes de ativar, homologar contrato, canais, consentimento, limites, fila, agendador e bloqueios. Provar equivalência por rotina antes da transição do legado. Comandos recebidos, editor visual e integrações privadas cabem aos respectivos consumidores. Redis e MinIO continuam opcionais.
