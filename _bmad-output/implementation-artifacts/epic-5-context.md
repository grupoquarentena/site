# Epic 5 Context: Registrar, conferir e corrigir a ata regular pelo celular

## Goal

Permitir que a dupla escalada registre a reunião no celular, retome o trabalho após interrupções e confira o que será oficializado. Um recibo identifica o envio. O histórico conserva autoria e versões mesmo quando uma correção altera os indicadores ou exige rever uma comunicação.

## Stories

- Story 5.1: Abrir a ata de uma ocorrência para a dupla legitimamente escalada
- Story 5.2: Preencher contagens e valores da reunião com autossalvamento recuperável
- Story 5.3: Registrar visitas, ingressos e conquistas preservando a identidade histórica
- Story 5.4: Completar temática, partilhador, campos históricos e observações
- Story 5.5: Conferir e enviar oficialmente uma ata com recibo único
- Story 5.6: Consultar e exportar o histórico autorizado das atas
- Story 5.7: Retificar ou anular ata enviada com versões e consequências rastreáveis
- Story 5.8: Gerar e conferir um resumo sanitizado a partir da ata oficial
- Story 5.9: Enviar ou reenviar explicitamente o resumo autorizado sem duplicação

## Requirements & Constraints

Uma ocorrência tem uma única ata lógica. Verificar conta e pessoa ativas, ocorrência, janela e escala a cada operação de rascunho. Fala e chat são funções intercambiáveis da dupla. Contingência exige autoridade vigente de Coordenador Geral ou Secretário Geral, justificativa e regra homologada que distinga apoio e envio.

Manter data, hora, tipo, responsáveis, presenças, partilhas, visitas e origens, ingressos, conquistas e tempo limpo, temática, partilhador, referência e valor da 7ª Tradição, despesas, adicionais, eleições e observações. Diferenciar desconhecido de zero. Conferir totais declarados separadamente dos detalhes. Valores não movimentam a Tesouraria. Preservar nomes históricos mesmo após vínculo opcional confirmado com pessoa sem login. Recusar contato e endereço destinados ao Kit antes de persistir, inclusive em histórico ou logs. Homologar tratamento de texto misto antes do uso real.

Rascunhos ficam fora de métricas, Kit e comunicação. Conferência formal sem mudança produz ata revisada. Alteração material produz ata corrigida. Anulação retira a ata dos relatórios e conserva o passado. Reservar essas operações ao remetente original ativo, mesmo após deixar a escala, ao Coordenador Geral ou Secretário Geral vigente ou a quem tenha elevação excepcional pessoal válida. Exigir motivo e conservar a autoria original.

## Technical Decisions

Usar Laravel Policies no servidor e PostgreSQL com unicidade por ocorrência e por revisão da ata. Comparar revisão esperada dentro da transação. Gravar mudança, trilha minimizada e eventos duráveis juntos. Uma falha desfaz o conjunto. Identificar ata, ocorrência, versão, tipo, evento e correlação sem texto privado. Registrar intenções mesmo para consumidores desabilitados. Cada consumidor verifica versão e autoridade, deduplica o efeito e só chama serviços externos depois do commit. Resultado incerto exige reconciliação.

Consultar e exportar a mesma projeção autorizada com referência temporal consistente. Neutralizar fórmulas no CSV. Cifrar conteúdo privado e aplicar retenção por classe. Exigir prova de recuperação isolada antes de dados reais. Calcular vigências em America/Bahia desde meia-noite inicial até a meia-noite exclusiva seguinte ao último dia e persistir instantes em UTC.

## UX & Interaction Patterns

Em coluna única, selecionar ocorrência, conferir sugestões e origens, editar por grupos e revisar antes de confirmar. Anunciar “Salvando”, “Salvo” após confirmação do servidor ou “Falha ao salvar”. Mostrar divergências de revisão e permitir retomada sem sobrescrever outra edição. Evitar armazenamento persistente no navegador. Associar erros aos campos, preservar foco e permitir teclado e leitor de tela. Exibir recibo apenas após confirmação. Na correção, comparar versões e explicar consequências antes da ação.

## Cross-Story Dependencies

Identidade pessoal, trilha, agenda e escala alimentam a abertura. O editor recuperável sustenta listas e narrativa, que precedem a conferência. O envio alimenta consulta, correção e geração automática de prévia privada por modelo homologado. Correções solicitam revisão humana dos efeitos anteriores. Conferir publicação por classe, ocultação e versão antes de liberar resumo. Só o envio explícito da comunicação exige transporte integrado. Zoom pode sugerir total. Kit, relatórios, publicação nominal e migração consomem resultados posteriormente. A ata manual funciona sem esses serviços ou IA. O planejamento condicionado mantém todas as Stories deste Epic em backlog até autorização expressa.
