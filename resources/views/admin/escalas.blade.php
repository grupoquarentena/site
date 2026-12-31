@extends('layouts.base')
@section('title', 'Escalas — Administração')
@section('content')
<section class="painel">
    <h1>Escalas das ocorrências</h1>
    <p>Relação restrita (nomes mínimos de serviço, funções temporárias e vigência). A dupla é derivada das designações vigentes do encargo do horário; ausência de cobertura aparece explicitamente. Sem contatos, Kit ou Zoom.</p>
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <form method="GET" action="{{ route('admin.escalas.index') }}">
        <label>Data local <input type="date" name="data" value="{{ $filtros['data'] ?? '' }}"></label>
        <label>Encargo <select name="encargo_id">
            <option value="">todos</option>
            @foreach ($encargos as $encargo)
                <option value="{{ $encargo->id }}" @selected((int) ($filtros['encargo_id'] ?? 0) === (int) $encargo->id)>{{ $encargo->codigo }} — {{ $encargo->nome }}</option>
            @endforeach
        </select></label>
        <button type="submit">Filtrar</button>
    </form>
    @if ($ocorrencias->isEmpty())
        <p>Nenhuma ocorrência materializada para os filtros (calendário vazio).</p>
    @else
        <table>
            <thead><tr><th>#</th><th>Reunião / tipo</th><th>Data local</th><th>Horário (America/Bahia)</th><th>Encargo</th><th>Fala</th><th>Chat</th><th>Cobertura</th><th>Abrir</th></tr></thead>
            <tbody>
            @foreach ($ocorrencias as $ocorrencia)
                @php
                    $fala = $ocorrencia->escalas->first(fn ($e) => $e->funcao === 'fala');
                    $chat = $ocorrencia->escalas->first(fn ($e) => $e->funcao === 'chat');
                @endphp
                <tr>
                    <td>{{ $ocorrencia->id }}</td>
                    <td>{{ $ocorrencia->reuniao?->nome }} · {{ $ocorrencia->tipo?->nome }}</td>
                    <td>{{ $ocorrencia->data_local }}@if ($ocorrencia->estado !== 'ativa') · {{ $ocorrencia->estado }}@endif</td>
                    <td>{{ $ocorrencia->inicio_utc?->timezone('America/Bahia')->format('d/m H:i') }}–{{ $ocorrencia->fim_utc?->timezone('America/Bahia')->format('H:i') }}</td>
                    <td>{{ $ocorrencia->horario?->encargo?->codigo }}</td>
                    <td>{{ $fala?->pessoa?->nome_exibicao ?? 'vaga' }}</td>
                    <td>{{ $chat?->pessoa?->nome_exibicao ?? 'vaga' }}</td>
                    <td>{{ $fala && $chat ? 'completa' : ($fala || $chat ? 'incompleta' : 'pendente') }}</td>
                    <td><a href="{{ route('admin.escalas.show', $ocorrencia) }}">Escala da ocorrência</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
@endsection
