@extends('layouts.base')
@section('title', 'Pedidos — Triagem — Administração')
@section('content')
<section class="painel">
    <h1>Pedidos recebidos</h1>
    @if (! $habilitada)
        <div role="alert">
            <p>Triagem de pedidos desabilitada (pendente de homologação E2-K/allowlist/canal).</p>
            <p>Metadados mínimos e conteúdo original permanecem protegidos até a homologação.</p>
        </div>
    @else
        @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
        <p>Caixa única de todos os pedidos (inclusive encaminhados). CG/SG veem somente metadados e a projeção sanitizada liberada; o original fica restrito à conferência legitimada (E2-K).</p>
        <form method="GET" action="{{ route('admin.pedidos.index') }}">
            <label>Protocolo <input name="protocolo" value="{{ $filtros['protocolo'] ?? '' }}" maxlength="40"></label>
            <label>Categoria <input name="categoria" value="{{ $filtros['categoria'] ?? '' }}" maxlength="60"></label>
            <label>Estado <select name="estado">
                <option value="">todos</option>
                @foreach (['recebida','em_analise','atendida','indeferida'] as $estado)
                    <option value="{{ $estado }}" @selected(($filtros['estado'] ?? '') === $estado)>{{ $estado }}</option>
                @endforeach
            </select></label>
            <label>Responsável <select name="responsavel_id">
                <option value="">todos</option>
                @foreach ($responsaveis as $r)
                    <option value="{{ $r->id }}" @selected((int) ($filtros['responsavel_id'] ?? 0) === (int) $r->id)>{{ $r->pessoa?->nome_exibicao ?? ('#'.$r->id) }}</option>
                @endforeach
            </select></label>
            <label>Busca (protocolo ou projeção liberada) <input name="q" value="{{ $filtros['q'] ?? '' }}" maxlength="120"></label>
            <button type="submit">Filtrar</button>
        </form>
        @if ($pedidos->isEmpty())
            <p>Nenhum pedido para os filtros.</p>
        @else
            <table>
                <thead><tr><th>Protocolo</th><th>Categoria</th><th>Estado</th><th>Responsável</th><th>Recebido (UTC)</th><th>Pendência</th><th>Conteúdo sanitizado</th><th>Abrir</th></tr></thead>
                <tbody>
                @foreach ($pedidos as $p)
                    <tr>
                        <td>{{ $p->protocolo }}</td>
                        <td>{{ $p->categoria }}</td>
                        <td>{{ $p->estado }}</td>
                        <td>{{ $p->responsavel?->pessoa?->nome_exibicao ?? '—' }}</td>
                        <td>{{ $p->recebida_em?->utc()->format('d/m/Y H:i') }}</td>
                        <td>{{ $p->pendencia ?? '—' }}</td>
                        <td>
                            @if ($p->projecao_liberada_em !== null)
                                {{ \Illuminate\Support\Str::limit((string) $p->projecao_sanitizada, 80) }}
                            @else
                                conteúdo aguardando conferência
                            @endif
                        </td>
                        <td><a href="{{ route('admin.pedidos.show', $p->id) }}">Detalhe</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    @endif
</section>
@endsection
