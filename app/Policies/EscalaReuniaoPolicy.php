<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\EscalaReuniao;
use App\Models\OcorrenciaReuniao;
use App\Models\Usuario;
use Carbon\CarbonImmutable;

class EscalaReuniaoPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    public function viewAny(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'leitura');
    }

    public function manage(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'gestao_completa');
    }

    public function viewOcorrencia(Usuario $usuario, OcorrenciaReuniao $ocorrencia): bool
    {
        if ($this->manage($usuario)) {
            return true;
        }

        return $this->integranteVigente($usuario, $ocorrencia);
    }

    public function alternar(Usuario $usuario, OcorrenciaReuniao $ocorrencia): bool
    {
        if ($this->manage($usuario)) {
            return true;
        }
        if (! $this->integranteVigente($usuario, $ocorrencia)) {
            return false;
        }
        if ($ocorrencia->estado !== 'ativa') {
            return false;
        }
        $inicio = $this->utc($ocorrencia->inicio_utc);
        $fim = $this->utc($ocorrencia->fim_utc);
        $abertura = $inicio->subMinutes((int) config('escala.janela_antes_minutos', 30));
        $agora = CarbonImmutable::now()->utc();

        return $agora->greaterThanOrEqualTo($abertura) && $agora->lessThanOrEqualTo($fim);
    }

    public function substituir(Usuario $usuario): bool
    {
        return $this->manage($usuario);
    }

    private function utc(mixed $valor): CarbonImmutable
    {
        if ($valor instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($valor)->utc();
        }

        return CarbonImmutable::parse((string) $valor, 'UTC')->utc();
    }

    private function integranteVigente(Usuario $usuario, OcorrenciaReuniao $ocorrencia): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }

        return EscalaReuniao::query()
            ->where('ocorrencia_id', $ocorrencia->getKey())
            ->where('pessoa_id', $usuario->pessoa_id)
            ->whereNull('substituida_em')
            ->exists();
    }

    private function pode(Usuario $usuario, string $escopo): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }

        return $this->capacidades->pode((int) $usuario->pessoa_id, 'gestao_escala', null, $escopo);
    }
}
