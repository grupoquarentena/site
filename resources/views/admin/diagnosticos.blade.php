@extends('layouts.base')
@section('title', 'Diagnóstico operacional — Administração')
@section('content')
<section class="painel">
    <h1>Diagnóstico operacional</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    @if ($visao['erro_filtro'])<p role="alert">{{ $visao['erro_filtro'] }}</p>@endif
    <p>Metadados e erros redigidos apenas; sem corpo de mensagem, credenciais, contato, Kit/pagador, contexto ou payload de fila falha. Heartbeat ausente vale como desconhecido, nunca saudável. Redis/MinIO não habilitados não são exigidos nem simulados como sucesso. Gates de prova de falha/recuperação e retenção permanecem pendentes.</p>

    <h2>Resumo da fila</h2>
    <ul>
        @foreach ($visao['contagens'] as $status => $total)
            <li><a href="{{ route('admin.diagnosticos.index', ['status' => $status]) }}">{{ $status }}</a>: {{ $total }}</li>
        @endforeach
    </ul>
    <p>Scheduler: {{ $visao['scheduler']['estado'] }} · heartbeat: {{ $visao['scheduler']['heartbeat_em'] ?? '—' }}</p>
    <p>Serviços opcionais: Redis — {{ $visao['opcionais']['redis'] }} · MinIO — {{ $visao['opcionais']['minio'] }} · failed_jobs expostos: {{ $visao['failed_jobs_expostos'] ? 'sim' : 'não' }}</p>

    <h2>Rotinas e execuções</h2>
    <table>
        <thead><tr><th>Chave</th><th>Nome</th><th>Estado</th><th>Última execução</th><th>Heartbeat</th><th>Erro redigido</th><th>Próxima</th></tr></thead>
        <tbody>
        @forelse ($visao['rotinas'] as $r)
            <tr>
                <td><code>{{ $r['chave'] }}</code></td><td>{{ $r['nome'] }}</td><td>{{ $r['ativo'] ? 'ativa' : 'desligada' }}</td>
                <td>{{ $r['ultima_execucao']['estado_efetivo'] ?? 'nunca executou' }}</td>
                <td>{{ $r['ultima_execucao']['heartbeat_em'] ?? '—' }}</td>
                <td>{{ $r['ultima_execucao']['erro_redigido'] ?? '—' }}</td>
                <td>{{ $r['proxima_execucao'] ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="7">Nenhuma rotina cadastrada; ausência de observação não é sucesso.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Integrações</h2>
    <table>
        <thead><tr><th>Chave</th><th>Nome</th><th>Ativo</th><th>Revisão</th><th>Credencial confirmada</th><th>Credencial pendente</th></tr></thead>
        <tbody>
        @foreach ($visao['integracoes'] as $i)
            <tr><td><code>{{ $i['chave'] }}</code></td><td>{{ $i['nome'] }}</td><td>{{ $i['ativo'] ? 'sim' : 'não' }}</td><td>{{ $i['revisao'] }}</td><td>{{ $i['credencial_confirmada'] ? 'sim' : 'não' }}</td><td>{{ $i['credencial_pendente'] ? 'sim' : 'não' }}</td></tr>
        @endforeach
        </tbody>
    </table>

    <h2>Mensagens ({{ $visao['total'] }}) — página {{ $visao['pagina'] }}/{{ $visao['paginas'] }}</h2>
    <form method="GET" action="{{ route('admin.diagnosticos.index') }}">
        <label for="status">Filtrar status</label>
        <select id="status" name="status"><option value="">Todos</option>@foreach (\App\Funcionalidades\Comunicacao\ConsultarExecucoes::STATUS as $s)<option value="{{ $s }}" @selected($visao['filtro_status'] === $s)>{{ $s }}</option>@endforeach</select>
        <button type="submit">Filtrar</button>
    </form>
    <table>
        <thead><tr><th>#</th><th>Status</th><th>Modelo</th><th>Tentativas</th><th>Correlação</th><th>Erro redigido</th><th>Atualizado</th><th>Intervenção</th></tr></thead>
        <tbody>
        @forelse ($visao['mensagens'] as $m)
            <tr>
                <td>{{ $m['id'] }}</td><td>{{ $m['status'] }}</td><td>{{ $m['modelo_chave'] }} v{{ $m['modelo_versao'] }}</td><td>{{ $m['tentativas'] }}</td>
                <td><small>{{ $m['correlacao'] }}</small></td><td>{{ $m['erro_redigido'] ?? '—' }}</td><td>{{ $m['atualizado_em'] ?? '—' }}</td>
                <td>
                    @if ($m['status'] === 'falha')
                        <form method="POST" action="{{ route('admin.diagnosticos.executar', ['acao' => 'reprocessar']) }}">@csrf<input type="hidden" name="mensagem_id" value="{{ $m['id'] }}"><button type="submit">Reprocessar mesma intenção</button></form>
                    @elseif ($m['status'] === 'desconhecido')
                        <form method="POST" action="{{ route('admin.diagnosticos.executar', ['acao' => 'reconciliar']) }}">@csrf<input type="hidden" name="mensagem_id" value="{{ $m['id'] }}">
                            <label>Referência sanitizada da evidência</label><input name="evidencia_referencia" required minlength="3" maxlength="200" placeholder="ex.: ticket-123/comprovante">
                            <select name="resultado" required><option value="">Reconciliar evidência…</option><option value="nao_enviado">Não enviado</option><option value="aceito">Aceito pelo provedor</option></select>
                            <button type="submit">Registrar reconciliação</button>
                        </form>
                    @else
                        —
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8">Nenhuma mensagem para o filtro; lista vazia não equivale a sucesso.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if ($visao['paginas'] > 1)
        <p>
            @if ($visao['pagina'] > 1)<a href="{{ route('admin.diagnosticos.index', array_filter(['status' => $visao['filtro_status'], 'pagina' => $visao['pagina'] - 1])) }}">Anterior</a>@endif
            @if ($visao['pagina'] < $visao['paginas'])<a href="{{ route('admin.diagnosticos.index', array_filter(['status' => $visao['filtro_status'], 'pagina' => $visao['pagina'] + 1])) }}">Próxima</a>@endif
        </p>
    @endif
    <p><small>Resultado desconhecido não tem botão de reenvio cego: exige reconciliação da evidência. Reprocessar reutiliza a mesma chave/estado da intenção 4.2.</small></p>
</section>
@endsection
