<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Comunicacao\ConsumirProtocolo;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

class AvisoProtocoloController extends Controller
{
    public function __construct(private readonly ConsumirProtocolo $servico, private readonly RegistrarAuditoria $auditoria) {}

    public function index(Request $request): Response
    {
        $ator = $request->user();
        if (! $ator instanceof Usuario) {
            throw new AuthorizationException('Não autenticado.');
        }
        try {
            Gate::forUser($ator)->authorize('aviso_protocolo.consultarPendencias');
        } catch (AuthorizationException $e) {
            try {
                $this->auditoria->registrar([
                    'usuario_id' => $ator->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) Str::uuid(),
                    'origem' => 'web', 'modulo' => 'comunicacao', 'acao' => 'aviso_protocolo.acesso.negado', 'entidade' => 'avisos_protocolo',
                ]);
            } catch (Throwable) {
                abort(503, 'Não foi possível registrar a negativa de acesso.');
            }
            throw $e;
        }
        try {
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web', 'modulo' => 'comunicacao', 'acao' => 'aviso_protocolo.consultado', 'entidade' => 'avisos_protocolo',
            ]);
            $estado = $this->servico->estadoSanitizado();
        } catch (Throwable) {
            abort(503, 'Não foi possível registrar ou consultar pendências de aviso.');
        }

        return response()->view('admin.avisos-protocolo', ['estado' => $estado])
            ->header('Cache-Control', 'no-store, max-age=0')->header('Pragma', 'no-cache');
    }
}
