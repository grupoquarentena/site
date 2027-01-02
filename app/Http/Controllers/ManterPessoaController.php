<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\ConfirmacaoBusca;
use App\Funcionalidades\Identidade\ConfirmacaoPerdaNecessariaException;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\InativacaoSemMotivoException;
use App\Funcionalidades\Identidade\LeituraSensivel;
use App\Funcionalidades\Identidade\ManterPessoa;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Identidade\SemelhancaNaoConfirmadaException;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class ManterPessoaController extends Controller
{
    public function __construct(
        private readonly ManterPessoa $manterPessoa,
        private readonly LeituraSensivel $leituraSensivel,
        private readonly RegistrarAuditoria $auditoria,
        private readonly ConfirmacaoBusca $confirmacaoBusca,
    ) {}

    public function index(Request $request): View
    {
        $this->autorizar('viewAny');
        $termo = trim((string) $request->query('q', ''));
        $resultados = $termo === '' ? collect() : $this->manterPessoa->buscar($termo, 50);
        $novo = $request->boolean('novo') && $termo !== '';
        $buscaToken = $termo === ''
            ? null
            : $this->confirmacaoBusca->emitir($termo, $resultados->pluck('id')->map(fn ($id) => (int) $id)->all(), $this->ator($request)->getKey());

        return view('admin.pessoas.index', [
            'termo' => $termo,
            'resultados' => $resultados,
            'novo' => $novo,
            'buscaToken' => $buscaToken,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->autorizar('create');
        $dados = $request->validate([
            'nome_exibicao' => ['required', 'string', 'min:2', 'max:150'],
            'telefone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:254'],
            'estado' => ['nullable', 'string', 'size:2'],
            'pais' => ['nullable', 'string', 'max:60'],
            'termo_busca' => ['nullable', 'string', 'max:150'],
            'busca_token' => ['nullable', 'string', 'max:64'],
            'notas_restritas' => ['prohibited'],
        ]);

        try {
            $pessoa = $this->manterPessoa->criar(
                $dados,
                $this->ator($request),
                (string) ($dados['busca_token'] ?? ''),
            );
        } catch (SemelhancaNaoConfirmadaException|\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['busca_token' => $e->getMessage()]);
        }

        return redirect()->route('admin.pessoas.show', $pessoa)->with('status', 'Pessoa cadastrada sem conta de acesso.');
    }

    public function show(Request $request, Pessoa $pessoa): View
    {
        $this->autorizar('view', $pessoa);
        if ($pessoa->telefone !== null || $pessoa->email !== null) {
            try {
                $this->leituraSensivel->registrarContato($this->ator($request), $pessoa, 'detalhe');
            } catch (Throwable) {
                abort(503, 'Não foi possível registrar a leitura do contato.');
            }
        }

        return view('admin.pessoas.show', ['pessoa' => $pessoa]);
    }

    public function update(Request $request, Pessoa $pessoa): RedirectResponse
    {
        $this->autorizar('update', $pessoa);
        $dados = $request->validate([
            'nome_exibicao' => ['sometimes', 'string', 'min:2', 'max:150'],
            'telefone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:254'],
            'estado' => ['nullable', 'string', 'size:2'],
            'pais' => ['nullable', 'string', 'max:60'],
            'ativo' => ['sometimes', 'boolean'],
            'revisao' => ['required', 'integer', 'min:1'],
            'motivo' => ['nullable', 'string', 'max:500'],
            'confirmo_perda' => ['nullable', 'boolean'],
            'notas_restritas' => ['prohibited'],
        ]);

        try {
            $this->manterPessoa->editar(
                $pessoa->getKey(),
                $dados,
                (int) $dados['revisao'],
                $this->ator($request),
                $dados['motivo'] ?? null,
                $request->boolean('confirmo_perda'),
            );
        } catch (ConflitoRevisaoException|InativacaoSemMotivoException|ConfirmacaoPerdaNecessariaException|\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['revisao' => $e->getMessage()]);
        }

        return redirect()->route('admin.pessoas.show', $pessoa)->with('status', 'Cadastro atualizado.');
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    private function autorizar(string $acao, ?Pessoa $pessoa = null): void
    {
        $usuario = auth()->user();
        try {
            Gate::forUser($usuario)->authorize($acao, $pessoa ?? Pessoa::class);
        } catch (AuthorizationException $e) {
            $this->registrarNegacao($usuario, $acao, $pessoa);

            throw $e;
        }
    }

    private function registrarNegacao(?Usuario $usuario, string $acao, ?Pessoa $pessoa): void
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => $usuario?->getKey(),
                'ator_tipo' => $usuario instanceof Usuario ? 'usuario' : 'sistema',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'identidade',
                'acao' => 'pessoa.acesso.negado',
                'entidade' => $pessoa instanceof Pessoa ? 'pessoas' : null,
                'entidade_id' => $pessoa instanceof Pessoa ? (string) $pessoa->getKey() : null,
                'justificativa' => 'Ação: '.$acao,
            ]);
        } catch (Throwable) {
            // A negativa de acesso não depende da trilha.
        }
    }
}
