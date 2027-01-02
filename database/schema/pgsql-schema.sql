--
-- PostgreSQL database dump
--

\restrict 5BDd9KhajWBBvxegaJEZ32aCqgQKvQpb3eLk6RFIFqOwcAxkAcetRPYD4eMPooE

-- Dumped from database version 17.12
-- Dumped by pg_dump version 17.12

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: auditorias_append_only(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.auditorias_append_only() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    RAISE EXCEPTION 'auditorias é append-only: % não é permitido', TG_OP;
END;
$$;


--
-- Name: escalas_reuniao_integridade(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.escalas_reuniao_integridade() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM usuarios u WHERE u.id = NEW.usuario_id AND u.pessoa_id = NEW.pessoa_id) THEN
        RAISE EXCEPTION 'escalas_reuniao: usuario_id não pertence à pessoa';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM designacoes_servico d WHERE d.id = NEW.designacao_servico_id AND d.pessoa_id = NEW.pessoa_id) THEN
        RAISE EXCEPTION 'escalas_reuniao: designacao_servico_id não pertence à pessoa';
    END IF;
    RETURN NEW;
END;
$$;


--
-- Name: quarentena_bloqueia_acumulo_mesa(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.quarentena_bloqueia_acumulo_mesa() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
DECLARE v_tipo varchar;
BEGIN
    IF NEW.status <> 'ativo' THEN
        RETURN NEW;
    END IF;
    SELECT tipo INTO v_tipo FROM encargos WHERE id = NEW.encargo_id;
    IF v_tipo IS DISTINCT FROM 'mesa' THEN
        RETURN NEW;
    END IF;
    PERFORM pg_advisory_xact_lock(hashtext('quarentena:mesa:' || NEW.pessoa_id::text)::bigint);
    IF EXISTS (
        SELECT 1 FROM designacoes_servico d
        JOIN encargos e ON e.id = d.encargo_id
        WHERE d.pessoa_id = NEW.pessoa_id
          AND d.status = 'ativo'
          AND e.tipo = 'mesa'
          AND d.id <> COALESCE(NEW.id, -1)
          AND d.inicio < NEW.termino
          AND d.termino > NEW.inicio
    ) THEN
        RAISE EXCEPTION 'D4: pessoa não pode acumular dois encargos da Mesa no mesmo período' USING ERRCODE = '23514';
    END IF;
    RETURN NEW;
END;
$$;


--
-- Name: quarentena_bloqueia_mutacao(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.quarentena_bloqueia_mutacao() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    RAISE EXCEPTION 'Registro imutável: %', TG_TABLE_NAME USING ERRCODE = '55000';
END;
$$;


--
-- Name: quarentena_impede_mudanca_tipo_encargo(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.quarentena_impede_mudanca_tipo_encargo() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF NEW.tipo IS DISTINCT FROM OLD.tipo THEN
        RAISE EXCEPTION 'D4: tipo do encargo é imutável (moderação/mesa)' USING ERRCODE = '23514';
    END IF;
    RETURN NEW;
END;
$$;


--
-- Name: quarentena_protege_versao_modelo(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.quarentena_protege_versao_modelo() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
 IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Versão de modelo não pode ser excluída'; END IF;
 IF NEW.modelo_id IS DISTINCT FROM OLD.modelo_id OR NEW.versao IS DISTINCT FROM OLD.versao OR NEW.conteudo_cipher IS DISTINCT FROM OLD.conteudo_cipher OR NEW.variaveis::text IS DISTINCT FROM OLD.variaveis::text OR NEW.autor_id IS DISTINCT FROM OLD.autor_id OR NEW.criado_em IS DISTINCT FROM OLD.criado_em OR (OLD.aprovado_em IS NOT NULL AND NEW.aprovado_em IS DISTINCT FROM OLD.aprovado_em) THEN RAISE EXCEPTION 'Versão de modelo é imutável'; END IF;
 RETURN NEW;
END; $$;


SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: auditorias; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.auditorias (
    id bigint NOT NULL,
    usuario_id bigint,
    ator_tipo character varying(20) NOT NULL,
    ator_referencia character varying(120),
    correlacao_id uuid NOT NULL,
    origem character varying(30) NOT NULL,
    ip_origem character varying(45),
    user_agent text,
    modulo character varying(60) NOT NULL,
    justificativa text,
    tipo_acesso character varying(30),
    acao character varying(120) NOT NULL,
    entidade character varying(60),
    entidade_id character varying(64),
    antes_redigido jsonb,
    depois_redigido jsonb,
    ocorrido_em timestamp(0) with time zone NOT NULL,
    sessao_elevada_id bigint,
    CONSTRAINT auditorias_ator_tipo_check CHECK (((ator_tipo)::text = ANY ((ARRAY['usuario'::character varying, 'integracao'::character varying, 'job'::character varying, 'sistema'::character varying, 'publico'::character varying])::text[])))
);


--
-- Name: auditorias_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.auditorias_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: auditorias_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.auditorias_id_seq OWNED BY public.auditorias.id;


--
-- Name: cache; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration integer NOT NULL
);


--
-- Name: cache_locks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration integer NOT NULL
);


--
-- Name: configuracoes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.configuracoes (
    id bigint NOT NULL,
    chave character varying(80) NOT NULL,
    versao bigint NOT NULL,
    valor_publicavel jsonb NOT NULL,
    autor_id bigint NOT NULL,
    criado_em timestamp(0) with time zone NOT NULL,
    CONSTRAINT configuracoes_chave_check CHECK (((chave)::text <> ''::text)),
    CONSTRAINT configuracoes_versao_check CHECK ((versao >= 1))
);


--
-- Name: configuracoes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.configuracoes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: configuracoes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.configuracoes_id_seq OWNED BY public.configuracoes.id;


--
-- Name: confirmacoes_servico; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.confirmacoes_servico (
    id bigint NOT NULL,
    designacao_id bigint NOT NULL,
    regra_id bigint NOT NULL,
    versao_regra bigint NOT NULL,
    confirmador_ref character varying(200) NOT NULL,
    registrado_por_usuario_id bigint NOT NULL,
    motivo character varying(500) NOT NULL,
    referencia character varying(200) NOT NULL,
    correlacao_id uuid NOT NULL,
    estado character varying(20) DEFAULT 'pendente'::character varying NOT NULL,
    revisao bigint DEFAULT '1'::bigint NOT NULL,
    processado_em timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT confirmacoes_servico_estado_check CHECK (((estado)::text = ANY ((ARRAY['pendente'::character varying, 'aplicada'::character varying, 'cancelada'::character varying])::text[]))),
    CONSTRAINT confirmacoes_servico_revisao_check CHECK ((revisao >= 1)),
    CONSTRAINT confirmacoes_servico_versao_check CHECK ((versao_regra >= 1))
);


--
-- Name: confirmacoes_servico_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.confirmacoes_servico_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: confirmacoes_servico_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.confirmacoes_servico_id_seq OWNED BY public.confirmacoes_servico.id;


--
-- Name: credenciais_integracao; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.credenciais_integracao (
    id bigint NOT NULL,
    integracao_id bigint NOT NULL,
    provedor character varying(60) NOT NULL,
    segredo_ref character varying(120) NOT NULL,
    segredo_cifrado text,
    rotacionado_em timestamp(0) with time zone NOT NULL,
    versao bigint NOT NULL,
    confirmada_em timestamp(0) with time zone,
    criado_por bigint,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    endpoint_confirmado character varying(500),
    CONSTRAINT credenciais_segredo_ref_check CHECK (((segredo_ref)::text <> ''::text)),
    CONSTRAINT credenciais_versao_check CHECK ((versao >= 1))
);


--
-- Name: credenciais_integracao_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.credenciais_integracao_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: credenciais_integracao_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.credenciais_integracao_id_seq OWNED BY public.credenciais_integracao.id;


--
-- Name: custodias; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.custodias (
    id bigint NOT NULL,
    instalacao_id character varying(80) NOT NULL,
    usuario_id bigint NOT NULL,
    referencia_cofre character varying(200) NOT NULL,
    politica_versao character varying(60) NOT NULL,
    versao bigint NOT NULL,
    metodo_mfa character varying(40) NOT NULL,
    verificador character varying(128) NOT NULL,
    estado character varying(20) DEFAULT 'ativa'::character varying NOT NULL,
    revisao bigint DEFAULT '1'::bigint NOT NULL,
    revogada_em timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT custodias_estado_check CHECK (((estado)::text = ANY ((ARRAY['ativa'::character varying, 'revogada'::character varying])::text[]))),
    CONSTRAINT custodias_revisao_check CHECK ((revisao >= 1)),
    CONSTRAINT custodias_versao_check CHECK ((versao >= 1))
);


--
-- Name: custodias_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.custodias_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: custodias_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.custodias_id_seq OWNED BY public.custodias.id;


--
-- Name: designacoes_servico; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.designacoes_servico (
    id bigint NOT NULL,
    pessoa_id bigint NOT NULL,
    encargo_id bigint NOT NULL,
    inicio timestamp(0) with time zone NOT NULL,
    termino timestamp(0) with time zone NOT NULL,
    status character varying(20) NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    revisao bigint DEFAULT '1'::bigint NOT NULL,
    motivo character varying(500),
    decisao_ref character varying(200),
    substitui_id bigint,
    encerrada_em timestamp(0) with time zone,
    terminado_por_usuario_id bigint,
    motivo_termino character varying(500),
    fundamento_ref character varying(200),
    efetivo_em timestamp(0) with time zone,
    registrado_em timestamp(0) with time zone,
    horario_reuniao_id bigint,
    CONSTRAINT designacoes_servico_intervalo_check CHECK ((inicio <= termino)),
    CONSTRAINT designacoes_servico_revisao_check CHECK ((revisao >= 1)),
    CONSTRAINT designacoes_servico_status_check CHECK (((status)::text = ANY ((ARRAY['ativo'::character varying, 'concluido'::character varying, 'entregue'::character varying, 'destituido'::character varying])::text[]))),
    CONSTRAINT designacoes_servico_substitui_check CHECK (((substitui_id IS NULL) OR (substitui_id <> id)))
);


--
-- Name: designacoes_servico_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.designacoes_servico_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: designacoes_servico_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.designacoes_servico_id_seq OWNED BY public.designacoes_servico.id;


--
-- Name: encargos; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.encargos (
    id bigint NOT NULL,
    codigo character varying(20) NOT NULL,
    nome character varying(120) NOT NULL,
    tipo character varying(30),
    ativo boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    responsabilidades jsonb NOT NULL,
    duracao_quantidade smallint NOT NULL,
    duracao_unidade character varying(10) NOT NULL,
    decisao_ref character varying(200) NOT NULL,
    revisao bigint DEFAULT '1'::bigint NOT NULL,
    CONSTRAINT encargos_duracao_limite_check CHECK (((duracao_quantidade >= 1) AND (duracao_quantidade <= 60))),
    CONSTRAINT encargos_duracao_quantidade_check CHECK (((duracao_quantidade IS NULL) OR (duracao_quantidade >= 1))),
    CONSTRAINT encargos_duracao_unidade_check CHECK (((duracao_unidade IS NULL) OR ((duracao_unidade)::text = ANY ((ARRAY['mes'::character varying, 'ano'::character varying])::text[])))),
    CONSTRAINT encargos_revisao_check CHECK ((revisao >= 1))
);


--
-- Name: encargos_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.encargos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: encargos_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.encargos_id_seq OWNED BY public.encargos.id;


--
-- Name: escalas_reuniao; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.escalas_reuniao (
    id bigint NOT NULL,
    ocorrencia_id bigint NOT NULL,
    designacao_servico_id bigint NOT NULL,
    pessoa_id bigint NOT NULL,
    usuario_id bigint NOT NULL,
    funcao character varying(10) NOT NULL,
    aptidao_ref character varying(200) NOT NULL,
    inicio_utc timestamp(0) with time zone NOT NULL,
    fim_utc timestamp(0) with time zone NOT NULL,
    anterior_id bigint,
    autor_id bigint NOT NULL,
    motivo character varying(500) NOT NULL,
    versao bigint DEFAULT '1'::bigint NOT NULL,
    registrada_em timestamp(0) with time zone NOT NULL,
    substituida_em timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT escalas_aptidao_check CHECK (((aptidao_ref)::text <> ''::text)),
    CONSTRAINT escalas_funcao_check CHECK (((funcao)::text = ANY ((ARRAY['fala'::character varying, 'chat'::character varying])::text[]))),
    CONSTRAINT escalas_intervalo_check CHECK ((fim_utc > inicio_utc)),
    CONSTRAINT escalas_motivo_check CHECK (((motivo)::text <> ''::text)),
    CONSTRAINT escalas_versao_check CHECK ((versao >= 1))
);


--
-- Name: escalas_reuniao_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.escalas_reuniao_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: escalas_reuniao_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.escalas_reuniao_id_seq OWNED BY public.escalas_reuniao.id;


--
-- Name: eventos_outbox; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.eventos_outbox (
    id bigint NOT NULL,
    tipo character varying(60) NOT NULL,
    versao_contrato character varying(20) NOT NULL,
    chave_evento character varying(128) NOT NULL,
    solicitacao_id bigint NOT NULL,
    ocorrido_em timestamp(0) with time zone NOT NULL,
    correlacao character varying(64) NOT NULL,
    categoria character varying(60) NOT NULL,
    finalidade character varying(60) NOT NULL,
    intencoes jsonb NOT NULL,
    estado character varying(20) DEFAULT 'pendente'::character varying NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT outbox_estado_check CHECK (((estado)::text = 'pendente'::text)),
    CONSTRAINT outbox_intencoes_check CHECK (((jsonb_typeof(intencoes) = 'array'::text) AND (jsonb_array_length(intencoes) = 2) AND (((intencoes -> 0) ->> 'papel'::text) = 'CG'::text) AND (((intencoes -> 1) ->> 'papel'::text) = 'SG'::text) AND (COALESCE(((intencoes -> 0) ->> 'chave'::text), ''::text) <> ''::text) AND (COALESCE(((intencoes -> 1) ->> 'chave'::text), ''::text) <> ''::text) AND (((intencoes -> 0) ->> 'chave'::text) <> ((intencoes -> 1) ->> 'chave'::text))))
);


--
-- Name: eventos_outbox_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.eventos_outbox_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: eventos_outbox_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.eventos_outbox_id_seq OWNED BY public.eventos_outbox.id;


--
-- Name: execucoes_rotinas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.execucoes_rotinas (
    id bigint NOT NULL,
    rotina_id bigint,
    rotina_chave character varying(80) NOT NULL,
    iniciada_em timestamp(0) with time zone NOT NULL,
    terminada_em timestamp(0) with time zone,
    status character varying(30) NOT NULL,
    correlacao character varying(64) NOT NULL,
    erro_redigido character varying(500),
    heartbeat_em timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT execucoes_rotinas_status_check CHECK (((status)::text = ANY ((ARRAY['em_execucao'::character varying, 'sucesso'::character varying, 'falha'::character varying, 'parcial'::character varying])::text[])))
);


--
-- Name: execucoes_rotinas_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.execucoes_rotinas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: execucoes_rotinas_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.execucoes_rotinas_id_seq OWNED BY public.execucoes_rotinas.id;


--
-- Name: failed_jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection text NOT NULL,
    queue text NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;


--
-- Name: grupos_mensagem; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.grupos_mensagem (
    id bigint NOT NULL,
    nome character varying(120) NOT NULL,
    identificador_cipher text NOT NULL,
    identificador_hash character varying(64) NOT NULL,
    finalidade character varying(60) NOT NULL,
    ativo boolean DEFAULT true NOT NULL,
    autorizado_por bigint,
    autorizado_em timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT grupos_mensagem_finalidade_check CHECK (((finalidade)::text <> ''::text)),
    CONSTRAINT grupos_mensagem_nome_check CHECK (((nome)::text <> ''::text))
);


--
-- Name: grupos_mensagem_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.grupos_mensagem_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: grupos_mensagem_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.grupos_mensagem_id_seq OWNED BY public.grupos_mensagem.id;


--
-- Name: horarios_reuniao; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.horarios_reuniao (
    id bigint NOT NULL,
    reuniao_id bigint NOT NULL,
    encargo_id bigint NOT NULL,
    dia_semana smallint NOT NULL,
    inicio_local time(0) without time zone NOT NULL,
    fim_local time(0) without time zone NOT NULL,
    fuso character varying(64) DEFAULT 'America/Bahia'::character varying NOT NULL,
    ativo boolean DEFAULT true NOT NULL,
    versao bigint DEFAULT '1'::bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT horarios_dia_check CHECK (((dia_semana >= 1) AND (dia_semana <= 7))),
    CONSTRAINT horarios_intervalo_check CHECK ((fim_local > inicio_local)),
    CONSTRAINT horarios_versao_check CHECK ((versao >= 1))
);


--
-- Name: horarios_reuniao_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.horarios_reuniao_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: horarios_reuniao_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.horarios_reuniao_id_seq OWNED BY public.horarios_reuniao.id;


--
-- Name: inicializacoes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.inicializacoes (
    id bigint NOT NULL,
    instalacao_id character varying(120) NOT NULL,
    singleton boolean DEFAULT true NOT NULL,
    prova_id character varying(64) NOT NULL,
    consumida_em timestamp(0) with time zone NOT NULL,
    operador_id bigint NOT NULL,
    beneficiario_id bigint NOT NULL,
    designacao_id bigint NOT NULL,
    auditoria_id bigint NOT NULL,
    aprovador character varying(150) NOT NULL,
    referencia character varying(200) NOT NULL,
    digest character varying(64) NOT NULL,
    CONSTRAINT inicializacoes_singleton_check CHECK ((singleton IS TRUE))
);


--
-- Name: inicializacoes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.inicializacoes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: inicializacoes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.inicializacoes_id_seq OWNED BY public.inicializacoes.id;


--
-- Name: integracoes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.integracoes (
    id bigint NOT NULL,
    chave character varying(60) NOT NULL,
    nome character varying(120) NOT NULL,
    endpoint character varying(500),
    versao_api character varying(30) DEFAULT 'v1'::character varying NOT NULL,
    webhook_url character varying(500),
    parametros jsonb,
    ativo boolean DEFAULT false NOT NULL,
    editavel_por character varying(120) DEFAULT 'CG,SG'::character varying NOT NULL,
    escopo character varying(60) DEFAULT 'comunicacao'::character varying NOT NULL,
    modificado_por bigint,
    revisao bigint DEFAULT '1'::bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    teste_seq bigint DEFAULT 0 NOT NULL,
    CONSTRAINT integracoes_chave_check CHECK (((chave)::text <> ''::text)),
    CONSTRAINT integracoes_escopo_check CHECK (((escopo)::text = 'comunicacao'::text)),
    CONSTRAINT integracoes_nome_check CHECK (((nome)::text <> ''::text)),
    CONSTRAINT integracoes_revisao_check CHECK ((revisao >= 1)),
    CONSTRAINT integracoes_teste_seq_check CHECK ((teste_seq >= 0))
);


--
-- Name: integracoes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.integracoes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: integracoes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.integracoes_id_seq OWNED BY public.integracoes.id;


--
-- Name: job_batches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);


--
-- Name: jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);


