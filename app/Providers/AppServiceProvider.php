<?php

namespace App\Providers;

use App\Funcionalidades\Identidade\ContextoElevacao;
use App\Models\Auditoria;
use App\Models\Configuracao;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\EscalaReuniao;
use App\Models\Inicializacao;
use App\Models\OcorrenciaReuniao;
use App\Models\PermissaoUsuario;
use App\Models\Pessoa;
use App\Models\SessaoElevada;
use App\Models\Usuario;
use App\Policies\AgendaPolicy;
use App\Policies\AuditoriaPolicy;
use App\Policies\ConfiguracaoPolicy;
use App\Policies\CustodiaPolicy;
use App\Policies\DelegacaoPolicy;
use App\Policies\DesignacaoServicoPolicy;
use App\Policies\EncargoPolicy;
use App\Policies\EncerramentoPolicy;
use App\Policies\EscalaReuniaoPolicy;
use App\Policies\InicializacaoPolicy;
use App\Policies\ManutencaoPolicy;
use App\Policies\PessoaPolicy;
use App\Policies\RecepcaoPolicy;
use App\Policies\RecuperacaoPolicy;
use App\Policies\SessaoElevadaPolicy;
use App\Policies\UsuarioPolicy;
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
        Gate::policy(Usuario::class, UsuarioPolicy::class);
        Gate::define('redefinir-senha', [RecuperacaoPolicy::class, 'redefinir']);
        Gate::policy(Encargo::class, EncargoPolicy::class);
        Gate::policy(DesignacaoServico::class, DesignacaoServicoPolicy::class);
        Gate::policy(PermissaoUsuario::class, DelegacaoPolicy::class);
        Gate::policy(Auditoria::class, AuditoriaPolicy::class);
        Gate::policy(Configuracao::class, ConfiguracaoPolicy::class);
        Gate::policy(SessaoElevada::class, SessaoElevadaPolicy::class);
        $this->app->singleton(ContextoElevacao::class);
        Gate::define('agenda.viewAny', fn (Usuario $usuario): bool => app(AgendaPolicy::class)->viewAny($usuario));
        Gate::define('agenda.manage', fn (Usuario $usuario): bool => app(AgendaPolicy::class)->manage($usuario));
        Gate::policy(EscalaReuniao::class, EscalaReuniaoPolicy::class);
        Gate::define('escala.viewAny', fn (Usuario $usuario): bool => app(EscalaReuniaoPolicy::class)->viewAny($usuario));
        Gate::define('escala.substituir', fn (Usuario $usuario): bool => app(EscalaReuniaoPolicy::class)->substituir($usuario));
        Gate::define('escala.viewOcorrencia', fn (Usuario $usuario, OcorrenciaReuniao $ocorrencia): bool => app(EscalaReuniaoPolicy::class)->viewOcorrencia($usuario, $ocorrencia));
        Gate::define('escala.alternar', fn (Usuario $usuario, OcorrenciaReuniao $ocorrencia): bool => app(EscalaReuniaoPolicy::class)->alternar($usuario, $ocorrencia));
        Gate::define('recepcao.ver', fn (Usuario $usuario): bool => app(RecepcaoPolicy::class)->ver($usuario));
        Gate::define('recepcao.controlar', fn (Usuario $usuario): bool => app(RecepcaoPolicy::class)->controlar($usuario));
        Gate::define('encerrar-mandato', [EncerramentoPolicy::class, 'encerrar']);
        Gate::define('manutencao', [ManutencaoPolicy::class, 'gerenciar']);
        Gate::define('custodia', [CustodiaPolicy::class, 'atuar']);
    }
}
