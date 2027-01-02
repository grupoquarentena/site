@extends('layouts.base')
@section('title', 'Consentimento de lembretes — Minha conta')
@section('content')
<section class="painel">
    <h1>Consentimento para contato operacional de lembretes</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <p>Este consentimento é pessoal, versionado e registrado somente pelo próprio titular autenticado. Ele autoriza o uso do telefone operacional cadastrado para lembretes privados de mandato, nunca para o contato Kit. Você pode retirá-lo a qualquer momento; a retirada suspende intenções privadas ainda não enviadas na revalidação.</p>
    <p>Estado atual: <strong>{{ $consentimento['autorizado'] ? 'autorizado' : 'não autorizado' }}</strong> · versão {{ $consentimento['versao'] }} · {{ $consentimento['registrado_em'] ?? 'sem registro' }}</p>
    <p>Telefone operacional cadastrado: {{ $telefoneCadastrado ? 'sim (valor cifrado, não exibido)' : 'não cadastrado' }}</p>
    <form method="POST" action="{{ route('conta.consentimento-lembretes.salvar') }}">
        @csrf
        <p><label><input type="checkbox" name="autorizado" value="1" @checked($consentimento['autorizado'])> Autorizo o contato operacional privado para lembretes de mandato</label></p>
        <button type="submit">Registrar decisão</button>
    </form>
    @can('viewAny', App\Models\RotinaProgramada::class)
        <p><a href="{{ route('admin.lembretes.index') }}">Voltar à administração de lembretes</a></p>
    @endcan
</section>
@endsection