--
-- Name: jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;


--
-- Name: mensagens_saida; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.mensagens_saida (
    id bigint NOT NULL,
    grupo_id bigint,
    destinatario_cipher text,
    modelo_chave character varying(80) NOT NULL,
    modelo_versao bigint DEFAULT '1'::bigint NOT NULL,
    dono_modulo character varying(60) DEFAULT 'comunicacao'::character varying NOT NULL,
    origem character varying(30) NOT NULL,
    correlacao character varying(64) NOT NULL,
    status character varying(30) DEFAULT 'pendente'::character varying NOT NULL,
    chave_idempotencia character varying(128) NOT NULL,
    externo_id character varying(120),
    tentativas integer DEFAULT 0 NOT NULL,
    agendada_em timestamp(0) with time zone,
    proxima_tentativa_em timestamp(0) with time zone,
    atualizado_em timestamp(0) with time zone NOT NULL,
    rotina_id bigint,
    origem_versao bigint,
    evento_id bigint,
    papel character varying(10),
    erro_redigido character varying(500),
    contexto_cifrado text,
    criado_por bigint,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    ultima_tentativa_provedor_em timestamp with time zone,
    falha_provedor_em timestamp with time zone,
    modelo_id bigint,
    CONSTRAINT mensagens_saida_modelo_versao_check CHECK ((modelo_versao >= 1)),
    CONSTRAINT mensagens_saida_origem_check CHECK (((origem)::text = ANY ((ARRAY['web'::character varying, 'rotina'::character varying, 'evento'::character varying])::text[]))),
    CONSTRAINT mensagens_saida_papel_check CHECK (((papel IS NULL) OR ((papel)::text = ANY ((ARRAY['CG'::character varying, 'SG'::character varying])::text[])))),
    CONSTRAINT mensagens_saida_status_check CHECK (((status)::text = ANY ((ARRAY['pendente'::character varying, 'processando'::character varying, 'aceito_tecnico'::character varying, 'falha'::character varying, 'desconhecido'::character varying, 'suspenso'::character varying])::text[]))),
    CONSTRAINT mensagens_saida_tentativas_check CHECK ((tentativas >= 0))
);


