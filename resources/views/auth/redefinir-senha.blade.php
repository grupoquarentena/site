@extends('layouts.base')
@section('title', 'Redefinir senha — Grupo QuarenteNA')
@section('content')
<section class="painel">
    <h1>Redefinir senha</h1>
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <form method="POST" action="{{ route('recuperar-senha.salvar') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <label for="email">E-mail</label>
        <input id="email" name="email" type="email" value="{{ old('email', $email) }}" maxlength="254" autocomplete="username" required>
        <label for="password">Nova senha (12+ caracteres, máx. 72 bytes)</label>
        <input id="password" name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required>
        <label for="password_confirmation">Confirmar nova senha</label>
        <input id="password_confirmation" name="password_confirmation" type="password" minlength="12" maxlength="72" autocomplete="new-password" required>
        <button type="submit">Redefinir senha</button>
    </form>
    <p><a href="{{ route('entrar.form') }}">Voltar para entrar</a></p>
</section>
@endsection
