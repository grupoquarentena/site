<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <title>@yield('title', 'Grupo QuarenteNA')</title>
    <link rel="stylesheet" href="{{ asset('css/site.css') }}">
    <meta name="theme-color" content="#0b192a">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="48x48" href="{{ asset('favicon-48x48.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Grupo QuarenteNA">
    <meta property="og:title" content="@yield('title', 'Grupo QuarenteNA')">
    <meta property="og:image" content="{{ asset('img/og-image.png') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:url" content="{{ url()->current() }}">
</head>
<body>
    <a class="pular" href="#conteudo">Ir para o conteúdo</a>
    <header><div class="container topo"><a class="marca" href="{{ route('publico.inicio') }}"><img src="{{ asset('img/logo.svg') }}" alt="Grupo QuarenteNA" width="120" height="96"></a><nav aria-label="Navegação"><a href="{{ route('publico.inicio') }}">Início</a>@auth <a href="{{ route('admin.inicio') }}">Minha área</a>@else <a href="{{ route('entrar.form') }}">Entrar</a>@endauth</nav></div></header>
    @auth
        @php
            try { $__elev = app(\App\Funcionalidades\Identidade\ElevarSessao::class)->contextoElevado(auth()->user(), (string) session()->get('elevacao_token', '')); } catch (\Throwable) { $__elev = null; }
        @endphp
        @if ($__elev)
            <div role="status" style="background:#7a1f1f;color:#fff;padding:.6rem 1rem;display:flex;gap:1rem;flex-wrap:wrap;align-items:center">
                <strong>MODO ELEVADO #{{ $__elev->id }}</strong>
                <span>Poderes integrais excepcionais · {{ auth()->user()?->pessoa?->nome_exibicao }}</span>
                <span>Motivo: {{ $__elev->justificativa }}</span>
                <span>Expira em {{ $__elev->expira_em?->timezone('America/Bahia')->format('d/m/Y H:i') }} (America/Bahia)</span>
                <form method="POST" action="{{ route('admin.contingencia.sair') }}">@csrf<button type="submit">Sair da elevação</button></form>
            </div>
        @endif
    @endauth
    <main id="conteudo" class="container">@yield('content')</main>
    <footer class="container"><p><img class="marca-rodape" src="{{ asset('img/logo.svg') }}" alt="" width="80" height="64"> Grupo QuarenteNA — acolhimento, serviço e anonimato.</p></footer>
</body>
</html>
