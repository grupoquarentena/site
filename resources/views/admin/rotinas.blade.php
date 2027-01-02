@extends('layouts.base')
@section('title', 'Rotinas — Administração')
@section('content')
<section class="painel">
    <h1>Rotinas e donos de módulo</h1>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <p>Catálogo do servidor (não editável): @foreach ($estado['donos'] as $dono => $rotulo)<strong>{{ $dono }}</strong> = {{ $rotulo }}@if (! $loop->last); @endif @endforeach. Ações de agenda, modelo, destino, habilitar e disparar são permissões separadas por escopo; CG/SG em modo ordinário não herdam financeiro/Kit. D6/homologação pendentes: {{ $estado['gate_d6'] }} / {{ $estado['gate_homologacao'] }}. Configuração de API/URL/segredo permanece em Integrações (4.1) e é negada a quem não tem essa ação.</p>
    @forelse ($estado['rotinas'] as $r)
        <article class="cartao">
            <h2><code>{{ $r['chave'] }}</code> — {{ $r['nome'] }}</h2>
            <p>Dono: {{ $r['dono_rotulo'] }} · Estado: {{ $r['ativo'] ? 'ativa' : 'desligada' }} · Revisão {{ $r['versao'] }}</p>
            <p>Permissões nesta sessão: agenda {{ $r['permitido_agenda'] ? 'sim' : 'não' }}; modelo {{ $r['permitido_modelo'] ? 'sim' : 'não' }}; destino {{ $r['permitido_destino'] ? 'sim' : 'não' }}; habilitar {{ $r['permitido_habilitar'] ? 'sim' : 'não' }}; disparar {{ $r['permitido_disparar'] ? 'sim' : 'não' }}.</p>
            @if ($r['permitido_agenda'])
                <form method="POST" action="{{ route('admin.rotinas.executar', ['acao' => 'agenda']) }}">@csrf
                    <input type="hidden" name="chave" value="{{ $r['chave'] }}"><input type="hidden" name="revisao_esperada" value="{{ $r['versao'] }}">
                    @if ($r['chave'] === 'divulgacoes_reuniao')
                        <label for="ant-{{ $r['id'] }}">Antecedência (min)</label><input id="ant-{{ $r['id'] }}" name="antecedencia_minutos" type="number" min="1" max="1440" required>
                    @elseif ($r['chave'] === 'lembretes_mandato')
                        <fieldset><legend>Marcos de lembrete (dias antes)</legend>
                        @foreach (\App\Funcionalidades\Comunicacao\ProgramarLembretes::MARCOS as $marco)
                            <label><input type="checkbox" name="marcos[]" value="{{ $marco }}"> {{ $marco }} dias</label>
                        @endforeach
                        </fieldset>
                    @else
                        <p>Sem parâmetro de agenda ordinário cadastrado.</p>
                    @endif
                    @if (in_array($r['chave'], ['divulgacoes_reuniao', 'lembretes_mandato'], true))<button type="submit">Salvar agenda</button>@endif
                </form>
            @endif
            @if ($r['permitido_modelo'])
                <form method="POST" action="{{ route('admin.rotinas.executar', ['acao' => 'modelo']) }}">@csrf
                    <input type="hidden" name="chave" value="{{ $r['chave'] }}"><input type="hidden" name="revisao_esperada" value="{{ $r['versao'] }}">
                    <label for="modelo-{{ $r['id'] }}">Chave do modelo aprovado</label><input id="modelo-{{ $r['id'] }}" name="modelo_chave" required maxlength="80">
                    <button type="submit">Salvar modelo</button>
                </form>
            @endif
            @if ($r['permitido_destino'])
                <form method="POST" action="{{ route('admin.rotinas.executar', ['acao' => 'destino']) }}">@csrf
                    <input type="hidden" name="chave" value="{{ $r['chave'] }}"><input type="hidden" name="revisao_esperada" value="{{ $r['versao'] }}">
                    <label for="grupo-{{ $r['id'] }}">Grupo autorizado de serviço</label>
                    <select id="grupo-{{ $r['id'] }}" name="grupo_id" required>@foreach ($estado['grupos'] as $g)<option value="{{ $g['id'] }}">{{ $g['nome'] }}</option>@endforeach</select>
                    <button type="submit">Salvar destino</button>
                </form>
            @endif
            @if ($r['permitido_habilitar'])
                <form method="POST" action="{{ route('admin.rotinas.executar', ['acao' => 'habilitar']) }}">@csrf
                    <input type="hidden" name="chave" value="{{ $r['chave'] }}"><input type="hidden" name="revisao_esperada" value="{{ $r['versao'] }}">
                    <input type="hidden" name="ativo" value="{{ $r['ativo'] ? '0' : '1' }}">
                    <button type="submit">{{ $r['ativo'] ? 'Desligar' : 'Habilitar' }}</button>
                </form>
            @endif
            @if ($r['permitido_disparar'])
                <form method="POST" action="{{ route('admin.rotinas.executar', ['acao' => 'disparar']) }}">@csrf
                    <input type="hidden" name="chave" value="{{ $r['chave'] }}"><input type="hidden" name="revisao_esperada" value="{{ $r['versao'] }}">
                    <button type="submit">Disparar agora</button>
                </form>
            @endif
        </article>
    @empty
        <p>Nenhuma rotina no catálogo; ausência não equivale a sucesso.</p>
    @endforelse
    <p><small>CG ordinário tentando trocar ID para rotina Kit/financeira é negado sem dados ou efeito. Alteração concorrente exige recarregar a revisão.</small></p>
</section>
@endsection
