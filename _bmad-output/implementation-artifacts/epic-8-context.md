# Epic 8 Context: Formalizar reuniões de serviço e preservar decisões e documentos

## Goal

A Secretaria Geral mantém o padrão das atas de serviço, registra o encontro e finaliza o documento oficial sem segunda aprovação. O grupo consegue reconstruir o que foi decidido, recuperar cada PDF e consultar números históricos mesmo quando faltam listas nominais. A divulgação pública se limita às decisões expressamente autorizadas.

## Stories

- Story 8.1: Versionar o modelo institucional de ata de serviço
- Story 8.2: Abrir e retomar rascunho de ata de serviço
- Story 8.3: Registrar presenças, ausências, justificativas e totais históricos
- Story 8.4: Finalizar ata e arquivar PDF privado no Google Drive
- Story 8.5: Conferir, corrigir ou anular ata de serviço mantendo versões
- Story 8.6: Consultar histórico e publicar somente decisões autorizadas

## Requirements & Constraints

Verificar o mandato vigente em cada requisição e na confirmação da escrita, inclusive após inatividade. Mostrar apenas operações permitidas. Acesso ao painel ou encargo de coordenação não concede edição. A exceção de contingência depende de sessão pessoal elevada, temporária, justificada e auditada. Separar acesso a agregados, detalhes pessoais, documentos e publicação. Aplicar as mesmas restrições em filtros, exportações e links diretos.

Preservar pauta, seções e textos da versão escolhida. Sugerir somente dados disponíveis. Um rascunho pode ser retomado em outro dispositivo e fica fora das publicações, indicadores e PDFs oficiais. Distinguir conferência sem mudança de correção ou anulação motivada. Manter autoria, instante e acesso autorizado a versões e arquivos anteriores.

Registrar interessados, referências, contexto, presenças, ausências e justificativas disponíveis. Conservar totais declarados separadamente das listas e nunca somá-los novamente. Desconhecido permanece nulo. Aceitar apenas inteiros não negativos e limitar justificadas às faltas quando ambas conhecidas. Sinalizar divergências de listas parciais para conferência. Evitar identidades fictícias, inferência pelo Zoom e fusão de homônimos.

Registrar inclusive deliberações restritas sem conceder mandato nem divulgação. Expor apenas síntese e referências públicas autorizadas. Retirar projeções afetadas por restrição, correção ou anulação, inclusive em cache e exportações. Proteger justificativas e dados pessoais em logs e respostas de erro.

## Technical Decisions

PostgreSQL mantém relações, versões, decisões e metadados. Preservar uma versão vigente por chave de modelo e uma ata por reunião. Validar a versão esperada sob concorrência. Confirmar alteração, evento, auditoria e intenção de envio aplicável na mesma transação. Processar efeitos externos após o commit.

A finalização pela Secretaria Geral oficializa a ata. Controlar separadamente o arquivamento do PDF no Google Drive institucional privado. Usar identificador estável por revisão e efeito. Após timeout, conferir objeto, versão, hash e permissões antes de repetir. Indicar pendência até confirmação e impedir substituição do original. Exigir homologação real de credenciais, acesso, restauração de PDFs, chaves e revisões antes de produção.

Interpretar períodos em America/Bahia, da meia-noite inicial inclusiva até a meia-noite exclusiva seguinte ao último dia. Converter limites e instantes para UTC. Aplicar a política de cada classe à finalidade, acesso, custódia, chaves, retenção, expurgo e recuperação.

## UX & Interaction Patterns

Na tela de Serviço, identificar modelo e versão, apresentar prévia local e distinguir conteúdo histórico do padrão atual. Exibir salvamento confirmado pelo servidor, falha de conexão e conflito com opção de retomar sem sobrescrever. Mostrar totais, estado oficial, histórico e disponibilidade de cada PDF. Solicitar motivo em alterações materiais. Testar em celular, teclado e leitor de tela, com mensagens perceptíveis sem depender de cor.

Permitir consulta por período, tipo, presença, falta, justificativa e decisão. Usar a versão oficial vigente nos indicadores e excluir anuladas. Distinguir lista indisponível de lista vazia. Oferecer detalhes nominais e documentos conforme permissões independentes.

## Cross-Story Dependencies

Começar com pessoas, mandato da Secretaria e auditoria disponíveis. O modelo versionado sustenta o rascunho, que recebe dados e decisões antes da finalização com Drive. Reutilizar o arquivamento nas retificações e consumir o ciclo completo na consulta. Aproveitar a agenda quando disponível e o transporte de notificações apenas se previsto e habilitado. O acervo do representante de serviço poderá reutilizar a capacidade documental posteriormente.

Cada implementação exige autorização expressa. Homologar modelo, acesso documental, parâmetro de serviço e retomada móvel antes do uso real. Confirmar regras de correção e preservação histórica com a Secretaria. Manter publicação desativada até homologação da autoridade e do procedimento editorial.
