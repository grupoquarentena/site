@extends('layouts.base')
@section('title', 'Designações — Administração')
@section('content')
<section class="painel">
    <h1>Designações de titulares</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <p><a href="{{ route('admin.designacoes.vagas') }}">Ver vagas e titulares atuais</a></p>
    <p>Vigência em America/Bahia (D2): início às 00:00 do primeiro dia e término ao fim do último dia civil. Capacidades valem somente com status ativo e dentro do período.</p>

    <table>
        <thead><tr><th>#</th><th>Pessoa</th><th>Encargo</th><th>Início</th><th>Término (limite)</th><th>Status</th><th>Rev.</th><th></th></tr></thead>
        <tbody>
        @forelse ($designacoes as $designacao)
            <tr>
                <td>{{ $designacao->id }}</td>
                <td>{{ $designacao->pessoa?->nome_exibicao }} (ID #{{ $designacao->pessoa_id }})</td>
                <td>{{ $designacao->encargo?->nome }} ({{ $designacao->encargo?->codigo }})</td>
                <td>{{ $designacao->inicio?->timezone('America/Bahia')->format('d/m/Y H:i') }}</td>
                <td>{{ $designacao->termino?->timezone('America/Bahia')->format('d/m/Y H:i') }}</td>
                <td>{{ $designacao->status }}</td>
                <td>{{ $designacao->revisao }}</td>
                <td><a href="{{ route('admin.designacoes.show', $designacao) }}">Detalhe</a></td>
            </tr>
        @empty
            <tr><td colspan="8">Nenhuma designação registrada.</td></tr>
        @endforelse
        </tbody>
    </table>

    @can('create', App\Models\DesignacaoServico::class)
        <h2>Nova designação</h2>
        <form method="POST" action="{{ route('admin.designacoes.store') }}">
            @csrf
            <p><label>Pessoa <select name="pessoa_id" required>
                <option value="">Selecione</option>
                @foreach ($pessoas as $pessoa)<option value="{{ $pessoa->id }}" @selected(old('pessoa_id') == $pessoa->id)>{{ $pessoa->nome_exibicao }} (#{{ $pessoa->id }})</option>@endforeach
            </select></label></p>
            <p><label>Encargo <select name="encargo_id" required>
                <option value="">Selecione</option>
                @foreach ($encargos as $encargo)<option value="{{ $encargo->id }}" @selected(old('encargo_id') == $encargo->id)>{{ $encargo->nome }} ({{ $encargo->codigo }}) — sugestão {{ $encargo->duracao_quantidade }} {{ $encargo->duracao_unidade === 'ano' ? 'ano(s)' : 'mês(es)' }}</option>@endforeach
            </select></label></p>
            <p><label>Início (AAAA-MM-DD) <input name="inicio" value="{{ old('inicio') }}" maxlength="10" required></label>
               <label>Término civil (incluído) <input name="termino" value="{{ old('termino') }}" maxlength="10" required></label></p>
            <p><label>Substitui designação (opcional) <select name="substitui_id">
                <option value="">Nenhuma</option>
                @foreach ($designacoes as $d)<option value="{{ $d->id }}" @selected(old('substitui_id') == $d->id)>#{{ $d->id }} — {{ $d->pessoa?->nome_exibicao }} ({{ $d->encargo?->codigo }}, {{ $d->status }})</option>@endforeach
            </select></label></p>
            <p><label>Motivo <input name="motivo" value="{{ old('motivo') }}" maxlength="500" required></label></p>
            <p><label>Referência institucional <input name="decisao_ref" value="{{ old('decisao_ref') }}" maxlength="200" required></label></p>
            <button type="submit">Registrar designação</button>
        </form>
    @endcan
</section>
@endsection
