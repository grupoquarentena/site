# Epic 1 Context: Organizar pessoas, mandatos e acesso responsável

## Goal

Dar à Mesa meios de localizar pessoas, administrar contas individuais e organizar mandatos com autoria verificável. Cada servidor atua dentro das atribuições vigentes. A recuperação excepcional preserva a identidade de quem agiu. O responsável aceitou o parecer CONCERNS e autorizou somente a implementação sintética da Story 1.1. As demais aguardam autorização expressa em backlog. Não há autorização de operação real ou deploy.

## Stories

- Story 1.1: Registrar a primeira designação da Mesa com autoria auditável
- Story 1.2: Encontrar e manter pessoas sem criar logins desnecessários
- Story 1.3: Administrar contas pessoais vinculadas sem privilégios implícitos
- Story 1.4: Redefinir senha pessoal por recuperação administrativa auditada
- Story 1.5: Gerir o catálogo institucional de encargos e suas responsabilidades
- Story 1.6: Designar titulares com capacidades limitadas à vigência
- Story 1.7: Registrar encerramento, entrega e destituição com revogação imediata
- Story 1.8: Conciliar términos e aplicar consequências de fatos confirmados sem duplicação
- Story 1.9: Delegar capacidades excepcionais com prazo e segregação
- Story 1.10: Consultar a trilha institucional sem revelar conteúdo de outros serviços
- Story 1.11: Preparar a custódia e recuperação segura da contingência institucional
- Story 1.12: Elevar e encerrar sessão pessoal root excepcional com autoria integral

## Requirements & Constraints

Pessoas podem existir sem login. A busca sugere correspondências e exige conferência humana antes do cadastro. Homônimos mantêm identidades distintas. Cada conta humana pertence a uma única pessoa, com no máximo uma conta por pessoa. Um mandato histórico pode referenciar pessoa sem conta. Para operar, pessoa e conta precisam estar ativas.

Coordenador Geral e Secretário Geral vigentes administram identidades e mandatos. A escrita financeira ordinária cabe exclusivamente ao Tesoureiro e o acesso operacional ao Kit ao Coordenador Kit Ingresso. RSG representa o grupo e seu suplente atua em substituição autorizada. A moderação em dupla por reunião é separada dos seis cargos da Mesa. Delegações excepcionais precisam de escopo, prazo, motivo e autoridade homologados.

Preservar histórico e referências com versões e exclusão lógica. Restringir leitura por finalidade, cifrar dados em trânsito e repouso e revisar anualmente a necessidade de PII de identidade e auditoria. Quando cessar a finalidade, eliminar ou anonimizar conforme a classe, respeitando preservação legal. Logs técnicos por 90 dias e backups por 30 dias são parâmetros iniciais sujeitos a homologação. Eventos Zoom têm padrão de 365 dias ajustável por CG/SG. Separar chaves dos backups e reaplicar descartes antes de liberar uma restauração.

## Technical Decisions

O procedimento inaugural exige reautenticação pessoal e assinatura destacada de autoridade independente vinculada à operação exata. Identidade da instalação, prova positiva de estado inicial e histórico confiável sobrevivem fora do banco restaurável. Serializar a primeira concessão globalmente no PostgreSQL. Restaurar banco antigo ou perder a última autoridade nunca reabre a inicialização.

Usar calendário civil de America/Bahia. Converter para UTC o início inclusivo à meia-noite e o limite exclusivo à meia-noite seguinte ao último dia incluído. Calcular um ano para Mesa e seis meses para moderação, ajustando ao último dia do mês quando necessário. Separar previsão, encerramento efetivo e processamento. A vaga decorre da ausência de titular ativo vigente.

Revalidar autoridade por operação mesmo com sessão antiga, cache quente ou manutenção atrasada. Comparar revisão esperada sob bloqueio. Gravar mudança e trilha mínima na mesma transação, com autor humano ou origem técnica, correlação, motivo aplicável e versões redigidas. Proteger evidências contra alteração ordinária. Inativação pessoal ou de conta e troca administrativa de senha invalidam autenticações anteriores de forma persistente. Revogar uma capacidade preserva fontes independentes válidas.

## UX & Interaction Patterns

Mostrar ações conforme a capacidade atual e proteger também a URL direta. Pedir confirmação com impacto concreto antes de ações sensíveis. Exibir sucesso após commit, orientar recarga em conflito e distinguir vazio, carregamento e erro. Validar teclado, leitor de tela, larguras de 360 e 375 px e zoom de 200%. Restringir informação privada ao detalhe autorizado. Na elevação excepcional, manter aviso visível e saída acessível.

## Cross-Story Dependencies

A primeira designação sustenta a gestão de pessoas, da qual dependem contas e catálogo. Contas e catálogo permitem designações. Encerramentos alimentam manutenção e delegações. A consulta da trilha pode avançar após contas. Recuperação pessoal e consulta sustentam a custódia. Só depois da custódia e da resolução de mandatos cabe elevar uma sessão.

Homologar entrega de credenciais, compatibilidades, confirmação institucional, delegação e contingência antes de cada fluxo afetado. Ensaiar sucessão e recuperação independente antes da perda real de autoridade. Agenda e dupla, dados reservados, integrações e registros oficiais exigem testes próprios nos módulos consumidores. Demonstrar guarda, expurgo e recuperação antes de usar dados reais.
