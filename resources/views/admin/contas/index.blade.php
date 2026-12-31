@extends('layouts.base')
@section('title', 'Contas pessoais — Administração')
@section('content')
<section class="painel">
    <h1>Contas pessoais</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif

    <form method="GET" action="{{ route('admin.contas.index') }}">
        <label for="q">Buscar pessoa por nome</label>
        <input id="q" name="q" type="search" value="{{ $termo }}" maxlength="150" required>
        <button type="submit">Buscar</button>
    </form>

    @if (! $contasHabilitadas)
        <p role="status"><strong>D3 pendente:</strong> a criação de conta com senha inicial permanece indisponível até a decisão institucional sobre entrega/ativação de credenciais.</p>
    @endif

    @if ($criarPessoa && $contasHabilitadas)
        <h2>Criar conta para {{ $criarPessoa->nome_exibicao }} (#{{ $criarPessoa->id }})</h2>
        <p>A conta nasce sem poderes: capacidades vêm somente de designação vigente (CG/SG, Mesa).</p>
        <form method="POST" action="{{ route('admin.contas.store') }}">
            @csrf
            <input type="hidden" name="pessoa_id" value="{{ $criarPessoa->id }}">
            <p><label for="email">E-mail pessoal</label><input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="254" required></p>
            <p><label for="password">Senha inicial (12+ caracteres, máx. 72 bytes)</label><input id="password" name="password" type="password" minlength="12" maxlength="72" required autocomplete="new-password"></p>
            <p><label for="password_confirmation">Confirmar senha inicial</label><input id="password_confirmation" name="password_confirmation" type="password" minlength="12" maxlength="72" required autocomplete="new-password"></p>
            <p>Entregue a senha inicial somente à pessoa titular por canal institucional autorizado, confirmando a identidade antes.</p>
            <button type="submit">Criar conta</button>
        </form>
    @endif

    @if ($termo !== '')
        <h2>Resultados para “{{ $termo }}”</h2>
        @if ($pessoas->isEmpty())
            <p>Nenhuma pessoa localizada.</p>
        @else
            <ul>
            @foreach ($pessoas as $pessoa)
                <li>
                    <strong>{{ $pessoa->nome_exibicao }}</strong> (ID #{{ $pessoa->id }}) — {{ $pessoa->ativo ? 'pessoa ativa' : 'pessoa inativa' }}
                    @if ($pessoa->usuario)
                        @php($conta = $pessoa->usuario)
                        @php($partesEmail = explode('@', (string) $conta->email, 2))
                        — conta: {{ substr($partesEmail[0], 0, 1).'***@'.($partesEmail[1] ?? '') }} — {{ $conta->ativo ? 'ativa' : 'desativada' }} (revisão {{ $conta->revisao }})
                        @can('alterarAtividade', $conta)
                        <form method="POST" action="{{ route('admin.contas.atividade', $conta) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="revisao" value="{{ $conta->revisao }}">
                            <input type="hidden" name="ativo" value="{{ $conta->ativo ? '0' : '1' }}">
                            @if ($conta->ativo)
                                <label>Motivo da desativação <input name="motivo" maxlength="500" required></label>
                                <label><input type="checkbox" name="confirmo_perda" value="1"> Confirmo a perda concreta de acesso (própria conta ou última autoridade CG/SG)</label>
                            @endif
                            <button type="submit">{{ $conta->ativo ? 'Desativar conta' : 'Reativar conta' }}</button>
                        </form>
                        @endcan
                        @can('redefinir-senha', $conta)
                            <a href="{{ route('admin.recuperacao.form', $conta) }}">Redefinir senha</a>
                        @endcan
                    @elseif ($pessoa->ativo)
                        @if ($contasHabilitadas)
                            @can('create', App\Models\Usuario::class)
                                <a href="{{ route('admin.contas.index', ['q' => $termo, 'criar' => $pessoa->id]) }}">Criar conta para esta pessoa</a>
                            @endcan
                        @else
                            — sem conta (criação bloqueada até D3)
                        @endif
                    @else
                        — sem conta (pessoa inativa)
                    @endif
                </li>
            @endforeach
            </ul>
        @endif
    @endif
</section>
@endsection
