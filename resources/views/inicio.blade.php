@extends('layouts.base')
@section('title', 'Início — Grupo QuarenteNA')
@section('content')
<section class="hero">
    <p class="subtitulo">{{ $configuracoes['nome_grupo'] ?? 'Grupo QuarenteNA' }}</p>
    <h1>{{ $configuracoes['texto_boas_vindas'] ?? 'Um espaço de acolhimento e partilha' }}</h1>
    <p>Não é necessário criar conta para consultar a agenda e as informações públicas.</p>
</section>

<section class="painel" aria-labelledby="titulo-agenda">
    <h2 id="titulo-agenda">Agenda confirmada</h2>
    @if ($indisponivel)
        <div role="alert">
            <p>Agenda temporariamente indisponível. O conteúdo institucional local continua disponível.</p>
            <p><a href="{{ route('publico.inicio') }}">Tentar novamente</a></p>
        </div>
    @else
        @if ($contexto === null)
            <p>Nenhuma reunião confirmada nos próximos dias. Consulte novamente mais tarde ou veja as referências públicas abaixo.</p>
            <p><a href="{{ route('publico.inicio') }}">Tentar novamente</a></p>
        @else
            <h3>{{ $contexto_tipo === 'em_andamento' ? 'Horário em andamento' : 'Próxima reunião' }}</h3>
            <p>
                <strong>{{ $contexto['reuniao_nome'] }}</strong> — {{ $contexto['tipo_nome'] }}
                ({{ $contexto['elegibilidade'] }} · {{ $contexto['formato'] }})
            </p>
            <p>{{ $contexto['data_formatada'] }} · {{ $contexto['inicio_local'] }}–{{ $contexto['fim_local'] }} ({{ $contexto['fuso'] }})</p>
            <p><small>O horário previsto não comprova que a sala Zoom está aberta.</small></p>

            @if (! empty($contexto['zoom_url']))
                <p>
                    <a class="botao-cta" href="{{ $contexto['zoom_url'] }}" rel="noopener noreferrer">Entrar na reunião (Zoom)</a>
                </p>
                @if (! empty($contexto['zoom_id']))
                    <p>ID público da reunião: {{ $contexto['zoom_id'] }}</p>
                @endif
                @if (! empty($contexto['orientacao']))
                    <p>Orientação de entrada: {{ $contexto['orientacao'] }}</p>
                @endif
            @else
                <p><strong>Link de entrada ainda não publicado.</strong> Tente novamente mais tarde; o próximo horário confirmado está listado abaixo.</p>
                @if (! empty($contexto['zoom_id']))
                    <p>ID público da reunião: {{ $contexto['zoom_id'] }} — use o aplicativo Zoom e informe o ID.</p>
                @endif
                @if (! empty($contexto['orientacao']))
                    <p>Orientação de entrada: {{ $contexto['orientacao'] }}</p>
                @endif
            @endif
        @endif

        <h3>Semana</h3>
        @if (empty($dias))
            <p>Agenda semanal vazia: nenhuma ocorrência confirmada aparece neste momento.</p>
        @else
            <ul>
                @foreach ($dias as $dia)
                    <li>
                        <strong>{{ $dia['rotulo'] }} {{ \Carbon\CarbonImmutable::parse($dia['data_local'])->format('d/m') }}</strong>
                        <ul>
                            @foreach ($dia['itens'] as $item)
                                <li>{{ $item['inicio_local'] }}–{{ $item['fim_local'] }} ({{ $item['fuso'] }}) · {{ $item['reuniao_nome'] }} · {{ $item['tipo_nome'] }} ({{ $item['elegibilidade'] }} · {{ $item['formato'] }})</li>
                            @endforeach
                        </ul>
                    </li>
                @endforeach
            </ul>
        @endif
    @endif
</section>

<section class="painel" aria-labelledby="titulo-na">
    <h2 id="titulo-na">Sobre o NA</h2>
    @if (! empty($configuracoes['conteudo_na']))
        <p>{{ $configuracoes['conteudo_na'] }}</p>
    @else
        <p>Informação sobre NA ainda não publicada.</p>
    @endif
</section>

<section class="painel" aria-labelledby="titulo-historia">
    <h2 id="titulo-historia">História do grupo</h2>
    @if (! empty($configuracoes['historia']))
        <p>{{ $configuracoes['historia'] }}</p>
    @else
        <p>História do grupo ainda não publicada.</p>
    @endif
</section>

<section class="painel" aria-labelledby="titulo-apoio">
    <h2 id="titulo-apoio">Apoio</h2>
    <p>Se você precisa de ajuda com drogas ou quer conversar, procure uma reunião de NA ou ligue para a linha de ajuda oficial. Reuniões são gratuitas e não pedem cadastro.</p>
    @if (! empty($configuracoes['contato_institucional']))
        <p>Contato institucional: {{ $configuracoes['contato_institucional'] }}</p>
    @endif
    @if ($referencias->isEmpty())
        <p>Nenhuma referência pública publicada até o momento.</p>
    @else
        <ul>
            @foreach ($referencias as $referencia)
                <li><a href="{{ $referencia->url }}" rel="noopener noreferrer">{{ $referencia->rotulo }}</a></li>
            @endforeach
        </ul>
    @endif
</section>

<section class="painel" aria-labelledby="titulo-privacidade">
    <h2 id="titulo-privacidade">Privacidade</h2>
    <p>Esta página exibe somente informações institucionais públicas; não usa rastreamento, JavaScript de terceiros nem exige login. Dados de pessoas em serviço e dados internos ficam restritos à área administrativa.</p>
    <p>Acesso secundário: <a href="{{ url('/admin') }}" rel="nofollow">área administrativa</a> (exige login pessoal).</p>
</section>
@endsection
