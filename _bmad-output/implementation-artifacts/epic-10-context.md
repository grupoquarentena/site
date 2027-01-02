# Epic 10 Context: Publicar com privacidade e retificar informações públicas

## Goal

Dar ao visitante acesso sem login a informações autorizadas do grupo e um caminho para solicitar correções. O responsável pela fonte deve conseguir executar uma decisão humana, demonstrar o que mudou e impedir que uma versão retirada volte a circular nos canais controlados pela plataforma. O planejamento condicionado exige autorização expressa para implementar cada Story deste Epic.

## Stories

- Story 10.1: Servir projeções públicas autorizadas com barreira de privacidade
- Story 10.2: Publicar nome mínimo de ingresso/conquista com opt-out
- Story 10.3: Aplicar retificação editorial correlacionada ao Fale Conosco
- Story 10.4: Garantir propagação, histórico e revogação de publicação

## Requirements & Constraints

Expor somente fontes oficiais homologadas, com campos aprovados para a finalidade e filtros que preservem o anonimato. Mesmo um total agregado pode identificar alguém em um grupo pequeno. Suprimir resultados identificáveis e impedir que parâmetros ou links internos contornem a seleção pública. Preservar a diferença entre ausência de dado e zero. Em prestação financeira, limitar a visão pública a agregados autorizados por período e categoria, sem pagador ou instrumento bancário.

Ingresso e conquista novos e oficiais admitem primeiro nome ou apelido mínimo autorizado por padrão, sujeito a opt-out. Exigir liberação e ausência de ocultação em conjunto. Manter registros importados em triagem até revisão de privacidade e aceite humano do lote. Preservar o texto histórico restrito quando o cadastro mudar. Nunca associar pessoas por semelhança de nome ou participação no Zoom.

Pedidos geram protocolo e seguem para análise humana com notificação privada à Coordenação Geral e à Secretaria Geral pelo fluxo existente. O recibo não dá acesso à mensagem. Ocultar suprime a referência nominal e corrigir substitui a forma anterior pela aprovada. O pedido sozinho não altera a publicação. Encaminhar questões privadas do Kit ao coordenador competente por percurso sanitizado, sem conceder acesso administrativo ao original.

## Technical Decisions

Resolver a fonte no servidor por uma lista explícita de tipos aceitos. Revalidar versão, classificação e visibilidade antes de cada leitura, inclusive em cache, pesquisa e download. Descartar saídas obsoletas e manter indisponível qualquer resultado cuja atualidade não possa ser confirmada. Restringir a mesma seleção em HTML, JSON e CSV. Cópias já retiradas por terceiros dependem de resposta institucional própria.

Validar a capacidade vigente do operador para a ação e o recurso, inclusive em sessão antiga. Registrar autor, motivo, protocolo e diferenças redigidas. Gravar mudança, auditoria e intenção de processamento na mesma transação. Executar efeitos externos após confirmação e deduplicar por entidade, versão e efeito. Reprocessar pendências sem sobrescrever revisões posteriores. Após restauração, confirmar a fonte vigente antes de reabrir consultas.

Aplicar a política de cada classe a acesso, custódia, chaves, retenção, expurgo e recuperação. Usar datas civis em America/Bahia e instantes em UTC. Manter dados pessoais fora de logs, telemetria, avisos e exportações comuns. Validar concorrência e reversão em PostgreSQL com dados sintéticos.

## UX & Interaction Patterns

Mostrar a ação “Solicitar ocultação ou correção” perto da referência pública. Explicar a revisão humana e oferecer o Fale Conosco sem exigir conta. Diferenciar ausência de resultados de indisponibilidade, sem revelar alvos restritos. Na caixa interna, mostrar apenas ações autorizadas e distinguir decisão, execução pendente e confirmação. Comunicar o estado real em resposta privada. Garantir leitura em tela pequena, foco visível, navegação por teclado e anúncio de erros e estados por leitor de tela.

## Cross-Story Dependencies

Partir do portal, do atendimento com protocolo e encaminhamento e da autorização e auditoria institucionais. Integrar cada fonte quando estiver disponível. A publicação nominal depende da ata oficial e a correção segue a regra de revisão do seu responsável. A reconciliação recupera interrupções sem adiar a proteção exigida desde a primeira leitura. Relatórios futuros reutilizam essa barreira. Remessas, livro financeiro e painéis avançados não condicionam o ingresso. Antes de divulgar dados reais, homologar finalidade, responsabilidade editorial, procedimento de opt-out, canais e invalidação de saídas. Aguardar a definição do tratamento de conteúdo misto para habilitar o percurso afetado.
