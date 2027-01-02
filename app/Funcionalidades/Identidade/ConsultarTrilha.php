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
    public function filtrar(array $filtros, int $porPagina = 25, string $perfil = 'institucional'): LengthAwarePaginator
    {
        $consulta = Auditoria::query()->with(['usuario.pessoa']);
        $ocultos = $this->modulosOcultos($perfil);
        if ($ocultos !== []) {
            $consulta->whereNotIn('modulo', $ocultos);
        }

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

        return $pagina->through(fn (Auditoria $auditoria): array => $auditoria->projetar($perfil));
    }

    /** @return array<string, mixed> */
    public function detalhar(int $auditoriaId, Usuario $ator, string $perfil = 'institucional', ?int $sessaoElevadaId = null): array
    {
        $auditoria = Auditoria::query()->with(['usuario.pessoa'])->find($auditoriaId);
        if (! $auditoria instanceof Auditoria || ! $auditoria->visivelPara($perfil)) {
            throw (new ModelNotFoundException)->setModel(Auditoria::class, [$auditoriaId]);
        }
        // Detalhe da trilha é leitura sensível: registrar antes de entregar (sem conteúdo e sem cascata recursiva).
        $this->leituraSensivel->registrarLeituraTrilha($ator, (int) $auditoria->getKey(), $sessaoElevadaId);

        return $auditoria->projetar($perfil);
    }

    /** @return array<int, string> */
    public function acoesDisponiveis(string $perfil = 'institucional'): array
    {
        $consulta = Auditoria::query();
        $ocultos = $this->modulosOcultos($perfil);
        if ($ocultos !== []) {
            $consulta->whereNotIn('modulo', $ocultos);
        }

        return $consulta->select('acao')->distinct()->orderBy('acao')->limit(100)->pluck('acao')->map(fn ($v) => (string) $v)->all();
    }

    /** @return list<string> */
    private function modulosOcultos(string $perfil): array
    {
        return match ($perfil) {
            'integral' => [],
            'financeiro' => ['kit'],
            'kit' => ['financeiro'],
            default => Auditoria::MODULOS_RESERVADOS,
        };
    }

    public static function iso(mixed $valor): ?string
    {
        if ($valor instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($valor)->utc()->toIso8601String();
        }

        return is_string($valor) && $valor !== '' ? $valor : null;
    }
}
