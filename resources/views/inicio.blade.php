@extends('layouts.base')
@section('title', 'Início — Grupo QuarenteNA')
@section('content')
<section class="hero">
    <p class="subtitulo">{{ $configuracoes['nome_grupo'] ?? 'Grupo QuarenteNA' }}</p>
    <h1>{{ $configuracoes['texto_boas_vindas'] ?? 'Um espaço de acolhimento e partilha' }}</h1>
    <p>{{ $configuracoes['conteudo_na'] ?? 'Informação sobre NA ainda não publicada.' }}</p>
    <p>{{ $configuracoes['historia'] ?? 'História do grupo ainda não publicada.' }}</p>
    <p>Não é necessário criar uma conta para consultar informações públicas. O calendário e o acesso à reunião serão publicados após validação institucional.</p>
</section>

@if (! empty($configuracoes['contato_institucional']))
    <section class="painel">
        <h2>Contato institucional</h2>
        <p>{{ $configuracoes['contato_institucional'] }}</p>
    </section>
@endif

<section class="painel">
    <h2>Referências públicas</h2>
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
@endsection
