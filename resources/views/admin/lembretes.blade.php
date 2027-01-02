@extends('layouts.base')
@section('title', 'Lembretes de mandato — Administração')
@section('content')
<section class="painel">
    <h1>Lembretes de mandato</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <p>Marcos em America/Bahia/UTC (D2), sem prorrogar vigência nem alterar mandato. Contato operacional privado usa o telefone cifrado da pessoa somente com autorização explícita; ausência gera pendência, nunca consulta ao Kit ou terceiro. Aviso ao grupo é sanitizado, sem contato/fundamento íntimo. Gates operacionais permanecem pendentes.</p>
    <p>Rotina: {{ $estado['configurada'] ? ($estado['ativa'] ? 'ativa' : 'configurada/inativa') : 'não configurada' }} · versão {{ $estado['versao'] }} · próxima execução: {{ $estado['proxima_execucao'] ?? '—' }}</p>
    @if ($estado['ultima_execucao'])
        <p>Última execução #{{ $estado['ultima_execucao']['id'] }}: {{ $estado['ultima_execucao']['status'] }} em {{ $estado['ultima_execucao']['terminada_em'] ?? '—' }} {{ $estado['ultima_execucao']['erro_redigido'] ?? '' }}</p>
    @endif
    @if ($estado['agenda'])
        <p>Marcos: {{ implode(', ', $estado['agenda']['marcos']) }} dias · Modelo: <code>{{ $estado['agenda']['modelo_chave'] }}</code> · Contato operacional: {{ $estado['agenda']['contato_operacional'] ? ($estado['agenda']['contato_autorizado'] ? 'autorizado' : 'sem consentimento') : 'desligado' }}</p>
    @endif

    <h2>Configurar</h2>
    <form method="POST" action="{{ route('admin.lembretes.executar', ['acao' => 'configurar']) }}">
        @csrf
        <p><label for="marcos">Marcos (dias, separados por vírgula; permitidos 90,60,30,15,7,3,2,1)</label><input id="marcos" name="marcos" value="{{ old('marcos', '30,7,1') }}" required></p>
        <p><label for="grupo_id">Grupo autorizado (opcional)</label><select id="grupo_id" name="grupo_id"><option value="">Nenhum</option>@foreach ($estado['grupos'] as $g)@if ($g['ativo'])<option value="{{ $g['id'] }}">{{ $g['nome'] }} ({{ $g['finalidade'] }})</option>@endif @endforeach</select></p>
        <p><label for="modelo_chave">Modelo aprovado</label><input id="modelo_chave" name="modelo_chave" value="{{ old('modelo_chave', 'teste_institucional_v1') }}" required></p>
        <p><label><input type="checkbox" name="contato_operacional" value="1"> Usar contato operacional privado</label></p>
        <p><label><input type="checkbox" name="contato_autorizado" value="1"> Consentimento próprio confirmado (nunca Kit)</label></p>
        <input type="hidden" name="versao_esperada" value="{{ $estado['versao'] }}">
        <button type="submit">Salvar configuração</button>
    </form>
    <form method="POST" action="{{ route('admin.lembretes.executar', ['acao' => $estado['ativa'] ? 'desabilitar' : 'habilitar']) }}">
        @csrf<input type="hidden" name="versao_esperada" value="{{ $estado['versao'] }}">
        <button type="submit">{{ $estado['ativa'] ? 'Desabilitar rotina' : 'Habilitar rotina' }}</button>
    </form>

    <h2>Consentimento individual</h2>
    <form method="POST" action="{{ route('admin.lembretes.executar', ['acao' => 'consentimento']) }}">
        @csrf
        <p><label for="pessoa_id">ID da pessoa titular</label><input id="pessoa_id" name="pessoa_id" type="number" min="1" required></p>
        <p><label><input type="checkbox" name="autorizado" value="1"> Consentimento próprio vigente para contato operacional (nunca Kit)</label></p>
        <button type="submit">Registrar consentimento</button>
    </form>

    <h2>Execuções e intenções (sanitizadas)</h2>
    <table>
        <thead><tr><th>#</th><th>Marco</th><th>Destino</th><th>Status</th><th>Tentativas</th><th>Erro redigido</th><th>Correlação</th></tr></thead>
        <tbody>
        @forelse ($estado['mensagens'] as $m)
            <tr><td>{{ $m['id'] }}</td><td>{{ $m['marco'] }}</td><td>{{ $m['destino'] }}</td><td>{{ $m['status'] }}</td><td>{{ $m['tentativas'] }}</td><td>{{ $m['erro_redigido'] ?? '—' }}</td><td><small>{{ $m['correlacao'] }}</small></td></tr>
        @empty
            <tr><td colspan="7">Nenhuma intenção de lembrete registrada.</td></tr>
        @endforelse
        </tbody>
    </table>
    <p><small>Entrega antecipada/destituição suprimem lembretes na revalidação; conclusão natural gera evento próprio único. Rotina vazia ou falha aparece aqui sem contato exposto.</small></p>
</section>
@endsection
