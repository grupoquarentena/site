<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Reunioes\ManterAgenda;
use App\Models\HorarioReuniao;
use App\Models\OcorrenciaReuniao;
use App\Models\Reuniao;
use App\Models\TipoReuniao;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class AgendaController extends Controller
{
    public function __construct(
        private readonly ManterAgenda $agenda,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    public function index(Request $request): View
    {
        $this->autorizar($request, 'agenda.viewAny');

        return view('admin.agenda', [
            'tipos' => $this->agenda->tipos(),
            'reunioes' => $this->agenda->reunioes(),
            'horarios' => $this->agenda->horarios(),
            'ocorrencias' => $this->agenda->ocorrenciasRecentes(),
        ]);
    }

    public function storeTipo(Request $request): RedirectResponse
    {
        $this->autorizar($request, 'agenda.manage');
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:80'],
            'formato' => ['required', 'in:online,presencial,hibrida'],
            'elegibilidade' => ['required', 'in:aberta,fechada,estudo'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        return $this->executar(fn () => $this->agenda->criarTipo($dados['nome'], $dados['formato'], $dados['elegibilidade'], $this->ator($request)), 'Tipo de reunião registrado.');
    }

    public function updateTipo(Request $request, TipoReuniao $tipo): RedirectResponse
    {
        $this->autorizar($request, 'agenda.manage');
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:80'],
            'formato' => ['required', 'in:online,presencial,hibrida'],
            'elegibilidade' => ['required', 'in:aberta,fechada,estudo'],
            'ativo' => ['nullable', 'boolean'],
            'versao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        return $this->executar(fn () => $this->agenda->atualizarTipo(
            (int) $tipo->getKey(), $dados['nome'], $dados['formato'], $dados['elegibilidade'], (bool) ($dados['ativo'] ?? false), (int) $dados['versao'], $this->ator($request),
        ), 'Tipo de reunião atualizado (versão incrementada).');
    }

    public function storeReuniao(Request $request): RedirectResponse
    {
        $this->autorizar($request, 'agenda.manage');
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'tipo_padrao_id' => ['required', 'integer'],
            'zoom_url_publica' => ['nullable', 'string', 'max:500'],
            'zoom_id_publico' => ['nullable', 'string', 'max:60'],
            'orientacao_publica' => ['nullable', 'string', 'max:500'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        return $this->executar(fn () => $this->agenda->criarReuniao($dados['nome'], (int) $dados['tipo_padrao_id'], [
            'zoom_url_publica' => $dados['zoom_url_publica'] ?? null,
            'zoom_id_publico' => $dados['zoom_id_publico'] ?? null,
            'orientacao_publica' => $dados['orientacao_publica'] ?? null,
        ], $this->ator($request)), 'Reunião registrada.');
    }

    public function updateReuniao(Request $request, Reuniao $reuniao): RedirectResponse
    {
        $this->autorizar($request, 'agenda.manage');
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'tipo_padrao_id' => ['required', 'integer'],
            'zoom_url_publica' => ['nullable', 'string', 'max:500'],
            'zoom_id_publico' => ['nullable', 'string', 'max:60'],
            'orientacao_publica' => ['nullable', 'string', 'max:500'],
            'ativo' => ['nullable', 'boolean'],
            'versao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        return $this->executar(fn () => $this->agenda->atualizarReuniao((int) $reuniao->getKey(), $dados['nome'], (int) $dados['tipo_padrao_id'], [
            'zoom_url_publica' => $dados['zoom_url_publica'] ?? null,
            'zoom_id_publico' => $dados['zoom_id_publico'] ?? null,
            'orientacao_publica' => $dados['orientacao_publica'] ?? null,
        ], (bool) ($dados['ativo'] ?? false), (int) $dados['versao'], $this->ator($request)), 'Reunião atualizada.');
    }

    public function storeHorario(Request $request): RedirectResponse
    {
        $this->autorizar($request, 'agenda.manage');
        $dados = $request->validate([
            'reuniao_id' => ['required', 'integer'],
            'encargo_id' => ['required', 'integer'],
            'dia_semana' => ['required', 'integer', 'between:1,7'],
            'inicio_local' => ['required', 'string', 'max:8'],
            'fim_local' => ['required', 'string', 'max:8'],
            'fuso' => ['required', 'string', 'max:64'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        return $this->executar(fn () => $this->agenda->criarHorario(
            (int) $dados['reuniao_id'], (int) $dados['encargo_id'], (int) $dados['dia_semana'],
            $dados['inicio_local'], $dados['fim_local'], $dados['fuso'], $this->ator($request),
        ), 'Horário recorrente registrado.');
    }

    public function updateHorario(Request $request, HorarioReuniao $horario): RedirectResponse
    {
        $this->autorizar($request, 'agenda.manage');
        $dados = $request->validate([
            'reuniao_id' => ['required', 'integer'],
            'encargo_id' => ['required', 'integer'],
            'dia_semana' => ['required', 'integer', 'between:1,7'],
            'inicio_local' => ['required', 'string', 'max:8'],
            'fim_local' => ['required', 'string', 'max:8'],
            'fuso' => ['required', 'string', 'max:64'],
            'ativo' => ['nullable', 'boolean'],
            'motivo' => ['required', 'string', 'max:500'],
            'versao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        return $this->executar(fn () => $this->agenda->atualizarHorario(
            (int) $horario->getKey(), (int) $dados['reuniao_id'], (int) $dados['encargo_id'], (int) $dados['dia_semana'],
            $dados['inicio_local'], $dados['fim_local'], $dados['fuso'], (bool) ($dados['ativo'] ?? false), (int) $dados['versao'], $dados['motivo'], $this->ator($request),
        ), 'Horário atualizado; ocorrências futuras afetadas foram discriminadas.');
    }

    public function cancelarOcorrencia(Request $request, OcorrenciaReuniao $ocorrencia): RedirectResponse
    {
        $this->autorizar($request, 'agenda.manage');
        $dados = $request->validate([
            'motivo' => ['required', 'string', 'max:500'],
            'versao' => ['required', 'integer', 'min:1'],
            'papel' => ['prohibited'],
            'poderes' => ['prohibited'],
        ]);

        return $this->executar(fn () => $this->agenda->cancelarOcorrencia((int) $ocorrencia->getKey(), $dados['motivo'], (int) $dados['versao'], $this->ator($request)), 'Ocorrência cancelada; histórico preservado.');
    }

    private function executar(callable $acao, string $sucesso): RedirectResponse
    {
        try {
            $acao();
        } catch (ConflitoRevisaoException|\InvalidArgumentException $e) {
            return back()->withInput(request()->except(['papel', 'poderes']))->withErrors(['agenda' => $e->getMessage()]);
        }

        return redirect()->route('admin.agenda.index')->with('status', $sucesso);
    }

    private function ator(Request $request): Usuario
    {
        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }

        return $usuario;
    }

    private function autorizar(Request $request, string $habilidade): void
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
                'modulo' => 'agenda',
                'acao' => 'agenda.acesso.negado',
                'entidade' => 'agenda',
            ]);
        } catch (Throwable) {
            // negativa não depende da trilha
        }
    }
}
