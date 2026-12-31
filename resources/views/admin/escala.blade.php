@extends('layouts.base')
@section('title', 'Escala da ocorrência — Administração')
@section('content')
@php
    $ocorrencia = $relacao['ocorrencia'];
    $vigentes = $relacao['vigentes'];
    $fuso = 'America/Bahia';
@endphp
<section class="painel">
    <h1>Escala da ocorrência #{{ $ocorrencia->id }}</h1>
    <p><a href="{{ route('admin.escalas.index') }}">← Voltar às escalas</a></p>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif

    <h2>Ocorrência</h2>
    <ul>
        <li>Reunião: {{ $ocorrencia->reuniao?->nome }} · tipo {{ $ocorrencia->tipo?->nome }}</li>
        <li>Data local: {{ $ocorrencia->data_local }} ({{ $ocorrencia->fuso }}) · estado: {{ $ocorrencia->estado }}@if ($ocorrencia->motivo_cancelamento) — {{ $ocorrencia->motivo_cancelamento }}@endif</li>
        <li>Vigência: {{ $ocorrencia->inicio_utc?->timezone($fuso)->format('d/m/Y H:i') }}–{{ $ocorrencia->fim_utc?->timezone($fuso)->format('H:i') }} ({{ $fuso }})</li>
        <li>Encargo pertinente: {{ $relacao['derivada']['encargo']['codigo'] ?? '—' }} — {{ $relacao['derivada']['encargo']['nome'] ?? '—' }}</li>
        <li>Cobertura: <strong>{{ $relacao['cobertura'] }}</strong>@if ($relacao['vagas'] !== []) · vagas: {{ implode(', ', $relacao['vagas']) }}@endif</li>
    </ul>
    @if ($relacao['alertas'] !== [])
        <ul role="alert">
            @foreach ($relacao['alertas'] as $alerta)<li>{{ $alerta }}</li>@endforeach
        </ul>
    @endif

    <h2>Funções temporárias (vigentes)</h2>
    <table>
        <thead><tr><th>Função</th><th>Pessoa (nome mínimo)</th><th>Designação</th><th>Aptidão (ref.)</th><th>Versão</th><th>Vigência</th></tr></thead>
        <tbody>
        @foreach (['fala' => 'Fala', 'chat' => 'Chat'] as $chave => $rotulo)
            @php $escala = $vigentes[$chave]; @endphp
            <tr>
                <td>{{ $rotulo }} (temporária)</td>
                @if ($escala)
                    <td>{{ $escala->pessoa?->nome_exibicao }}</td>
                    <td>#{{ $escala->designacao_servico_id }}</td>
                    <td>{{ $escala->aptidao_ref }}</td>
                    <td>{{ $escala->versao }}</td>
                    <td>{{ $escala->inicio_utc?->timezone($fuso)->format('d/m H:i') }}–{{ $escala->fim_utc?->timezone($fuso)->format('d/m H:i') }}</td>
                @else
                    <td colspan="5"><strong>vaga</strong> — falta de cobertura explícita</td>
                @endif
            </tr>
        @endforeach
        </tbody>
    </table>

    @if ($podeAlternar && $vigentes['fala'] && $vigentes['chat'])
        <h2>Alternar fala↔chat (permuta atômica)</h2>
        <p>Permuta os mesmos dois integrantes (nunca inclui terceiro). Permitido para gestor vigente ou integrante da própria dupla dentro da janela da ocorrência.</p>
        <form method="POST" action="{{ route('admin.escalas.alternar', $ocorrencia) }}">
            @csrf
            <input type="hidden" name="versao_fala" value="{{ $vigentes['fala']->versao }}">
            <input type="hidden" name="versao_chat" value="{{ $vigentes['chat']->versao }}">
            <label>Motivo (opcional) <input name="motivo" maxlength="500"></label>
            <button type="submit">Alternar fala↔chat</button>
        </form>
    @endif

    @if ($podeGerir)
        <h2>Relação derivada da vigência</h2>
        <p>Titulares do encargo {{ $relacao['derivada']['encargo']['codigo'] ?? '' }} derivados das designações vigentes no período (não é cópia editável):</p>
        @if ($relacao['derivada']['titulares'] === [])
            <p>Nenhum titular vigente no período para este encargo — cobertura pendente.</p>
        @else
            <ul>
                @foreach ($relacao['derivada']['titulares'] as $t)
                    <li>{{ $t['pessoa'] }} — designação #{{ $t['designacao_id'] }} · {{ $t['previsao'] }}@if (! $t['vigente_agora']) · fora da vigência atual @endif</li>
                @endforeach
            </ul>
        @endif

        @if ($relacao['vagas'] !== [])
            <h2>Escalar dupla (preencher vagas: {{ implode(', ', $relacao['vagas']) }})</h2>
            <form method="POST" action="{{ route('admin.escalas.atualizar', $ocorrencia) }}">
                @csrf @method('PUT')
                <p><label>Pessoa da fala <select name="designacao_fala_id" required>
                    <option value="">selecione</option>
                    @foreach ($designacoes as $d)<option value="{{ $d->id }}">{{ $d->pessoa?->nome_exibicao }} — designação #{{ $d->id }}</option>@endforeach
                </select></label></p>
                <p><label>Ref. aptidão fala <input name="aptidao_fala_ref" maxlength="200" required></label></p>
                <p><label>Pessoa do chat <select name="designacao_chat_id" required>
                    <option value="">selecione</option>
                    @foreach ($designacoes as $d)<option value="{{ $d->id }}">{{ $d->pessoa?->nome_exibicao }} — designação #{{ $d->id }}</option>@endforeach
                </select></label></p>
                <p><label>Ref. aptidão chat <input name="aptidao_chat_ref" maxlength="200" required></label></p>
                <p><label>Motivo <input name="motivo" maxlength="500" required></label></p>
                <button type="submit">Salvar escala da dupla</button>
            </form>
        @endif

        <h2>Substituir um integrante/função</h2>
        <p>Substitui somente a função escolhida preservando a outra e mantendo vínculo com a escala anterior; a pessoa entrante deve ser diferente da outra função e ter designação vigente do encargo.</p>
        @foreach (['fala', 'chat'] as $funcao)
            @if ($vigentes[$funcao])
                <form method="POST" action="{{ route('admin.escalas.substituir', $ocorrencia) }}">
                    @csrf
                    <input type="hidden" name="funcao" value="{{ $funcao }}">
                    <input type="hidden" name="versao" value="{{ $vigentes[$funcao]->versao }}">
                    <p><strong>Substituir {{ $funcao }} (atual: {{ $vigentes[$funcao]->pessoa?->nome_exibicao }} · v{{ $vigentes[$funcao]->versao }})</strong></p>
                    <p><label>Pessoa entrante <select name="designacao_servico_id" required>
                        <option value="">selecione</option>
                        @foreach ($designacoes as $d)
                            @if ((int) $d->id !== (int) $vigentes[$funcao]->designacao_servico_id)
                                <option value="{{ $d->id }}">{{ $d->pessoa?->nome_exibicao }} — designação #{{ $d->id }}</option>
                            @endif
                        @endforeach
                    </select></label></p>
                    <p><label>Ref. aptidão <input name="aptidao_ref" maxlength="200" required></label></p>
                    <p><label>Motivo <input name="motivo" maxlength="500" required></label></p>
                    <button type="submit">Substituir {{ $funcao }}</button>
                </form>
            @endif
        @endforeach
    @endif

    <h2>Histórico preservado</h2>
    @if ($relacao['historico']->isEmpty())
        <p>Sem versões anteriores (nenhuma substituição/alternância registrada).</p>
    @else
        <table>
            <thead><tr><th>#</th><th>Função</th><th>Pessoa</th><th>Versão</th><th>Registrada em</th><th>Substituída em</th><th>Anterior</th><th>Motivo</th></tr></thead>
            <tbody>
            @foreach ($relacao['historico'] as $e)
                <tr>
                    <td>{{ $e->id }}</td>
                    <td>{{ $e->funcao }}</td>
                    <td>{{ $e->pessoa?->nome_exibicao }}</td>
                    <td>{{ $e->versao }}</td>
                    <td>{{ $e->registrada_em?->timezone($fuso)->format('d/m/Y H:i') }}</td>
                    <td>{{ $e->substituida_em?->timezone($fuso)->format('d/m/Y H:i') }}</td>
                    <td>{{ $e->anterior_id ?? '—' }}</td>
                    <td>{{ $podeGerir ? $e->motivo : 'motivo restrito' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
@endsection
