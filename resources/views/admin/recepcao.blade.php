@extends('layouts.base')
@section('title', 'Atendimento — Recepção — Administração')
@section('content')
<section class="painel">
    <h1>Recepção de solicitações</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif

    <p>
        Estado atual: <strong>{{ $habilitada ? 'habilitada' : 'desabilitada' }}</strong> · versão {{ $versao }} ·
        gates: {{ $habilitavel ? 'homologação registrada' : 'pendente (E2-K, finalidade, chaves e antiabuso)' }}
    </p>
    @if (! $habilitavel)
        <p role="alert">Habilitação real bloqueada até homologação dos gates; recepção permanece desabilitada e nenhum dado real é aceito.</p>
    @endif
    @if (! $habilitada)
        <p>Bloqueio exibido ao visitante de forma sanitizada ("Recepção de solicitações desabilitada no momento."); POST direto recebe indisponibilidade.</p>
    @endif

    <h2>Alterar habilitação</h2>
    <form method="POST" action="{{ route('admin.recepcao.update') }}">
        @csrf @method('PUT')
        <input type="hidden" name="versao" value="{{ $versao }}">
        <p>
            <label>Habilitação
                <select name="habilitada" required>
                    <option value="0" @selected(! $habilitada)>desabilitada</option>
                    <option value="1" @selected($habilitada)>habilitada</option>
                </select>
            </label>
        </p>
        <p><label>Motivo <input name="motivo" maxlength="500" required></label></p>
        <button type="submit">Salvar habilitação</button>
    </form>

    <h2>Solicitações recebidas (visão sanitizada)</h2>
    <p>Somente metadados de catálogo e estado. Assunto, relato e contato originais são cifrados e nunca aparecem nesta lista, em trilha ou em mensagens.</p>
    @if ($pendentes === [])
        <p>Nenhuma solicitação recebida.</p>
    @else
        <table>
            <thead><tr><th>Protocolo</th><th>Categoria</th><th>Recebida em (UTC)</th><th>Estado</th><th>Versão</th><th>Outbox</th><th>Papéis</th></tr></thead>
            <tbody>
            @foreach ($pendentes as $item)
                <tr>
                    <td>{{ $item['protocolo'] }}</td>
                    <td>{{ $item['categoria'] }}</td>
                    <td>{{ $item['recebida_em'] }}</td>
                    <td>{{ $item['estado'] }}</td>
                    <td>{{ $item['versao'] }}</td>
                    <td>{{ $item['outbox_estado'] }}</td>
                    <td>{{ implode(', ', $item['outbox_papeis']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
@endsection
