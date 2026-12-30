# Epic 14 Context: Manter o serviço recuperável, documentado e replicável

<!-- Compiled from planning artifacts. Edit freely. Regenerate with compile-epic-context if planning docs change. -->

## Goal

Permitir que outro responsável instale, opere e recupere o serviço usando instruções versionadas e evidências verificáveis. O grupo deve conseguir retomar o trabalho após uma falha, preservar o acervo antes de cada migração e compartilhar a solução com outro grupo sem transferir identidades, conteúdo privado ou acesso à infraestrutura.

## Stories

- Story 14.1: Produzir backup consistente do PostgreSQL e verificar integridade
- Story 14.2: Restaurar banco e dependências em ambiente isolado
- Story 14.3: Preservar exportações e arquivos antes de cada lote de migração
- Story 14.4: Documentar instalação Docker e validar origem HTTPS isolada
- Story 14.5: Publicar orientação operacional curta e administração segura
- Story 14.6: Preparar fork limpo sem herdar dados, sessões ou segredos

## Requirements & Constraints

O planejamento condicionado permite preparar as especificações. Cada implementação deste Epic depende de autorização expressa do responsável. Usar dados sintéticos nos ensaios. Separar as permissões para acessar fontes reais, publicar imagens, alterar a rede, executar migrações e promover produção. Limitar cada prova aos componentes efetivamente incluídos na entrega.

Exigir cópia consistente e recuperação demonstrada antes do primeiro dado operacional. Repetir a prova ao incluir outra classe de dados, documentos cotidianos ou novas chaves. Conferir arquivos privados e documentos externos junto com o banco. Manter a última cópia íntegra protegida durante falhas e repetições. Medir a recuperação antes de pactuar tempo de retomada e perda aceitável.

Aplicar finalidade, acesso, retenção, custódia, cifra, expurgo e recuperação por classe. O prazo padrão do Zoom é de 365 dias, configurável pela coordenação ou secretaria geral. Os prazos iniciais de 90 dias para logs e 30 dias para backups dependem de homologação operacional. Impedir que a restauração devolva acesso revogado ou informação eliminada. Segregar Kit e tesouraria inclusive nas amostras e evidências.

## Technical Decisions

Usar PostgreSQL 17 e armazenamento privado com cópia cifrada fora do volume único e da rede pública. Vincular o ponto consistente aos hashes, versões dos arquivos e referências às chaves sob custódia separada. Conferir resultados em ambiente isolado, com saídas bloqueadas desde a inicialização. Reconciliar efeitos externos com registros independentes antes da retomada autorizada. Manter resultados incertos bloqueados para intervenção humana.

A prova de instalação inédita deve ser independente do solicitante e da base restaurável. Preservar o consumo da inicialização após recuperação. Cada grupo recebe instância, identidade e chaves próprias. Qualquer elevação excepcional exige sessão pessoal, justificativa, prazo e auditoria. Revalidar capacidades pelo encargo vigente a cada ação.

Reproduzir a instalação Docker com dependências fixadas. Manter a origem privada atrás do Cloudflare Tunnel, verificar HTTPS e confiança nos proxies e identificar imagens por digest ou SHA. Ensaiar perda e retorno do acesso e reversão da versão sob autorização específica.

## UX & Interaction Patterns

Organizar a ajuda por tarefa e audiência, com passos curtos, pré-condições, resultado visível, falhas e retomada. Explicar indisponibilidade do banco separadamente da falha de um provedor. Preservar anonimato em mensagens, capturas e diagnósticos. Validar em celular, com teclado, leitor de tela e ampliação. Observar uma pessoa elegível executar a tarefa sem ajuda oral e repetir o trecho corrigido. Reservar a operação extraordinária de migração à linha de comando.

## Cross-Story Dependencies

A fundação permite iniciar a prova de backup. A restauração consome o conjunto verificado e antecede a preservação de cada lote com fontes autorizadas pelo diagnóstico do acervo. A homologação do domínio requer a página pública entregue. Atualizar a orientação quando cada fluxo ficar disponível. Para distribuir um fork, combinar instalação reproduzível, isolamento da recuperação e mecanismos institucionais de inicialização e contingência.

Antes de expor uma versão, conferir domínio, marca pública, segurança de cada rota, recuperação do escopo e aprovações operacionais. Manter o histórico sem reconciliação fora da publicação. O aceite integrado depende de homologação real dos provedores aplicáveis e dos ensaios técnicos e humanos.
