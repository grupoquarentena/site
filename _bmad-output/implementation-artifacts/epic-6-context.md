# Epic 6 Context: Atender o Kit ingresso do pedido à entrega, com sigilo

## Goal

Permitir que o Coordenador Kit acompanhe cada ingresso oficial desde a pendência até a entrega ou devolução. O fluxo protege o contato e a localização do ingressante, preserva a história das decisões e continua utilizável quando um fornecedor fica indisponível.

## Stories

- Story 6.1: Gerar pendência única de Kit a partir do ingresso oficial
- Story 6.2: Proteger cadastro, contatos e fila exclusiva do Kit
- Story 6.3: Solicitar endereço pelo canal privado autorizado
- Story 6.4: Validar CEP e movimentar estados da pendência
- Story 6.5: Registrar expedição e avisar em canais privados
- Story 6.6: Consultar Correios por adaptador privado e registrar eventos únicos
- Story 6.7: Concluir estados de entrega e consultar painel privativo

## Requirements & Constraints

Um ingresso oficial gera no máximo um Kit, mesmo com reenvio, revisão ou processamento simultâneo. Rascunho não dispara atendimento. Correção ou anulação exige alerta privado e decisão humana justificada. Preservar uma remessa já expedida e reconciliar eventos atrasados com a versão oficial.

O ingressante pode não ter login. Reservar fila, observações, endereço, contato, comprovante e rastreio ao Coordenador Kit em exercício. Administração geral e tesouraria não herdam acesso. Intervenção excepcional exige sessão pessoal elevada, MFA, motivo, prazo e autoria reforçada. Recusar a leitura sensível se falhar o registro da auditoria.

Solicitar endereço exclusivamente em canal privado autorizado. Avisar ingressante e responsável pelo Kit individualmente quando couber, conservando o resultado de cada destino. Grupos só podem receber totais não identificáveis quando autorizados. Impedir vazamentos também em filtros, erros, caches, exportações e diagnósticos.

## Technical Decisions

Manter no PostgreSQL o vínculo único com o ingresso, contatos e endereços segregados, histórico de estados, remessas e eventos postais deduplicados. Cifrar dados privados na aplicação. Aplicar a política por classe e comprovar custódia, expurgo e recuperação isolada antes de usar dados reais. Interpretar períodos civis em America/Bahia, do início do primeiro dia até o início exclusivo do dia posterior ao último. Persistir instantes em UTC e preservar valores desconhecidos.

Revalidar versão e autoridade no momento da alteração ou entrega. Gravar mudança, trilha e obrigação de comunicação na mesma transação. Processar a outbox após confirmação, distinguindo aceite do provedor de entrega comprovada. Reconciliar resultados incertos antes de repetir. Usar autorização institucional nas rotinas automáticas.

Consultar remessas abertas por REST autenticada em rede privada. O serviço Python separado fornece eventos auxiliares. Validar e ordenar respostas, limitar tentativas e manter o último evento confiável durante falhas. Homologar autenticação, limites, retenção auxiliar, termos e contingência com o serviço real antes de ativar a automação.

## UX & Interaction Patterns

Priorizar fila móvel com estado, espera e próxima providência. Mostrar detalhes em tela exclusiva, com observações protegidas e revisões visíveis. Conferir sugestões de CEP sem sobrescrever a digitação. Distinguir verificar, falta endereço, falta enviar, enviado, recebido, devolvido e cancelado. Exibir histórico com instante e local disponíveis, filtros por período, responsável e estado e indicação clara de falha ou pendência.

Usar coluna única em telas pequenas, rótulos explícitos, navegação por teclado e mensagens anunciadas ao leitor de tela. Oferecer alternativa manual segura quando faltar canal ou integração. Confirmar sucesso somente após persistência.

## Cross-Story Dependencies

A fila consome eventos oficiais da ata e depende dos controles de mandato e auditoria. O atendimento geral só pode encaminhar conteúdo privado pelo percurso aprovado de proteção do original. A expedição aceita endereço já obtido legitimamente. O transporte compartilhado viabiliza disparos privados. Consulta, atualização manual e painel próprio independem da automação postal e do painel geral. A implementação de cada Story requer autorização expressa do responsável.
