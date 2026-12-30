@extends('layouts.base')
@section('title', 'Pessoas — Administração')
@section('content')
<section class="painel">
    <h1>Pessoas</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif

    <form method="GET" action="{{ route('admin.pessoas.index') }}">
        <label for="q">Buscar pessoa por nome</label>
        <input id="q" name="q" type="search" value="{{ $termo }}" maxlength="150" required>
        <button type="submit">Buscar</button>
    </form>

    @if ($termo !== '')
        <h2>Resultados para “{{ $termo }}”</h2>
        @if ($resultados->isEmpty())
            <p>Não localizamos ninguém com esse termo. Confira a grafia e, se necessário, cadastre.</p>
        @else
            <ul>
            @foreach ($resultados as $pessoa)
                <li><a href="{{ route('admin.pessoas.show', $pessoa) }}">{{ $pessoa->nome_exibicao }}</a> (ID #{{ $pessoa->id }}) — {{ $pessoa->ativo ? 'ativa' : 'inativa' }}</li>
            @endforeach
            </ul>
            <p>Homônimos podem ser pessoas distintas: use o ID estável e confirme antes de editar.</p>
        @endif

        @can('create', App\Models\Pessoa::class)
            <p><a href="{{ route('admin.pessoas.index', ['q' => $termo, 'novo' => 1]) }}">Confirmar que não é nenhuma destas e cadastrar nova pessoa</a></p>
        @endcan

        @if ($novo)
            <h2>Cadastrar pessoa (sem conta de acesso)</h2>
            <form method="POST" action="{{ route('admin.pessoas.store') }}">
                @csrf
                <input type="hidden" name="termo_busca" value="{{ $termo }}">
                <input type="hidden" name="busca_token" value="{{ $buscaToken }}">
                <p><label for="nome_exibicao">Nome de exibição</label><input id="nome_exibicao" name="nome_exibicao" value="{{ old('nome_exibicao', $termo) }}" maxlength="150" required></p>
                <p><label for="telefone">Telefone (opcional)</label><input id="telefone" name="telefone" value="{{ old('telefone') }}" maxlength="40"></p>
                <p><label for="email">E-mail de contato (opcional)</label><input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="254"></p>
                <p><label for="estado">UF (opcional)</label><input id="estado" name="estado" value="{{ old('estado') }}" maxlength="2" size="2"></p>
                <p><label for="pais">País (opcional)</label><input id="pais" name="pais" value="{{ old('pais') }}" maxlength="60"></p>
                <p><label><input type="checkbox" name="confirmou_busca" value="1" required> Confirmei a busca e que nenhum resultado (inclusive homônimos) corresponde a esta pessoa.</label></p>
                <button type="submit">Cadastrar pessoa</button>
            </form>
        @endif
    @endif
</section>
@endsection
