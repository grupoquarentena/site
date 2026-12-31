@extends('layouts.base')
@section('title', 'Contingência — Administração')
@section('content')
<section class="painel">
    <h1>Contingência — elevação excepcional de sessão (D7)</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif

    <p>Não existe login root direto nem papel permanente: a elevação vincula-se exclusivamente a esta sessão pessoal, com TTL e inatividade finitos, registrada em trilha. Encerramento do mandato ordinário não altera elegibilidade D7.</p>

    @if ($elevacao)
        <p role="status"><strong>Elevação ativa #{{ $elevacao->id }}</strong> — aberta em {{ $elevacao->aberto_em?->timezone('America/Bahia')->format('d/m/Y H:i:s') }}, expira em {{ $elevacao->expira_em?->timezone('America/Bahia')->format('d/m/Y H:i:s') }} (limite de inatividade {{ $elevacao->limite_inatividade_minutos }} min). Justificativa: {{ $elevacao->justificativa }}.</p>
        <form method="POST" action="{{ route('admin.contingencia.sair') }}">
            @csrf
            <button type="submit">Sair da elevação (preserva login pessoal)</button>
        </form>
    @else
        @if ($d7Pendente)
            <p role="status"><strong>D7 pendente:</strong> {{ $d7Pendente }}</p>
        @endif
        @if (! $elegivel)
            <p role="status">Sua conta não consta da lista de elegíveis homologada em D7; elevação indisponível.</p>
        @endif
        @if (! $custodia)
            <p role="status">Nenhuma custódia ativa para a sua conta nesta instalação; prepare a custódia (CLI) antes de elevar.</p>
        @endif

        @if ($podeElevar)
            <h2>Elevar esta sessão</h2>
            <form method="POST" action="{{ route('admin.contingencia.elevar') }}">
                @csrf
                <p><label>Segredo institucional protegido (segunda autenticação) <input type="password" name="segredo_institucional" autocomplete="off" maxlength="200" required></label></p>
                <p><label>Fator MFA pessoal homologado <input type="password" name="fator_mfa" autocomplete="off" maxlength="200" required></label></p>
                <p><label>Justificativa <input name="justificativa" value="{{ old('justificativa') }}" maxlength="500" required></label></p>
                <p><label><input type="checkbox" name="confirmo_identidade" value="1" required> Confirmo minha identidade individual e ciência de que a elevação é excepcional, temporária e vinculada somente a esta sessão.</label></p>
                @if ($d7)<p>TTL de {{ $d7['ttl'] }} h e limite de inatividade de {{ $d7['inatividade'] }} min (política {{ $d7['politica'] }}).</p>@endif
                <button type="submit">Elevar sessão</button>
            </form>
        @endif
    @endif

    <h2>Elevações ativas (revogação administrativa)</h2>
    <table>
        <thead><tr><th>#</th><th>Operador</th><th>Aberta em</th><th>Expira em</th><th>Última atividade</th><th>Justificativa</th><th>Revogar</th></tr></thead>
        <tbody>
        @php
            $ativas = \App\Models\SessaoElevada::query()->with('usuario.pessoa')->whereNull('encerrado_em')->orderByDesc('id')->limit(50)->get();
            $canRevokeOthers = auth()->user() && \Illuminate\Support\Facades\Gate::forUser(auth()->user())->allows('update', new \App\Models\SessaoElevada(['usuario_id' => -1]));
        @endphp
        @forelse ($ativas as $ativa)
            <tr>
                <td>{{ $ativa->id }}</td>
                <td>{{ $ativa->usuario?->pessoa?->nome_exibicao }} (#{{ $ativa->usuario_id }})</td>
                <td>{{ $ativa->aberto_em?->timezone('America/Bahia')->format('d/m/Y H:i') }}</td>
                <td>{{ $ativa->expira_em?->timezone('America/Bahia')->format('d/m/Y H:i') }}</td>
                <td>{{ $ativa->ultima_atividade_em?->timezone('America/Bahia')->format('d/m/Y H:i') }}</td>
                <td>{{ \Illuminate\Support\Str::limit($ativa->justificativa, 120) }}</td>
                <td>
                    @if ($canRevokeOthers || (auth()->id() === $ativa->usuario_id))
                        <form method="POST" action="{{ route('admin.contingencia.revogar', $ativa) }}">
                            @csrf
                            <label>Motivo <input name="motivo" maxlength="500" required></label>
                            <button type="submit">Revogar</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7">Nenhuma elevação ativa.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
@endsection
