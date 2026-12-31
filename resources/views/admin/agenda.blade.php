@extends('layouts.base')
@section('title', 'Agenda de reuniões — Administração')
@section('content')
<section class="painel">
    <h1>Agenda de reuniões</h1>
    <p>Fuso de referência: America/Bahia (regras em fuso IANA; instantes exibidos em America/Bahia e gravados em UTC). Sem job: a ocorrência é gerada/relida na consulta. Vínculo de horário a encargo não designa pessoa (dupla de servidores é a Story 2.3).</p>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif

    <h2>Tipos de reunião</h2>
    <table>
        <thead><tr><th>#</th><th>Nome / formato / elegibilidade</th><th>Ativo</th><th>Versão</th><th>Editar</th></tr></thead>
        <tbody>
        @forelse ($tipos as $tipo)
            <tr>
                <td>{{ $tipo->id }}</td>
                <td>{{ $tipo->nome }} · {{ $tipo->formato }} · {{ $tipo->elegibilidade }}</td>
                <td>{{ $tipo->ativo ? 'sim' : 'não' }}</td>
                <td>{{ $tipo->versao }}</td>
                <td>
                    <form method="POST" action="{{ route('admin.agenda.tipos.update', $tipo) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="versao" value="{{ $tipo->versao }}">
                        <label>Nome <input name="nome" value="{{ $tipo->nome }}" maxlength="80" required></label>
                        <label>Formato <select name="formato">
                            @foreach (['online' => 'online', 'presencial' => 'presencial', 'hibrida' => 'híbrida'] as $v => $r)
                                <option value="{{ $v }}" @selected($tipo->formato === $v)>{{ $r }}</option>
                            @endforeach
                        </select></label>
                        <label>Elegibilidade <select name="elegibilidade">
                            @foreach (['aberta' => 'aberta', 'fechada' => 'fechada', 'estudo' => 'estudo'] as $v => $r)
                                <option value="{{ $v }}" @selected($tipo->elegibilidade === $v)>{{ $r }}</option>
                            @endforeach
                        </select></label>
                        <label><input type="checkbox" name="ativo" value="1" @checked($tipo->ativo)> ativo</label>
                        <button type="submit">Atualizar tipo</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="5">Nenhum tipo cadastrado.</td></tr>
        @endforelse
        </tbody>
    </table>
    <form method="POST" action="{{ route('admin.agenda.tipos.store') }}">
        @csrf
        <h3>Novo tipo</h3>
        <p><label>Nome <input name="nome" maxlength="80" required></label></p>
        <p><label>Formato <select name="formato" required>
            <option value="online">online</option><option value="presencial">presencial</option><option value="hibrida">híbrida</option>
        </select></label></p>
        <p><label>Elegibilidade <select name="elegibilidade" required>
            <option value="aberta">aberta</option><option value="fechada">fechada</option><option value="estudo">estudo</option>
        </select></label></p>
        <button type="submit">Adicionar tipo</button>
    </form>

    <h2>Reuniões</h2>
    <table>
        <thead><tr><th>#</th><th>Reunião</th><th>Tipo padrão</th><th>Acesso público</th><th>Versão</th><th>Editar</th></tr></thead>
        <tbody>
        @forelse ($reunioes as $reuniao)
            <tr>
                <td>{{ $reuniao->id }}</td>
                <td>{{ $reuniao->nome }} ({{ $reuniao->ativo ? 'ativa' : 'inativa' }})</td>
                <td>{{ $reuniao->tipoPadrao?->nome }} ({{ $reuniao->tipo_padrao_id }})</td>
                <td>
                    @if ($reuniao->zoom_url_publica)<div>{{ $reuniao->zoom_url_publica }}</div>@endif
                    @if ($reuniao->zoom_id_publico)<div>ID: {{ $reuniao->zoom_id_publico }}</div>@endif
                    @if ($reuniao->orientacao_publica)<div>{{ $reuniao->orientacao_publica }}</div>@endif
                </td>
                <td>{{ $reuniao->versao }}</td>
                <td>
                    <form method="POST" action="{{ route('admin.agenda.reunioes.update', $reuniao) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="versao" value="{{ $reuniao->versao }}">
                        <label>Nome <input name="nome" value="{{ $reuniao->nome }}" maxlength="120" required></label>
                        <label>Tipo padrão <select name="tipo_padrao_id">
                            @foreach ($tipos as $tipo)
                                <option value="{{ $tipo->id }}" @selected((int) $reuniao->tipo_padrao_id === (int) $tipo->id)>{{ $tipo->nome }}</option>
                            @endforeach
                        </select></label>
                        <label>URL pública Zoom (https) <input name="zoom_url_publica" value="{{ $reuniao->zoom_url_publica }}" maxlength="500"></label>
                        <label>ID público Zoom <input name="zoom_id_publico" value="{{ $reuniao->zoom_id_publico }}" maxlength="60"></label>
                        <label>Orientação pública <input name="orientacao_publica" value="{{ $reuniao->orientacao_publica }}" maxlength="500"></label>
                        <label><input type="checkbox" name="ativo" value="1" @checked($reuniao->ativo)> ativa</label>
                        <button type="submit">Atualizar reunião</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="6">Nenhuma reunião cadastrada.</td></tr>
        @endforelse
        </tbody>
    </table>
    <form method="POST" action="{{ route('admin.agenda.reunioes.store') }}">
        @csrf
        <h3>Nova reunião</h3>
        <p><label>Nome <input name="nome" maxlength="120" required></label></p>
        <p><label>Tipo padrão <select name="tipo_padrao_id" required>
            @foreach ($tipos as $tipo)<option value="{{ $tipo->id }}">{{ $tipo->nome }}</option>@endforeach
        </select></label></p>
        <p><label>URL pública Zoom (opcional; nunca cole senha de anfitrião) <input name="zoom_url_publica" maxlength="500"></label></p>
        <p><label>ID público Zoom (opcional) <input name="zoom_id_publico" maxlength="60"></label></p>
        <p><label>Orientação pública (opcional, texto puro) <input name="orientacao_publica" maxlength="500"></label></p>
        <button type="submit">Adicionar reunião</button>
    </form>

    <h2>Horários recorrentes</h2>
    <table>
        <thead><tr><th>#</th><th>Reunião</th><th>Encargo</th><th>Dia / início–fim / fuso</th><th>Ativo</th><th>Versão</th><th>Editar</th></tr></thead>
        <tbody>
        @forelse ($horarios as $horario)
            <tr>
                <td>{{ $horario->id }}</td>
                <td>{{ $horario->reuniao?->nome }} ({{ $horario->reuniao_id }})</td>
                <td>{{ $horario->encargo?->codigo }} ({{ $horario->encargo_id }})</td>
                <td>dia {{ $horario->dia_semana }} · {{ substr((string) $horario->inicio_local, 0, 5) }}–{{ substr((string) $horario->fim_local, 0, 5) }} · {{ $horario->fuso }}</td>
                <td>{{ $horario->ativo ? 'sim' : 'não' }}</td>
                <td>{{ $horario->versao }}</td>
                <td>
                    <form method="POST" action="{{ route('admin.agenda.horarios.update', $horario) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="versao" value="{{ $horario->versao }}">
                        <label>Reunião <select name="reuniao_id">
                            @foreach ($reunioes as $r)<option value="{{ $r->id }}" @selected((int) $horario->reuniao_id === (int) $r->id)>{{ $r->nome }}</option>@endforeach
                        </select></label>
                        <label>Encargo <select name="encargo_id">
                            @foreach (\App\Models\Encargo::query()->orderBy('codigo')->get() as $encargo)
                                <option value="{{ $encargo->id }}" @selected((int) $horario->encargo_id === (int) $encargo->id)>{{ $encargo->codigo }} — {{ $encargo->nome }}</option>
                            @endforeach
                        </select></label>
                        <label>Dia (1=seg…7=dom) <input type="number" name="dia_semana" min="1" max="7" value="{{ $horario->dia_semana }}" required></label>
                        <label>Início <input name="inicio_local" value="{{ substr((string) $horario->inicio_local, 0, 5) }}" placeholder="20:00" maxlength="5" required></label>
                        <label>Fim <input name="fim_local" value="{{ substr((string) $horario->fim_local, 0, 5) }}" placeholder="22:00" maxlength="5" required></label>
                        <label>Fuso <input name="fuso" value="{{ $horario->fuso }}" maxlength="64" required></label>
                        <label><input type="checkbox" name="ativo" value="1" @checked($horario->ativo)> ativo</label>
                        <label>Motivo da alteração <input name="motivo" maxlength="500" required></label>
                        <button type="submit">Atualizar horário</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7">Nenhum horário cadastrado.</td></tr>
        @endforelse
        </tbody>
    </table>
    <form method="POST" action="{{ route('admin.agenda.horarios.store') }}">
        @csrf
        <h3>Novo horário recorrente</h3>
        <p><label>Reunião <select name="reuniao_id" required>
            @foreach ($reunioes as $r)<option value="{{ $r->id }}">{{ $r->nome }}</option>@endforeach
        </select></label></p>
        <p><label>Encargo pertinente <select name="encargo_id" required>
            @foreach (\App\Models\Encargo::query()->orderBy('codigo')->get() as $encargo)
                <option value="{{ $encargo->id }}">{{ $encargo->codigo }} — {{ $encargo->nome }}</option>
            @endforeach
        </select></label></p>
        <p><label>Dia (1=seg…7=dom) <input type="number" name="dia_semana" min="1" max="7" required></label></p>
        <p><label>Início <input name="inicio_local" placeholder="20:00" maxlength="5" required></label></p>
        <p><label>Fim <input name="fim_local" placeholder="22:00" maxlength="5" required></label></p>
        <p><label>Fuso IANA <input name="fuso" value="America/Bahia" maxlength="64" required></label></p>
        <button type="submit">Adicionar horário</button>
    </form>

    <h2>Ocorrências recentes</h2>
    @if ($ocorrencias->isEmpty())
        <p>Calendário vazio: nenhuma ocorrência materializada até o momento (indisponibilidade não é exibida como reunião inexistente).</p>
    @else
        <table>
            <thead><tr><th>#</th><th>Reunião / tipo</th><th>Data local</th><th>Instantes UTC</th><th>America/Bahia</th><th>Estado</th><th>Versão</th><th>Cancelar</th></tr></thead>
            <tbody>
            @foreach ($ocorrencias as $ocorrencia)
                <tr>
                    <td>{{ $ocorrencia->id }}</td>
                    <td>{{ $ocorrencia->reuniao?->nome }} · {{ $ocorrencia->tipo?->nome }}</td>
                    <td>{{ $ocorrencia->data_local }} ({{ $ocorrencia->fuso }})</td>
                    <td>{{ $ocorrencia->inicio_utc?->utc()->format('Y-m-d H:i') }} → {{ $ocorrencia->fim_utc?->utc()->format('Y-m-d H:i') }}</td>
                    <td>{{ $ocorrencia->inicio_utc?->timezone('America/Bahia')->format('d/m H:i') }} → {{ $ocorrencia->fim_utc?->timezone('America/Bahia')->format('d/m H:i') }}</td>
                    <td>{{ $ocorrencia->estado }}@if ($ocorrencia->motivo_cancelamento) — {{ $ocorrencia->motivo_cancelamento }}@endif</td>
                    <td>{{ $ocorrencia->versao }}</td>
                    <td>
                        @if ($ocorrencia->estado === 'ativa')
                            <form method="POST" action="{{ route('admin.agenda.ocorrencias.cancelar', $ocorrencia) }}">
                                @csrf
                                <input type="hidden" name="versao" value="{{ $ocorrencia->versao }}">
                                <label>Motivo <input name="motivo" maxlength="500" required></label>
                                <button type="submit">Cancelar ocorrência</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
@endsection
