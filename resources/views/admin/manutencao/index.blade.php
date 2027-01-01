@extends('layouts.base')
@section('title', 'Manutenção — Administração')
@section('content')
<section class="painel">
    <h1>Manutenção de mandatos e confirmações</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif

    <p>Conclusão temporal por término (D2) não depende de decisão de destituição. Regras institucionais começam desabilitadas; habilitação exige decisão registrada. O scheduler não autoriza: a Policy revalida por data em cada operação e o cache não concede poder.</p>

    <form method="POST" action="{{ route('admin.manutencao.executar') }}">
        @csrf
        <button type="submit">Executar manutenção agora (vencidos + pendências)</button>
    </form>

    <h2>Regras institucionais</h2>
    <table>
        <thead><tr><th>Chave</th><th>Situação</th><th>Revisão</th><th>Habilitar/desabilitar</th></tr></thead>
        <tbody>
        @forelse ($regras as $regra)
            <tr>
                <td>{{ $regra->chave }}</td>
                <td>{{ $regra->habilitada ? 'habilitada' : 'desabilitada' }}</td>
                <td>{{ $regra->revisao }}</td>
                <td>
                    <form method="POST" action="{{ route('admin.manutencao.regras.update', $regra) }}">
                        @csrf @method('PATCH')
                        <label>Situação <select name="habilitada">
                            <option value="1" @selected($regra->habilitada)>habilitada</option>
                            <option value="0" @selected(! $regra->habilitada)>desabilitada</option>
                        </select></label>
                        <label>Decisão institucional <input name="decisao_ref" maxlength="200" required></label>
                        <label><input type="checkbox" name="confirmo_ciencia" value="1" required> Confirmo ciência das consequências</label>
                        <button type="submit">Salvar regra</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="4">Nenhuma regra cadastrada.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Confirmações institucionais (D5)</h2>
    <p>D5: o Coordenador Geral e o Secretário Geral vigentes têm autoridade para lançar a confirmação; não é exigido segundo aprovador distinto do registrador. Dados de saúde/frequência não são cadastrados aqui — apenas referência mínima restrita e correlação.</p>
    <table>
        <thead><tr><th>#</th><th>Designação</th><th>Regra/versão</th><th>Confirmador (D5)</th><th>Referência restrita</th><th>Estado</th><th>Rev.</th><th>Processado em</th><th>Ações</th></tr></thead>
        <tbody>
        @forelse ($confirmacoes as $confirmacao)
            <tr>
                <td>{{ $confirmacao->id }}</td>
                <td>#{{ $confirmacao->designacao_id }} — {{ $confirmacao->designacao?->pessoa?->nome_exibicao }} ({{ $confirmacao->designacao?->encargo?->codigo }})</td>
                <td>{{ $confirmacao->regra?->chave }} v{{ $confirmacao->versao_regra }}</td>
                <td>{{ $confirmacao->confirmador_ref }}</td>
                <td>{{ $confirmacao->referencia }}</td>
                <td>{{ $confirmacao->estado }}</td>
                <td>{{ $confirmacao->revisao }}</td>
                <td>{{ $confirmacao->processado_em?->timezone('America/Bahia')->format('d/m/Y H:i') ?? '—' }}</td>
                <td>
                    @if ($confirmacao->estado === 'pendente')
                        <form method="POST" action="{{ route('admin.manutencao.cancelar', $confirmacao) }}">
                            @csrf
                            <label>Motivo <input name="motivo" maxlength="500" required></label>
                            <button type="submit">Cancelar</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('admin.manutencao.reprocessar', $confirmacao) }}">
                        @csrf
                        <button type="submit">Reprocessar</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="9">Nenhuma confirmação registrada.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Registrar confirmação</h2>
    <form method="POST" action="{{ route('admin.manutencao.confirmacoes.store') }}">
        @csrf
        <p><label>Designação ativa <select name="designacao_id" required>
            <option value="">Selecione</option>
            @foreach ($designacoes as $d)<option value="{{ $d->id }}" @selected(old('designacao_id') == $d->id)>#{{ $d->id }} — {{ $d->pessoa?->nome_exibicao }} ({{ $d->encargo?->codigo }})</option>@endforeach
        </select></label></p>
        <p><label>Regra institucional habilitada <select name="regra_id" required>
            <option value="">Selecione</option>
            @foreach ($regras as $regra)<option value="{{ $regra->id }}" @selected(old('regra_id') == $regra->id)>{{ $regra->chave }} ({{ $regra->habilitada ? 'habilitada' : 'desabilitada' }})</option>@endforeach
        </select></label></p>
        <p><label>Autoridade confirmadora (D5) <select name="confirmador_ref" required><option value="">Selecione</option><option value="CG" @selected(old('confirmador_ref') === 'CG')>CG — Coordenador Geral</option><option value="SG" @selected(old('confirmador_ref') === 'SG')>SG — Secretário Geral</option></select></label></p>
        <p><label>Referência verificável mínima restrita <input name="referencia" value="{{ old('referencia') }}" maxlength="200" required></label></p>
        <p><label>Motivo <input name="motivo" value="{{ old('motivo') }}" maxlength="500" required></label></p>
        <button type="submit">Registrar confirmação</button>
    </form>
</section>
@endsection
