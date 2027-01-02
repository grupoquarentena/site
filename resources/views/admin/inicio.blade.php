@extends('layouts.base')
@section('title', 'Minha área — Grupo QuarenteNA')
@section('content')
<section class="painel">
    <h1>Minha área</h1>
    <p>Olá, {{ auth()->user()->pessoa->nome_exibicao }}.</p>
    <p>A fundação está ativa. Ferramentas de serviço serão habilitadas somente por encargo vigente nas futuras Stories.</p>
    @can('viewAny', App\Models\Pessoa::class)
        <p><a href="{{ route('admin.pessoas.index') }}">Pessoas</a> — buscar, cadastrar e manter pessoas sem criar logins desnecessários.</p>
    @endcan
    @can('atendimento.ver')
        <p><a href="{{ route('admin.pedidos.index') }}">Pedidos — triagem</a> — caixa única, conferência, decisão, encaminhamento e resposta manual.</p>
    @endcan
    @can('recepcao.ver')
        <p><a href="{{ route('admin.recepcao.index') }}">Atendimento — recepção</a> — controle de habilitação e solicitações sanitizadas.</p>
    @endcan
    @can('escala.viewAny')
        <p><a href="{{ route('admin.escalas.index') }}">Escalas</a> — dupla fala/chat por ocorrência, alternância e substituição com histórico.</p>
    @endcan
    @can('agenda.viewAny')
        <p><a href="{{ route('admin.agenda.index') }}">Agenda</a> — tipos, reuniões, horários recorrentes e ocorrências.</p>
    @endcan
    @can('aviso_protocolo.consultarPendencias')
        <p><a href="{{ route('admin.avisos-protocolo.index') }}">Avisos privados de protocolo</a> — pendências CG/SG e aviso sanitizado à Mesa.</p>
    @endcan
    @can('rotina.viewAny')
        <p><a href="{{ route('admin.rotinas.index') }}">Rotinas e donos de módulo</a> — agenda/modelo/destino/habilitar/disparar por escopo autorizado.</p>
    @endcan
    @can('diagnostico.viewAny')
        <p><a href="{{ route('admin.diagnosticos.index') }}">Diagnóstico operacional</a> — execuções, integrações, fila e intervenção autorizada sem conteúdo privado.</p>
    @endcan
    @can('divulgacao.viewAny')
        <p><a href="{{ route('admin.divulgacoes.index') }}">Divulgação de reuniões</a> — avisos independentes por ocorrência com antecedência configurável.</p>
    @endcan
    @can('viewAny', App\Models\RotinaProgramada::class)
        <p><a href="{{ route('admin.lembretes.index') }}">Lembretes de mandato</a> — marcos D2, contato operacional autorizado e avisos sanitizados.</p>
    @endcan
    @can('viewAny', App\Models\ModeloMensagem::class)
        <p><a href="{{ route('admin.modelos.index') }}">Modelos de mensagem e comandos</a> — versões, prévia sintética segura e aprovação editorial.</p>
    @endcan
    @can('viewAny', App\Models\MensagemSaida::class)
        <p><a href="{{ route('admin.mensagens.index') }}">Mensagens institucionais</a> — destinos autorizados, teste com modelo fixo e acompanhamento de falhas.</p>
    @endcan
    @can('viewAny', App\Models\Integracao::class)
        <p><a href="{{ route('admin.integracoes.index') }}">Integrações</a> — configurar e testar conectividade sem revelar segredos.</p>
    @endcan
    @can('viewAny', App\Models\Configuracao::class)
        <p><a href="{{ route('admin.configuracao.index') }}">Configuração institucional</a> — textos oficiais e referências públicas versionadas.</p>
    @endcan
    @can('viewAny', App\Models\SessaoElevada::class)
        <p><a href="{{ route('admin.contingencia.index') }}">Contingência</a> — elevação excepcional de sessão (D7) e revogação.</p>
    @endcan
    @can('viewAny', App\Models\Auditoria::class)
        <p><a href="{{ route('admin.trilha.index') }}">Trilha institucional</a> — consultar eventos redigidos e versões (append-only).</p>
    @endcan
    @can('viewAny', App\Models\PermissaoUsuario::class)
        <p><a href="{{ route('admin.delegacoes.index') }}">Delegações excepcionais</a> — conceder e revogar capacidades temporárias (D6).</p>
    @endcan
    @can('manutencao')
        <p><a href="{{ route('admin.manutencao.index') }}">Manutenção</a> — concluir mandatos vencidos e registrar confirmações institucionais (D5).</p>
    @endcan
    @can('viewAny', App\Models\DesignacaoServico::class)
        <p><a href="{{ route('admin.designacoes.index') }}">Designações</a> — designar titulares, consultar vagas e histórico de mandatos.</p>
    @endcan
    @can('viewAny', App\Models\Encargo::class)
        <p><a href="{{ route('admin.encargos.index') }}">Encargos</a> — catálogo institucional de encargos, responsabilidades e duração civil.</p>
    @endcan
    @can('viewAny', App\Models\Usuario::class)
        <p><a href="{{ route('admin.contas.index') }}">Contas pessoais</a> — criar, ativar e desativar contas vinculadas sem poderes implícitos.</p>
    @endcan
    <form method="POST" action="{{ route('sair') }}">@csrf<button type="submit">Sair</button></form>
</section>
@endsection
