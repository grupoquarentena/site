<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ContextoElevacao;
use App\Funcionalidades\Identidade\CustodiaIndisponivelException;
use App\Funcionalidades\Identidade\ElevarSessao;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Custodia;
use App\Models\SessaoElevada;
use App\Models\Usuario;
use App\Policies\SessaoElevadaPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class ElevarSessaoController extends Controller
{
    public function __construct(
        private readonly ElevarSessao $servico,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function index(Request $request): View
    {
        $ator = $this->ator($request);
        $this->autorizar($request, 'viewAny', SessaoElevada::class);
        $elevacao = $this->servico->contextoElevado($ator, (string) $request->session()->get('elevacao_token', ''));
        $custodia = Custodia::query()->where('usuario_id', $ator->getKey())->where('estado', 'ativa')->first();
        try {
            $d7 = $this->servico->exigirD7Elevacao();
            $d7Pendente = null;
        } catch (CustodiaIndisponivelException $e) {
            $d7 = null;
            $d7Pendente = $e->getMessage();
        }

        $podeVerTodas = $ator->ativo && $this->podeAdministrar($ator);
        $ativas = SessaoElevada::query()
            ->with('usuario.pessoa')
            ->whereNull('encerrado_em')
            ->when(! $podeVerTodas, fn ($q) => $q->where('usuario_id', $ator->getKey()))
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('admin.contingencia.index', [
            'elevacao' => $elevacao,
            'ativas' => $ativas,
            'podeVerTodas' => $podeVerTodas,
            'podeElevar' => Gate::forUser($ator)->allows('create', SessaoElevada::class),
            'custodia' => $custodia,
            'd7' => $d7,
            'd7Pendente' => $d7Pendente,
            'elegivel' => $this->servico->elegivel($ator),
        ]);
    }

    public function elevar(Request $request): RedirectResponse
    {
        $this->autorizar($request, 'create', SessaoElevada::class);
        // Validação sem persistir segredo/fator no input antigo da sessão (flash).
        $validador = Validator::make($request->all(), [
            'segredo_institucional' => ['required', 'string', 'max:200'],
            'fator_mfa' => ['required', 'string', 'max:200'],
            'justificativa' => ['required', 'string', 'max:500'],
            'confirmo_identidade' => ['required', 'in:1,on'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);
        if ($validador->fails()) {
            return back()->withErrors($validador)->withInput($request->except(['segredo_institucional', 'fator_mfa']));
        }
        $dados = $validador->validated();

        // Renova o ID da sessão antes de vincular a elevação (proteção contra fixação) e cria token
        // aleatório da sessão resultante: só este contexto pessoal resolve a elevação (nunca por usuario_id).
        $request->session()->regenerate();
        $novaSessao = (string) Str::uuid();
        $request->session()->put('elevacao_token', $novaSessao);

        try {
            $elevacao = $this->servico->elevar(
                $this->ator($request),
                $novaSessao,
                $dados['segredo_institucional'],
                $dados['fator_mfa'],
                $dados['justificativa'],
                $request->boolean('confirmo_identidade'),
            );
        } catch (CustodiaIndisponivelException $e) {
            return back()->withErrors(['segredo_institucional' => $e->getMessage()]);
        } catch (AuthorizationException) {
            $this->registrarNegacao($request);
            throw new AuthorizationException('Elevação negada.');
        } catch (\InvalidArgumentException $e) {
            $texto = mb_strtolower($e->getMessage());
            $chave = match (true) {
                str_contains($texto, 'segredo') || str_contains($texto, 'limite') => 'segredo_institucional',
                str_contains($texto, 'mfa') || str_contains($texto, 'fator') => 'fator_mfa',
                str_contains($texto, 'justificativa') => 'justificativa',
                str_contains($texto, 'identidade') => 'confirmo_identidade',
                default => 'segredo_institucional',
            };

            return back()->withErrors([$chave => $e->getMessage()]);
        }

        $expira = $elevacao->getAttribute('expira_em');
        $expiraLocal = $expira instanceof \DateTimeInterface ? CarbonImmutable::instance($expira)->timezone('America/Bahia')->format('d/m/Y H:i') : '';

        return redirect()->route('admin.contingencia.index')->with(
            'status',
            'Sessão elevada (ID #'.$elevacao->getKey().') até '.$expiraLocal.' (America/Bahia). Poder integral excepcional vinculado apenas a esta sessão.'
        );
    }

    public function sair(Request $request): RedirectResponse
    {
        $ator = $this->ator($request);
        $token = (string) $request->session()->get('elevacao_token', '');
        if ($token !== '') {
            $this->servico->sair($ator, $token);
        }
        $request->session()->forget('elevacao_token');
        app(ContextoElevacao::class)->limpar();
        $request->session()->regenerate();

        return redirect()->route('admin.contingencia.index')->with('status', 'Elevação encerrada; login pessoal preservado.');
    }

    public function revogar(Request $request, int $elevacao): RedirectResponse
    {
        $modelo = SessaoElevada::query()->findOrFail($elevacao);
        $this->autorizar($request, 'update', $modelo);
        $dados = $request->validate([
            'motivo' => ['required', 'string', 'max:500'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $this->servico->revogar((int) $modelo->getKey(), $this->ator($request), $dados['motivo']);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['motivo' => $e->getMessage()]);
        }

        return redirect()->route('admin.contingencia.index')->with('status', 'Elevação revogada; autoridade removida imediatamente na próxima operação.');
    }

    private function podeAdministrar(Usuario $ator): bool
    {
        return (new SessaoElevadaPolicy(app(Capacidades::class)))
            ->update($ator, new SessaoElevada(['usuario_id' => -1]));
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
            $this->registrarNegacao($request);
            throw $e;
        }
    }

    private function registrarNegacao(Request $request): void
    {
        try {
            $usuario = $request->user();
            $this->auditoria->registrar([
                'usuario_id' => $usuario instanceof Usuario ? $usuario->getKey() : null,
                'ator_tipo' => $usuario instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'contingencia',
                'acao' => 'elevacao.acesso.negado',
                'entidade' => 'sessoes_elevadas',
            ]);
        } catch (Throwable) {
            // A negativa não depende da trilha.
        }
    }
}
