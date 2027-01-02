@extends('layouts.base')
@section('title', 'Divulgação de reuniões — Administração')
@section('content')
<section class="painel">
    <h1>Divulgação de reuniões</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <p>Aviso independente por ocorrência da agenda, com antecedência configurável (padrão 15 min) e horários em America/Bahia/UTC. O texto usa modelo aprovado e somente dados publicáveis (dia/horário/tipo/link), sem senha administrativa, lista Zoom ou contatos. Cancelamento/reagendamento, destino/integrador desativado ou rotina desligada suspendem o aviso pendente na revalidação; erro de mensagem não altera a agenda. Gates de agenda/canal/paridade n8n permanecem pendentes.</p>
    <p>Rotina: {{ $estado['configurada'] ? ($estado['ativa'] ? 'ativa' : 'configurada/inativa') : 'não configurada' }} · versão {{ $estado['versao'] }} · Antecedência: {{ $estado['antecedencia_minutos'] }} min · Modelo: {{ $estado['modelo_chave'] ?: '—' }} · Próxima execução: {{ $estado['proxima_execucao'] ?? '—' }}</p>
    @if ($estado['ultima_execucao'])
        <p>Última execução #{{ $estado['ultima_execucao']['id'] }}: {{ $estado['ultima_execucao']['status'] }} em {{ $estado['ultima_execucao']['terminada_em'] ?? '—' }} {{ $estado['ultima_execucao']['erro_redigido'] ?? '' }}</p>
    @endif

    <h2>Antecedência (agenda)</h2>
    <form method="POST" action="{{ route('admin.divulgacoes.executar', ['acao' => 'antecedencia']) }}">
        @csrf
        <p><label for="antecedencia_minutos">Minutos antes do início (1–1440)</label><input id="antecedencia_minutos" name="antecedencia_minutos" type="number" min="1" max="1440" value="{{ old('antecedencia_minutos', $estado['antecedencia_minutos']) }}" required></p>
        <input type="hidden" name="versao_esperada" value="{{ $estado['versao'] }}">
        <button type="submit">Salvar antecedência</button>
    </form>

    <h2>Destino (comunicação)</h2>
    <form method="POST" action="{{ route('admin.divulgacoes.executar', ['acao' => 'destino']) }}">
        @csrf
        <p><label for="grupo_id">Grupo autorizado de serviço</label>
            <select id="grupo_id" name="grupo_id" required>
                @foreach ($estado['grupos'] as $g)
                    <option value="{{ $g['id'] }}" @selected((int) old('grupo_id', $estado['grupo_id']) === $g['id'])>{{ $g['nome'] }}</option>
                @endforeach
            </select>
        </p>
        <input type="hidden" name="versao_esperada" value="{{ $estado['versao'] }}">
        <button type="submit">Salvar destino</button>
    </form>

    <h2>Modelo (comunicação)</h2>
    <form method="POST" action="{{ route('admin.divulgacoes.executar', ['acao' => 'modelo']) }}">
        @csrf
        <p><label for="modelo_chave">Chave do modelo aprovado</label><input id="modelo_chave" name="modelo_chave" value="{{ old('modelo_chave', $estado['modelo_chave']) }}" required maxlength="80"></p>
        <input type="hidden" name="versao_esperada" value="{{ $estado['versao'] }}">
        <button type="submit">Salvar modelo</button>
    </form>

    <form method="POST" action="{{ route('admin.divulgacoes.executar', ['acao' => $estado['ativa'] ? 'desabilitar' : 'habilitar']) }}">
        @csrf<input type="hidden" name="versao_esperada" value="{{ $estado['versao'] }}">
        <button type="submit">{{ $estado['ativa'] ? 'Desabilitar divulgação' : 'Habilitar divulgação' }}</button>
    </form>

    <h2>Avisos programados (sanitizados)</h2>
    <table>
        <thead><tr><th>#</th><th>Ocorrência</th><th>Versão</th><th>Status</th><th>Tentativas</th><th>Erro redigido</th><th>Correlação</th></tr></thead>
        <tbody>
        @forelse ($estado['mensagens'] as $m)
            <tr><td>{{ $m['id'] }}</td><td>{{ $m['ocorrencia_id'] }}</td><td>{{ $m['ocorrencia_versao'] }}</td><td>{{ $m['status'] }}</td><td>{{ $m['tentativas'] }}</td><td>{{ $m['erro_redigido'] ?? '—' }}</td><td><small>{{ $m['correlacao'] }}</small></td></tr>
        @empty
            <tr><td colspan="7">Nenhum aviso programado.</td></tr>
        @endforelse
        </tbody>
    </table>
    <p><small>Cancelamento após reserva suspende o aviso sem alterar a agenda. Horários diferentes geram disparos independentes; a mesma ocorrência/versão/efeito/destino não duplica.</small></p>
</section>
@endsection
