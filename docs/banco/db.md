# Banco de dados — Grupo QuarenteNA

Catálogo gerado do PostgreSQL local pelo script `scripts/banco-atualizar.sh`. Não editar manualmente.

| Tabela | Coluna | Tipo | Nulo |
|---|---|---|---|
| auditorias | id | bigint | NO |
| auditorias | usuario_id | bigint | YES |
| auditorias | ator_tipo | character varying | NO |
| auditorias | ator_referencia | character varying | YES |
| auditorias | correlacao_id | uuid | NO |
| auditorias | origem | character varying | NO |
| auditorias | ip_origem | character varying | YES |
| auditorias | user_agent | text | YES |
| auditorias | modulo | character varying | NO |
| auditorias | justificativa | text | YES |
| auditorias | tipo_acesso | character varying | YES |
| auditorias | acao | character varying | NO |
| auditorias | entidade | character varying | YES |
| auditorias | entidade_id | character varying | YES |
| auditorias | antes_redigido | jsonb | YES |
| auditorias | depois_redigido | jsonb | YES |
| auditorias | ocorrido_em | timestamp with time zone | NO |
| auditorias | sessao_elevada_id | bigint | YES |
| cache | key | character varying | NO |
| cache | value | text | NO |
| cache | expiration | integer | NO |
| cache_locks | key | character varying | NO |
| cache_locks | owner | character varying | NO |
| cache_locks | expiration | integer | NO |
| configuracoes | id | bigint | NO |
| configuracoes | chave | character varying | NO |
| configuracoes | versao | bigint | NO |
| configuracoes | valor_publicavel | jsonb | NO |
| configuracoes | autor_id | bigint | NO |
| configuracoes | criado_em | timestamp with time zone | NO |
| confirmacoes_servico | id | bigint | NO |
| confirmacoes_servico | designacao_id | bigint | NO |
| confirmacoes_servico | regra_id | bigint | NO |
| confirmacoes_servico | versao_regra | bigint | NO |
| confirmacoes_servico | confirmador_ref | character varying | NO |
| confirmacoes_servico | registrado_por_usuario_id | bigint | NO |
| confirmacoes_servico | motivo | character varying | NO |
| confirmacoes_servico | referencia | character varying | NO |
| confirmacoes_servico | correlacao_id | uuid | NO |
| confirmacoes_servico | estado | character varying | NO |
| confirmacoes_servico | revisao | bigint | NO |
| confirmacoes_servico | processado_em | timestamp with time zone | YES |
| confirmacoes_servico | created_at | timestamp with time zone | YES |
| confirmacoes_servico | updated_at | timestamp with time zone | YES |
| credenciais_integracao | id | bigint | NO |
| credenciais_integracao | integracao_id | bigint | NO |
| credenciais_integracao | provedor | character varying | NO |
| credenciais_integracao | segredo_ref | character varying | NO |
| credenciais_integracao | segredo_cifrado | text | YES |
| credenciais_integracao | rotacionado_em | timestamp with time zone | NO |
| credenciais_integracao | versao | bigint | NO |
| credenciais_integracao | confirmada_em | timestamp with time zone | YES |
| credenciais_integracao | criado_por | bigint | YES |
| credenciais_integracao | created_at | timestamp with time zone | YES |
| credenciais_integracao | updated_at | timestamp with time zone | YES |
| credenciais_integracao | endpoint_confirmado | character varying | YES |
| custodias | id | bigint | NO |
| custodias | instalacao_id | character varying | NO |
| custodias | usuario_id | bigint | NO |
| custodias | referencia_cofre | character varying | NO |
| custodias | politica_versao | character varying | NO |
| custodias | versao | bigint | NO |
| custodias | metodo_mfa | character varying | NO |
| custodias | verificador | character varying | NO |
| custodias | estado | character varying | NO |
| custodias | revisao | bigint | NO |
| custodias | revogada_em | timestamp with time zone | YES |
| custodias | created_at | timestamp with time zone | YES |
| custodias | updated_at | timestamp with time zone | YES |
| designacoes_servico | id | bigint | NO |
| designacoes_servico | pessoa_id | bigint | NO |
| designacoes_servico | encargo_id | bigint | NO |
| designacoes_servico | inicio | timestamp with time zone | NO |
| designacoes_servico | termino | timestamp with time zone | NO |
| designacoes_servico | status | character varying | NO |
| designacoes_servico | created_at | timestamp with time zone | YES |
| designacoes_servico | updated_at | timestamp with time zone | YES |
| designacoes_servico | revisao | bigint | NO |
| designacoes_servico | motivo | character varying | YES |
| designacoes_servico | decisao_ref | character varying | YES |
| designacoes_servico | substitui_id | bigint | YES |
| designacoes_servico | encerrada_em | timestamp with time zone | YES |
| designacoes_servico | terminado_por_usuario_id | bigint | YES |
| designacoes_servico | motivo_termino | character varying | YES |
| designacoes_servico | fundamento_ref | character varying | YES |
| designacoes_servico | efetivo_em | timestamp with time zone | YES |
| designacoes_servico | registrado_em | timestamp with time zone | YES |
| designacoes_servico | horario_reuniao_id | bigint | YES |
| encargos | id | bigint | NO |
| encargos | codigo | character varying | NO |
| encargos | nome | character varying | NO |
| encargos | tipo | character varying | YES |
| encargos | ativo | boolean | NO |
| encargos | created_at | timestamp with time zone | YES |
| encargos | updated_at | timestamp with time zone | YES |
| encargos | responsabilidades | jsonb | NO |
| encargos | duracao_quantidade | smallint | NO |
| encargos | duracao_unidade | character varying | NO |
| encargos | decisao_ref | character varying | NO |
| encargos | revisao | bigint | NO |
| escalas_reuniao | id | bigint | NO |
| escalas_reuniao | ocorrencia_id | bigint | NO |
| escalas_reuniao | designacao_servico_id | bigint | NO |
| escalas_reuniao | pessoa_id | bigint | NO |
| escalas_reuniao | usuario_id | bigint | NO |
| escalas_reuniao | funcao | character varying | NO |
| escalas_reuniao | aptidao_ref | character varying | NO |
| escalas_reuniao | inicio_utc | timestamp with time zone | NO |
| escalas_reuniao | fim_utc | timestamp with time zone | NO |
| escalas_reuniao | anterior_id | bigint | YES |
| escalas_reuniao | autor_id | bigint | NO |
| escalas_reuniao | motivo | character varying | NO |
| escalas_reuniao | versao | bigint | NO |
| escalas_reuniao | registrada_em | timestamp with time zone | NO |
| escalas_reuniao | substituida_em | timestamp with time zone | YES |
| escalas_reuniao | created_at | timestamp with time zone | YES |
| escalas_reuniao | updated_at | timestamp with time zone | YES |
| eventos_outbox | id | bigint | NO |
| eventos_outbox | tipo | character varying | NO |
| eventos_outbox | versao_contrato | character varying | NO |
| eventos_outbox | chave_evento | character varying | NO |
| eventos_outbox | solicitacao_id | bigint | NO |
| eventos_outbox | ocorrido_em | timestamp with time zone | NO |
| eventos_outbox | correlacao | character varying | NO |
| eventos_outbox | categoria | character varying | NO |
| eventos_outbox | finalidade | character varying | NO |
| eventos_outbox | intencoes | jsonb | NO |
| eventos_outbox | estado | character varying | NO |
| eventos_outbox | created_at | timestamp with time zone | YES |
| eventos_outbox | updated_at | timestamp with time zone | YES |
| execucoes_rotinas | id | bigint | NO |
| execucoes_rotinas | rotina_id | bigint | YES |
| execucoes_rotinas | rotina_chave | character varying | NO |
| execucoes_rotinas | iniciada_em | timestamp with time zone | NO |
| execucoes_rotinas | terminada_em | timestamp with time zone | YES |
| execucoes_rotinas | status | character varying | NO |
| execucoes_rotinas | correlacao | character varying | NO |
| execucoes_rotinas | erro_redigido | character varying | YES |
| execucoes_rotinas | heartbeat_em | timestamp with time zone | YES |
| execucoes_rotinas | created_at | timestamp with time zone | YES |
| execucoes_rotinas | updated_at | timestamp with time zone | YES |
| failed_jobs | id | bigint | NO |
| failed_jobs | uuid | character varying | NO |
| failed_jobs | connection | text | NO |
| failed_jobs | queue | text | NO |
| failed_jobs | payload | text | NO |
| failed_jobs | exception | text | NO |
| failed_jobs | failed_at | timestamp with time zone | NO |
| grupos_mensagem | id | bigint | NO |
| grupos_mensagem | nome | character varying | NO |
| grupos_mensagem | identificador_cipher | text | NO |
| grupos_mensagem | identificador_hash | character varying | NO |
| grupos_mensagem | finalidade | character varying | NO |
| grupos_mensagem | ativo | boolean | NO |
| grupos_mensagem | autorizado_por | bigint | YES |
| grupos_mensagem | autorizado_em | timestamp with time zone | YES |
| grupos_mensagem | created_at | timestamp with time zone | YES |
| grupos_mensagem | updated_at | timestamp with time zone | YES |
| horarios_reuniao | id | bigint | NO |
| horarios_reuniao | reuniao_id | bigint | NO |
| horarios_reuniao | encargo_id | bigint | NO |
| horarios_reuniao | dia_semana | smallint | NO |
| horarios_reuniao | inicio_local | time without time zone | NO |
| horarios_reuniao | fim_local | time without time zone | NO |
| horarios_reuniao | fuso | character varying | NO |
| horarios_reuniao | ativo | boolean | NO |
| horarios_reuniao | versao | bigint | NO |
| horarios_reuniao | created_at | timestamp with time zone | YES |
| horarios_reuniao | updated_at | timestamp with time zone | YES |
| inicializacoes | id | bigint | NO |
| inicializacoes | instalacao_id | character varying | NO |
| inicializacoes | singleton | boolean | NO |
| inicializacoes | prova_id | character varying | NO |
| inicializacoes | consumida_em | timestamp with time zone | NO |
| inicializacoes | operador_id | bigint | NO |
| inicializacoes | beneficiario_id | bigint | NO |
| inicializacoes | designacao_id | bigint | NO |
| inicializacoes | auditoria_id | bigint | NO |
| inicializacoes | aprovador | character varying | NO |
| inicializacoes | referencia | character varying | NO |
| inicializacoes | digest | character varying | NO |
| integracoes | id | bigint | NO |
| integracoes | chave | character varying | NO |
| integracoes | nome | character varying | NO |
| integracoes | endpoint | character varying | YES |
| integracoes | versao_api | character varying | NO |
| integracoes | webhook_url | character varying | YES |
| integracoes | parametros | jsonb | YES |
| integracoes | ativo | boolean | NO |
| integracoes | editavel_por | character varying | NO |
| integracoes | escopo | character varying | NO |
| integracoes | modificado_por | bigint | YES |
| integracoes | revisao | bigint | NO |
| integracoes | created_at | timestamp with time zone | YES |
| integracoes | updated_at | timestamp with time zone | YES |
| integracoes | teste_seq | bigint | NO |
| job_batches | id | character varying | NO |
| job_batches | name | character varying | NO |
| job_batches | total_jobs | integer | NO |
| job_batches | pending_jobs | integer | NO |
| job_batches | failed_jobs | integer | NO |
| job_batches | failed_job_ids | text | NO |
| job_batches | options | text | YES |
| job_batches | cancelled_at | integer | YES |
| job_batches | created_at | integer | NO |
| job_batches | finished_at | integer | YES |
| jobs | id | bigint | NO |
| jobs | queue | character varying | NO |
| jobs | payload | text | NO |
| jobs | attempts | smallint | NO |
| jobs | reserved_at | integer | YES |
| jobs | available_at | integer | NO |
| jobs | created_at | integer | NO |
| mensagens_saida | id | bigint | NO |
| mensagens_saida | grupo_id | bigint | YES |
| mensagens_saida | destinatario_cipher | text | YES |
| mensagens_saida | modelo_chave | character varying | NO |
| mensagens_saida | modelo_versao | bigint | NO |
| mensagens_saida | dono_modulo | character varying | NO |
| mensagens_saida | origem | character varying | NO |
| mensagens_saida | correlacao | character varying | NO |
| mensagens_saida | status | character varying | NO |
| mensagens_saida | chave_idempotencia | character varying | NO |
| mensagens_saida | externo_id | character varying | YES |
| mensagens_saida | tentativas | integer | NO |
| mensagens_saida | agendada_em | timestamp with time zone | YES |
| mensagens_saida | proxima_tentativa_em | timestamp with time zone | YES |
| mensagens_saida | atualizado_em | timestamp with time zone | NO |
| mensagens_saida | rotina_id | bigint | YES |
| mensagens_saida | origem_versao | bigint | YES |
| mensagens_saida | evento_id | bigint | YES |
| mensagens_saida | papel | character varying | YES |
| mensagens_saida | erro_redigido | character varying | YES |
| mensagens_saida | contexto_cifrado | text | YES |
| mensagens_saida | criado_por | bigint | YES |
| mensagens_saida | created_at | timestamp with time zone | YES |
| mensagens_saida | updated_at | timestamp with time zone | YES |
| mensagens_saida | ultima_tentativa_provedor_em | timestamp with time zone | YES |
| mensagens_saida | falha_provedor_em | timestamp with time zone | YES |
| mensagens_saida | modelo_id | bigint | YES |
| migrations | id | integer | NO |
| migrations | migration | character varying | NO |
| migrations | batch | integer | NO |
| modelos_mensagem | id | bigint | NO |
| modelos_mensagem | chave | character varying | NO |
| modelos_mensagem | nome | character varying | NO |
| modelos_mensagem | tipo | character varying | NO |
| modelos_mensagem | ativo | boolean | NO |
| modelos_mensagem | conteudo_cipher | text | YES |
| modelos_mensagem | variaveis | jsonb | NO |
| modelos_mensagem | versao | bigint | NO |
| modelos_mensagem | revisao | bigint | NO |
| modelos_mensagem | aprovado_em | timestamp with time zone | YES |
| modelos_mensagem | autor_id | bigint | YES |
| modelos_mensagem | created_at | timestamp with time zone | YES |
| modelos_mensagem | updated_at | timestamp with time zone | YES |
| ocorrencias_reuniao | id | bigint | NO |
| ocorrencias_reuniao | horario_reuniao_id | bigint | NO |
| ocorrencias_reuniao | reuniao_id | bigint | NO |
| ocorrencias_reuniao | tipo_reuniao_id | bigint | NO |
| ocorrencias_reuniao | origem | character varying | NO |
| ocorrencias_reuniao | data_local | date | NO |
| ocorrencias_reuniao | fuso | character varying | NO |
| ocorrencias_reuniao | inicio_utc | timestamp with time zone | NO |
| ocorrencias_reuniao | fim_utc | timestamp with time zone | NO |
| ocorrencias_reuniao | estado | character varying | NO |
| ocorrencias_reuniao | motivo_cancelamento | character varying | YES |
| ocorrencias_reuniao | versao | bigint | NO |
| ocorrencias_reuniao | created_at | timestamp with time zone | YES |
| ocorrencias_reuniao | updated_at | timestamp with time zone | YES |
| ocorrencias_reuniao | tipo_versao | bigint | NO |
| ocorrencias_reuniao | reuniao_versao | bigint | NO |
| password_reset_tokens | email | character varying | NO |
| password_reset_tokens | token | character varying | NO |
| password_reset_tokens | created_at | timestamp with time zone | YES |
| password_reset_tokens | tentativas | smallint | NO |
| password_reset_tokens | expira_em | timestamp with time zone | YES |
| password_reset_tokens | usado_em | timestamp with time zone | YES |
| permissoes | id | bigint | NO |
| permissoes | chave | character varying | NO |
| permissoes | descricao | character varying | NO |
| permissoes | dominio | character varying | NO |
| permissoes | created_at | timestamp with time zone | YES |
| permissoes | updated_at | timestamp with time zone | YES |
| permissoes_usuario | id | bigint | NO |
| permissoes_usuario | usuario_id | bigint | NO |
| permissoes_usuario | permissao_id | bigint | NO |
| permissoes_usuario | concedida_por_usuario_id | bigint | NO |
| permissoes_usuario | escopo | character varying | NO |
| permissoes_usuario | inicio | timestamp with time zone | NO |
| permissoes_usuario | validade | timestamp with time zone | NO |
| permissoes_usuario | motivo | character varying | NO |
| permissoes_usuario | revogada_em | timestamp with time zone | YES |
| permissoes_usuario | revogada_por_usuario_id | bigint | YES |
| permissoes_usuario | motivo_revogacao | character varying | YES |
| permissoes_usuario | revisao | bigint | NO |
| permissoes_usuario | created_at | timestamp with time zone | YES |
| permissoes_usuario | updated_at | timestamp with time zone | YES |
| pessoas | id | bigint | NO |
| pessoas | nome_exibicao | text | NO |
| pessoas | nome_busca | character varying | YES |
| pessoas | ativo | boolean | NO |
| pessoas | notas_restritas | text | YES |
| pessoas | created_at | timestamp with time zone | YES |
| pessoas | updated_at | timestamp with time zone | YES |
| pessoas | telefone_cipher | text | YES |
| pessoas | email_cipher | text | YES |
| pessoas | estado | character varying | YES |
| pessoas | pais | character varying | YES |
| pessoas | revisao | bigint | NO |
| previas_modelo | id | bigint | NO |
| previas_modelo | modelo_id | bigint | NO |
| previas_modelo | versao | bigint | NO |
| previas_modelo | hash_conteudo | character varying | NO |
| previas_modelo | operador_id | bigint | NO |
| previas_modelo | criado_em | timestamp with time zone | NO |
| previas_modelo | usado_em | timestamp with time zone | YES |
| referencias_publicas | id | bigint | NO |
| referencias_publicas | rotulo | character varying | NO |
| referencias_publicas | url | text | NO |
| referencias_publicas | classificacao | character varying | NO |
| referencias_publicas | ativa | boolean | NO |
| referencias_publicas | revisao | bigint | NO |
| referencias_publicas | autor_id | bigint | NO |
| referencias_publicas | created_at | timestamp with time zone | YES |
| referencias_publicas | updated_at | timestamp with time zone | YES |
| regras_servico | id | bigint | NO |
| regras_servico | chave | character varying | NO |
| regras_servico | habilitada | boolean | NO |
| regras_servico | revisao | bigint | NO |
| regras_servico | autor_id | bigint | YES |
| regras_servico | created_at | timestamp with time zone | YES |
| regras_servico | updated_at | timestamp with time zone | YES |
| reunioes | id | bigint | NO |
| reunioes | tipo_padrao_id | bigint | NO |
| reunioes | nome | character varying | NO |
| reunioes | ativo | boolean | NO |
| reunioes | zoom_url_publica | character varying | YES |
| reunioes | zoom_id_publico | character varying | YES |
| reunioes | orientacao_publica | character varying | YES |
| reunioes | versao | bigint | NO |
| reunioes | created_at | timestamp with time zone | YES |
| reunioes | updated_at | timestamp with time zone | YES |
| rotinas_programadas | id | bigint | NO |
| rotinas_programadas | chave | character varying | NO |
| rotinas_programadas | nome | character varying | NO |
| rotinas_programadas | ativo | boolean | NO |
| rotinas_programadas | agenda | jsonb | YES |
| rotinas_programadas | dono_modulo | character varying | NO |
| rotinas_programadas | proxima_execucao | timestamp with time zone | YES |
| rotinas_programadas | versao | bigint | NO |
| rotinas_programadas | modelo_chave | character varying | YES |
| rotinas_programadas | destino_ref_cipher | text | YES |
| rotinas_programadas | created_at | timestamp with time zone | YES |
| rotinas_programadas | updated_at | timestamp with time zone | YES |
| sessions | id | character varying | NO |
| sessions | user_id | bigint | YES |
| sessions | ip_address | character varying | YES |
| sessions | user_agent | text | YES |
| sessions | payload | text | NO |
| sessions | last_activity | integer | NO |
| sessoes_elevadas | id | bigint | NO |
| sessoes_elevadas | usuario_id | bigint | NO |
| sessoes_elevadas | sessao_id | character varying | NO |
| sessoes_elevadas | verificado_em | timestamp with time zone | NO |
| sessoes_elevadas | mfa_metodo | character varying | NO |
| sessoes_elevadas | aberto_em | timestamp with time zone | NO |
| sessoes_elevadas | expira_em | timestamp with time zone | NO |
| sessoes_elevadas | ultima_atividade_em | timestamp with time zone | NO |
| sessoes_elevadas | limite_inatividade_minutos | integer | NO |
| sessoes_elevadas | justificativa | character varying | NO |
| sessoes_elevadas | politica_versao | character varying | NO |
| sessoes_elevadas | versao_custodia | bigint | NO |
| sessoes_elevadas | versao_autenticacao | bigint | NO |
| sessoes_elevadas | encerrado_em | timestamp with time zone | YES |
| sessoes_elevadas | encerrado_motivo | character varying | YES |
| sessoes_elevadas | revisao | bigint | NO |
| sessoes_elevadas | created_at | timestamp with time zone | YES |
| sessoes_elevadas | updated_at | timestamp with time zone | YES |
| solicitacoes_atendimento | id | bigint | NO |
| solicitacoes_atendimento | protocolo | character varying | NO |
| solicitacoes_atendimento | categoria | character varying | NO |
| solicitacoes_atendimento | assunto_cifrado | text | YES |
| solicitacoes_atendimento | relato_cifrado | text | NO |
| solicitacoes_atendimento | contato_cifrado | text | YES |
| solicitacoes_atendimento | chave_ref | character varying | NO |
| solicitacoes_atendimento | contexto_protegido | character varying | NO |
| solicitacoes_atendimento | submissao_protegida | character varying | NO |
| solicitacoes_atendimento | identidade_operacao_protegida | text | NO |
| solicitacoes_atendimento | estado | character varying | NO |
| solicitacoes_atendimento | versao | bigint | NO |
| solicitacoes_atendimento | correlacao | character varying | NO |
| solicitacoes_atendimento | recebida_em | timestamp with time zone | NO |
| solicitacoes_atendimento | created_at | timestamp with time zone | YES |
| solicitacoes_atendimento | updated_at | timestamp with time zone | YES |
| solicitacoes_atendimento | responsavel_id | bigint | YES |
| solicitacoes_atendimento | alvo_tipo | character varying | YES |
| solicitacoes_atendimento | alvo_id | character varying | YES |
| solicitacoes_atendimento | pendencia | character varying | YES |
| solicitacoes_atendimento | projecao_sanitizada | text | YES |
| solicitacoes_atendimento | projecao_liberada_em | timestamp with time zone | YES |
| solicitacoes_atendimento | conferencia_ref | character varying | YES |
| solicitacoes_atendimento | contato_liberado_cifrado | text | YES |
| tentativas_mensagem | id | bigint | NO |
| tentativas_mensagem | mensagem_id | bigint | NO |
| tentativas_mensagem | tentativa | bigint | NO |
| tentativas_mensagem | iniciada_em | timestamp with time zone | NO |
| tentativas_mensagem | resultado | character varying | NO |
| tentativas_mensagem | falha_provedor | boolean | NO |
| tipos_reuniao | id | bigint | NO |
| tipos_reuniao | nome | character varying | NO |
| tipos_reuniao | formato | character varying | NO |
| tipos_reuniao | elegibilidade | character varying | NO |
| tipos_reuniao | ativo | boolean | NO |
| tipos_reuniao | versao | bigint | NO |
| tipos_reuniao | created_at | timestamp with time zone | YES |
| tipos_reuniao | updated_at | timestamp with time zone | YES |
| tratamentos_atendimento | id | bigint | NO |
| tratamentos_atendimento | solicitacao_id | bigint | NO |
| tratamentos_atendimento | versao | bigint | NO |
| tratamentos_atendimento | autor_id | bigint | NO |
| tratamentos_atendimento | instante_utc | timestamp with time zone | NO |
| tratamentos_atendimento | acao | character varying | NO |
| tratamentos_atendimento | estado | character varying | NO |
| tratamentos_atendimento | decisao | character varying | YES |
| tratamentos_atendimento | motivo | character varying | YES |
| tratamentos_atendimento | conferencia_ref | character varying | YES |
| tratamentos_atendimento | projecao_sanitizada | text | YES |
| tratamentos_atendimento | efeito_ref | character varying | YES |
| tratamentos_atendimento | encaminhamento_ref | character varying | YES |
| tratamentos_atendimento | resposta_cifrada | text | YES |
| tratamentos_atendimento | destino_canal_cifrado | text | YES |
| tratamentos_atendimento | resultado | character varying | YES |
| tratamentos_atendimento | correlacao | character varying | NO |
| tratamentos_atendimento | created_at | timestamp with time zone | YES |
| tratamentos_atendimento | updated_at | timestamp with time zone | YES |
| tratamentos_atendimento | evidencia_ref | character varying | YES |
| usuarios | id | bigint | NO |
| usuarios | pessoa_id | bigint | NO |
| usuarios | email | character varying | NO |
| usuarios | password | character varying | NO |
| usuarios | ativo | boolean | NO |
| usuarios | remember_token | character varying | YES |
| usuarios | created_at | timestamp with time zone | YES |
| usuarios | updated_at | timestamp with time zone | YES |
| usuarios | versao_autenticacao | bigint | NO |
| usuarios | revisao | bigint | NO |
| usuarios | pendente_ativacao | boolean | NO |
| versoes_modelo | id | bigint | NO |
| versoes_modelo | modelo_id | bigint | NO |
| versoes_modelo | versao | bigint | NO |
| versoes_modelo | conteudo_cipher | text | NO |
| versoes_modelo | variaveis | jsonb | NO |
| versoes_modelo | autor_id | bigint | NO |
| versoes_modelo | criado_em | timestamp with time zone | NO |
| versoes_modelo | aprovado_em | timestamp with time zone | YES |
