<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\ConsultarTrilha;
use App\Funcionalidades\Identidade\ElevarSessao;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Auditoria;
use App\Models\SessaoElevada;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class ConsultarTrilhaController extends Controller
{
    public function __construct(
        private readonly ConsultarTrilha $consultarTrilha,
        private readonly RegistrarAuditoria $auditoria,
        private readonly ElevarSessao $elevarSessao,
    ) {}

    public function index(Request $request): View
    {
        $elevacao = $this->elevacaoAtual($request);
        if ($elevacao === null) {
            $this->autorizar($request, 'viewAny', Auditoria::class);
        }
        $perfil = $elevacao instanceof SessaoElevada ? 'integral' : 'institucional';
        $desconhecidos = array_diff(array_keys($request->query()), ConsultarTrilha::FILTROS_PERMITIDOS);
        if ($desconhecidos !== []) {
            abort(400, 'Parâmetro de consulta desconhecido.');
        }
        $filtros = $request->validate([
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d'],
            'usuario_id' => ['nullable', 'integer', 'min:1'],
            'origem' => ['nullable', 'string', 'max:60'],
            'entidade' => ['nullable', 'string', 'max:60'],
            'acao' => ['nullable', 'string', 'max:120'],
            'correlacao_id' => ['nullable', 'string', 'max:36'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return view('admin.trilha.index', [
            'eventos' => $this->consultarTrilha->filtrar($filtros, 25, $perfil),
            'filtros' => $filtros,
            'acoes' => $this->consultarTrilha->acoesDisponiveis($perfil),
            'modoElevado' => $elevacao !== null,
        ]);
    }

    public function show(Request $request, int $auditoria): View
    {
        $elevacao = $this->elevacaoAtual($request);
        // Autorizar antes de buscar: não revela existência/ausência de IDs a quem não tem consulta institucional.
        if ($elevacao === null) {
            $this->autorizar($request, 'viewAny', Auditoria::class);
        }
        $registro = Auditoria::query()->findOrFail($auditoria);
        if ($elevacao === null) {
            $this->autorizar($request, 'view', $registro);
        }
        $perfil = $elevacao instanceof SessaoElevada ? 'integral' : 'institucional';
        $evento = $this->consultarTrilha->detalhar((int) $registro->getKey(), $this->ator($request), $perfil, $elevacao?->getKey());

        return view('admin.trilha.show', ['evento' => $evento]);
    }

    private function elevacaoAtual(Request $request): ?SessaoElevada
    {
        $usuario = $request->user();

        return $usuario instanceof Usuario ? $this->elevarSessao->contextoElevado($usuario, (string) $request->session()->get('elevacao_token', '')) : null;
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    private function autorizar(Request $request, string $acao, mixed $alvo): void
    {
        try {
            Gate::forUser($this->ator($request))->authorize($acao, $alvo);
        } catch (AuthorizationException $e) {
            $this->registrarNegacao($request->user());
            throw $e;
        }
    }

    private function registrarNegacao(?Usuario $usuario): void
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => $usuario instanceof Usuario ? $usuario->getKey() : null,
                'ator_tipo' => $usuario instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'auditoria',
                'acao' => 'auditoria.acesso.negado',
                'entidade' => 'auditorias',
            ]);
        } catch (Throwable) {
            // A negativa não depende da trilha.
        }
    }
}