--
-- Name: mensagens_saida_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.mensagens_saida_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: mensagens_saida_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.mensagens_saida_id_seq OWNED BY public.mensagens_saida.id;


--
-- Name: migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);


--
-- Name: migrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: migrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;


--
-- Name: modelos_mensagem; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.modelos_mensagem (
    id bigint NOT NULL,
    chave character varying(80) NOT NULL,
    nome character varying(120) NOT NULL,
    tipo character varying(20) DEFAULT 'mensagem'::character varying NOT NULL,
    ativo boolean DEFAULT false NOT NULL,
    conteudo_cipher text,
    variaveis jsonb DEFAULT '[]'::jsonb NOT NULL,
    versao bigint DEFAULT '0'::bigint NOT NULL,
    revisao bigint DEFAULT '0'::bigint NOT NULL,
    aprovado_em timestamp(0) with time zone,
    autor_id bigint,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT modelos_mensagem_chave_check CHECK (((chave)::text <> ''::text)),
    CONSTRAINT modelos_mensagem_tipo_check CHECK (((tipo)::text = ANY ((ARRAY['mensagem'::character varying, 'comando'::character varying])::text[])))
);


--
-- Name: modelos_mensagem_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.modelos_mensagem_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: modelos_mensagem_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.modelos_mensagem_id_seq OWNED BY public.modelos_mensagem.id;


--
-- Name: ocorrencias_reuniao; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.ocorrencias_reuniao (
    id bigint NOT NULL,
    horario_reuniao_id bigint NOT NULL,
    reuniao_id bigint NOT NULL,
    tipo_reuniao_id bigint NOT NULL,
    origem character varying(64) DEFAULT 'recorrente'::character varying NOT NULL,
    data_local date NOT NULL,
    fuso character varying(64) NOT NULL,
    inicio_utc timestamp(0) with time zone NOT NULL,
    fim_utc timestamp(0) with time zone NOT NULL,
    estado character varying(16) DEFAULT 'ativa'::character varying NOT NULL,
    motivo_cancelamento character varying(500),
    versao bigint DEFAULT '1'::bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    tipo_versao bigint DEFAULT '1'::bigint NOT NULL,
    reuniao_versao bigint DEFAULT '1'::bigint NOT NULL,
    CONSTRAINT ocorrencias_estado_check CHECK (((estado)::text = ANY ((ARRAY['ativa'::character varying, 'cancelada'::character varying])::text[]))),
    CONSTRAINT ocorrencias_intervalo_check CHECK ((fim_utc > inicio_utc)),
    CONSTRAINT ocorrencias_motivo_check CHECK ((((estado)::text <> 'cancelada'::text) OR ((motivo_cancelamento IS NOT NULL) AND ((motivo_cancelamento)::text <> ''::text)))),
    CONSTRAINT ocorrencias_reuniao_versao_check CHECK ((reuniao_versao >= 1)),
    CONSTRAINT ocorrencias_tipo_versao_check CHECK ((tipo_versao >= 1)),
    CONSTRAINT ocorrencias_versao_check CHECK ((versao >= 1))
);


--
-- Name: ocorrencias_reuniao_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.ocorrencias_reuniao_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: ocorrencias_reuniao_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.ocorrencias_reuniao_id_seq OWNED BY public.ocorrencias_reuniao.id;


--
-- Name: password_reset_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_reset_tokens (
    email character varying(254) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp(0) with time zone,
    tentativas smallint DEFAULT '0'::smallint NOT NULL,
    expira_em timestamp(0) with time zone,
    usado_em timestamp(0) with time zone
);


--
-- Name: permissoes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.permissoes (
    id bigint NOT NULL,
    chave character varying(80) NOT NULL,
    descricao character varying(200) NOT NULL,
    dominio character varying(60) NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: permissoes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.permissoes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: permissoes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.permissoes_id_seq OWNED BY public.permissoes.id;


--
-- Name: permissoes_usuario; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.permissoes_usuario (
    id bigint NOT NULL,
    usuario_id bigint NOT NULL,
    permissao_id bigint NOT NULL,
    concedida_por_usuario_id bigint NOT NULL,
    escopo character varying(200) NOT NULL,
    inicio timestamp(0) with time zone NOT NULL,
    validade timestamp(0) with time zone NOT NULL,
    motivo character varying(500) NOT NULL,
    revogada_em timestamp(0) with time zone,
    revogada_por_usuario_id bigint,
    motivo_revogacao character varying(500),
    revisao bigint DEFAULT '1'::bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT permissoes_usuario_revisao_check CHECK ((revisao >= 1)),
    CONSTRAINT permissoes_usuario_validade_check CHECK ((validade > inicio))
);


--
-- Name: permissoes_usuario_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.permissoes_usuario_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: permissoes_usuario_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.permissoes_usuario_id_seq OWNED BY public.permissoes_usuario.id;


--
-- Name: pessoas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.pessoas (
    id bigint NOT NULL,
    nome_exibicao text NOT NULL,
    nome_busca character varying(255),
    ativo boolean DEFAULT true NOT NULL,
    notas_restritas text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    telefone_cipher text,
    email_cipher text,
    estado character varying(2),
    pais character varying(60),
    revisao bigint DEFAULT '1'::bigint NOT NULL,
    CONSTRAINT pessoas_revisao_check CHECK ((revisao >= 1))
);


--
-- Name: pessoas_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.pessoas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: pessoas_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.pessoas_id_seq OWNED BY public.pessoas.id;


--
-- Name: previas_modelo; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.previas_modelo (
    id bigint NOT NULL,
    modelo_id bigint NOT NULL,
    versao bigint NOT NULL,
    hash_conteudo character varying(64) NOT NULL,
    operador_id bigint NOT NULL,
    criado_em timestamp with time zone NOT NULL,
    usado_em timestamp with time zone,
    CONSTRAINT previas_modelo_hash_check CHECK (((hash_conteudo)::text <> ''::text))
);


--
-- Name: previas_modelo_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.previas_modelo_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: previas_modelo_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.previas_modelo_id_seq OWNED BY public.previas_modelo.id;


--
-- Name: referencias_publicas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.referencias_publicas (
    id bigint NOT NULL,
    rotulo character varying(120) NOT NULL,
    url text NOT NULL,
    classificacao character varying(20) DEFAULT 'publica'::character varying NOT NULL,
    ativa boolean DEFAULT true NOT NULL,
    revisao bigint DEFAULT '1'::bigint NOT NULL,
    autor_id bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT referencias_classificacao_check CHECK (((classificacao)::text = ANY ((ARRAY['publica'::character varying, 'restrita'::character varying, 'privada'::character varying])::text[]))),
    CONSTRAINT referencias_revisao_check CHECK ((revisao >= 1)),
    CONSTRAINT referencias_rotulo_check CHECK (((rotulo)::text <> ''::text))
);


--
-- Name: referencias_publicas_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.referencias_publicas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: referencias_publicas_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.referencias_publicas_id_seq OWNED BY public.referencias_publicas.id;


--
-- Name: regras_servico; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.regras_servico (
    id bigint NOT NULL,
    chave character varying(80) NOT NULL,
    habilitada boolean DEFAULT false NOT NULL,
    revisao bigint DEFAULT '1'::bigint NOT NULL,
    autor_id bigint,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT regras_servico_revisao_check CHECK ((revisao >= 1))
);


--
-- Name: regras_servico_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.regras_servico_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: regras_servico_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.regras_servico_id_seq OWNED BY public.regras_servico.id;


--
-- Name: reunioes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.reunioes (
    id bigint NOT NULL,
    tipo_padrao_id bigint NOT NULL,
    nome character varying(120) NOT NULL,
    ativo boolean DEFAULT true NOT NULL,
    zoom_url_publica character varying(500),
    zoom_id_publico character varying(60),
    orientacao_publica character varying(500),
    versao bigint DEFAULT '1'::bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT reunioes_versao_check CHECK ((versao >= 1)),
    CONSTRAINT reunioes_zoom_url_check CHECK (((zoom_url_publica IS NULL) OR ((zoom_url_publica)::text ~~ 'https://%'::text)))
);


--
-- Name: reunioes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.reunioes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: reunioes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.reunioes_id_seq OWNED BY public.reunioes.id;


--
-- Name: rotinas_programadas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.rotinas_programadas (
    id bigint NOT NULL,
    chave character varying(80) NOT NULL,
    nome character varying(120) NOT NULL,
    ativo boolean DEFAULT false NOT NULL,
    agenda jsonb,
    dono_modulo character varying(60) DEFAULT 'comunicacao'::character varying NOT NULL,
    proxima_execucao timestamp(0) with time zone,
    versao bigint DEFAULT '1'::bigint NOT NULL,
    modelo_chave character varying(80),
    destino_ref_cipher text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT rotinas_programadas_chave_check CHECK (((chave)::text <> ''::text)),
    CONSTRAINT rotinas_programadas_versao_check CHECK ((versao >= 1))
);


--
-- Name: rotinas_programadas_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.rotinas_programadas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: rotinas_programadas_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.rotinas_programadas_id_seq OWNED BY public.rotinas_programadas.id;


--
-- Name: sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);


