# Epic 3 Context: Diagnosticar o legado e preparar uma migração sem perda

## Goal

Produzir evidência verificável do que existe hoje, como cada campo ou regra será tratado e quais conflitos ainda exigem conferência humana. O responsável pela futura carga deve conseguir reabrir o diagnóstico e identificar, por fonte e lote, o que precisa preservar e o que impede avançar. O legado continua operando.

## Stories

- Story 3.1: Catalogar fontes e rotinas a partir de cópias autorizadas verificáveis
- Story 3.2: Mapear cada campo e regra para destino ou tratamento justificado
- Story 3.3: Varrer inconsistências e sugerir correspondências sem consolidar identidades
- Story 3.4: Registrar decisões humanas e entregar diagnóstico reabrível

## Requirements & Constraints

Trabalhar offline sobre exportações autorizadas e imutáveis. Conferir planilhas, formulários, documentos, painéis, scripts e fluxos automatizados com seus responsáveis. O inventário histórico orienta a busca. Somente evidência atual estabelece atividade. Investigar também rotinas temporariamente inativas. Preservar itens desconhecidos como bloqueios locais até classificação humana documentada. Permitir diagnósticos parciais de escopos independentes.

Rastrear origens e destinos múltiplos, fórmulas operacionais, relações e justificativas de descarte. Preservar a diferença entre ausência e zero, totais declarados e detalhes, valores informativos e lançamentos financeiros. Manter separados pessoa, conta, identidade Zoom e menção nominal histórica. O contato da coluna Z fica exclusivamente no Kit. Registros nominais históricos continuam em triagem para publicação.

Exigir conferência institucional independente da identidade, finalidade, ação, fonte, classe e vigência da autorização, inclusive ao salvar. A posse do terminal é insuficiente. Segregar Kit, tesouraria e Zoom. Aplicar a política por classe para acesso, custódia, chaves, retenção, expurgo e recuperação. Zoom tem prazo padrão de 365 dias configurável por CG/SG. Os prazos iniciais de 90 dias para logs e 30 para backups dependem de homologação operacional. Usar somente dados sintéticos até comprovar isolamento, guarda e restauração. Manter exportações e evidências privadas fora do Git.

## Technical Decisions

Usar comandos Artisan sem conexão ao banco operacional. Tratar entradas como dados passivos, inclusive links, fórmulas e macros. Homologar dialetos, formatos, limites e garantias do sistema de arquivos antes de implementar as partes correspondentes. Conservar as cópias somente para leitura e criar saídas privadas exclusivas.

O contrato proposto usa manifesto JSON e coleções JSONL em UTF-8 com referências opacas, versões e SHA-256. Distinguir etapas ainda não produzidas de arquivos obrigatórios ausentes. Registrar instantes em UTC e exibir em America/Bahia. Para períodos civis, converter à UTC da meia-noite inicial inclusiva até a meia-noite exclusiva seguinte ao último dia. Contar semestres e anos pelo calendário civil.

Validar revisão esperada e persistir cada alteração com trilha mínima e referência de integridade de forma atômica. Preservar a última geração íntegra em falhas. Conferir a cadeia contra referência sob custódia independente. Verificar autoria separadamente. Reproduzir resultados com as mesmas fontes, regras, parâmetros e mapa, isolando tempos e identificadores de tentativa.

## UX & Interaction Patterns

Conduzir catálogo, edição, análise e revisão pelo terminal, fora do painel administrativo. Mostrar totais, cobertura, referências opacas e pendências por escopo. Reservar detalhes ao revisor autorizado. Explicar concordâncias, divergências e atributos indisponíveis sem revelar informações privadas. Permitir confirmar uma proposta específica, rejeitá-la, manter registros distintos ou adiar. Uma sugestão, mesmo assistida por IA, nunca resolve identidade sozinha. Só anunciar sucesso depois da gravação íntegra.

## Cross-Story Dependencies

A fundação serve de referência para 3.1, que independe do término do Epic 1. Reutilizar a trilha disponível sem duplicar o registro autoritativo. O mapa de 3.2 consome o catálogo. A análise de 3.3 depende de ambos. A revisão de 3.4 usa mapa e achados e exige nova análise após correção do mapa.

O Epic 15 deverá revalidar autoridade, compatibilidade, destinos, bloqueios, reconciliação, backup, restauração e aceite antes das operações correspondentes. O diagnóstico não executa carga, fusão, publicação ou virada. O parecer com ressalvas foi aceito e só a Story 1.1 tem implementação autorizada. Cada Story deste Epic depende de autorização expressa do responsável.
