@extends('layouts.base')
@section('title', 'Integrações — Administração')
@section('content')
<section class="painel">
    <h1>Integrações de saída</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <p>Configuração e teste técnico de conectividade. Nenhum segredo é exibido ou reenviado ao navegador; campo de segredo em branco preserva a credencial existente. Destinos permitidos: {{ implode(', ', $hosts) ?: 'nenhum host homologado' }}; serviços privados explicitamente autorizados: {{ implode(', ', $privados) ?: 'nenhum' }}. O teste usa o contrato autenticado {{ $verify_path }} e bloqueia redirecionamentos.</p>
    <p>Gerenciar conectividade não autoriza editar modelo, escolher destinatário de negócio nem disparar mensagens: essas ações têm capacidades separadas nas Stories seguintes.</p>

    @forelse ($integracoes as $integracao)
        <article>
            <h2>{{ $integracao['nome'] }} ({{ $integracao['chave'] }})</h2>
            <p>Estado: <strong>{{ $integracao['ativo'] ? 'ativa' : 'desligada' }}</strong> · revisão {{ $integracao['revisao'] }} · escopo {{ $integracao['escopo'] }} · editável por {{ $integracao['editavel_por'] }}</p>
            <p>Endpoint: {{ $integracao['endpoint'] ?? 'não configurado' }} · API {{ $integracao['versao_api'] }} · webhook: {{ $integracao['webhook_url'] ?? 'não configurado' }}</p>
            <p>Credencial confirmada: {{ $integracao['credencial_confirmada']['versao'] ?? 'nenhuma' }}@if ($integracao['credencial_confirmada']) ({{ $integracao['credencial_confirmada']['confirmada_em'] }})@endif · pendente de teste: {{ $integracao['credencial_pendente']['versao'] ?? 'nenhuma' }}</p>

            <h3>Configuração</h3>
            <form method="POST" action="{{ route('admin.integracoes.executar', ['acao' => 'salvar']) }}">
                @csrf
                <input type="hidden" name="chave" value="{{ $integracao['chave'] }}">
                <input type="hidden" name="revisao" value="{{ $integracao['revisao'] }}">
                <p><label for="endpoint-{{ $integracao['chave'] }}">Endpoint https</label>
                    <input id="endpoint-{{ $integracao['chave'] }}" name="endpoint" type="url" maxlength="500" value="{{ old('endpoint', $integracao['endpoint']) }}"></p>
                <p><label for="versao-{{ $integracao['chave'] }}">Versão da API</label>
                    <input id="versao-{{ $integracao['chave'] }}" name="versao_api" type="text" maxlength="20" value="{{ old('versao_api', $integracao['versao_api']) }}"></p>
                <p><label for="webhook-{{ $integracao['chave'] }}">Webhook https (opcional)</label>
                    <input id="webhook-{{ $integracao['chave'] }}" name="webhook_url" type="url" maxlength="500" value="{{ old('webhook_url', $integracao['webhook_url']) }}"></p>
                <p><label for="timeout-{{ $integracao['chave'] }}">Timeout (s)</label>
                    <input id="timeout-{{ $integracao['chave'] }}" name="timeout_segundos" type="number" min="1" max="30" value="{{ old('timeout_segundos', $integracao['parametros']['timeout_segundos'] ?? '') }}"></p>
                <p><label for="tentativas-{{ $integracao['chave'] }}">Máximo de tentativas</label>
                    <input id="tentativas-{{ $integracao['chave'] }}" name="max_tentativas" type="number" min="0" max="5" value="{{ old('max_tentativas', $integracao['parametros']['max_tentativas'] ?? '') }}"></p>
                <p><label><input type="checkbox" name="ativo" value="1" @checked($integracao['ativo'])> Ativa (exige endpoint e credencial confirmada; endpoint alterado precisa novo teste)</label></p>
                <button type="submit">Salvar configuração</button>
            </form>

            @if ($integracao['id'] !== null)
                <h3>Rotacionar credencial</h3>
                <form method="POST" action="{{ route('admin.integracoes.executar', ['acao' => 'rotacionar']) }}" autocomplete="off">
                    @csrf
                    <input type="hidden" name="integracao_id" value="{{ $integracao['id'] }}">
                    <input type="hidden" name="revisao" value="{{ $integracao['revisao'] }}">
                    <p><label for="segredo-{{ $integracao['chave'] }}">Nova credencial (não será exibida depois de salvar)</label>
                        <input id="segredo-{{ $integracao['chave'] }}" name="segredo" type="password" maxlength="500" autocomplete="new-password" required></p>
                    <button type="submit">Registrar nova versão cifrada</button>
                </form>

                <h3>Teste técnico</h3>
                <form method="POST" action="{{ route('admin.integracoes.executar', ['acao' => 'testar']) }}">
                    @csrf
                    <input type="hidden" name="integracao_id" value="{{ $integracao['id'] }}">
                    <p><label for="versao-teste-{{ $integracao['chave'] }}">Versão da credencial (vazio = última)</label>
                        <input id="versao-teste-{{ $integracao['chave'] }}" name="credencial_versao" type="number" min="1" value="{{ old('credencial_versao', $integracao['credencial_pendente']['versao'] ?? $integracao['credencial_confirmada']['versao'] ?? '') }}"></p>
                    <button type="submit">Testar conexão</button>
                </form>
            @else
                <p>Salve a configuração inicial e registre uma credencial para habilitar o teste técnico.</p>
            @endif
        </article>
    @empty
        <p>Nenhuma integração cadastrada. Informação ausente não é tratada como conectividade saudável.</p>
    @endforelse
</section>
@endsection
