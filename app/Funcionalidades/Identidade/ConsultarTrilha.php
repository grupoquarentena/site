<?php

namespace App\Funcionalidades\Identidade;

use App\Funcionalidades\Servico\Vigencia;
use App\Models\Auditoria;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ConsultarTrilha
{
    /** Origens e filtros aceitos (lista permitida; parâmetros desconhecidos são rejeitados na validação). */
    public const FILTROS_PERMITIDOS = ['de', 'ate', 'usuario_id', 'origem', 'entidade', 'acao', 'correlacao_id', 'page'];

    public function __construct(
        private readonly LeituraSensivel $leituraSensivel,
    ) {}

    /**
     * Lista paginada da projeção redigida da trilha (campos permitidos por finalidade antes da serialização).
     *
     * @param  array<string, mixed>  $filtros
     * @return LengthAwarePaginator<int, array<mixed>>
     */
    public function filtrar(array $filtros, int $porPagina = 25): LengthAwarePaginator
    {
        $consulta = Auditoria::query()->with(['usuario.pessoa'])
            ->whereNotIn('modulo', Auditoria::MODULOS_RESERVADOS);

        if (! empty($filtros['de'])) {
            $consulta->where('ocorrido_em', '>=', Vigencia::inicioCivil((string) $filtros['de']));
        }
        if (! empty($filtros['ate'])) {
            $consulta->where('ocorrido_em', '<', Vigencia::terminoExclusivo((string) $filtros['ate']));
        }
        if (! empty($filtros['usuario_id'])) {
            $consulta->where('usuario_id', (int) $filtros['usuario_id']);
        }
        foreach (['origem', 'entidade', 'acao', 'correlacao_id'] as $campo) {
            if (! empty($filtros[$campo])) {
                $consulta->where($campo, (string) $filtros[$campo]);
            }
        }

        $pagina = $consulta->orderByDesc('ocorrido_em')->orderByDesc('id')->paginate($porPagina)->withQueryString();

        return $pagina->through(fn (Auditoria $auditoria): array => $auditoria->projetar());
    }

    /** @return array<string, mixed> */
    public function detalhar(int $auditoriaId, Usuario $ator): array
    {
        $auditoria = Auditoria::query()->with(['usuario.pessoa'])->find($auditoriaId);
        if (! $auditoria instanceof Auditoria || ! $auditoria->visivelPara('institucional')) {
            throw (new ModelNotFoundException)->setModel(Auditoria::class, [$auditoriaId]);
        }
        // Detalhe da trilha é leitura sensível: registrar antes de entregar (sem conteúdo e sem cascata recursiva).
        $this->leituraSensivel->registrarLeituraTrilha($ator, (int) $auditoria->getKey());

        return $auditoria->projetar();
    }

    /** @return array<int, string> */
    public function acoesDisponiveis(): array
    {
        return Auditoria::query()->whereNotIn('modulo', Auditoria::MODULOS_RESERVADOS)->select('acao')->distinct()->orderBy('acao')->limit(100)->pluck('acao')->map(fn ($v) => (string) $v)->all();
    }

    public static function iso(mixed $valor): ?string
    {
        if ($valor instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($valor)->utc()->toIso8601String();
        }

        return is_string($valor) && $valor !== '' ? $valor : null;
    }
}
