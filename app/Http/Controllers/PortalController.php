<?php

namespace App\Http\Controllers;

use App\Funcionalidades\Reunioes\ConsultarAgendaPublica;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Response;
use Throwable;

class PortalController extends Controller
{
    public function __construct(private readonly ConsultarAgendaPublica $agendaPublica) {}

    public function index(): Response
    {
        try {
            $dados = $this->agendaPublica->consultar();
            $indisponivel = false;
        } catch (Throwable) {
            // Erro de leitura é indisponibilidade de informação, não agenda vazia; nunca vaza erro técnico/PII.
            $dados = [
                'configuracoes' => [],
                'referencias' => new Collection,
                'contexto' => null,
                'contexto_tipo' => 'nenhum',
                'dias' => [],
                'agora_local' => '',
            ];
            $indisponivel = true;
        }

        return response()->view('inicio', array_merge($dados, ['indisponivel' => $indisponivel]));
    }
}
