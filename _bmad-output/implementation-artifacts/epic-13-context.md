# Epic 13 Context: Apoiar aprendizado e literatura com IA habilitada conscientemente

## Goal

Permitir que servidores escolham acervos e habilitem assistência para aprendizado, literatura e comunicação com controle sobre fontes e destinatários. Visitantes devem conseguir conferir a origem de uma resposta. A indisponibilidade de qualquer provedor deve preservar o site, a agenda, o registro de atas, o serviço, a tesouraria e a migração.

## Stories

- Story 13.1: Configurar provedor de IA compatível sem ativação implícita
- Story 13.2: Integrar NotebookLM-py privado e observar disponibilidade
- Story 13.3: Cadastrar notebooks por finalidade e fontes permitidas
- Story 13.4: Responder consulta pública somente com literatura autorizada
- Story 13.5: Programar meditação e treinamento para destinos permitidos
- Story 13.6: Habilitar resumo de conversas apenas sob política específica

## Requirements & Constraints

Começar com cada finalidade e rotina desligada. Cadastrar credenciais, testar conexão ou aprovar uma fonte não autoriza processamento. Exigir decisão explícita sobre fornecedor, termos, direitos, modelo aplicável, limites, transferência e audiência antes de habilitar o uso correspondente. Preservar autoria humana e revisão editorial. A aprovação do planejamento ainda exige autorização expressa do responsável para implementar qualquer entrega deste Epic.

Servidores mantêm as fontes manualmente. Separar literatura pública de treinamento e meditação, inclusive em alterações de configuração. A consulta anônima só pode usar o acervo público aprovado, sob limite de uso e sem guarda permanente de perguntas por padrão. Vincular afirmações a referências verificáveis e indicar quando falta fundamento.

Restringir publicações programadas aos destinos aprovados, principalmente grupos de WhatsApp. Para resumir conversas, exigir permissão específica por canal, finalidade, janela e audiência antes de captar qualquer corpo. Minimizar a entrada antes da transferência e revisar também a saída. Interromper captura ao revogar autorização e aplicar expurgo. Uma conversa não comprova presença nem integra a ata oficial.

## Technical Decisions

Separar a configuração compatível com OpenAI do adaptador NotebookLM-py. Proteger chaves no cofre e mascarar credenciais. Operar o componente remoto em serviço privado Docker/Swarm, sem hostname público, com perfil Google em volume protegido e segredo separado. Coordenar acesso ao perfil mutável. Fixar a versão homologada e conferir autenticação, diagnóstico e operações realmente suportadas antes de atualizar.

Manter identidade externa única por notebook. Versionar prompt, formato e escopo com responsável e comparar revisões ao salvar. Registrar qual configuração a rotina resolveu, inclusive quando herdada. Usar calendário de America/Bahia e persistir instantes UTC. Revalidar capacidade e escopo no servidor antes de cada efeito. Vincular atores técnicos à autorização institucional da rotina.

Gravar alteração, auditoria mínima e intenção durável de envio na mesma transação. Executar chamadas externas após confirmação. Deduplicar por ocorrência, tipo, destino e versão. Encaminhar resultados incertos para conferência humana antes de repetir. Aplicar a política por classe a chaves, retenção, descarte e recuperação. Verificar concorrência e reversão em PostgreSQL real.

## UX & Interaction Patterns

Apresentar estado de habilitação, saúde, finalidade e ação disponível em linguagem simples. Oferecer prévia sanitizada, edição de prompt e formato, seleção de grupo e horário quando aplicáveis. Distinguir ausência de fonte de falha técnica. Renderizar o conteúdo público essencial no servidor sem aguardar IA. Em telas pequenas, manter uma coluna, rótulos visíveis, foco previsível e avisos anunciados por leitor de tela.

## Cross-Story Dependencies

Partir da autorização vigente, proteção de segredos e auditoria da fundação. Aproveitar configuração segura de integrações quando disponível. O adaptador privado sustenta o catálogo, que alimenta a consulta no portal e a programação pelo transporte compartilhado. Reutilizar o agendador sem depender de avisos de mandato. Apenas o resumo de conversas exige recepção autenticada e identificação do canal de origem. O catálogo e a consulta dispensam a conclusão dos módulos de publicação e comandos.

Usar dados sintéticos em desenvolvimento. Antes de dados reais, comprovar recuperação isolada e controles por classe. Antes de encerrar, verificar todos os requisitos compostos, cenários negativos e contratos reais de cada integração com aceite humano. Simulações locais não homologam fornecedores.
