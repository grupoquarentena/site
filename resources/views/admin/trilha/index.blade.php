@extends('layouts.base')
@section('title', 'Trilha institucional — Administração')
@section('content')
<section class="painel">
    <h1>Trilha institucional</h1>
    <p>Consulta restrita a CG/SG vigente. Projeção redigida (campos permitidos por finalidade): ator humano ou técnico real, origem, instante UTC com exibição em America/Bahia, entidade/ID, ação, correlação, motivo e antes/depois redigidos. A trilha é append-only: não há edição/exclusão normal; o detalhe é leitura sensível auditada sem conteúdo.</p>
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif

    <form method="GET" action="{{ route('admin.trilha.index') }}">
        <p><label>De (AAAA-MM-DD) <input name="de" value="{{ $filtros['de'] ?? '' }}" maxlength="10"></label>
           <label>Até (AAAA-MM-DD) <input name="ate" value="{{ $filtros['ate'] ?? '' }}" maxlength="10"></label>
           <label>Ator (ID usuário) <input name="usuario_id" value="{{ $filtros['usuario_id'] ?? '' }}" inputmode="numeric" maxlength="12"></label></p>
        <p><label>Origem <input name="origem" value="{{ $filtros['origem'] ?? '' }}" maxlength="60"></label>
           <label>Entidade <input name="entidade" value="{{ $filtros['entidade'] ?? '' }}" maxlength="60"></label>
           <label>Ação <input name="acao" value="{{ $filtros['acao'] ?? '' }}" list="acoes" maxlength="120"></label>
           <datalist id="acoes">@foreach ($acoes as $a)<option value="{{ $a }}">@endforeach</datalist>
           <label>Correlação <input name="correlacao_id" value="{{ $filtros['correlacao_id'] ?? '' }}" maxlength="36"></label></p>
        <button type="submit">Filtrar</button>
        <a href="{{ route('admin.trilha.index') }}">Limpar</a>
    </form>

    @if ($eventos->isEmpty())
        <p role="status">Nenhum evento encontrado para os filtros informados.</p>
    @else
        <table>
            <thead><tr><th>#</th><th>Quando (America/Bahia)</th><th>Ator</th><th>Origem</th><th>Ação</th><th>Entidade</th><th>Correlação</th><th></th></tr></thead>
            <tbody>
            @foreach ($eventos as $evento)
                <tr>
                    <td>{{ $evento['id'] }}</td>
                    <td>{{ $evento['ocorrido_em_local'] }}</td>
                    <td>
                        @if ($evento['ator_tipo'] === 'usuario')
                            {{ $evento['ator_nome'] ?? ('usuário #'.$evento['usuario_id']) }}
                        @else
                            {{ $evento['ator_tipo'] }}{{ $evento['ator_referencia'] ? ' — '.$evento['ator_referencia'] : '' }}
                        @endif
                    </td>
                    <td>{{ $evento['origem'] }}</td>
                    <td>{{ $evento['acao'] }}</td>
                    <td>{{ $evento['entidade'] }} {{ $evento['entidade_id'] ? '#'.$evento['entidade_id'] : '' }}</td>
                    <td>{{ $evento['correlacao_id'] }}</td>
                    <td><a href="{{ route('admin.trilha.show', $evento['id']) }}">Detalhe</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $eventos->links() }}
    @endif
</section>
@endsection
