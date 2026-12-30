# Epic 11 Context: Entender os resultados do grupo e preparar o relatório do RSG

## Goal

Dar aos servidores meios de explicar os resultados do grupo e ao público acesso apenas ao que foi liberado. O RSG deve conseguir conferir os números do período escolhido, complementar o relato e recuperar o documento que representa a prestação de contas daquele bimestre.

## Stories

- Story 11.1: Oferecer painel de indicadores com filtros e fórmulas rastreáveis
- Story 11.2: Consultar resumo e registros oficiais de reuniões
- Story 11.3: Analisar conquistas, ingressos, temáticas e visitas
- Story 11.4: Exibir quadro de serviço, mandatos e vagas
- Story 11.5: Exportar e imprimir relatórios respeitando o mesmo escopo
- Story 11.6: Elaborar, conferir e arquivar relatório bimestral do RSG

## Requirements & Constraints

A visão clássica permite confrontar o mesmo conjunto de dados com o Looker e as planilhas. A visão melhorada facilita investigar diferenças com filtros combináveis, indicadores e acesso às ocorrências de origem. Cada resultado precisa explicar período, unidade, fonte, versão e fórmula. A comparação exige referência autorizada e escopo equivalente. Dados sintéticos permitem validar o cálculo local. A substituição integral depende da reconciliação do acervo real e das visões aplicáveis.

Contar a última versão oficial válida de cada ocorrência. Desconsiderar rascunhos, anulações e versões substituídas. Preservar os totais declarados mesmo quando faltam nomes. Mostrar detalhes e divergências separadamente, respeitando quantidades e vínculos contextuais. Um valor desconhecido continua distinto de zero. Reuniões no mesmo dia podem ter escalas diferentes.

Restringir cada campo e operação à finalidade autorizada. Separar o acesso administrativo da publicação. Evitar inferência por pequenos grupos, combinações de filtros ou nomes históricos. Respeitar a ocultação editorial, sem estendê-la automaticamente a partilhadores. Não criar perfis individuais de frequência, associar identidades pelo Zoom ou expor dados de Kit e tesouraria.

## Technical Decisions

Reutilizar a consulta e a projeção autorizada da fonte em tela, CSV e impressão. Revalidar capacidade vigente no servidor antes da entrega, inclusive em sessões antigas. Impedir que cache ou logs preservem conteúdo privado indevido. Se a auditoria obrigatória de uma leitura sensível falhar, impedir a entrega. Proteger células de texto contra execução de fórmulas ao abrir o CSV em planilha.

Interpretar as datas em America/Bahia, da meia-noite inicial inclusive até a meia-noite seguinte ao último dia escolhido exclusive. Converter limites a UTC e calcular durações em calendário civil. Derivar vagas pelo relógio e pelos fatos de vigência, mantendo separados o instante efetivo e o registro administrativo.

Preservar por versão o modelo utilizado, as métricas conferidas, os complementos e a autoria. Gravar a intenção de arquivamento junto com a alteração e a trilha. Enviar somente após confirmação da transação. Reconciliar respostas incertas do Drive antes de repetir o envio. A permissão para elaborar o relatório não libera o documento ao público.

## UX & Interaction Patterns

Manter os filtros seguros ao navegar do resumo às reuniões. Oferecer tabela equivalente para cada gráfico, eixos e unidades legíveis, foco visível e estados anunciados ao leitor de tela. Distinguir carregamento, ausência de dados, cobertura parcial, resultado disponível e falha. Explicar a causa de lacunas também nas saídas. Permitir conferência em celular e por teclado. Para impressão comum, aproveitar a geração de PDF do navegador. Para o RSG, mostrar prévia, pendências e situação do arquivamento separadamente.

## Cross-Story Dependencies

O quadro pode avançar com mandatos e escalas antes do painel. A consulta oficial de atas sustenta o painel, seguido por resumo e análises temáticas. A publicação nominal exige o fluxo editorial. Cada saída pode integrar uma consulta já entregue. O relatório do RSG depende do painel, resumo, quadro e capacidade documental de serviço. Incorporar outras fontes somente quando previstas pelo modelo homologado.

O planejamento condicionado exige autorização expressa para implementar cada história deste Epic. Antes de uso real, conferir parâmetros, fórmulas, regras de substituição aplicáveis, publicação, acesso, exportação, cache e recuperação isolada. A homologação do provedor exige evidência operacional.
