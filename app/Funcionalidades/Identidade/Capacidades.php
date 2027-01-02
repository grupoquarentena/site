<?php

namespace App\Funcionalidades\Identidade;

use App\Models\DesignacaoServico;
use App\Models\PermissaoUsuario;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class Capacidades
{
    public function temEncargoVigente(int $pessoaId, string $codigo, ?CarbonInterface $em = null): bool
    {
        $agora = ($em ?? CarbonImmutable::now())->utc();

        return DesignacaoServico::query()
            ->where('pessoa_id', $pessoaId)
            ->where('status', 'ativo')
            ->where('inicio', '<=', $agora)
            ->where('termino', '>', $agora)
            ->whereHas('pessoa', fn ($q) => $q->where('ativo', true))
            ->whereHas('encargo', fn ($q) => $q->where('codigo', $codigo)->where('ativo', true))
            ->exists();
    }

    /** Matriz normativa: capacidades executáveis derivadas do código estável do encargo vigente. */
    public const MATRIZ = [
        'gestao_pessoas' => ['CG', 'SG'],
        'gestao_contas' => ['CG', 'SG'],
        'gestao_encargos' => ['CG', 'SG'],
        'gestao_designacoes' => ['CG', 'SG'],
        'gestao_configuracao' => ['CG', 'SG'],
        'gestao_comunicacao' => ['CG', 'SG'],
        'gestao_diagnostico' => ['CG', 'SG'],
        'gestao_agenda' => ['CG', 'SG'],
        'rotina_agenda' => ['CG', 'SG'],
        'rotina_modelo' => ['CG', 'SG'],
        'rotina_destino' => ['CG', 'SG'],
        'rotina_habilitar' => ['CG', 'SG'],
        'rotina_disparar' => ['CG', 'SG'],
        'rotina_financeiro_agenda' => ['TR'],
        'rotina_financeiro_modelo' => ['TR'],
        'rotina_financeiro_destino' => ['TR'],
        'rotina_financeiro_habilitar' => ['TR'],
        'rotina_financeiro_disparar' => ['TR'],
        'rotina_kit_agenda' => ['CKI'],
        'rotina_kit_modelo' => ['CKI'],
        'rotina_kit_destino' => ['CKI'],
        'rotina_kit_habilitar' => ['CKI'],
        'rotina_kit_disparar' => ['CKI'],

        'gestao_escala' => ['CG', 'SG'],
        'gestao_recepcao' => ['CG', 'SG'],
        'gestao_atendimento' => ['CG', 'SG'],
        'moderacao' => ['MOD'],
        'tesouraria' => ['TR'],
        'kit_ingresso' => ['CKI'],
        'substituicao_rsg' => ['RSG-SUP'],
    ];

    /** Barreiras ordinárias: nunca delegáveis, nem por payload direto (AC-02). */
    public const NUNCA_DELEGAVEIS = ['kit_ingresso', 'tesouraria', 'root'];

    /** Escopos fechados de delegação homologados hoje: somente leitura (escrita delegada depende de D6). */
    public const ESCOPOS_DELEGAVEIS = ['leitura'];

    public function pode(int $pessoaId, string $capacidade, ?CarbonInterface $em = null, string $escopoNecessario = 'gestao_completa'): bool
    {
        if (app()->bound(ContextoElevacao::class) && app(ContextoElevacao::class)->ativaParaPessoa($pessoaId)) {
            return true;
        }
        $codigos = self::MATRIZ[$capacidade] ?? [];
        foreach ($codigos as $codigo) {
            if ($this->temEncargoVigente($pessoaId, $codigo, $em)) {
                return true;
            }
        }

        return $this->podePorDelegacao($pessoaId, $capacidade, $em, $escopoNecessario);
    }

    /**
     * Delegação excepcional: exige D6 homologado (allowlist positiva e habilitação),
     * conta pessoal ativa vinculada a pessoa ativa, prazo vigente, escopo persistido e concedente ainda CG/SG vigente.
     * Preserva outras fontes legítimas (encargo) e nunca cobre capacidades reservadas a outro encargo.
     */
    public function podePorDelegacao(int $pessoaId, string $capacidade, ?CarbonInterface $em = null, string $escopoNecessario = 'leitura'): bool
    {
        // Escopo fechado: delegação vigente só cobre leitura; escrita delegada exige homologação D6 própria.
        if ($escopoNecessario !== 'leitura') {
            return false;
        }
        if (! (bool) config('identidade.delegacoes_habilitadas', false)) {
            return false;
        }
        if (in_array($capacidade, self::NUNCA_DELEGAVEIS, true)) {
            return false;
        }
        $permitidas = config('identidade.delegacoes_permitidas_d6', []);
        if (! is_array($permitidas) || ! in_array($capacidade, $permitidas, true)) {
            return false;
        }
        $agora = ($em ?? CarbonImmutable::now())->utc();
        $usuario = Usuario::query()
            ->where('pessoa_id', $pessoaId)
            ->where('ativo', true)
            ->whereHas('pessoa', fn ($q) => $q->where('ativo', true))
            ->first();
        if (! $usuario instanceof Usuario) {
            return false;
        }
        $delegacoes = PermissaoUsuario::query()
            ->where('usuario_id', $usuario->getKey())
            ->whereNull('revogada_em')
            ->where('inicio', '<=', $agora)
            ->where('validade', '>', $agora)
            ->where('escopo', 'leitura')
            ->whereHas('permissao', fn ($q) => $q->where('chave', $capacidade))
            ->get();
        foreach ($delegacoes as $delegacao) {
            $concedente = Usuario::query()->find($delegacao->concedida_por_usuario_id);
            if (! $concedente instanceof Usuario || ! $concedente->ativo) {
                continue;
            }
            $concedentePessoa = (int) $concedente->pessoa_id;
            if ($this->temEncargoVigente($concedentePessoa, 'CG', $em) || $this->temEncargoVigente($concedentePessoa, 'SG', $em)) {
                return true;
            }
        }

        return false;
    }

    /** Revalida sob lock um encargo vigente do conjunto informado (dono de módulo). */
    public function travarEConfirmarEncargo(int $pessoaId, array $codigos): bool
    {
        if ($codigos === []) {
            return false;
        }
        $agora = CarbonImmutable::now()->utc();

        return DesignacaoServico::query()
            ->where('pessoa_id', $pessoaId)
            ->where('status', 'ativo')
            ->where('inicio', '<=', $agora)
            ->where('termino', '>', $agora)
            ->whereHas('pessoa', fn ($q) => $q->where('ativo', true))
            ->whereHas('encargo', fn ($q) => $q->whereIn('codigo', $codigos)->where('ativo', true))
            ->lockForUpdate()
            ->first() !== null;
    }

    /** Igual a temEncargoVigente, porém bloqueia as designações (FOR UPDATE) para revalidação sob transação. */
    public function travarEConfirmarVigencia(int $pessoaId): bool
    {
        if (app()->bound(ContextoElevacao::class) && app(ContextoElevacao::class)->ativaParaPessoa($pessoaId)) {
            return true;
        }
        $agora = CarbonImmutable::now()->utc();

        return DesignacaoServico::query()
            ->where('pessoa_id', $pessoaId)
            ->where('status', 'ativo')
            ->where('inicio', '<=', $agora)
            ->where('termino', '>', $agora)
            ->whereHas('pessoa', fn ($q) => $q->where('ativo', true))
            ->whereHas('encargo', fn ($q) => $q->whereIn('codigo', ['CG', 'SG'])->where('ativo', true))
            ->lockForUpdate()
            ->first() !== null;
    }
}
