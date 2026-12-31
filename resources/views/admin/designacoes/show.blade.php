@extends('layouts.base')
@section('title', 'Designação #{{ $designacao->id }} — Administração')
@section('content')
<section class="painel">
    <p><a href="{{ route('admin.designacoes.index') }}">← Designações</a></p>
    <h1>Designação #{{ $designacao->id }}</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif

    <dl>
        <dt>Titular</dt><dd>{{ $designacao->pessoa?->nome_exibicao }} (ID #{{ $designacao->pessoa_id }})</dd>
        <dt>Encargo</dt><dd>{{ $designacao->encargo?->nome }} ({{ $designacao->encargo?->codigo }})</dd>
        <dt>Início (America/Bahia)</dt><dd>{{ $designacao->inicio?->timezone('America/Bahia')->format('d/m/Y H:i') }}</dd>
        <dt>Término (limite exclusivo, America/Bahia)</dt><dd>{{ $designacao->termino?->timezone('America/Bahia')->format('d/m/Y H:i') }}</dd>
        <dt>Status</dt><dd>{{ $designacao->status }}</dd>
        <dt>Revisão</dt><dd>{{ $designacao->revisao }}</dd>
        <dt>Substitui</dt><dd>{{ $designacao->substitui ? '#'.$designacao->substitui->id.' — '.$designacao->substitui->pessoa?->nome_exibicao : '—' }}</dd>
        <dt>Motivo</dt><dd>{{ $designacao->motivo ?? '—' }}</dd>
        <dt>Referência</dt><dd>{{ $designacao->decisao_ref ?? '—' }}</dd>
        <dt>Efetivo em</dt><dd>{{ $designacao->efetivo_em?->timezone('America/Bahia')->format('d/m/Y H:i') ?? '—' }}</dd>
        <dt>Registrado em</dt><dd>{{ $designacao->registrado_em?->timezone('America/Bahia')->format('d/m/Y H:i') ?? '—' }}</dd>
        <dt>Motivo do término</dt><dd>{{ $designacao->motivo_termino ?? '—' }}</dd>
        @if ($designacao->fundamento_ref)<dt>Fundamento restrito</dt><dd>{{ $designacao->fundamento_ref }}</dd>@endif
    </dl>

    @if ($designacao->status === 'ativo')
        @can('encerrar-mandato', $designacao)
            <p><a href="{{ route('admin.encerramentos.form', $designacao) }}">Encerrar mandato (conclusão, entrega ou destituição)</a></p>
        @endcan
    @endif

    @can('update', $designacao)
    <h2>Alterar vigência prevista</h2>
    <p>As datas previstas podem ser ajustadas (com motivo e referência) preservando o período anterior na trilha. Transições de estado (concluido/entregue/destituido) são feitas pelo fluxo de encerramento.</p>
    <form method="POST" action="{{ route('admin.designacoes.update', $designacao) }}">
        @csrf @method('PATCH')
        <input type="hidden" name="revisao" value="{{ $designacao->revisao }}">
        <input type="hidden" name="status" value="{{ $designacao->status }}">
        <p><label>Início (AAAA-MM-DD) <input name="inicio" value="{{ old('inicio', $designacao->inicio?->timezone('America/Bahia')->format('Y-m-d')) }}" maxlength="10" required></label>
           <label>Término civil (incluído) <input name="termino" value="{{ old('termino', $designacao->termino?->timezone('America/Bahia')->subDay()->format('Y-m-d')) }}" maxlength="10" required></label></p>
        <p><label>Motivo <input name="motivo" value="{{ old('motivo') }}" maxlength="500" required></label></p>
        <p><label>Referência institucional <input name="decisao_ref" value="{{ old('decisao_ref') }}" maxlength="200" required></label></p>
        <button type="submit">Salvar alteração</button>
    </form>
    @endcan
</section>
@endsection
