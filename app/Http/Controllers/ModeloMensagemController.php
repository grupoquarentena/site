<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Comunicacao\VersionarModelo;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\ModeloMensagem;
use App\Models\Usuario;
use App\Models\VersaoModelo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class ModeloMensagemController extends Controller
{
    public function __construct(
        private readonly VersionarModelo $servico,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function index(Request $request): Response
    {
        $this->autorizar($request, 'viewAny');

        return response()->view('admin.modelos', [
            'modelos' => $this->servico->listarSanitizado(),
            'previa' => session('previa'),
            'previaAprovacao' => session('previa_aprovacao'),
        ])->header('Cache-Control', 'no-store, max-age=0')->header('Pragma', 'no-cache');
    }

    public function executar(Request $request, string $acao): RedirectResponse
    {
        $mapa = ['salvar' => 'editar', 'aprovar' => 'aprovar', 'desativar' => 'aprovar', 'previa' => 'testar', 'testar' => 'testar'];
        if (! isset($mapa[$acao])) {
            abort(404);
        }
        $this->autorizar($request, $mapa[$acao]);
        try {
            return match ($acao) {
                'salvar' => $this->salvar($request),
                'aprovar' => $this->aprovar($request),
                'desativar' => $this->desativar($request),
                default => $this->previa($request),
            };
        } catch (AuthorizationException $e) {
            $this->negar($request, 'revalidacao:'.$acao, $e);
        }
    }

    private function salvar(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'chave' => ['required', 'string', 'max:80'],
            'nome' => ['required', 'string', 'max:120'],
            'tipo' => ['required', 'in:mensagem,comando'],
            'conteudo' => ['required', 'string', 'max:4000'],
            'versao_esperada' => ['required', 'integer', 'min:0'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->only(['chave', 'nome', 'tipo', 'versao_esperada']));
        }
        $d = $validator->validated();
        try {
            $versao = $this->servico->salvar((string) $d['chave'], (string) $d['nome'], (string) $d['tipo'], (string) $d['conteudo'], (int) $d['versao_esperada'], $this->ator($request));
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withErrors(['conteudo' => $e->getMessage()])->withInput($request->only(['chave', 'nome', 'tipo', 'versao_esperada']));
        }

        return redirect()->route('admin.modelos.index')->with('status', 'Versão rascunho v'.$versao->versao.' salva para '.$d['chave'].'. Ela não está vigente nem enviada; confira a prévia e aprove.');
    }

    private function aprovar(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'modelo_id' => ['required', 'integer', 'min:1'],
            'versao' => ['required', 'integer', 'min:1'],
            'revisao_esperada' => ['required', 'integer', 'min:0'],
            'previa_id' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'], 'poderes' => ['prohibited'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }
        $d = $validator->validated();
        try {
            $this->servico->aprovar((int) $d['modelo_id'], (int) $d['versao'], (int) $d['revisao_esperada'], $this->ator($request), (int) $d['previa_id']);
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withErrors(['aprovar' => $e->getMessage()]);
        }

        return redirect()->route('admin.modelos.index')->with('status', 'Versão v'.(int) $d['versao'].' aprovada e vigente para os próximos envios; histórico anterior preservado. Nenhum envio automático foi disparado.');
    }

    private function desativar(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'modelo_id' => ['required', 'integer', 'min:1'],
            'revisao_esperada' => ['required', 'integer', 'min:0'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }
        $d = $validator->validated();
        try {
            $this->servico->desativar((int) $d['modelo_id'], (int) $d['revisao_esperada'], $this->ator($request));
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withErrors(['desativar' => $e->getMessage()]);
        }

        return redirect()->route('admin.modelos.index')->with('status', 'Modelo desativado; novas intenções ficam bloqueadas e pendências serão suspensas na revalidação.');
    }

    private function previa(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'conteudo' => ['nullable', 'string', 'max:4000'],
            'modelo_id' => ['nullable', 'integer', 'min:1'],
            'versao' => ['nullable', 'integer', 'min:1'],
            'tipo_previa' => ['nullable', 'in:previa,teste'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->only(['tipo_previa']));
        }
        $d = $validator->validated();
        try {
            if (isset($d['modelo_id'], $d['versao'])) {
                $registro = VersaoModelo::query()->where('modelo_id', (int) $d['modelo_id'])->where('versao', (int) $d['versao'])->first();
                if (! $registro instanceof VersaoModelo) {
                    throw new \InvalidArgumentException('Versão de rascunho inexistente para prévia.');
                }
                $conteudo = (string) $registro->getAttribute('conteudo_cipher');
                $render = $this->servico->renderizarPrevia($conteudo);
                $previa = $this->servico->registrarPrevia((int) $d['modelo_id'], (int) $d['versao'], $this->ator($request));

                return redirect()->route('admin.modelos.index')->with('previa', $render)->with('previa_aprovacao', ['versao_id' => (int) $registro->getKey(), 'previa_id' => (int) $previa->getKey()])
                    ->with('status', 'Prévia sintética da versão rascunho gerada localmente (teste restrito); para aprovar, confirme a versão conferida. Nada foi enviado.');
            }
            $render = $this->servico->renderizarPrevia((string) ($d['conteudo'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['conteudo' => $e->getMessage()]);
        }

        return redirect()->route('admin.modelos.index')->with('previa', $render)->with('status', 'Prévia sintética gerada localmente (teste restrito); nada foi persistido, enfileirado ou enviado.');
    }

    private function ator(Request $request): Usuario
    {
        $u = $request->user();
        if (! $u instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $u;
    }

    private function autorizar(Request $request, string $acao): void
    {
        try {
            Gate::forUser($this->ator($request))->authorize($acao, ModeloMensagem::class);
        } catch (AuthorizationException $e) {
            $this->negar($request, $acao, $e);
        }
    }

    private function negar(Request $request, string $acao, AuthorizationException $e): never
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => $request->user() instanceof Usuario ? $request->user()->getKey() : null,
                'ator_tipo' => $request->user() instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'modelo.acesso.negado',
                'justificativa' => 'Ação: '.$acao,
                'entidade' => 'modelos_mensagem',
            ]);
        } catch (Throwable) {
            abort(503, 'Não foi possível registrar a negativa de acesso.');
        }
        throw $e;
    }
}
