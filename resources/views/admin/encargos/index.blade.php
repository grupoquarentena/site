@extends('layouts.base')
@section('title', 'Encargos — Administração')
@section('content')
<section class="painel">
    <h1>Catálogo de encargos</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <p>Os seis cargos da Mesa e a função única de moderação têm códigos estáveis. Mudanças exigem decisão institucional registrada e não concedem privilégios por nome.</p>

    @foreach ($encargos as $encargo)
        <article>
            <h2>{{ $encargo->nome }} <small>({{ $encargo->codigo }} · {{ $encargo->tipo }} · {{ $encargo->ativo ? 'ativo' : 'inativo' }} · revisão {{ $encargo->revisao }})</small></h2>
            <p><strong>Duração civil:</strong> {{ $encargo->duracao_quantidade }} {{ $encargo->duracao_unidade === 'ano' ? 'ano(s)' : 'mês(es)' }} · <strong>Decisão:</strong> {{ $encargo->decisao_ref }}</p>
            <ul>@foreach (($encargo->responsabilidades ?? []) as $resp)<li>{{ $resp }}</li>@endforeach</ul>
            @can('update', $encargo)
            <form method="POST" action="{{ route('admin.encargos.update', $encargo) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="revisao" value="{{ $encargo->revisao }}">
                <p><label>Nome <input name="nome" value="{{ $encargo->nome }}" maxlength="120"></label></p>
                <p><label>Responsabilidades (uma por linha) <textarea name="responsabilidades" rows="3">{{ implode("\n", $encargo->responsabilidades ?? []) }}</textarea></label></p>
                <p><label>Duração (quantidade) <input name="duracao_quantidade" type="number" min="1" max="60" value="{{ $encargo->duracao_quantidade }}" size="4"></label>
                   <label>Unidade <select name="duracao_unidade"><option value="mes" @selected($encargo->duracao_unidade === 'mes')>mês</option><option value="ano" @selected($encargo->duracao_unidade === 'ano')>ano</option></select></label></p>
                <p><label>Ativo <input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($encargo->ativo)></label></p>
                <p><label>Decisão institucional registrada <input name="decisao_ref" value="{{ old('decisao_ref') }}" maxlength="200" required></label></p>
                <p><label>Motivo <input name="motivo" value="{{ old('motivo') }}" maxlength="500"></label></p>
                <p><label><input type="checkbox" name="confirmo_impacto" value="1"> Confirmo ciência do impacto da inativação (mandatos existentes não são recalculados; encargo em uso não pode ser inativado)</label></p>
                <button type="submit">Salvar alteração</button>
            </form>
            @endcan
        </article>
    @endforeach

    @can('create', App\Models\Encargo::class)
        <h2>Novo encargo</h2>
        <form method="POST" action="{{ route('admin.encargos.store') }}">
            @csrf
            <p><label>Código estável <input name="codigo" value="{{ old('codigo') }}" maxlength="20" required></label></p>
            <p><label>Nome <input name="nome" value="{{ old('nome') }}" maxlength="120" required></label></p>
            <p><label>Tipo <select name="tipo"><option value="mesa">Mesa</option><option value="moderacao">Moderação</option></select></label></p>
            <p><label>Responsabilidades (uma por linha) <textarea name="responsabilidades" rows="3" required>{{ old('responsabilidades') }}</textarea></label></p>
            <p><label>Duração (quantidade) <input name="duracao_quantidade" type="number" min="1" max="60" value="{{ old('duracao_quantidade', 1) }}" required></label>
               <label>Unidade <select name="duracao_unidade"><option value="ano">ano</option><option value="mes">mês</option></select></label></p>
            <p><label>Decisão institucional registrada <input name="decisao_ref" value="{{ old('decisao_ref') }}" maxlength="200" required></label></p>
            <p><label>Motivo <input name="motivo" value="{{ old('motivo') }}" maxlength="500" required></label></p>
            <button type="submit">Criar encargo</button>
        </form>
    @endcan
</section>
@endsection
