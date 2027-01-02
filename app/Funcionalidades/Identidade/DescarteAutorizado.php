<?php

namespace App\Funcionalidades\Identidade;

use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Contrato reutilizável de descarte autorizado (AC-07): exige política legal por classe homologada,
 * fundamento e seleção abrangida; executa o descarte em fonte concreta (callback) e emite evidência
 * redigida (sem reter a própria PII descartada).
 */
class DescarteAutorizado
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    /**
     * @param  array<string, mixed>  $dadosAbrangidos
     * @return array{classe: string, registros: int}
     */
    public function executar(string $classe, array $dadosAbrangidos, callable $descartar, string $fundamentoRef, Usuario $ator): array
    {
        $fundamentoRef = trim($fundamentoRef);
        $homologadas = config('auditoria.descarte_classes_homologadas', []);
        if (! is_array($homologadas) || ! in_array($classe, $homologadas, true)) {
            throw new \InvalidArgumentException('Classe sem política legal homologada para descarte (parâmetro 03).');
        }
        if ($fundamentoRef === '') {
            throw new \InvalidArgumentException('Informe o fundamento da política legal homologada.');
        }

        return DB::transaction(function () use ($classe, $dadosAbrangidos, $descartar, $fundamentoRef, $ator): array {
            $resultado = $descartar($dadosAbrangidos);
            $registros = is_int($resultado) ? $resultado : (is_array($resultado) ? count($resultado) : 0);

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'auditoria',
                'acao' => 'descarte.autorizado',
                'justificativa' => mb_substr($fundamentoRef, 0, 200),
                'entidade' => 'descarte',
                'entidade_id' => mb_substr($classe, 0, 60),
                'depois' => ['classe' => $classe, 'registros' => $registros],
            ]);

            return ['classe' => $classe, 'registros' => $registros];
        });
    }
}