--
-- Name: sessoes_elevadas; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sessoes_elevadas (
    id bigint NOT NULL,
    usuario_id bigint NOT NULL,
    sessao_id character varying(128) NOT NULL,
    verificado_em timestamp(0) with time zone NOT NULL,
    mfa_metodo character varying(40) NOT NULL,
    aberto_em timestamp(0) with time zone NOT NULL,
    expira_em timestamp(0) with time zone NOT NULL,
    ultima_atividade_em timestamp(0) with time zone NOT NULL,
    limite_inatividade_minutos integer NOT NULL,
    justificativa character varying(500) NOT NULL,
    politica_versao character varying(60) NOT NULL,
    versao_custodia bigint NOT NULL,
    versao_autenticacao bigint NOT NULL,
    encerrado_em timestamp(0) with time zone,
    encerrado_motivo character varying(30),
    revisao bigint DEFAULT '1'::bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT sessoes_elevadas_expiracao_check CHECK ((expira_em > aberto_em)),
    CONSTRAINT sessoes_elevadas_motivo_check CHECK (((encerrado_motivo IS NULL) OR ((encerrado_motivo)::text = ANY ((ARRAY['ttl'::character varying, 'inatividade'::character varying, 'saida'::character varying, 'logout'::character varying, 'revogacao'::character varying, 'reset'::character varying, 'inativacao'::character varying])::text[])))),
    CONSTRAINT sessoes_elevadas_revisao_check CHECK ((revisao >= 1))
);


--
-- Name: sessoes_elevadas_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.sessoes_elevadas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: sessoes_elevadas_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.sessoes_elevadas_id_seq OWNED BY public.sessoes_elevadas.id;


--
-- Name: solicitacoes_atendimento; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.solicitacoes_atendimento (
    id bigint NOT NULL,
    protocolo character varying(40) NOT NULL,
    categoria character varying(60) NOT NULL,
    assunto_cifrado text,
    relato_cifrado text NOT NULL,
    contato_cifrado text,
    chave_ref character varying(100) NOT NULL,
    contexto_protegido character varying(64) NOT NULL,
    submissao_protegida character varying(64) NOT NULL,
    identidade_operacao_protegida text NOT NULL,
    estado character varying(20) DEFAULT 'recebida'::character varying NOT NULL,
    versao bigint DEFAULT '1'::bigint NOT NULL,
    correlacao character varying(64) NOT NULL,
    recebida_em timestamp(0) with time zone NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    responsavel_id bigint,
    alvo_tipo character varying(60),
    alvo_id character varying(120),
    pendencia character varying(500),
    projecao_sanitizada text,
    projecao_liberada_em timestamp(0) with time zone,
    conferencia_ref character varying(200),
    contato_liberado_cifrado text,
    CONSTRAINT solicitacoes_alvo_par_check CHECK (((alvo_tipo IS NULL) = (alvo_id IS NULL))),
    CONSTRAINT solicitacoes_estado_check CHECK (((estado)::text = ANY ((ARRAY['recebida'::character varying, 'em_analise'::character varying, 'atendida'::character varying, 'indeferida'::character varying])::text[]))),
    CONSTRAINT solicitacoes_relato_check CHECK ((relato_cifrado <> ''::text)),
    CONSTRAINT solicitacoes_versao_check CHECK ((versao >= 1))
);


--
-- Name: solicitacoes_atendimento_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.solicitacoes_atendimento_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: solicitacoes_atendimento_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.solicitacoes_atendimento_id_seq OWNED BY public.solicitacoes_atendimento.id;


--
-- Name: tentativas_mensagem; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tentativas_mensagem (
    id bigint NOT NULL,
    mensagem_id bigint NOT NULL,
    tentativa bigint NOT NULL,
    iniciada_em timestamp with time zone NOT NULL,
    resultado character varying(30) DEFAULT 'em_andamento'::character varying NOT NULL,
    falha_provedor boolean DEFAULT false NOT NULL,
    CONSTRAINT tentativas_mensagem_resultado_check CHECK (((resultado)::text = ANY ((ARRAY['em_andamento'::character varying, 'aceito_tecnico'::character varying, 'falha'::character varying, 'desconhecido'::character varying, 'suspenso'::character varying])::text[]))),
    CONSTRAINT tentativas_mensagem_tentativa_check CHECK ((tentativa >= 1))
);


--
-- Name: tentativas_mensagem_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tentativas_mensagem_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tentativas_mensagem_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tentativas_mensagem_id_seq OWNED BY public.tentativas_mensagem.id;


--
-- Name: tipos_reuniao; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tipos_reuniao (
    id bigint NOT NULL,
    nome character varying(80) NOT NULL,
    formato character varying(20) DEFAULT 'online'::character varying NOT NULL,
    elegibilidade character varying(20) DEFAULT 'aberta'::character varying NOT NULL,
    ativo boolean DEFAULT true NOT NULL,
    versao bigint DEFAULT '1'::bigint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT tipos_elegibilidade_check CHECK (((elegibilidade)::text = ANY ((ARRAY['aberta'::character varying, 'fechada'::character varying, 'estudo'::character varying])::text[]))),
    CONSTRAINT tipos_formato_check CHECK (((formato)::text = ANY ((ARRAY['online'::character varying, 'presencial'::character varying, 'hibrida'::character varying])::text[]))),
    CONSTRAINT tipos_versao_check CHECK ((versao >= 1))
);


--
-- Name: tipos_reuniao_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tipos_reuniao_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tipos_reuniao_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tipos_reuniao_id_seq OWNED BY public.tipos_reuniao.id;


--
-- Name: tratamentos_atendimento; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tratamentos_atendimento (
    id bigint NOT NULL,
    solicitacao_id bigint NOT NULL,
    versao bigint NOT NULL,
    autor_id bigint NOT NULL,
    instante_utc timestamp(0) with time zone NOT NULL,
    acao character varying(20) NOT NULL,
    estado character varying(20) NOT NULL,
    decisao character varying(20),
    motivo character varying(1000),
    conferencia_ref character varying(200),
    projecao_sanitizada text,
    efeito_ref character varying(200),
    encaminhamento_ref character varying(200),
    resposta_cifrada text,
    destino_canal_cifrado text,
    resultado character varying(20),
    correlacao character varying(64) NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    evidencia_ref character varying(200),
    CONSTRAINT tratamentos_acao_check CHECK (((acao)::text = ANY ((ARRAY['atribuir'::character varying, 'conferir'::character varying, 'liberar'::character varying, 'vincular'::character varying, 'decidir'::character varying, 'encaminhar'::character varying, 'executar'::character varying, 'responder'::character varying])::text[]))),
    CONSTRAINT tratamentos_estado_check CHECK (((estado)::text = ANY ((ARRAY['recebida'::character varying, 'em_analise'::character varying, 'atendida'::character varying, 'indeferida'::character varying])::text[]))),
    CONSTRAINT tratamentos_resultado_check CHECK (((resultado IS NULL) OR ((resultado)::text = ANY ((ARRAY['preparada'::character varying, 'tentativa'::character varying, 'entregue'::character varying, 'falha'::character varying, 'desconhecido'::character varying])::text[])))),
    CONSTRAINT tratamentos_versao_check CHECK ((versao >= 1))
);


--
-- Name: tratamentos_atendimento_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tratamentos_atendimento_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tratamentos_atendimento_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tratamentos_atendimento_id_seq OWNED BY public.tratamentos_atendimento.id;


--
-- Name: usuarios; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.usuarios (
    id bigint NOT NULL,
    pessoa_id bigint NOT NULL,
    email character varying(254) NOT NULL,
    password character varying(255) NOT NULL,
    ativo boolean DEFAULT true NOT NULL,
    remember_token character varying(100),
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    versao_autenticacao bigint DEFAULT '1'::bigint NOT NULL,
    revisao bigint DEFAULT '1'::bigint NOT NULL,
    pendente_ativacao boolean DEFAULT false NOT NULL,
    CONSTRAINT usuarios_revisao_check CHECK ((revisao >= 1)),
    CONSTRAINT usuarios_versao_autenticacao_check CHECK ((versao_autenticacao >= 1))
);


