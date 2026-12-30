<?php

namespace App\Providers;

use App\Models\Inicializacao;
use App\Models\Pessoa;
use App\Policies\InicializacaoPolicy;
use App\Policies\PessoaPolicy;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bindings de domínio serão acrescentados conforme as Stories.
    }

    public function boot(): void
    {
        // Configuração já carregada; o bootstrap do console precede esse ponto.
        TrustProxies::at(config('app.trusted_proxies', []));
        // Sem permissões globais implícitas: política explícita do procedimento inaugural.
        Gate::policy(Inicializacao::class, InicializacaoPolicy::class);
        Gate::policy(Pessoa::class, PessoaPolicy::class);
    }
}
