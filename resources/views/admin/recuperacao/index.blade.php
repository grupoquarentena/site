@extends('layouts.base')
@section('title', 'Recuperar senha — Administração')
@section('content')
<section class="painel">
    <p><a href="{{ route('admin.contas.index') }}">← Contas pessoais</a></p>
    <h1>Redefinir senha pessoal</h1>
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif

    @php($partes = explode('@', (string) $conta->email, 2))
    <dl>
        <dt>Pessoa</dt><dd>{{ $conta->pessoa?->nome_exibicao ?? '—' }} (ID #{{ $conta->pessoa_id }})</dd>
        <dt>Conta</dt><dd>#{{ $conta->id }} — {{ substr($partes[0], 0, 1).'***@'.($partes[1] ?? '') }}</dd>
        <dt>Situação</dt><dd>{{ $conta->ativo ? 'conta ativa' : 'conta desativada' }}</dd>
    </dl>
    <p>Esta ação redefine somente a <strong>conta pessoal</strong>. Não recupera credencial institucional root/MFA e invalida todas as sessões anteriores (inclusive a sua, em caso de autorredefinição). Entregue a nova senha somente à pessoa titular, por canal institucional autorizado, após confirmar a identidade.</p>

    @if (! $habilitado)
        <p role="status"><strong>D3 pendente:</strong> a recuperação com nova credencial permanece indisponível até a decisão institucional sobre entrega/ativação de credenciais.</p>
    @else
        <form method="POST" action="{{ route('admin.recuperacao.store', $conta) }}">
            @csrf
            <input type="hidden" name="revisao" value="{{ $conta->revisao }}">
            <p><label for="motivo">Motivo da recuperação</label><input id="motivo" name="motivo" value="{{ old('motivo') }}" maxlength="500" required></p>
            <p><label for="password">Nova senha (12+ caracteres, máx. 72 bytes)</label><input id="password" name="password" type="password" minlength="12" maxlength="72" required autocomplete="new-password"></p>
            <p><label for="password_confirmation">Confirmar nova senha</label><input id="password_confirmation" name="password_confirmation" type="password" minlength="12" maxlength="72" required autocomplete="new-password"></p>
            <p><label><input type="checkbox" name="confirmou_destinatario" value="1" required> Confirmei a identidade do destinatário conforme D3 e o canal institucional autorizado.</label></p>
            <button type="submit">Redefinir senha e invalidar sessões</button>
        </form>
    @endif
</section>
@endsection