--
-- Name: usuarios_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.usuarios_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: usuarios_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.usuarios_id_seq OWNED BY public.usuarios.id;


--
-- Name: versoes_modelo; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.versoes_modelo (
    id bigint NOT NULL,
    modelo_id bigint NOT NULL,
    versao bigint NOT NULL,
    conteudo_cipher text NOT NULL,
    variaveis jsonb DEFAULT '[]'::jsonb NOT NULL,
    autor_id bigint NOT NULL,
    criado_em timestamp(0) with time zone NOT NULL,
    aprovado_em timestamp(0) with time zone,
    CONSTRAINT versoes_modelo_conteudo_check CHECK ((conteudo_cipher <> ''::text)),
    CONSTRAINT versoes_modelo_versao_check CHECK ((versao >= 1))
);


--
-- Name: versoes_modelo_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.versoes_modelo_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: versoes_modelo_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.versoes_modelo_id_seq OWNED BY public.versoes_modelo.id;


--
-- Name: auditorias id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auditorias ALTER COLUMN id SET DEFAULT nextval('public.auditorias_id_seq'::regclass);


--
-- Name: configuracoes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.configuracoes ALTER COLUMN id SET DEFAULT nextval('public.configuracoes_id_seq'::regclass);


--
-- Name: confirmacoes_servico id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.confirmacoes_servico ALTER COLUMN id SET DEFAULT nextval('public.confirmacoes_servico_id_seq'::regclass);


--
-- Name: credenciais_integracao id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credenciais_integracao ALTER COLUMN id SET DEFAULT nextval('public.credenciais_integracao_id_seq'::regclass);


--
-- Name: custodias id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.custodias ALTER COLUMN id SET DEFAULT nextval('public.custodias_id_seq'::regclass);


--
-- Name: designacoes_servico id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.designacoes_servico ALTER COLUMN id SET DEFAULT nextval('public.designacoes_servico_id_seq'::regclass);


--
-- Name: encargos id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.encargos ALTER COLUMN id SET DEFAULT nextval('public.encargos_id_seq'::regclass);


--
-- Name: escalas_reuniao id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.escalas_reuniao ALTER COLUMN id SET DEFAULT nextval('public.escalas_reuniao_id_seq'::regclass);


--
-- Name: eventos_outbox id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.eventos_outbox ALTER COLUMN id SET DEFAULT nextval('public.eventos_outbox_id_seq'::regclass);


--
-- Name: execucoes_rotinas id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.execucoes_rotinas ALTER COLUMN id SET DEFAULT nextval('public.execucoes_rotinas_id_seq'::regclass);


--
-- Name: failed_jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);


--
-- Name: grupos_mensagem id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.grupos_mensagem ALTER COLUMN id SET DEFAULT nextval('public.grupos_mensagem_id_seq'::regclass);


--
-- Name: horarios_reuniao id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.horarios_reuniao ALTER COLUMN id SET DEFAULT nextval('public.horarios_reuniao_id_seq'::regclass);


--
-- Name: inicializacoes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inicializacoes ALTER COLUMN id SET DEFAULT nextval('public.inicializacoes_id_seq'::regclass);


--
-- Name: integracoes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.integracoes ALTER COLUMN id SET DEFAULT nextval('public.integracoes_id_seq'::regclass);


--
-- Name: jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);


--
-- Name: mensagens_saida id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mensagens_saida ALTER COLUMN id SET DEFAULT nextval('public.mensagens_saida_id_seq'::regclass);


--
-- Name: migrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);


--
-- Name: modelos_mensagem id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.modelos_mensagem ALTER COLUMN id SET DEFAULT nextval('public.modelos_mensagem_id_seq'::regclass);


--
-- Name: ocorrencias_reuniao id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ocorrencias_reuniao ALTER COLUMN id SET DEFAULT nextval('public.ocorrencias_reuniao_id_seq'::regclass);


--
-- Name: permissoes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissoes ALTER COLUMN id SET DEFAULT nextval('public.permissoes_id_seq'::regclass);


--
-- Name: permissoes_usuario id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissoes_usuario ALTER COLUMN id SET DEFAULT nextval('public.permissoes_usuario_id_seq'::regclass);


--
-- Name: pessoas id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pessoas ALTER COLUMN id SET DEFAULT nextval('public.pessoas_id_seq'::regclass);


--
-- Name: previas_modelo id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.previas_modelo ALTER COLUMN id SET DEFAULT nextval('public.previas_modelo_id_seq'::regclass);


--
-- Name: referencias_publicas id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.referencias_publicas ALTER COLUMN id SET DEFAULT nextval('public.referencias_publicas_id_seq'::regclass);


--
-- Name: regras_servico id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.regras_servico ALTER COLUMN id SET DEFAULT nextval('public.regras_servico_id_seq'::regclass);


--
-- Name: reunioes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reunioes ALTER COLUMN id SET DEFAULT nextval('public.reunioes_id_seq'::regclass);


--
-- Name: rotinas_programadas id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rotinas_programadas ALTER COLUMN id SET DEFAULT nextval('public.rotinas_programadas_id_seq'::regclass);


--
-- Name: sessoes_elevadas id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessoes_elevadas ALTER COLUMN id SET DEFAULT nextval('public.sessoes_elevadas_id_seq'::regclass);


--
-- Name: solicitacoes_atendimento id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitacoes_atendimento ALTER COLUMN id SET DEFAULT nextval('public.solicitacoes_atendimento_id_seq'::regclass);


--
-- Name: tentativas_mensagem id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tentativas_mensagem ALTER COLUMN id SET DEFAULT nextval('public.tentativas_mensagem_id_seq'::regclass);


--
-- Name: tipos_reuniao id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tipos_reuniao ALTER COLUMN id SET DEFAULT nextval('public.tipos_reuniao_id_seq'::regclass);


--
-- Name: tratamentos_atendimento id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tratamentos_atendimento ALTER COLUMN id SET DEFAULT nextval('public.tratamentos_atendimento_id_seq'::regclass);


--
-- Name: usuarios id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuarios ALTER COLUMN id SET DEFAULT nextval('public.usuarios_id_seq'::regclass);


--
-- Name: versoes_modelo id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.versoes_modelo ALTER COLUMN id SET DEFAULT nextval('public.versoes_modelo_id_seq'::regclass);


--
-- Name: auditorias auditorias_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auditorias
    ADD CONSTRAINT auditorias_pkey PRIMARY KEY (id);


--
-- Name: cache_locks cache_locks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);


--
-- Name: cache cache_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);


--
-- Name: configuracoes configuracoes_chave_versao_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.configuracoes
    ADD CONSTRAINT configuracoes_chave_versao_unique UNIQUE (chave, versao);


--
-- Name: configuracoes configuracoes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.configuracoes
    ADD CONSTRAINT configuracoes_pkey PRIMARY KEY (id);


--
-- Name: confirmacoes_servico confirmacoes_servico_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.confirmacoes_servico
    ADD CONSTRAINT confirmacoes_servico_pkey PRIMARY KEY (id);


--
-- Name: credenciais_integracao credenciais_integracao_integracao_id_versao_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credenciais_integracao
    ADD CONSTRAINT credenciais_integracao_integracao_id_versao_unique UNIQUE (integracao_id, versao);


--
-- Name: credenciais_integracao credenciais_integracao_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credenciais_integracao
    ADD CONSTRAINT credenciais_integracao_pkey PRIMARY KEY (id);


--
-- Name: custodias custodias_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.custodias
    ADD CONSTRAINT custodias_pkey PRIMARY KEY (id);


--
-- Name: designacoes_servico designacoes_servico_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.designacoes_servico
    ADD CONSTRAINT designacoes_servico_pkey PRIMARY KEY (id);


--
-- Name: encargos encargos_codigo_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.encargos
    ADD CONSTRAINT encargos_codigo_unique UNIQUE (codigo);


--
-- Name: encargos encargos_nome_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.encargos
    ADD CONSTRAINT encargos_nome_unique UNIQUE (nome);


--
-- Name: encargos encargos_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.encargos
    ADD CONSTRAINT encargos_pkey PRIMARY KEY (id);


--
-- Name: escalas_reuniao escalas_reuniao_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.escalas_reuniao
    ADD CONSTRAINT escalas_reuniao_pkey PRIMARY KEY (id);


--
-- Name: eventos_outbox eventos_outbox_chave_evento_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.eventos_outbox
    ADD CONSTRAINT eventos_outbox_chave_evento_unique UNIQUE (chave_evento);


--
-- Name: eventos_outbox eventos_outbox_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.eventos_outbox
    ADD CONSTRAINT eventos_outbox_pkey PRIMARY KEY (id);


--
-- Name: eventos_outbox eventos_outbox_solicitacao_tipo_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.eventos_outbox
    ADD CONSTRAINT eventos_outbox_solicitacao_tipo_unique UNIQUE (solicitacao_id, tipo);


--
-- Name: execucoes_rotinas execucoes_rotinas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.execucoes_rotinas
    ADD CONSTRAINT execucoes_rotinas_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);


--
-- Name: grupos_mensagem grupos_mensagem_identificador_hash_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.grupos_mensagem
    ADD CONSTRAINT grupos_mensagem_identificador_hash_unique UNIQUE (identificador_hash);


--
-- Name: grupos_mensagem grupos_mensagem_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.grupos_mensagem
    ADD CONSTRAINT grupos_mensagem_pkey PRIMARY KEY (id);


--
-- Name: horarios_reuniao horarios_reuniao_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.horarios_reuniao
    ADD CONSTRAINT horarios_reuniao_pkey PRIMARY KEY (id);


