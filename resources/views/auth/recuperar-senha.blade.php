@extends('layouts.base')
@section('title', 'Recuperar senha — Grupo QuarenteNA')
@section('content')
<section class="painel">
    <h1>Recuperar senha</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    @if (! $habilitada)
        <p role="status">Recuperação por e-mail indisponível por configuração operacional.</p>
    @else
        <p>Informe o e-mail pessoal cadastrado na sua conta. Se ele existir e a conta estiver ativa, enviaremos um link de uso único com validade limitada.</p>
        <form method="POST" action="{{ route('recuperar-senha.solicitar') }}">
            @csrf
            <label for="email">E-mail</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="254" autocomplete="username" required autofocus>
            <button type="submit">Enviar link de recuperação</button>
        </form>
    @endif
    <p><a href="{{ route('entrar.form') }}">Voltar para entrar</a></p>
</section>
@endsection
