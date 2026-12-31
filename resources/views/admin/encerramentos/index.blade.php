@extends('layouts.base')
@section('title', 'Encerrar mandato — Administração')
@section('content')
<section class="painel">
    <p><a href="{{ route('admin.designacoes.show', $designacao) }}">← Designação #{{ $designacao->id }}</a></p>
    <h1>Encerrar mandato</h1>
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif

    <dl>
        <dt>Titular</dt><dd>{{ $designacao->pessoa?->nome_exibicao }} (ID #{{ $designacao->pessoa_id }})</dd>
        <dt>Encargo</dt><dd>{{ $designacao->encargo?->nome }} ({{ $designacao->encargo?->codigo }})</dd>
        <dt>Vigência prevista</dt><dd>{{ $designacao->inicio?->timezone('America/Bahia')->format('d/m/Y H:i') }} — {{ $designacao->termino?->timezone('America/Bahia')->format('d/m/Y H:i') }}</dd>
        <dt>Estado atual</dt><dd>{{ $designacao->status }} (revisão {{ $designacao->revisao }})</dd>
    </dl>

    @if ($designacao->status !== 'ativo')
        <p role="status">Esta designação já está encerrada ({{ $designacao->status }}). O histórico permanece preservado.</p>
    @else
        <p><strong>Consequências:</strong> as capacidades deste mandato são revogadas imediatamente na próxima operação protegida, em todos os dispositivos, sem esperar job ou novo login. A conta pessoal continua autenticável e outros mandatos vigentes permanecem. O período previsto é preservado e o histórico mantém autor, motivo e instantes (efetivo e de registro).</p>
        <ul>
            <li><strong>concluido</strong> — somente após o fim do período previsto (D2); fim efetivo = fronteira prevista.</li>
            <li><strong>entregue</strong> — renúncia confirmada; revoga imediatamente.</li>
            <li><strong>destituido</strong> — exige fundamento/referência institucional restrita; revoga imediatamente.</li>
        </ul>

        @if (! $destituicaoHabilitada)
            <p role="status"><strong>D5 pendente:</strong> a destituição manual permanece indisponível até a decisão institucional (autoridade confirmadora, prova mínima e guarda do fundamento).</p>
        @endif

        <form method="POST" action="{{ route('admin.encerramentos.store', $designacao) }}">
            @csrf
            <input type="hidden" name="revisao" value="{{ $designacao->revisao }}">
            <p><label>Estado final <select name="estado_final" required>
                <option value="">Selecione</option>
                <option value="concluido" @selected(old('estado_final') === 'concluido')>concluido</option>
                <option value="entregue" @selected(old('estado_final') === 'entregue')>entregue</option>
                @if ($destituicaoHabilitada)<option value="destituido" @selected(old('estado_final') === 'destituido')>destituido</option>@endif
            </select></label></p>
            <p><label>Motivo <input name="motivo" value="{{ old('motivo') }}" maxlength="500" required></label></p>
            <p><label>Fundamento/referência restrita (obrigatório para destituição) <input name="fundamento_ref" value="{{ old('fundamento_ref') }}" maxlength="200"></label></p>
            <p><label><input type="checkbox" name="confirmo_ciencia" value="1" required> Confirmo ciência das consequências e a revogação imediata das capacidades deste mandato.</label></p>
            <button type="submit">Encerrar mandato</button>
        </form>
    @endif
</section>
@endsection
