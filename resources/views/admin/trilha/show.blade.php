@extends('layouts.base')
@section('title', 'Evento da trilha — Administração')
@section('content')
<section class="painel">
    <p><a href="{{ route('admin.trilha.index') }}">← Trilha institucional</a></p>
    <h1>Evento #{{ $evento['id'] }}</h1>
    <dl>
        <dt>Quando (UTC)</dt><dd>{{ $evento['ocorrido_em_utc'] }}</dd>
        <dt>Quando (America/Bahia)</dt><dd>{{ $evento['ocorrido_em_local'] }}</dd>
        <dt>Ator</dt><dd>{{ $evento['ator_tipo'] }}@if ($evento['ator_nome']) — {{ $evento['ator_nome'] }}@endif @if ($evento['usuario_id']) (usuário #{{ $evento['usuario_id'] }})@endif @if ($evento['ator_referencia']) — {{ $evento['ator_referencia'] }}@endif</dd>
        <dt>Origem</dt><dd>{{ $evento['origem'] }} @if ($evento['ip_origem']) — IP {{ $evento['ip_origem'] }}@endif @if ($evento['user_agent']) — {{ $evento['user_agent'] }}@endif</dd>
        <dt>Módulo</dt><dd>{{ $evento['modulo'] }}</dd>
        <dt>Ação</dt><dd>{{ $evento['acao'] }}</dd>
        <dt>Entidade</dt><dd>{{ $evento['entidade'] ?? '—' }} {{ $evento['entidade_id'] ? '#'.$evento['entidade_id'] : '' }}</dd>
        <dt>Correlação</dt><dd>{{ $evento['correlacao_id'] }}</dd>
        <dt>Motivo</dt><dd>{{ $evento['justificativa'] ?? '—' }}</dd>
    </dl>
    <h2>Antes (redigido)</h2>
    <pre>{{ $evento['antes'] === null ? '—' : json_encode($evento['antes'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
    <h2>Depois (redigido)</h2>
    <pre>{{ $evento['depois'] === null ? '—' : json_encode($evento['depois'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
</section>
@endsection
