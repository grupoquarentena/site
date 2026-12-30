# Epic 7 Context: Escriturar e prestar contas sem duplicar movimentações

## Goal

O Tesoureiro deve conseguir explicar o saldo do grupo desde a abertura de cada conta até a última correção. O livro reúne lançamentos manuais e movimentos elegíveis do ASAAS. O público acompanha o uso dos recursos sem identificar quem contribuiu.

## Stories

- Story 7.1: Estruturar livro, categorias e saldo reprodutível
- Story 7.2: Efetivar entrada ou saída manual e reserva prudente
- Story 7.3: Receber ASAAS autenticado e produzir efeito financeiro único
- Story 7.4: Corrigir, categorizar, estornar e excluir logicamente lançamento
- Story 7.5: Analisar indicadores financeiros e reserva em painel próprio
- Story 7.6: Publicar prestação financeira sem identificação de contribuintes

## Requirements & Constraints

A designação vigente de Tesoureiro dá acesso ordinário ao livro detalhado e à edição. Revalidar a capacidade no servidor mesmo quando a tela já estava aberta. Coordenação, secretaria e responsáveis pelo Kit não herdam poderes financeiros. Outros servidores veem apenas projeções expressamente permitidas. A exceção institucional exige sessão pessoal elevada, temporária, justificada e auditada. Integrações têm autoria técnica própria.

O formulário confirmado e o evento autenticado elegível afetam o saldo imediatamente. Não há rascunho ou aprovação intermediária. O valor informado na ata permanece declarativo. A reserva prudente é parte do livro e pode receber movimentos manuais. Cada correção preserva a cadeia de origem, autor, motivo, valores anteriores e posteriores e impacto econômico. Uma reversão já contabilizada não pode ser aplicada novamente por outro canal.

Separar evidência restrita, dados mínimos de operação e prestação pública. A política por classe já foi decidida. Aplicar finalidade, acesso, cifra, custódia de chaves, retenção, expurgo e recuperação por classe. Os prazos iniciais de 90 dias para logs e 30 para backups dependem de homologação operacional. Não registrar pagadores em logs. Na saída pública, permitir apenas data, categoria, valor e saldo liberados, inclusive em formatos alternativos e caches.

## Technical Decisions

PostgreSQL é a fonte do saldo. Usar decimais exatos, natureza para o sinal e ordem temporal estável. Calcular a abertura uma vez, transportar o saldo anterior à janela e considerar somente efeitos vigentes. Preservar a diferença entre zero e desconhecido. Converter os limites civis de America/Bahia para UTC com início inclusivo à meia-noite e fim exclusivo à meia-noite seguinte ao último dia.

Gravar alteração, auditoria e eventual intenção de envio na mesma transação. Despachar trabalho externo após confirmação. A caixa de entrada durável permite retomar eventos se a fila falhar. Distinguir a identidade de entrega da identidade econômica por transação e tipo de movimento. Combinar restrições únicas e bloqueios para tratar concorrência. Conservar o original imutável à parte da projeção de processamento. Encaminhar divergências inconclusivas ao Tesoureiro sem alterar o saldo por suposição.

## UX & Interaction Patterns

Mostrar no formulário a consequência imediata de salvar. Exibir origem, categoria e histórico ao autorizado e explicar duplicatas sem expor dados bancários. Manter filtros e mensagens acessíveis em celular, teclado e leitor de tela. Apresentar evolução com unidade, eixos, granularidade e tabela equivalente. Identificar período, fonte e fórmula dos indicadores. Distinguir carregamento, ausência de movimentos, dados parciais, resultado disponível e falha. Evitar estimativas sem base.

## Cross-Story Dependencies

A fundação deve entregar persistência, trilha e autorização por mandato. O catálogo e a abertura sustentam separadamente o caminho manual e a integração. Ajustes usam os produtores da origem afetada. O painel pode analisar o livro manual corrigido sem ASAAS ou indicadores globais. A prestação usa o livro corrigido e a política de divulgação. O portal participa ao publicar o link. Notificações habilitadas usam o envio mínimo do Epic 4. Carga histórica depende dos Epics 3 e 15. O comando !saldo pertence ao Epic 12. Nenhum deles bloqueia o livro. A prestação independe da publicação nominal de ingressos.

O planejamento condicionado exige autorização expressa para implementar cada Story deste Epic. Antes da operação real, homologar contas, categorias, abertura, recuperação e cada origem separadamente. Validar autenticação, elegibilidade e compensações com o provedor, convenções de ajuste e fórmulas com os responsáveis e divulgação antes de publicar. Testes sintéticos e simulações não substituem essas provas.
