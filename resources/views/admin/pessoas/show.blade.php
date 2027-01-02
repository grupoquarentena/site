@extends('layouts.base')
@section('title', $pessoa->nome_exibicao.' — Pessoas')
@section('content')
<section class="painel">
    <p><a href="{{ route('admin.pessoas.index') }}">← Buscar pessoas</a></p>
    <h1>{{ $pessoa->nome_exibicao }}</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <dl>
        <dt>ID</dt><dd>#{{ $pessoa->id }}</dd>
        <dt>Situação</dt><dd>{{ $pessoa->ativo ? 'ativa' : 'inativa' }}</dd>
        <dt>Revisão</dt><dd>{{ $pessoa->revisao }}</dd>
        <dt>Telefone</dt><dd>{{ $pessoa->telefone ?? '—' }}</dd>
        <dt>E-mail de contato</dt><dd>{{ $pessoa->email ?? '—' }}</dd>
        <dt>UF / País</dt><dd>{{ ($pessoa->estado ?? '—').' / '.($pessoa->pais ?? '—') }}</dd>
    </dl>
    <p>Contatos são criptografados e sua leitura fica registrada na trilha.</p>

    @can('update', $pessoa)
    <h2>Editar cadastro</h2>
    <form method="POST" action="{{ route('admin.pessoas.update', $pessoa) }}">
        @csrf @method('PATCH')
        <input type="hidden" name="revisao" value="{{ $pessoa->revisao }}">
        <p><label for="nome_exibicao">Nome de exibição</label><input id="nome_exibicao" name="nome_exibicao" value="{{ old('nome_exibicao', $pessoa->nome_exibicao) }}" maxlength="150" required></p>
        <p><label for="telefone">Telefone</label><input id="telefone" name="telefone" value="{{ old('telefone', $pessoa->telefone) }}" maxlength="40"></p>
        <p><label for="email">E-mail de contato</label><input id="email" name="email" type="email" value="{{ old('email', $pessoa->email) }}" maxlength="254"></p>
        <p><label for="estado">UF</label><input id="estado" name="estado" value="{{ old('estado', $pessoa->estado) }}" maxlength="2" size="2"></p>
        <p><label for="pais">País</label><input id="pais" name="pais" value="{{ old('pais', $pessoa->pais) }}" maxlength="60"></p>
        <p><label><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($pessoa->ativo)> Ativa</label></p>
        <p><label for="motivo">Motivo (obrigatório para inativar)</label><input id="motivo" name="motivo" value="{{ old('motivo') }}" maxlength="500"></p>
        <p><label><input type="checkbox" name="confirmo_perda" value="1"> Confirmo a perda concreta de acesso (própria pessoa ou última autoridade CG/SG vigente)</label></p>
        <button type="submit">Salvar alterações</button>
    </form>
    @endcan
</section>
@endsection