--
-- Name: inicializacoes inicializacoes_designacao_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inicializacoes
    ADD CONSTRAINT inicializacoes_designacao_id_unique UNIQUE (designacao_id);


--
-- Name: inicializacoes inicializacoes_instalacao_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inicializacoes
    ADD CONSTRAINT inicializacoes_instalacao_id_unique UNIQUE (instalacao_id);


--
-- Name: inicializacoes inicializacoes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inicializacoes
    ADD CONSTRAINT inicializacoes_pkey PRIMARY KEY (id);


--
-- Name: inicializacoes inicializacoes_prova_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inicializacoes
    ADD CONSTRAINT inicializacoes_prova_id_unique UNIQUE (prova_id);


--
-- Name: inicializacoes inicializacoes_singleton_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inicializacoes
    ADD CONSTRAINT inicializacoes_singleton_unique UNIQUE (singleton);


--
-- Name: integracoes integracoes_chave_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.integracoes
    ADD CONSTRAINT integracoes_chave_unique UNIQUE (chave);


--
-- Name: integracoes integracoes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.integracoes
    ADD CONSTRAINT integracoes_pkey PRIMARY KEY (id);


--
-- Name: job_batches job_batches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_batches
    ADD CONSTRAINT job_batches_pkey PRIMARY KEY (id);


--
-- Name: jobs jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);


--
-- Name: mensagens_saida mensagens_saida_chave_idempotencia_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mensagens_saida
    ADD CONSTRAINT mensagens_saida_chave_idempotencia_unique UNIQUE (chave_idempotencia);


--
-- Name: mensagens_saida mensagens_saida_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mensagens_saida
    ADD CONSTRAINT mensagens_saida_pkey PRIMARY KEY (id);


--
-- Name: migrations migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);


--
-- Name: modelos_mensagem modelos_mensagem_chave_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.modelos_mensagem
    ADD CONSTRAINT modelos_mensagem_chave_unique UNIQUE (chave);


--
-- Name: modelos_mensagem modelos_mensagem_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.modelos_mensagem
    ADD CONSTRAINT modelos_mensagem_pkey PRIMARY KEY (id);


--
-- Name: ocorrencias_reuniao ocorrencias_reuniao_horario_reuniao_id_data_local_origem_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ocorrencias_reuniao
    ADD CONSTRAINT ocorrencias_reuniao_horario_reuniao_id_data_local_origem_unique UNIQUE (horario_reuniao_id, data_local, origem);


--
-- Name: ocorrencias_reuniao ocorrencias_reuniao_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ocorrencias_reuniao
    ADD CONSTRAINT ocorrencias_reuniao_pkey PRIMARY KEY (id);


--
-- Name: password_reset_tokens password_reset_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);


--
-- Name: permissoes permissoes_chave_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissoes
    ADD CONSTRAINT permissoes_chave_unique UNIQUE (chave);


--
-- Name: permissoes permissoes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissoes
    ADD CONSTRAINT permissoes_pkey PRIMARY KEY (id);


--
-- Name: permissoes_usuario permissoes_usuario_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissoes_usuario
    ADD CONSTRAINT permissoes_usuario_pkey PRIMARY KEY (id);


--
-- Name: pessoas pessoas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pessoas
    ADD CONSTRAINT pessoas_pkey PRIMARY KEY (id);


--
-- Name: previas_modelo previas_modelo_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.previas_modelo
    ADD CONSTRAINT previas_modelo_pkey PRIMARY KEY (id);


--
-- Name: referencias_publicas referencias_publicas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.referencias_publicas
    ADD CONSTRAINT referencias_publicas_pkey PRIMARY KEY (id);


--
-- Name: regras_servico regras_servico_chave_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.regras_servico
    ADD CONSTRAINT regras_servico_chave_unique UNIQUE (chave);


--
-- Name: regras_servico regras_servico_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.regras_servico
    ADD CONSTRAINT regras_servico_pkey PRIMARY KEY (id);


--
-- Name: reunioes reunioes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reunioes
    ADD CONSTRAINT reunioes_pkey PRIMARY KEY (id);


--
-- Name: rotinas_programadas rotinas_programadas_chave_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rotinas_programadas
    ADD CONSTRAINT rotinas_programadas_chave_unique UNIQUE (chave);


--
-- Name: rotinas_programadas rotinas_programadas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rotinas_programadas
    ADD CONSTRAINT rotinas_programadas_pkey PRIMARY KEY (id);


--
-- Name: sessions sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);


--
-- Name: sessoes_elevadas sessoes_elevadas_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessoes_elevadas
    ADD CONSTRAINT sessoes_elevadas_pkey PRIMARY KEY (id);


--
-- Name: sessoes_elevadas sessoes_elevadas_sessao_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessoes_elevadas
    ADD CONSTRAINT sessoes_elevadas_sessao_id_unique UNIQUE (sessao_id);


--
-- Name: solicitacoes_atendimento solicitacoes_atendimento_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitacoes_atendimento
    ADD CONSTRAINT solicitacoes_atendimento_pkey PRIMARY KEY (id);


--
-- Name: solicitacoes_atendimento solicitacoes_atendimento_protocolo_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitacoes_atendimento
    ADD CONSTRAINT solicitacoes_atendimento_protocolo_unique UNIQUE (protocolo);


--
-- Name: solicitacoes_atendimento solicitacoes_contexto_submissao_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitacoes_atendimento
    ADD CONSTRAINT solicitacoes_contexto_submissao_unique UNIQUE (contexto_protegido, submissao_protegida);


--
-- Name: tentativas_mensagem tentativas_mensagem_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tentativas_mensagem
    ADD CONSTRAINT tentativas_mensagem_pkey PRIMARY KEY (id);


--
-- Name: tipos_reuniao tipos_reuniao_nome_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tipos_reuniao
    ADD CONSTRAINT tipos_reuniao_nome_unique UNIQUE (nome);


--
-- Name: tipos_reuniao tipos_reuniao_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tipos_reuniao
    ADD CONSTRAINT tipos_reuniao_pkey PRIMARY KEY (id);


--
-- Name: tratamentos_atendimento tratamentos_atendimento_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tratamentos_atendimento
    ADD CONSTRAINT tratamentos_atendimento_pkey PRIMARY KEY (id);


--
-- Name: tratamentos_atendimento tratamentos_atendimento_solicitacao_id_versao_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tratamentos_atendimento
    ADD CONSTRAINT tratamentos_atendimento_solicitacao_id_versao_unique UNIQUE (solicitacao_id, versao);


--
-- Name: usuarios usuarios_email_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_email_unique UNIQUE (email);


--
-- Name: usuarios usuarios_pessoa_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_pessoa_id_unique UNIQUE (pessoa_id);


--
-- Name: usuarios usuarios_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_pkey PRIMARY KEY (id);


--
-- Name: versoes_modelo versoes_modelo_modelo_id_versao_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.versoes_modelo
    ADD CONSTRAINT versoes_modelo_modelo_id_versao_unique UNIQUE (modelo_id, versao);


--
-- Name: versoes_modelo versoes_modelo_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.versoes_modelo
    ADD CONSTRAINT versoes_modelo_pkey PRIMARY KEY (id);


--
-- Name: auditorias_correlacao_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX auditorias_correlacao_id_index ON public.auditorias USING btree (correlacao_id);


--
-- Name: auditorias_modulo_acao_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX auditorias_modulo_acao_index ON public.auditorias USING btree (modulo, acao);


--
-- Name: configuracoes_chave_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX configuracoes_chave_index ON public.configuracoes USING btree (chave);


--
-- Name: confirmacoes_servico_efeito_unico; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX confirmacoes_servico_efeito_unico ON public.confirmacoes_servico USING btree (designacao_id, regra_id, versao_regra) WHERE ((estado)::text = 'aplicada'::text);


--
-- Name: confirmacoes_servico_estado_designacao_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX confirmacoes_servico_estado_designacao_id_index ON public.confirmacoes_servico USING btree (estado, designacao_id);


--
-- Name: custodias_ativa_unica; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX custodias_ativa_unica ON public.custodias USING btree (instalacao_id, usuario_id) WHERE ((estado)::text = 'ativa'::text);


--
-- Name: custodias_instalacao_id_usuario_id_estado_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX custodias_instalacao_id_usuario_id_estado_index ON public.custodias USING btree (instalacao_id, usuario_id, estado);


--
-- Name: designacoes_servico_encargo_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX designacoes_servico_encargo_id_status_index ON public.designacoes_servico USING btree (encargo_id, status);


--
-- Name: designacoes_servico_horario_reuniao_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX designacoes_servico_horario_reuniao_id_index ON public.designacoes_servico USING btree (horario_reuniao_id);


--
-- Name: designacoes_servico_pessoa_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX designacoes_servico_pessoa_id_status_index ON public.designacoes_servico USING btree (pessoa_id, status);


--
-- Name: escalas_reuniao_ocorrencia_id_funcao_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX escalas_reuniao_ocorrencia_id_funcao_index ON public.escalas_reuniao USING btree (ocorrencia_id, funcao);


--
-- Name: escalas_vigentes_funcao_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX escalas_vigentes_funcao_unique ON public.escalas_reuniao USING btree (ocorrencia_id, funcao) WHERE (substituida_em IS NULL);


--
-- Name: escalas_vigentes_pessoa_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX escalas_vigentes_pessoa_unique ON public.escalas_reuniao USING btree (ocorrencia_id, pessoa_id) WHERE (substituida_em IS NULL);


--
-- Name: horarios_reuniao_reuniao_id_dia_semana_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX horarios_reuniao_reuniao_id_dia_semana_index ON public.horarios_reuniao USING btree (reuniao_id, dia_semana);


--
-- Name: jobs_queue_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);


