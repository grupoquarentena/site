<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\ConfirmacaoPerdaNecessariaException;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\ContaConflitanteException;
use App\Funcionalidades\Identidade\ContaIndisponivelException;
use App\Funcionalidades\Identidade\GerirConta;
use App\Funcionalidades\Identidade\InativacaoSemMotivoException;
use App\Funcionalidades\Identidade\ManterPessoa;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class GerirContaController extends Controller
{
    public function __construct(
        private readonly GerirConta $gerirConta,
        private readonly ManterPessoa $manterPessoa,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function index(Request $request): View
    {
        $this->autorizar('viewAny', Usuario::class);
        $termo = trim((string) $request->query('q', ''));
        $pessoas = $termo === '' ? collect() : $this->manterPessoa->buscar($termo, 50)->load('usuario');
        $criarPessoa = null;
        $criarId = $request->query('criar');
        if (is_string($criarId) && ctype_digit($criarId)) {
            $candidata = Pessoa::query()->find((int) $criarId);
            if ($candidata instanceof Pessoa && $candidata->ativo && $candidata->usuario === null) {
                $criarPessoa = $candidata;
            }
        }

        return view('admin.contas.index', [
            'termo' => $termo,
            'pessoas' => $pessoas,
            'criarPessoa' => $criarPessoa,
            'contasHabilitadas' => (bool) config('identidade.contas_habilitadas', false),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->autorizar('create', Usuario::class);
        if (! config('identidade.contas_habilitadas', false)) {
            abort(503, 'Criação de conta indisponível até a decisão institucional D3 (entrega e ativação de credenciais).');
        }
        $dados = $request->validate([
            'pessoa_id' => ['required', 'integer', 'min:1', 'exists:pessoas,id'],
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'notas' => ['prohibited'],
            'poderes' => ['prohibited'],
            'papel' => ['prohibited'],
        ]);

        try {
            $conta = $this->gerirConta->criar((int) $dados['pessoa_id'], $dados['email'], $dados['password'], $this->ator($request));
        } catch (ContaIndisponivelException $e) {
            abort(503, $e->getMessage());
        } catch (ContaConflitanteException|\InvalidArgumentException $e) {
            $chave = str_contains(mb_strtolower($e->getMessage()), 'senha') ? 'password' : 'email';

            return back()->withInput($request->except('password', 'password_confirmation'))->withErrors([$chave => $e->getMessage()]);
        }

        return redirect()->route('admin.contas.index', ['q' => $conta->pessoa->nome_exibicao ?? ''])->with('status', 'Conta pessoal criada sem poderes implícitos.');
    }

    public function alterarAtividade(Request $request, Usuario $usuario): RedirectResponse
    {
        $this->autorizar('alterarAtividade', $usuario);
        $dados = $request->validate([
            'ativo' => ['required', 'boolean'],
            'revisao' => ['required', 'integer', 'min:1'],
            'motivo' => ['nullable', 'string', 'max:500'],
            'confirmo_perda' => ['nullable', 'boolean'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $this->gerirConta->alterarAtividade(
                $usuario->getKey(),
                (bool) $dados['ativo'],
                (int) $dados['revisao'],
                $dados['motivo'] ?? null,
                $this->ator($request),
                $request->boolean('confirmo_perda'),
            );
        } catch (ConflitoRevisaoException|InativacaoSemMotivoException|ConfirmacaoPerdaNecessariaException|\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['revisao' => $e->getMessage()]);
        }

        return redirect()->route('admin.contas.index')->with('status', 'Atividade da conta atualizada.');
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    /** @param  class-string|object  $alvo */
    private function autorizar(string $acao, string|object $alvo): void
    {
        $usuario = auth()->user();
        try {
            Gate::forUser($usuario)->authorize($acao, $alvo);
        } catch (AuthorizationException $e) {
            $this->registrarNegacao($usuario, $acao);
            throw $e;
        }
    }

    private function registrarNegacao(?Usuario $usuario, string $acao): void
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => $usuario instanceof Usuario ? $usuario->getKey() : null,
                'ator_tipo' => $usuario instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'identidade',
                'acao' => 'conta.acesso.negado',
                'entidade' => 'usuarios',
                'justificativa' => 'Ação: '.$acao,
            ]);
        } catch (Throwable) {
            // A negativa não depende da trilha.
        }
    }
}
