@extends('layouts.base')
@section('title', 'Configuração institucional — Administração')
@section('content')
<section class="painel">
    <h1>Configuração institucional</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif

    <p>Textos em puro (sem HTML/script), salvos com versão e trilha (CG/SG vigente). A prévia abaixo é sanitizada e escapada. A agenda de reuniões é configurada pela Story 2.2 e não é texto concorrente. Nunca preencha contato pessoal ou dados do Kit em campo administrativo.</p>

    <h2>Prévia sanitizada (texto puro)</h2>
    <dl>
        @foreach ($chaves as $chave => $rotulo)
            <dt>{{ $rotulo }} ({{ $chave }})</dt>
            <dd>
                @if (isset($atuais[$chave]))
                    {{ $atuais[$chave]['valor'] }} — versão {{ $atuais[$chave]['versao'] }}
                @else
                    Informação ainda não publicada.
                @endif
            </dd>
        @endforeach
    </dl>

    <h2>Editar textos</h2>
    <table>
        <thead><tr><th>Chave</th><th>Versão atual</th><th>Valor</th><th>Salvar</th></tr></thead>
        <tbody>
        @foreach ($chaves as $chave => $rotulo)
            @php
                $atual = $atuais[$chave] ?? null;
                $versao = $atual['versao'] ?? 0;
            @endphp
            <tr>
                <td>{{ $rotulo }}<br><small>{{ $chave }}</small></td>
                <td>{{ $versao }}</td>
                <td>
                    <form method="POST" action="{{ route('admin.configuracao.update') }}">
                        @csrf @method('PUT')
                        <input type="hidden" name="chave" value="{{ $chave }}">
                        <input type="hidden" name="versao" value="{{ $versao }}">
                        <label for="valor-{{ $chave }}">Texto</label>
                        <textarea id="valor-{{ $chave }}" name="valor" rows="3" maxlength="2000" required>{{ old('valor', $atual['valor'] ?? '') }}</textarea>
                        <button type="submit">Salvar {{ $chave }}</button>
                    </form>
                </td>
                <td>{{ $atual['criado_em'] ?? '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <h2>Referências públicas (links institucionais)</h2>
    <p>Somente https em hosts homologados: {{ implode(', ', $hosts) }}. A validação é estática — o servidor nunca busca a URL. Referências revogadas ou de outra classificação saem da próxima renderização pública.</p>
    <table>
        <thead><tr><th>#</th><th>Rótulo</th><th>URL</th><th>Classificação</th><th>Situação</th><th>Rev.</th><th>Ação</th></tr></thead>
        <tbody>
        @forelse ($referencias as $referencia)
            <tr>
                <td>{{ $referencia->id }}</td>
                <td>{{ $referencia->rotulo }}</td>
                <td>{{ $referencia->url }}</td>
                <td>{{ $referencia->classificacao }}</td>
                <td>{{ $referencia->ativa ? 'ativa' : 'revogada' }}</td>
                <td>{{ $referencia->revisao }}</td>
                <td>
                    @if ($referencia->ativa)
                        <form method="POST" action="{{ route('admin.configuracao.referencias.revogar', $referencia) }}">
                            @csrf
                            <button type="submit">Revogar</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7">Nenhuma referência registrada. Informação ausente é exibida explicitamente no portal.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Nova referência pública</h2>
    <form method="POST" action="{{ route('admin.configuracao.referencias.store') }}">
        @csrf
        <p><label>Rótulo <input name="rotulo" value="{{ old('rotulo') }}" maxlength="120" required></label></p>
        <p><label>URL https (host institucional homologado) <input name="url" value="{{ old('url') }}" maxlength="500" required></label></p>
        <p><label>Classificação <select name="classificacao" required>
            <option value="publica" @selected(old('classificacao') === 'publica')>pública</option>
            <option value="restrita" @selected(old('classificacao') === 'restrita')>restrita</option>
            <option value="privada" @selected(old('classificacao') === 'privada')>privada</option>
        </select></label></p>
        <button type="submit">Registrar referência</button>
    </form>
</section>
@endsection