--
-- Name: mensagens_saida_modelo_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX mensagens_saida_modelo_id_index ON public.mensagens_saida USING btree (modelo_id);


--
-- Name: ocorrencias_reuniao_inicio_utc_estado_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ocorrencias_reuniao_inicio_utc_estado_index ON public.ocorrencias_reuniao USING btree (inicio_utc, estado);


--
-- Name: permissoes_usuario_usuario_id_revogada_em_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX permissoes_usuario_usuario_id_revogada_em_index ON public.permissoes_usuario USING btree (usuario_id, revogada_em);


--
-- Name: pessoas_nome_busca_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX pessoas_nome_busca_index ON public.pessoas USING btree (nome_busca);


--
-- Name: previas_modelo_modelo_id_versao_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX previas_modelo_modelo_id_versao_index ON public.previas_modelo USING btree (modelo_id, versao);


--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);


--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);


--
-- Name: usuarios_email_lower_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX usuarios_email_lower_unique ON public.usuarios USING btree (lower((email)::text));


--
-- Name: auditorias auditorias_sem_truncate; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER auditorias_sem_truncate BEFORE TRUNCATE ON public.auditorias FOR EACH STATEMENT EXECUTE FUNCTION public.auditorias_append_only();


--
-- Name: auditorias auditorias_sem_update_delete; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER auditorias_sem_update_delete BEFORE DELETE OR UPDATE ON public.auditorias FOR EACH ROW EXECUTE FUNCTION public.auditorias_append_only();


--
-- Name: designacoes_servico designacoes_sem_acumulo_mesa; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER designacoes_sem_acumulo_mesa BEFORE INSERT OR UPDATE ON public.designacoes_servico FOR EACH ROW EXECUTE FUNCTION public.quarentena_bloqueia_acumulo_mesa();


--
-- Name: encargos encargos_tipo_imutavel; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER encargos_tipo_imutavel BEFORE UPDATE OF tipo ON public.encargos FOR EACH ROW EXECUTE FUNCTION public.quarentena_impede_mudanca_tipo_encargo();


--
-- Name: escalas_reuniao escalas_reuniao_integridade_trigger; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER escalas_reuniao_integridade_trigger BEFORE INSERT OR UPDATE ON public.escalas_reuniao FOR EACH ROW EXECUTE FUNCTION public.escalas_reuniao_integridade();


--
-- Name: inicializacoes inicializacoes_sem_truncate; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER inicializacoes_sem_truncate BEFORE TRUNCATE ON public.inicializacoes FOR EACH STATEMENT EXECUTE FUNCTION public.quarentena_bloqueia_mutacao();


--
-- Name: inicializacoes inicializacoes_sem_update_delete; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER inicializacoes_sem_update_delete BEFORE DELETE OR UPDATE ON public.inicializacoes FOR EACH ROW EXECUTE FUNCTION public.quarentena_bloqueia_mutacao();


--
-- Name: versoes_modelo versoes_modelo_imutavel; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER versoes_modelo_imutavel BEFORE DELETE OR UPDATE ON public.versoes_modelo FOR EACH ROW EXECUTE FUNCTION public.quarentena_protege_versao_modelo();


--
-- Name: auditorias auditorias_sessao_elevada_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auditorias
    ADD CONSTRAINT auditorias_sessao_elevada_id_foreign FOREIGN KEY (sessao_elevada_id) REFERENCES public.sessoes_elevadas(id) ON DELETE RESTRICT;


