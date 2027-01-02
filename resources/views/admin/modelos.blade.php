@extends('layouts.base')
@section('title', 'Modelos de mensagem e comandos — Administração')
@section('content')
<section class="painel">
    <h1>Modelos de mensagem e textos de comandos</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($previa)<div role="status"><h2>Prévia sintética (somente leitura, não enviada)</h2><pre>{{ $previa }}</pre></div>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <p>Texto puro com variáveis da allowlist (<code>&#123;&#123; nome_grupo &#125;&#125;</code> etc.). Variáveis privadas, HTML, script, PHP, SQL e shell são rejeitados. Salvar cria rascunho imutável; aprovar publica a versão para os próximos envios sem alterar mensagens já pendentes e sem disparar envio. Prévia/teste restrito não chama o provedor nem enfileira job. Gates editoriais/homologação permanecem pendentes de homologação operacional.</p>

    <table>
        <thead><tr><th>#</th><th>Chave</th><th>Nome</th><th>Tipo</th><th>Ativo</th><th>Vigente</th><th>Revisão</th><th>Versões</th><th>Ações</th></tr></thead>
        <tbody>
        @forelse ($modelos as $m)
            <tr>
                <td>{{ $m['id'] }}</td>
                <td><code>{{ $m['chave'] }}</code></td>
                <td>{{ $m['nome'] }}</td>
                <td>{{ $m['tipo'] }}</td>
                <td>{{ $m['ativo'] ? 'sim' : 'não' }}</td>
                <td>{{ $m['versao'] > 0 ? 'v'.$m['versao'] : '—' }}</td>
                <td>{{ $m['revisao'] }}</td>
                <td>
                    @foreach ($m['versoes'] as $v)
                        v{{ $v['versao'] }} {{ $v['aprovado'] ? 'aprovada' : 'rascunho' }}
                        @if (! $v['aprovado'])
                            <form method="POST" action="{{ route('admin.modelos.executar', ['acao' => 'previa']) }}">
                                @csrf<input type="hidden" name="modelo_id" value="{{ $m['id'] }}"><input type="hidden" name="versao" value="{{ $v['versao'] }}"><input type="hidden" name="tipo_previa" value="teste">
                                <button type="submit">Conferir prévia v{{ $v['versao'] }}</button>
                            </form>
                            @if (($previaAprovacao['versao_id'] ?? null) === $v['id'])
                                <form method="POST" action="{{ route('admin.modelos.executar', ['acao' => 'aprovar']) }}">
                                    @csrf<input type="hidden" name="modelo_id" value="{{ $m['id'] }}"><input type="hidden" name="versao" value="{{ $v['versao'] }}"><input type="hidden" name="revisao_esperada" value="{{ $m['revisao'] }}"><input type="hidden" name="previa_id" value="{{ $previaAprovacao['previa_id'] }}">
                                    <button type="submit">Aprovar v{{ $v['versao'] }} conferida</button>
                                </form>
                            @endif
                        @endif
                    @endforeach
                </td>
                <td>
                    @if ($m['ativo'])
                        <form method="POST" action="{{ route('admin.modelos.executar', ['acao' => 'desativar']) }}">
                            @csrf<input type="hidden" name="modelo_id" value="{{ $m['id'] }}"><input type="hidden" name="revisao_esperada" value="{{ $m['revisao'] }}">
                            <button type="submit">Desativar</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="9">Nenhum modelo cadastrado.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Salvar nova versão (rascunho)</h2>
    <form method="POST" action="{{ route('admin.modelos.executar', ['acao' => 'salvar']) }}" autocomplete="off">
        @csrf
        <p><label for="chave">Chave</label><input id="chave" name="chave" value="{{ old('chave') }}" maxlength="80" required></p>
        <p><label for="nome">Nome</label><input id="nome" name="nome" value="{{ old('nome') }}" maxlength="120" required></p>
        <p><label for="tipo">Tipo</label><select id="tipo" name="tipo"><option value="mensagem" @selected(old('tipo') === 'mensagem')>Mensagem</option><option value="comando" @selected(old('tipo') === 'comando')>Comando (texto de comando)</option></select></p>
        <p><label for="versao_esperada">Revisão atual (0 para novo)</label><input id="versao_esperada" name="versao_esperada" type="number" min="0" value="{{ old('versao_esperada', 0) }}" required></p>
        <p><label for="conteudo">Conteúdo (texto puro; use variáveis do catálogo)</label><textarea id="conteudo" name="conteudo" rows="5" maxlength="4000" required>{{ old('conteudo') }}</textarea></p>
        <button type="submit">Salvar rascunho imutável</button>
    </form>

    <h2>Prévia / teste restrito (não envia)</h2>
    <form method="POST" action="{{ route('admin.modelos.executar', ['acao' => 'previa']) }}">
        @csrf
        <input type="hidden" name="tipo_previa" value="teste">
        <p><label for="previa_conteudo">Texto para prévia sintética</label><textarea id="previa_conteudo" name="conteudo" rows="4" maxlength="4000" required></textarea></p>
        <button type="submit">Gerar prévia segura</button>
    </form>
    <p><small>Os comandos efetivos do Epic 12 consumirão esta mesma fonte; nenhum handler inexistente é executado aqui e <code>!kit</code> permanece fora do escopo.</small></p>
</section>
@endsection
