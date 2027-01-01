@extends('layouts.base')
@section('title', 'Mensagens institucionais — Administração')
@section('content')
<section class="painel">
    <h1>Mensagens institucionais</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <p>Fluxo mínimo: destino autorizado, modelo fixo versionado <strong>{{ $modeloChave }}</strong> (sem texto livre) e outbox em PostgreSQL. O worker só chama o provedor após o commit e revalida autoridade, destino, integração e flag.</p>
    @if (! $habilitada)
        <p role="status"><strong>Envio desabilitado:</strong> gate operacional pendente de homologação (parâmetros 03/08/13, worker, locks e contrato autenticado).</p>
    @endif
    @if (! $integrationPronta)
        <p role="status"><strong>Integração Evolution não está ativa com credencial confirmada.</strong> Configure/teste em <a href="{{ route('admin.integracoes.index') }}">Integrações</a>.</p>
    @endif

    <h2>Destinos autorizados</h2>
    <table>
        <thead><tr><th>#</th><th>Nome</th><th>Finalidade</th><th>Estado</th><th>Autorizado em</th></tr></thead>
        <tbody>
        @forelse ($grupos as $grupo)
            <tr><td>{{ $grupo['id'] }}</td><td>{{ $grupo['nome'] }}</td><td>{{ $grupo['finalidade'] }}</td><td>{{ $grupo['ativo'] ? 'ativo' : 'inativo' }}</td><td>{{ $grupo['autorizado_em'] ?? '—' }}</td></tr>
        @empty
            <tr><td colspan="5">Nenhum destino autorizado. Informação ausente não é tratada como canal homologado.</td></tr>
        @endforelse
        </tbody>
    </table>
    <form method="POST" action="{{ route('admin.mensagens.executar', ['acao' => 'grupo']) }}" autocomplete="off">
        @csrf
        <p><label for="nome">Nome do grupo autorizado</label><input id="nome" name="nome" type="text" maxlength="120" value="{{ old('nome') }}" required></p>
        <p><label for="identificador">Identificador do grupo (não será exibido depois)</label><input id="identificador" name="identificador" type="text" maxlength="160" required autocomplete="off"></p>
        <p><label for="finalidade">Finalidade</label><input id="finalidade" name="finalidade" type="text" maxlength="60" value="{{ old('finalidade', 'servico') }}" required></p>
        <button type="submit">Autorizar destino</button>
    </form>

    <h2>Enviar teste institucional (modelo fixo)</h2>
    @if ($grupos === [])
        <p>Autorize um destino ativo antes de enviar o teste.</p>
    @else
        <form method="POST" action="{{ route('admin.mensagens.executar', ['acao' => 'teste']) }}">
            @csrf
            <input type="hidden" name="chave_idempotencia" value="{{ $idempotencyToken }}">
            <p><label for="grupo_id">Destino autorizado</label>
                <select id="grupo_id" name="grupo_id" required>
                    @foreach ($grupos as $grupo)
                        @if ($grupo['ativo'])
                            <option value="{{ $grupo['id'] }}">{{ $grupo['nome'] }} ({{ $grupo['finalidade'] }})</option>
                        @endif
                    @endforeach
                </select>
            </p>
            <p>O conteúdo é o modelo fixo sanitizado aprovado; não há campo de texto, telefone ou destinatário livre.</p>
            <button type="submit">Registrar intenção de teste</button>
        </form>
    @endif

    <h2>Intenções e resultados</h2>
    <table>
        <thead><tr><th>#</th><th>Destino</th><th>Modelo</th><th>Status</th><th>Tentativas</th><th>Correlação</th><th>Erro redigido</th><th>Atualizado</th><th>Ação</th></tr></thead>
        <tbody>
        @forelse ($mensagens as $m)
            <tr>
                <td>{{ $m['id'] }}</td>
                <td>{{ $m['grupo']['nome'] ?? '—' }}</td>
                <td>{{ $m['modelo_chave'] }} v{{ $m['modelo_versao'] }}</td>
                <td>{{ $m['status'] }}</td>
                <td>{{ $m['tentativas'] }}</td>
                <td><small>{{ $m['correlacao'] }}</small></td>
                <td>{{ $m['erro_redigido'] ?? '—' }}</td>
                <td>{{ $m['atualizado_em'] ?? '—' }}</td>
                <td>
                    @if ($m['status'] === 'falha')
                        <form method="POST" action="{{ route('admin.mensagens.executar', ['acao' => 'reprocessar']) }}">
                            @csrf
                            <input type="hidden" name="mensagem_id" value="{{ $m['id'] }}">
                            <button type="submit">Reprocessar mesma intenção</button>
                        </form>
                    @elseif ($m['status'] === 'desconhecido')
                        <small>Resultado incerto: exige reconciliação antes de repetir; sem botão de reenvio cego.</small>
                    @else
                        —
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="9">Nenhuma mensagem registrada.</td></tr>
        @endforelse
        </tbody>
    </table>
    <p><small>Aceite técnico do provedor não comprova leitura/recebimento humano. Falha do provedor não reverte o negócio de origem.</small></p>
</section>
@endsection