--
-- Name: auditorias auditorias_usuario_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auditorias
    ADD CONSTRAINT auditorias_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: configuracoes configuracoes_autor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.configuracoes
    ADD CONSTRAINT configuracoes_autor_id_foreign FOREIGN KEY (autor_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: confirmacoes_servico confirmacoes_servico_designacao_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.confirmacoes_servico
    ADD CONSTRAINT confirmacoes_servico_designacao_id_foreign FOREIGN KEY (designacao_id) REFERENCES public.designacoes_servico(id) ON DELETE RESTRICT;


--
-- Name: confirmacoes_servico confirmacoes_servico_registrado_por_usuario_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.confirmacoes_servico
    ADD CONSTRAINT confirmacoes_servico_registrado_por_usuario_id_foreign FOREIGN KEY (registrado_por_usuario_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: confirmacoes_servico confirmacoes_servico_regra_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.confirmacoes_servico
    ADD CONSTRAINT confirmacoes_servico_regra_id_foreign FOREIGN KEY (regra_id) REFERENCES public.regras_servico(id) ON DELETE RESTRICT;


--
-- Name: credenciais_integracao credenciais_integracao_criado_por_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credenciais_integracao
    ADD CONSTRAINT credenciais_integracao_criado_por_foreign FOREIGN KEY (criado_por) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: credenciais_integracao credenciais_integracao_integracao_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.credenciais_integracao
    ADD CONSTRAINT credenciais_integracao_integracao_id_foreign FOREIGN KEY (integracao_id) REFERENCES public.integracoes(id) ON DELETE RESTRICT;


--
-- Name: custodias custodias_usuario_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.custodias
    ADD CONSTRAINT custodias_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: designacoes_servico designacoes_horario_reuniao_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.designacoes_servico
    ADD CONSTRAINT designacoes_horario_reuniao_fk FOREIGN KEY (horario_reuniao_id) REFERENCES public.horarios_reuniao(id) ON DELETE RESTRICT;


--
-- Name: designacoes_servico designacoes_servico_encargo_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.designacoes_servico
    ADD CONSTRAINT designacoes_servico_encargo_id_foreign FOREIGN KEY (encargo_id) REFERENCES public.encargos(id) ON DELETE RESTRICT;


--
-- Name: designacoes_servico designacoes_servico_pessoa_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.designacoes_servico
    ADD CONSTRAINT designacoes_servico_pessoa_id_foreign FOREIGN KEY (pessoa_id) REFERENCES public.pessoas(id) ON DELETE RESTRICT;


--
-- Name: designacoes_servico designacoes_servico_substitui_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.designacoes_servico
    ADD CONSTRAINT designacoes_servico_substitui_id_foreign FOREIGN KEY (substitui_id) REFERENCES public.designacoes_servico(id) ON DELETE RESTRICT;


--
-- Name: designacoes_servico designacoes_servico_terminado_por_usuario_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.designacoes_servico
    ADD CONSTRAINT designacoes_servico_terminado_por_usuario_id_foreign FOREIGN KEY (terminado_por_usuario_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: escalas_reuniao escalas_reuniao_anterior_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.escalas_reuniao
    ADD CONSTRAINT escalas_reuniao_anterior_id_foreign FOREIGN KEY (anterior_id) REFERENCES public.escalas_reuniao(id) ON DELETE RESTRICT;


--
-- Name: escalas_reuniao escalas_reuniao_autor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.escalas_reuniao
    ADD CONSTRAINT escalas_reuniao_autor_id_foreign FOREIGN KEY (autor_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: escalas_reuniao escalas_reuniao_designacao_servico_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.escalas_reuniao
    ADD CONSTRAINT escalas_reuniao_designacao_servico_id_foreign FOREIGN KEY (designacao_servico_id) REFERENCES public.designacoes_servico(id) ON DELETE RESTRICT;


--
-- Name: escalas_reuniao escalas_reuniao_ocorrencia_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.escalas_reuniao
    ADD CONSTRAINT escalas_reuniao_ocorrencia_id_foreign FOREIGN KEY (ocorrencia_id) REFERENCES public.ocorrencias_reuniao(id) ON DELETE RESTRICT;


--
-- Name: escalas_reuniao escalas_reuniao_pessoa_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.escalas_reuniao
    ADD CONSTRAINT escalas_reuniao_pessoa_id_foreign FOREIGN KEY (pessoa_id) REFERENCES public.pessoas(id) ON DELETE RESTRICT;


--
-- Name: escalas_reuniao escalas_reuniao_usuario_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.escalas_reuniao
    ADD CONSTRAINT escalas_reuniao_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: eventos_outbox eventos_outbox_solicitacao_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.eventos_outbox
    ADD CONSTRAINT eventos_outbox_solicitacao_id_foreign FOREIGN KEY (solicitacao_id) REFERENCES public.solicitacoes_atendimento(id) ON DELETE RESTRICT;


--
-- Name: execucoes_rotinas execucoes_rotinas_rotina_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.execucoes_rotinas
    ADD CONSTRAINT execucoes_rotinas_rotina_id_foreign FOREIGN KEY (rotina_id) REFERENCES public.rotinas_programadas(id) ON DELETE RESTRICT;


--
-- Name: grupos_mensagem grupos_mensagem_autorizado_por_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.grupos_mensagem
    ADD CONSTRAINT grupos_mensagem_autorizado_por_foreign FOREIGN KEY (autorizado_por) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: horarios_reuniao horarios_reuniao_encargo_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.horarios_reuniao
    ADD CONSTRAINT horarios_reuniao_encargo_id_foreign FOREIGN KEY (encargo_id) REFERENCES public.encargos(id) ON DELETE RESTRICT;


--
-- Name: horarios_reuniao horarios_reuniao_reuniao_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.horarios_reuniao
    ADD CONSTRAINT horarios_reuniao_reuniao_id_foreign FOREIGN KEY (reuniao_id) REFERENCES public.reunioes(id) ON DELETE RESTRICT;


--
-- Name: inicializacoes inicializacoes_auditoria_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inicializacoes
    ADD CONSTRAINT inicializacoes_auditoria_id_foreign FOREIGN KEY (auditoria_id) REFERENCES public.auditorias(id) ON DELETE RESTRICT;


--
-- Name: inicializacoes inicializacoes_beneficiario_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inicializacoes
    ADD CONSTRAINT inicializacoes_beneficiario_id_foreign FOREIGN KEY (beneficiario_id) REFERENCES public.pessoas(id) ON DELETE RESTRICT;


--
-- Name: inicializacoes inicializacoes_designacao_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inicializacoes
    ADD CONSTRAINT inicializacoes_designacao_id_foreign FOREIGN KEY (designacao_id) REFERENCES public.designacoes_servico(id) ON DELETE RESTRICT;


--
-- Name: inicializacoes inicializacoes_operador_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inicializacoes
    ADD CONSTRAINT inicializacoes_operador_id_foreign FOREIGN KEY (operador_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: integracoes integracoes_modificado_por_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.integracoes
    ADD CONSTRAINT integracoes_modificado_por_foreign FOREIGN KEY (modificado_por) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: mensagens_saida mensagens_saida_criado_por_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mensagens_saida
    ADD CONSTRAINT mensagens_saida_criado_por_foreign FOREIGN KEY (criado_por) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: mensagens_saida mensagens_saida_evento_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mensagens_saida
    ADD CONSTRAINT mensagens_saida_evento_id_foreign FOREIGN KEY (evento_id) REFERENCES public.eventos_outbox(id) ON DELETE RESTRICT;


--
-- Name: mensagens_saida mensagens_saida_grupo_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mensagens_saida
    ADD CONSTRAINT mensagens_saida_grupo_id_foreign FOREIGN KEY (grupo_id) REFERENCES public.grupos_mensagem(id) ON DELETE RESTRICT;


--
-- Name: mensagens_saida mensagens_saida_modelo_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mensagens_saida
    ADD CONSTRAINT mensagens_saida_modelo_id_foreign FOREIGN KEY (modelo_id) REFERENCES public.modelos_mensagem(id) ON DELETE RESTRICT;


--
-- Name: mensagens_saida mensagens_saida_rotina_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mensagens_saida
    ADD CONSTRAINT mensagens_saida_rotina_id_foreign FOREIGN KEY (rotina_id) REFERENCES public.rotinas_programadas(id) ON DELETE RESTRICT;


--
-- Name: modelos_mensagem modelos_mensagem_autor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.modelos_mensagem
    ADD CONSTRAINT modelos_mensagem_autor_id_foreign FOREIGN KEY (autor_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: ocorrencias_reuniao ocorrencias_reuniao_horario_reuniao_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ocorrencias_reuniao
    ADD CONSTRAINT ocorrencias_reuniao_horario_reuniao_id_foreign FOREIGN KEY (horario_reuniao_id) REFERENCES public.horarios_reuniao(id) ON DELETE RESTRICT;


--
-- Name: ocorrencias_reuniao ocorrencias_reuniao_reuniao_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ocorrencias_reuniao
    ADD CONSTRAINT ocorrencias_reuniao_reuniao_id_foreign FOREIGN KEY (reuniao_id) REFERENCES public.reunioes(id) ON DELETE RESTRICT;


--
-- Name: ocorrencias_reuniao ocorrencias_reuniao_tipo_reuniao_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ocorrencias_reuniao
    ADD CONSTRAINT ocorrencias_reuniao_tipo_reuniao_id_foreign FOREIGN KEY (tipo_reuniao_id) REFERENCES public.tipos_reuniao(id) ON DELETE RESTRICT;


--
-- Name: permissoes_usuario permissoes_usuario_concedida_por_usuario_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissoes_usuario
    ADD CONSTRAINT permissoes_usuario_concedida_por_usuario_id_foreign FOREIGN KEY (concedida_por_usuario_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: permissoes_usuario permissoes_usuario_permissao_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissoes_usuario
    ADD CONSTRAINT permissoes_usuario_permissao_id_foreign FOREIGN KEY (permissao_id) REFERENCES public.permissoes(id) ON DELETE RESTRICT;


--
-- Name: permissoes_usuario permissoes_usuario_revogada_por_usuario_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissoes_usuario
    ADD CONSTRAINT permissoes_usuario_revogada_por_usuario_id_foreign FOREIGN KEY (revogada_por_usuario_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: permissoes_usuario permissoes_usuario_usuario_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.permissoes_usuario
    ADD CONSTRAINT permissoes_usuario_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: previas_modelo previas_modelo_modelo_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.previas_modelo
    ADD CONSTRAINT previas_modelo_modelo_id_fkey FOREIGN KEY (modelo_id) REFERENCES public.modelos_mensagem(id) ON DELETE RESTRICT;


--
-- Name: previas_modelo previas_modelo_operador_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.previas_modelo
    ADD CONSTRAINT previas_modelo_operador_id_fkey FOREIGN KEY (operador_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: referencias_publicas referencias_publicas_autor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.referencias_publicas
    ADD CONSTRAINT referencias_publicas_autor_id_foreign FOREIGN KEY (autor_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: regras_servico regras_servico_autor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.regras_servico
    ADD CONSTRAINT regras_servico_autor_id_foreign FOREIGN KEY (autor_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: reunioes reunioes_tipo_padrao_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reunioes
    ADD CONSTRAINT reunioes_tipo_padrao_id_foreign FOREIGN KEY (tipo_padrao_id) REFERENCES public.tipos_reuniao(id) ON DELETE RESTRICT;


--
-- Name: sessoes_elevadas sessoes_elevadas_usuario_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessoes_elevadas
    ADD CONSTRAINT sessoes_elevadas_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: solicitacoes_atendimento solicitacoes_atendimento_responsavel_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitacoes_atendimento
    ADD CONSTRAINT solicitacoes_atendimento_responsavel_id_foreign FOREIGN KEY (responsavel_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: tentativas_mensagem tentativas_mensagem_mensagem_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tentativas_mensagem
    ADD CONSTRAINT tentativas_mensagem_mensagem_id_fkey FOREIGN KEY (mensagem_id) REFERENCES public.mensagens_saida(id) ON DELETE RESTRICT;


--
-- Name: tratamentos_atendimento tratamentos_atendimento_autor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tratamentos_atendimento
    ADD CONSTRAINT tratamentos_atendimento_autor_id_foreign FOREIGN KEY (autor_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: tratamentos_atendimento tratamentos_atendimento_solicitacao_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tratamentos_atendimento
    ADD CONSTRAINT tratamentos_atendimento_solicitacao_id_foreign FOREIGN KEY (solicitacao_id) REFERENCES public.solicitacoes_atendimento(id) ON DELETE RESTRICT;


--
-- Name: usuarios usuarios_pessoa_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_pessoa_id_foreign FOREIGN KEY (pessoa_id) REFERENCES public.pessoas(id) ON DELETE RESTRICT;


--
-- Name: versoes_modelo versoes_modelo_autor_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.versoes_modelo
    ADD CONSTRAINT versoes_modelo_autor_id_foreign FOREIGN KEY (autor_id) REFERENCES public.usuarios(id) ON DELETE RESTRICT;


--
-- Name: versoes_modelo versoes_modelo_modelo_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.versoes_modelo
    ADD CONSTRAINT versoes_modelo_modelo_id_foreign FOREIGN KEY (modelo_id) REFERENCES public.modelos_mensagem(id) ON DELETE RESTRICT;


--
-- PostgreSQL database dump complete
--

\unrestrict 5BDd9KhajWBBvxegaJEZ32aCqgQKvQpb3eLk6RFIFqOwcAxkAcetRPYD4eMPooE

--
-- PostgreSQL database dump
--

\restrict 0ssKBYu4J6cOMugyEcqBwS3z8qebEXXlL6YuUH4p9GkPP2meZM5jkHbMHboRHAG

-- Dumped from database version 17.12
-- Dumped by pg_dump version 17.12

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Data for Name: migrations; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.migrations (id, migration, batch) FROM stdin;
1	2026_10_20_000001_create_pessoas_table	1
2	2026_10_20_000002_create_usuarios_table	1
3	2026_10_20_000003_create_laravel_runtime_tables	1
4	2026_12_30_000001_inicializar_mesa	2
5	2026_12_30_000002_proteger_pessoas	3
6	2026_12_30_000003_versionar_encargos	4
7	2026_12_30_000004_endurecer_encargos	5
8	2026_12_30_000005_versionar_designacoes	6
9	2026_12_30_000006_encerramento_efetivo_designacoes	7
10	2026_12_30_000007_registrar_encerramento	8
11	2026_12_30_000008_registrar_confirmacoes	9
12	2026_12_30_000009_registrar_delegacoes	10
13	2026_12_31_000010_trilha_append_only	11
14	2026_12_31_000011_registrar_custodia	12
15	2026_12_31_000012_vincular_elevacao	13
16	2026_12_31_000013_configuracao	14
17	2026_12_31_000014_criptografar_url_referencia	15
18	2026_12_31_000015_agenda	16
19	2026_12_31_000016_versoes_na_ocorrencia	17
20	2026_12_31_000017_escala	18
21	2026_12_31_000018_integridade_escala	19
22	2026_12_31_000019_recepcao	20
23	2026_12_31_000020_ator_publico_auditoria	21
24	2026_12_31_000021_reforcar_intencoes_outbox	22
25	2026_12_31_000022_triagem	23
26	2026_12_31_000023_evidencia_resposta	24
27	2027_01_01_000024_implementar_d3_d7	25
28	2027_01_02_000025_criar_integracoes	26
29	2027_01_02_000026_criar_mensagens	27
30	2027_01_02_000027_criar_modelos_mensagens	28
\.


--
-- Name: migrations_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.migrations_id_seq', 30, true);


--
-- PostgreSQL database dump complete
--

\unrestrict 0ssKBYu4J6cOMugyEcqBwS3z8qebEXXlL6YuUH4p9GkPP2meZM5jkHbMHboRHAG
