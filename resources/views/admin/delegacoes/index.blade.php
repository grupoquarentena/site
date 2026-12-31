@extends('layouts.base')
@section('title', 'Delegações excepcionais — Administração')
@section('content')
<section class="painel">
    <h1>Delegações excepcionais de capacidade</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif

    <p>Delegação é exceção temporária vinculada à <strong>conta pessoal</strong> (usuário) do destinatário, com escopo, prazo civil (D2, America/Bahia), motivo e origem identificável. Nunca cobre Kit, escrita financeira, root ou exclusividade de outro encargo; não há subdelegação nem herança por pessoa.</p>

    @if (! $habilitada)
        <p role="status"><strong>D6 pendente:</strong> concessões excepcionais permanecem desabilitadas até a decisão institucional (lista positiva, escopos, concedente, revogador, autodelegação, inativação e término da origem).</p>
    @else
        @if (count($permitidas) === 0)
            <p role="status"><strong>D6 pendente:</strong> nenhuma capacidade foi homologada na lista positiva.</p>
        @endif

        <h2>Conceder delegação</h2>
        <form method="POST" action="{{ route('admin.delegacoes.store') }}">
            @csrf
            <p><label>Destinatário (conta pessoal ativa) <select name="usuario_id" required>
                <option value="">Selecione</option>
                @foreach ($destinatarios as $u)<option value="{{ $u->id }}" @selected(old('usuario_id') == $u->id)>{{ $u->pessoa?->nome_exibicao }} — {{ $u->email }} (#{{ $u->id }})</option>@endforeach
            </select></label></p>
            <p><label>Capacidade delegável (catálogo fechado/D6) <select name="permissao_chave" required>
                <option value="">Selecione</option>
                @foreach ($permissoes as $p)<option value="{{ $p->chave }}" @selected(old('permissao_chave') === $p->chave)>{{ $p->descricao }} ({{ $p->chave }})</option>@endforeach
            </select></label></p>
            <p><label>Início (AAAA-MM-DD) <input name="inicio" value="{{ old('inicio') }}" maxlength="10" required></label>
               <label>Término civil (incluído) <input name="termino" value="{{ old('termino') }}" maxlength="10" required></label></p>
            <p><label>Escopo (fechado) <select name="escopo" required>
                <option value="leitura" @selected(old('escopo') === 'leitura')>leitura — consulta somente (escrita delegada depende de D6)</option>
            </select></label></p>
            <p><label>Motivo <input name="motivo" value="{{ old('motivo') }}" maxlength="500" required></label></p>
            <p><label><input type="checkbox" name="confirmo_ciencia" value="1" required> Confirmo ciência do prazo, do escopo e da origem excepcional.</label></p>
            <button type="submit">Conceder delegação</button>
        </form>
    @endif

    <h2>Delegações registradas</h2>
    <table>
        <thead><tr><th>#</th><th>Destinatário</th><th>Capacidade</th><th>Escopo</th><th>Início</th><th>Validade (limite)</th><th>Situação</th><th>Concedida por</th><th>Motivo</th><th>Revogação</th><th>Ação</th></tr></thead>
        <tbody>
        @forelse ($delegacoes as $d)
            @php
                $agora = now();
                $situacao = $d->revogada_em ? 'revogada' : ($d->inicio?->gt($agora) ? 'futura' : ($d->validade?->lte($agora) ? 'expirada' : 'vigente'));
            @endphp
            <tr>
                <td>{{ $d->id }}</td>
                <td>{{ $d->usuario?->pessoa?->nome_exibicao }} (#{{ $d->usuario_id }})</td>
                <td>{{ $d->permissao?->chave }}</td>
                <td>{{ $d->escopo }}</td>
                <td>{{ $d->inicio?->timezone('America/Bahia')->format('d/m/Y H:i') }}</td>
                <td>{{ $d->validade?->timezone('America/Bahia')->format('d/m/Y H:i') }}</td>
                <td>{{ $situacao }}</td>
                <td>{{ $d->concedente?->pessoa?->nome_exibicao }}</td>
                <td>{{ \Illuminate\Support\Str::limit($d->motivo, 120) }}</td>
                <td>{{ $d->revogada_em ? $d->revogada_em->timezone('America/Bahia')->format('d/m/Y H:i').' por '.($d->revogador?->pessoa?->nome_exibicao ?? '—').' — '.\Illuminate\Support\Str::limit($d->motivo_revogacao ?? '', 120) : '—' }}</td>
                <td>
                    @if (! $d->revogada_em)
                        <form method="POST" action="{{ route('admin.delegacoes.revogar', $d) }}">
                            @csrf
                            <label>Motivo <input name="motivo" maxlength="500" required></label>
                            <button type="submit">Revogar</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="11">Nenhuma delegação registrada.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
@endsection
