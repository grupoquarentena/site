<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Integracoes\ValidarIntegracao;
use App\Models\Integracao;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class IntegracaoController extends Controller
{
    public function __construct(
        private readonly ValidarIntegracao $servico,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function index(Request $request): Response
    {
        $this->autorizar($request, 'viewAny');
        try {
            $this->auditoria->registrar([
                'usuario_id' => $request->user() instanceof Usuario ? $request->user()->getKey() : null,
                'ator_tipo' => $request->user() instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'integracao.listada',
                'entidade' => 'integracoes',
            ]);
        } catch (Throwable) {
            abort(503, 'Não foi possível registrar a leitura administrativa.');
        }

        return response()->view('admin.integracoes', [
            'integracoes' => $this->servico->listar(),
            'hosts' => config('comunicacao.integracoes.hosts_permitidos', []),
            'privados' => config('comunicacao.integracoes.servicos_privados_autorizados', []),
            'verify_path' => (string) config('comunicacao.integracoes.verify_path', '/instance/fetchInstances'),
        ])->header('Cache-Control', 'no-store, max-age=0')->header('Pragma', 'no-cache');
    }

    public function executar(Request $request, string $acao): RedirectResponse
    {
        $acoes = [
            'salvar' => 'configurar',
            'rotacionar' => 'rotacionar',
            'testar' => 'testar',
        ];
        if (! isset($acoes[$acao])) {
            abort(404);
        }
        $this->autorizar($request, $acoes[$acao]);

        try {
            if ($acao === 'salvar') {
                return $this->salvar($request);
            }
            if ($acao === 'rotacionar') {
                return $this->rotacionar($request);
            }

            return $this->testar($request);
        } catch (AuthorizationException $e) {
            try {
                $this->registrarNegacao($request->user(), 'revalidacao:'.$acao);
            } catch (Throwable) {
                abort(503, 'Não foi possível registrar a negativa de acesso.');
            }
            throw $e;
        }
    }

    private function salvar(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'chave' => ['required', 'string', 'max:60'],
            'endpoint' => ['nullable', 'string', 'max:500'],
            'versao_api' => ['nullable', 'string', 'max:20'],
            'webhook_url' => ['nullable', 'string', 'max:500'],
            'ativo' => ['nullable', 'boolean'],
            'revisao' => ['required', 'integer', 'min:0'],
            'timeout_segundos' => ['nullable', 'integer', 'min:1', 'max:30'],
            'max_tentativas' => ['nullable', 'integer', 'min:0', 'max:5'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
            'editavel_por' => ['prohibited'],
            'escopo' => ['prohibited'],
            'modificado_por' => ['prohibited'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->only(['chave', 'versao_api', 'ativo', 'revisao', 'timeout_segundos', 'max_tentativas']));
        }
        $dados = $validator->validated();
        try {
            $integracao = $this->servico->salvar(
                (string) $dados['chave'],
                [
                    'endpoint' => $dados['endpoint'] ?? null,
                    'versao_api' => $dados['versao_api'] ?? 'v1',
                    'webhook_url' => $dados['webhook_url'] ?? null,
                    'ativo' => (bool) ($dados['ativo'] ?? false),
                    'parametros' => [
                        'timeout_segundos' => $dados['timeout_segundos'] ?? null,
                        'max_tentativas' => $dados['max_tentativas'] ?? null,
                    ],
                ],
                (int) $dados['revisao'],
                $this->ator($request),
            );
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            $textoErro = mb_strtolower($e->getMessage());
            $campo = str_contains($textoErro, 'endpoint')
                || str_contains($textoErro, 'host')
                || str_contains($textoErro, 'https')
                || str_contains($textoErro, 'porta')
                || str_contains($textoErro, 'destino')
                || str_contains($textoErro, 'loopback')
                || str_contains($textoErro, 'privado')
                || str_contains($textoErro, 'resolv')
                || str_contains($textoErro, 'url')
                ? 'endpoint' : 'revisao';

            return back()->withErrors([$campo => $e->getMessage()])->withInput($request->only(['chave', 'versao_api', 'ativo', 'revisao', 'timeout_segundos', 'max_tentativas']));
        }

        return redirect()->route('admin.integracoes.index')
            ->with('status', 'Integração '.$integracao->chave.' salva na revisão '.$integracao->revisao.'; segredo não é exibido nem copiado para a trilha.');
    }

    private function rotacionar(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'integracao_id' => ['required', 'integer', 'min:1'],
            'segredo' => ['required', 'string', 'max:500'],
            'revisao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
            'editavel_por' => ['prohibited'],
            'escopo' => ['prohibited'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->only(['integracao_id', 'revisao']));
        }
        $dados = $validator->validated();
        try {
            $credencial = $this->servico->rotacionar(
                (int) $dados['integracao_id'],
                (string) $dados['segredo'],
                (int) $dados['revisao'],
                $this->ator($request),
            );
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withErrors(['segredo' => $e->getMessage()])->withInput($request->only(['integracao_id', 'revisao']));
        }

        return redirect()->route('admin.integracoes.index')
            ->with('status', 'Nova credencial versão '.$credencial->versao.' registrada cifrada. Execute o teste técnico para confirmá-la; a versão anterior confirmada permanece íntegra.');
    }

    private function testar(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'integracao_id' => ['required', 'integer', 'min:1'],
            'credencial_versao' => ['nullable', 'integer', 'min:1'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }
        $dados = $validator->validated();
        try {
            $resultado = $this->servico->testar(
                (int) $dados['integracao_id'],
                isset($dados['credencial_versao']) ? (int) $dados['credencial_versao'] : null,
                $this->ator($request),
            );
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withErrors(['integracao' => $e->getMessage()]);
        }

        return redirect()->route('admin.integracoes.index')->with(
            'status',
            'Teste técnico (credencial versão '.$resultado['credencial_versao'].'): '.$resultado['estado'].' — '.$resultado['mensagem']
        );
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    private function autorizar(Request $request, string $acao): void
    {
        try {
            Gate::forUser($this->ator($request))->authorize($acao, Integracao::class);
        } catch (AuthorizationException $e) {
            try {
                $this->registrarNegacao($request->user(), $acao);
            } catch (Throwable) {
                abort(503, 'Não foi possível registrar a negativa de acesso.');
            }
            throw $e;
        }
    }

    private function registrarNegacao(?Usuario $usuario, string $acao): void
    {
        $this->auditoria->registrar([
            'usuario_id' => $usuario instanceof Usuario ? $usuario->getKey() : null,
            'ator_tipo' => $usuario instanceof Usuario ? 'usuario' : 'sistema',
            'correlacao_id' => (string) Str::uuid(),
            'origem' => 'web',
            'modulo' => 'comunicacao',
            'acao' => 'integracao.acesso.negado',
            'justificativa' => 'Ação: '.$acao,
            'entidade' => 'integracoes',
        ]);
    }
}
