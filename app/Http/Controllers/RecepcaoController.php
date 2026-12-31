<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Comunicacao\ReceberSolicitacao;
use App\Funcionalidades\Comunicacao\RecepcaoIndisponivelException;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class RecepcaoController extends Controller
{
    public function __construct(
        private readonly ReceberSolicitacao $recepcao,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function form(Request $request): Response
    {
        $contexto = $this->contextoVisitante($request);
        $estado = $this->recepcao->estadoHabilitacao();

        return $this->semCache(response()->view('fale-conosco', [
            'habilitada' => $estado['habilitada'],
            'pendente' => ! $estado['habilitavel'],
            'chaveSubmissao' => $this->chaveSubmissao($request),
            'categorias' => (array) config('recepcao.categorias', []),
            'limites' => (array) config('recepcao.limites', []),
            'recibo' => null,
            'contexto' => $contexto,
        ]));
    }

    public function store(Request $request): Response|RedirectResponse
    {
        $estado = $this->recepcao->estadoHabilitacao();
        if (! $estado['habilitada']) {
            return $this->semCache(response()->view('fale-conosco', $this->dadosForm($request, null) + [
                'habilitada' => false,
                'pendente' => ! $estado['habilitavel'],
            ], 503));
        }

        $max = max(1, (int) config('recepcao.rate_limit_por_minuto', 5));
        $chaveLimite = 'recepcao:'.($request->ip() ?? 'sem-ip');
        if (RateLimiter::tooManyAttempts($chaveLimite, $max)) {
            return $this->semCache(response()->view('fale-conosco', $this->dadosForm($request, null) + [
                'habilitada' => true,
                'pendente' => false,
                'errosRate' => 'Muitas tentativas em pouco tempo. Aguarde um minuto e tente novamente.',
            ], 429));
        }
        RateLimiter::hit($chaveLimite, 60);

        // Validação sem persistir texto livre no input antigo da sessão (flash).
        $limites = (array) config('recepcao.limites', ['assunto' => 120, 'relato' => 4000, 'contato' => 200]);
        $categorias = (array) config('recepcao.categorias', []);
        $validador = Validator::make($request->all(), [
            'categoria' => ['required', 'string', 'in:'.implode(',', $categorias)],
            'assunto' => ['nullable', 'string', 'max:'.(int) ($limites['assunto'] ?? 120)],
            'relato' => ['required', 'string', 'max:'.(int) ($limites['relato'] ?? 4000)],
            'contato' => ['nullable', 'string', 'max:'.(int) ($limites['contato'] ?? 200)],
            'chave_submissao' => ['required', 'string', 'regex:/^[A-Za-z0-9_\-]{16,64}$/'],
            'alvo_tipo' => ['prohibited'],
            'alvo_id' => ['prohibited'],
            'tipo_alvo' => ['prohibited'],
            'nome_alvo' => ['prohibited'],
            'kit' => ['prohibited'],
            'kit_id' => ['prohibited'],
            'kit_endereco' => ['prohibited'],
        ]);
        if ($validador->fails()) {
            return redirect()->route('publico.faleconosco')
                ->withErrors($validador)
                ->withInput($request->only(['categoria', 'chave_submissao']));
        }
        $dados = $validador->validated();

        try {
            $resultado = $this->recepcao->receber(
                [
                    'categoria' => $dados['categoria'],
                    'assunto' => $dados['assunto'] ?? null,
                    'relato' => $dados['relato'],
                    'contato' => $dados['contato'] ?? null,
                ],
                $this->contextoVisitante($request),
                $dados['chave_submissao'],
                $request->ip(),
                $request->userAgent(),
            );
        } catch (RecepcaoIndisponivelException) {
            return $this->semCache(response()->view('fale-conosco', $this->dadosForm($request, null) + [
                'habilitada' => false,
                'pendente' => ! $estado['habilitavel'],
            ], 503));
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            $campo = str_contains(mb_strtolower($e->getMessage()), 'contato') ? 'contato' : 'relato';

            return redirect()->route('publico.faleconosco')
                ->withErrors([$campo => $e->getMessage()])
                ->withInput($request->only(['categoria', 'chave_submissao']));
        }

        // Nova chave para a próxima solicitação; o reenvio do POST original com a chave antiga continua idempotente.
        $proximaChave = (string) Str::uuid();
        $request->session()->put('recepcao_chave_submissao', $proximaChave);

        // Confirmação somente após commit: o protocolo exibido é o persistido (reutilizado em reenvio idêntico).
        return $this->semCache(response()->view('fale-conosco', array_merge($this->dadosForm($request, $resultado['protocolo']), [
            'chaveSubmissao' => $proximaChave,
            'habilitada' => true,
            'pendente' => false,
            'recibo' => ['protocolo' => $resultado['protocolo'], 'reutilizada' => $resultado['reutilizada']],
        ]), 200));
    }

    public function adminIndex(Request $request): View
    {
        $this->autorizarAdmin($request, 'recepcao.ver');
        $estado = $this->recepcao->estadoHabilitacao();

        return view('admin.recepcao', [
            'habilitada' => $estado['habilitada'],
            'habilitavel' => $estado['habilitavel'],
            'versao' => $estado['versao'],
            'pendentes' => $this->recepcao->pendentesSanitizadas(),
        ]);
    }

    public function adminUpdate(Request $request): RedirectResponse
    {
        $this->autorizarAdmin($request, 'recepcao.controlar');
        $dados = $request->validate([
            'habilitada' => ['required', 'in:0,1'],
            'versao' => ['required', 'integer', 'min:0'],
            'motivo' => ['required', 'string', 'max:500'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        try {
            $this->recepcao->definirHabilitacao($dados['habilitada'] === '1', (int) $dados['versao'], $dados['motivo'], $this->ator($request));
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withErrors(['recepcao' => $e->getMessage()]);
        }

        return redirect()->route('admin.recepcao.index')->with('status', 'Habilitação da recepção atualizada com trilha.');
    }

    private function semCache(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }

    /** @return array<string, mixed> */
    private function dadosForm(Request $request, ?string $protocolo): array
    {
        return [
            'chaveSubmissao' => $request->input('chave_submissao') !== null ? (string) $request->input('chave_submissao') : $this->chaveSubmissao($request),
            'categorias' => (array) config('recepcao.categorias', []),
            'limites' => (array) config('recepcao.limites', []),
            'recibo' => $protocolo !== null ? ['protocolo' => $protocolo, 'reutilizada' => false] : null,
            'contexto' => $this->contextoVisitante($request),
        ];
    }

    private function contextoVisitante(Request $request): string
    {
        $token = (string) $request->session()->get('recepcao_contexto', '');
        if (preg_match('/^[A-Za-z0-9_\-]{16,64}$/', $token) !== 1) {
            $token = (string) Str::uuid();
            $request->session()->put('recepcao_contexto', $token);
        }

        return $token;
    }

    private function chaveSubmissao(Request $request): string
    {
        $chave = (string) $request->session()->get('recepcao_chave_submissao', '');
        if (preg_match('/^[A-Za-z0-9_\-]{16,64}$/', $chave) !== 1) {
            $chave = (string) Str::uuid();
            $request->session()->put('recepcao_chave_submissao', $chave);
        }

        return $chave;
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    private function autorizarAdmin(Request $request, string $habilidade): void
    {
        try {
            Gate::forUser($this->ator($request))->authorize($habilidade);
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
                'modulo' => 'recepcao',
                'acao' => 'recepcao.acesso.negado',
                'entidade' => 'solicitacoes_atendimento',
            ]);
        } catch (Throwable) {
            // negativa não depende da trilha
        }
    }
}
