<?php

namespace App\Funcionalidades\Servico;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\DesignacaoServico;
use App\Models\EscalaReuniao;
use App\Models\HorarioReuniao;
use App\Models\OcorrenciaReuniao;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Escala da dupla por ocorrência (Story 2.3): funções temporárias intercambiáveis fala/chat,
 * vínculo a designações vigentes do encargo do horário, alternância atômica pelo par na janela,
 * substituição isolada pelo gestor, unicidade parcial das versões correntes e histórico preservado.
 */
class GerirEscala
{
    public const FUNCOES = ['fala', 'chat'];

    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
    ) {}

    /** @return Collection<int, OcorrenciaReuniao> */
    public function ocorrencias(?string $dataLocal = null, ?int $encargoId = null): Collection
    {
        $consulta = OcorrenciaReuniao::query()
            ->with(['reuniao', 'tipo', 'horario.encargo', 'escalas' => fn ($q) => $q->whereNull('substituida_em')->with('pessoa')])
            ->orderBy('inicio_utc')
            ->limit(100);
        if ($dataLocal !== null && $dataLocal !== '') {
            $consulta->where('data_local', $dataLocal);
        }
        if ($encargoId !== null) {
            $consulta->whereHas('horario', fn ($q) => $q->where('encargo_id', $encargoId));
        }

        return $consulta->get();
    }

    /**
     * @return array{ocorrencia: OcorrenciaReuniao, vigentes: array{fala: ?EscalaReuniao, chat: ?EscalaReuniao}, vagas: list<string>, cobertura: string, derivada: array{encargo: ?array<string, mixed>, titulares: list<array<string, mixed>>}, historico: Collection<int, EscalaReuniao>, alertas: list<string>}
     */
    public function relacao(int $ocorrenciaId): array
    {
        $ocorrencia = OcorrenciaReuniao::query()->with(['reuniao', 'tipo', 'horario.encargo'])->find($ocorrenciaId);
        if (! $ocorrencia instanceof OcorrenciaReuniao) {
            throw new \InvalidArgumentException('Ocorrência inexistente.');
        }
        $todas = EscalaReuniao::query()->with(['pessoa', 'designacao', 'autor', 'anterior'])
            ->where('ocorrencia_id', $ocorrencia->getKey())
            ->orderBy('id')
            ->get();
        $vigentes = [];
        foreach (self::FUNCOES as $funcao) {
            $vigentes[$funcao] = $todas->first(fn (EscalaReuniao $e) => $e->funcao === $funcao && $e->substituida_em === null);
        }
        $vagas = array_values(array_filter(self::FUNCOES, fn (string $f) => $vigentes[$f] === null));
        $alertas = [];
        $encargo = $ocorrencia->horario?->encargo;
        $titulares = [];
        if ($ocorrencia->horario instanceof HorarioReuniao && $encargo !== null) {
            $designacoes = DesignacaoServico::query()->with('pessoa')
                ->where('encargo_id', $encargo->getKey())
                ->where('status', 'ativo')
                ->whereNull('encerrada_em')
                ->where('inicio', '<=', $ocorrencia->inicio_utc)
                ->orderBy('inicio')
                ->get();
            foreach ($designacoes as $designacao) {
                $cobre = $this->designacaoCobrePeriodo($designacao, $this->utc($ocorrencia->inicio_utc), $this->utc($ocorrencia->fim_utc));
                if (! $cobre) {
                    continue;
                }
                $titulares[] = [
                    'designacao_id' => $designacao->getKey(),
                    'pessoa' => $designacao->pessoa?->nome_exibicao,
                    'vigente_agora' => $this->designacaoVigenteAgora($designacao),
                    'previsao' => 'titular vigente no período',
                ];
            }
        }
        foreach (self::FUNCOES as $funcao) {
            $escala = $vigentes[$funcao];
            if ($escala instanceof EscalaReuniao) {
                $motivos = $this->motivosIndisponibilidade($escala, $ocorrencia);
                foreach ($motivos as $m) {
                    $alertas[] = strtoupper($funcao).': '.$m;
                }
            }
        }
        $cobertura = $vagas === [] ? 'completa' : ($vagas === self::FUNCOES ? 'pendente' : 'incompleta');

        return [
            'ocorrencia' => $ocorrencia,
            'vigentes' => $vigentes,
            'vagas' => $vagas,
            'cobertura' => $cobertura,
            'derivada' => ['encargo' => $encargo !== null ? ['id' => $encargo->getKey(), 'codigo' => $encargo->codigo, 'nome' => $encargo->nome] : null, 'titulares' => $titulares],
            'historico' => $todas->filter(fn (EscalaReuniao $e) => $e->substituida_em !== null)->values(),
            'alertas' => $alertas,
        ];
    }

    /** Designações elegíveis do encargo do horário (para os formulários do gestor). @return Collection<int, DesignacaoServico> */
    public function designacoesElegiveis(int $ocorrenciaId): Collection
    {
        $ocorrencia = OcorrenciaReuniao::query()->with('horario')->find($ocorrenciaId);
        if (! $ocorrencia instanceof OcorrenciaReuniao || ! $ocorrencia->horario instanceof HorarioReuniao) {
            return new Collection;
        }
        $inicio = $this->utc($ocorrencia->inicio_utc);
        $fim = $this->utc($ocorrencia->fim_utc);

        return DesignacaoServico::query()->with(['pessoa', 'encargo'])
            ->where('encargo_id', $ocorrencia->horario->encargo_id)
            ->where('status', 'ativo')
            ->whereNull('encerrada_em')
            ->where('inicio', '<=', $inicio)
            ->orderBy('inicio')
            ->get()
            ->filter(fn (DesignacaoServico $d) => $this->designacaoCobrePeriodo($d, $inicio, $fim) && $this->usuarioAtivoDaPessoa((int) $d->pessoa_id) instanceof Usuario)
            ->values();
    }

    /** @return array{fala: EscalaReuniao, chat: EscalaReuniao} */
    public function escalar(int $ocorrenciaId, int $designacaoFalaId, int $designacaoChatId, string $aptidaoFalaRef, string $aptidaoChatRef, string $motivo, Usuario $ator): array
    {
        $aptidaoFalaRef = $this->validarAptidao($aptidaoFalaRef);
        $aptidaoChatRef = $this->validarAptidao($aptidaoChatRef);
        $motivo = $this->validarMotivo($motivo);

        try {
            return DB::transaction(function () use ($ocorrenciaId, $designacaoFalaId, $designacaoChatId, $aptidaoFalaRef, $aptidaoChatRef, $motivo, $ator): array {
                $ator = $this->exigirGestorVigente($ator);
                $ocorrencia = $this->bloquearOcorrenciaAtiva($ocorrenciaId);
                $existentes = EscalaReuniao::query()->where('ocorrencia_id', $ocorrencia->getKey())->whereNull('substituida_em')->lockForUpdate()->get();
                if ($existentes->isNotEmpty()) {
                    throw new \InvalidArgumentException('Já existem funções ocupadas nesta ocorrência; use a substituição.');
                }
                $fala = $this->validarDesignacao($ocorrencia, $designacaoFalaId);
                $chat = $this->validarDesignacao($ocorrencia, $designacaoChatId);
                if ((int) $fala->pessoa_id === (int) $chat->pessoa_id) {
                    throw new \InvalidArgumentException('A mesma pessoa não pode ocupar fala e chat; indique duas pessoas distintas.');
                }
                $uFala = $this->exigirContaAtiva($fala);
                $uChat = $this->exigirContaAtiva($chat);
                $agora = CarbonImmutable::now()->utc();

                $eFala = $this->criarRegistro($ocorrencia, $fala, $uFala, 'fala', $aptidaoFalaRef, null, $ator, $motivo, 1, $agora);
                $eChat = $this->criarRegistro($ocorrencia, $chat, $uChat, 'chat', $aptidaoChatRef, null, $ator, $motivo, 1, $agora);

                return ['fala' => $eFala, 'chat' => $eChat];
            });
        } catch (QueryException $e) {
            throw new ConflitoRevisaoException('A escala foi alterada por outra sessão (função ou pessoa já ocupada). Recarregue.', 0, $e);
        }
    }

    /** @return array{fala: EscalaReuniao, chat: EscalaReuniao} */
    public function alternar(int $ocorrenciaId, int $versaoFala, int $versaoChat, ?string $motivo, Usuario $ator): array
    {
        $motivo = trim((string) $motivo);
        if ($motivo === '') {
            $motivo = 'Alternância fala↔chat pela dupla';
        }
        $motivo = $this->validarMotivo($motivo);

        try {
            return DB::transaction(function () use ($ocorrenciaId, $versaoFala, $versaoChat, $motivo, $ator): array {
                $ocorrencia = $this->bloquearOcorrenciaAtiva($ocorrenciaId);
                $fala = EscalaReuniao::query()->where('ocorrencia_id', $ocorrencia->getKey())->where('funcao', 'fala')->whereNull('substituida_em')->lockForUpdate()->first();
                $chat = EscalaReuniao::query()->where('ocorrencia_id', $ocorrencia->getKey())->where('funcao', 'chat')->whereNull('substituida_em')->lockForUpdate()->first();
                if (! $fala instanceof EscalaReuniao || ! $chat instanceof EscalaReuniao) {
                    throw new \InvalidArgumentException('Dupla incompleta: é preciso ter fala e chat ocupados para alternar.');
                }
                if ((int) $fala->versao !== $versaoFala || (int) $chat->versao !== $versaoChat) {
                    throw new ConflitoRevisaoException('A escala foi alterada por outra sessão. Recarregue antes de alternar.');
                }
                $this->autorizarAlternancia($ator, $ocorrencia, $fala, $chat);
                $agora = CarbonImmutable::now()->utc();
                $falaAntiga = $fala;
                $chatAntiga = $chat;

                $fala->substituida_em = $agora;
                $fala->save();
                $chat->substituida_em = $agora;
                $chat->save();

                // Permuta atômica: quem era chat assume fala e vice-versa, preservando designação/conta/aptidão.
                $novaFala = $this->criarRegistro($ocorrencia, $chatAntiga->designacao, $chatAntiga->usuario, 'fala', (string) $chatAntiga->aptidao_ref, (int) $chatAntiga->getKey(), $ator, $motivo, (int) $chatAntiga->versao + 1, $agora);
                $novaChat = $this->criarRegistro($ocorrencia, $falaAntiga->designacao, $falaAntiga->usuario, 'chat', (string) $falaAntiga->aptidao_ref, (int) $falaAntiga->getKey(), $ator, $motivo, (int) $falaAntiga->versao + 1, $agora);

                return ['fala' => $novaFala, 'chat' => $novaChat];
            });
        } catch (QueryException $e) {
            throw new ConflitoRevisaoException('A escala foi alterada por outra sessão. Recarregue.', 0, $e);
        }
    }

    public function substituir(int $ocorrenciaId, string $funcao, int $designacaoId, string $aptidaoRef, int $versaoEsperada, string $motivo, Usuario $ator): EscalaReuniao
    {
        if (! in_array($funcao, self::FUNCOES, true)) {
            throw new \InvalidArgumentException('Função inválida.');
        }
        $aptidaoRef = $this->validarAptidao($aptidaoRef);
        $motivo = $this->validarMotivo($motivo);

        try {
            return DB::transaction(function () use ($ocorrenciaId, $funcao, $designacaoId, $aptidaoRef, $versaoEsperada, $motivo, $ator): EscalaReuniao {
                $ator = $this->exigirGestorVigente($ator);
                $ocorrencia = $this->bloquearOcorrenciaAtiva($ocorrenciaId);
                $atual = EscalaReuniao::query()->where('ocorrencia_id', $ocorrencia->getKey())->where('funcao', $funcao)->whereNull('substituida_em')->lockForUpdate()->first();
                if (! $atual instanceof EscalaReuniao) {
                    throw new \InvalidArgumentException('Não há integrante vigente nessa função para substituir.');
                }
                if ((int) $atual->versao !== $versaoEsperada) {
                    throw new ConflitoRevisaoException('A escala foi alterada por outra sessão. Recarregue antes de substituir.');
                }
                $nova = $this->validarDesignacao($ocorrencia, $designacaoId);
                if ((int) $nova->pessoa_id === (int) $atual->pessoa_id) {
                    throw new \InvalidArgumentException('A pessoa entrante deve ser diferente da atual titular da função.');
                }
                $outra = EscalaReuniao::query()->where('ocorrencia_id', $ocorrencia->getKey())->where('funcao', $funcao === 'fala' ? 'chat' : 'fala')->whereNull('substituida_em')->lockForUpdate()->first();
                if ($outra instanceof EscalaReuniao && (int) $outra->pessoa_id === (int) $nova->pessoa_id) {
                    throw new \InvalidArgumentException('A pessoa entrante já ocupa a outra função; a permuta é feita pela alternância.');
                }
                $uNova = $this->exigirContaAtiva($nova);
                $agora = CarbonImmutable::now()->utc();
                $atual->substituida_em = $agora;
                $atual->save();

                return $this->criarRegistro($ocorrencia, $nova, $uNova, $funcao, $aptidaoRef, (int) $atual->getKey(), $ator, $motivo, (int) $atual->versao + 1, $agora);
            });
        } catch (QueryException $e) {
            throw new ConflitoRevisaoException('A escala foi alterada por outra sessão. Recarregue.', 0, $e);
        }
    }

    private function criarRegistro(OcorrenciaReuniao $ocorrencia, DesignacaoServico $designacao, Usuario $usuario, string $funcao, string $aptidaoRef, ?int $anteriorId, Usuario $autor, string $motivo, int $versao, CarbonImmutable $agora): EscalaReuniao
    {
        $escala = new EscalaReuniao;
        $escala->ocorrencia_id = $ocorrencia->getKey();
        $escala->designacao_servico_id = $designacao->getKey();
        $escala->pessoa_id = $designacao->pessoa_id;
        $escala->usuario_id = $usuario->getKey();
        $escala->funcao = $funcao;
        $escala->aptidao_ref = $aptidaoRef;
        $escala->inicio_utc = $this->utc($ocorrencia->inicio_utc)->utc();
        $escala->fim_utc = $this->utc($ocorrencia->fim_utc)->utc();
        $escala->anterior_id = $anteriorId;
        $escala->autor_id = $autor->getKey();
        $escala->motivo = $motivo;
        $escala->versao = max(1, $versao);
        $escala->registrada_em = $agora;
        $escala->save();

        $this->auditoria->registrar([
            'usuario_id' => $autor->getKey(),
            'ator_tipo' => 'usuario',
            'correlacao_id' => (string) Str::uuid(),
            'origem' => 'web',
            'modulo' => 'escala',
            'acao' => $anteriorId === null ? 'escala_reuniao.criada' : 'escala_reuniao.alterada',
            'justificativa' => mb_substr($motivo, 0, 500),
            'entidade' => 'escalas_reuniao',
            'entidade_id' => (string) $escala->getKey(),
            'depois' => [
                'ocorrencia_id' => (int) $ocorrencia->getKey(), 'funcao' => $funcao, 'pessoa_id' => (int) $designacao->pessoa_id,
                'designacao_servico_id' => (int) $designacao->getKey(), 'usuario_id' => (int) $usuario->getKey(),
                'anterior_id' => $anteriorId, 'versao' => (int) $escala->versao,
                'inicio_utc' => $this->utc($escala->inicio_utc)->utc()->format('Y-m-d H:i:s'),
                'fim_utc' => $this->utc($escala->fim_utc)->utc()->format('Y-m-d H:i:s'),
            ],
        ]);

        return $escala->refresh();
    }

    private function autorizarAlternancia(Usuario $ator, OcorrenciaReuniao $ocorrencia, EscalaReuniao $fala, EscalaReuniao $chat): void
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        if (! $atual instanceof Usuario || ! $pessoa instanceof Pessoa || ! $atual->ativo || ! $pessoa->ativo) {
            throw new AuthorizationException('Conta ou pessoa inativa.');
        }
        $gestor = $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id)
            && $this->capacidades->pode((int) $atual->pessoa_id, 'gestao_escala');
        $pessoaId = (int) $atual->pessoa_id;
        $integrante = $pessoaId === (int) $fala->pessoa_id || $pessoaId === (int) $chat->pessoa_id;
        if (! $gestor && ! $integrante) {
            throw new AuthorizationException('Somente integrante da própria dupla ou gestor vigente pode alternar.');
        }
        $agora = CarbonImmutable::now()->utc();
        $inicio = $this->utc($ocorrencia->inicio_utc);
        $fim = $this->utc($ocorrencia->fim_utc);
        if (! $gestor) {
            $abertura = $inicio->subMinutes((int) config('escala.janela_antes_minutos', 30));
            if ($agora->lessThan($abertura) || $agora->greaterThan($fim)) {
                throw new AuthorizationException('Fora da janela permitida para alternar a própria ocorrência.');
            }
        }
        // Revalida os DOIS integrantes sob bloqueio: capacidade encerrada/pessoa ou conta inativa impede permuta.
        foreach ([$fala, $chat] as $escala) {
            $designacao = DesignacaoServico::query()->with('pessoa')->find($escala->designacao_servico_id);
            $usuario = Usuario::query()->find($escala->usuario_id);
            $baseOk = $designacao instanceof DesignacaoServico
                && $designacao->status === 'ativo' && $designacao->encerrada_em === null
                && $designacao->pessoa instanceof Pessoa && $designacao->pessoa->ativo
                && $this->designacaoCobrePeriodo($designacao, $inicio, $fim)
                && $usuario instanceof Usuario && $usuario->ativo;
            $proprio = ! $gestor && (int) $escala->pessoa_id === $pessoaId;
            $ok = $baseOk && (! $proprio || $this->designacaoVigenteAgora($designacao));
            if (! $ok) {
                if ($proprio) {
                    throw new AuthorizationException('Capacidade encerrada: não é possível atuar nesta ocorrência.');
                }
                throw new \InvalidArgumentException('Há integrante com capacidade encerrada, pessoa ou conta inativa; use a substituição.');
            }
        }
    }

    private function utc(mixed $valor): CarbonImmutable
    {
        if ($valor instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($valor)->utc();
        }

        return CarbonImmutable::parse((string) $valor, 'UTC')->utc();
    }

    private function bloquearOcorrenciaAtiva(int $ocorrenciaId): OcorrenciaReuniao
    {
        $ocorrencia = OcorrenciaReuniao::query()->with('horario')->lockForUpdate()->find($ocorrenciaId);
        if (! $ocorrencia instanceof OcorrenciaReuniao) {
            throw new \InvalidArgumentException('Ocorrência inexistente.');
        }
        if ($ocorrencia->estado !== 'ativa') {
            throw new \InvalidArgumentException('Ocorrência cancelada não aceita escala.');
        }

        return $ocorrencia;
    }

    private function validarDesignacao(OcorrenciaReuniao $ocorrencia, int $designacaoId): DesignacaoServico
    {
        $designacao = DesignacaoServico::query()->with(['pessoa', 'encargo'])->find($designacaoId);
        if (! $designacao instanceof DesignacaoServico) {
            throw new \InvalidArgumentException('Designação inexistente.');
        }
        if ($ocorrencia->horario instanceof HorarioReuniao && (int) $designacao->encargo_id !== (int) $ocorrencia->horario->encargo_id) {
            throw new \InvalidArgumentException('A designação deve ser do encargo pertinente ao horário da reunião.');
        }
        if ($designacao->horario_reuniao_id !== null && $ocorrencia->horario instanceof HorarioReuniao
            && (int) $designacao->horario_reuniao_id !== (int) $ocorrencia->horario->getKey()) {
            throw new \InvalidArgumentException('A designação está vinculada a outro horário de reunião.');
        }
        if ($designacao->status !== 'ativo' || $designacao->encerrada_em !== null) {
            throw new \InvalidArgumentException('Designação não está ativa.');
        }
        if (! $designacao->pessoa instanceof Pessoa || ! $designacao->pessoa->ativo) {
            throw new \InvalidArgumentException('Pessoa designada não está ativa.');
        }
        if (! $this->designacaoCobrePeriodo($designacao, $this->utc($ocorrencia->inicio_utc), $this->utc($ocorrencia->fim_utc))) {
            throw new \InvalidArgumentException('Designação não é vigente no período da ocorrência.');
        }

        return $designacao;
    }

    private function designacaoCobrePeriodo(DesignacaoServico $designacao, CarbonInterface $inicio, CarbonInterface $fim): bool
    {
        $inicioRaw = $designacao->getAttribute('inicio');
        $terminoRaw = $designacao->getAttribute('termino');
        if ($inicioRaw === null || $terminoRaw === null) {
            return false;
        }
        $dInicio = $this->utc($inicioRaw);
        $dFim = $this->utc($terminoRaw);
        $fimRef = $this->utc($fim);

        return $dInicio->lessThanOrEqualTo($this->utc($inicio)) && $dFim->greaterThanOrEqualTo($fimRef);
    }

    private function designacaoVigenteAgora(DesignacaoServico $designacao): bool
    {
        if ($designacao->status !== 'ativo' || $designacao->encerrada_em !== null) {
            return false;
        }
        $inicioRaw = $designacao->getAttribute('inicio');
        $terminoRaw = $designacao->getAttribute('termino');
        if ($inicioRaw === null || $terminoRaw === null) {
            return false;
        }
        $agora = CarbonImmutable::now()->utc();

        return $agora->greaterThanOrEqualTo($this->utc($inicioRaw))
            && $agora->lessThan($this->utc($terminoRaw));
    }

    /** @return list<string> */
    private function motivosIndisponibilidade(EscalaReuniao $escala, OcorrenciaReuniao $ocorrencia): array
    {
        $motivos = [];
        $designacao = $escala->designacao;
        if (! $designacao instanceof DesignacaoServico || ! $this->designacaoCobrePeriodo($designacao, $this->utc($ocorrencia->inicio_utc), $this->utc($ocorrencia->fim_utc)) || $designacao->status !== 'ativo' || $designacao->encerrada_em !== null) {
            $motivos[] = 'mandato/designação não vigente no período (sem cobertura efetiva)';
        } elseif (! $this->designacaoVigenteAgora($designacao)) {
            $motivos[] = 'previsão fora da vigência atual';
        }
        $pessoa = Pessoa::query()->find($escala->pessoa_id);
        $usuario = Usuario::query()->find($escala->usuario_id);
        if (! $pessoa instanceof Pessoa || ! $pessoa->ativo) {
            $motivos[] = 'pessoa inativa';
        }
        if (! $usuario instanceof Usuario || ! $usuario->ativo) {
            $motivos[] = 'conta inativa';
        }

        return $motivos;
    }

    private function exigirContaAtiva(DesignacaoServico $designacao): Usuario
    {
        $usuario = $this->usuarioAtivoDaPessoa((int) $designacao->pessoa_id);
        if (! $usuario instanceof Usuario) {
            throw new \InvalidArgumentException('A pessoa designada não possui conta atual ativa para operar a plataforma.');
        }

        return $usuario;
    }

    private function usuarioAtivoDaPessoa(int $pessoaId): ?Usuario
    {
        return Usuario::query()->where('pessoa_id', $pessoaId)->where('ativo', true)->orderByDesc('id')->first();
    }

    private function exigirGestorVigente(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id)
            && $this->capacidades->pode((int) $atual->pessoa_id, 'gestao_escala');
        if (! $vigente) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }

        return $atual;
    }

    private function validarAptidao(string $ref): string
    {
        $ref = trim($ref);
        if (mb_strlen($ref) < 3 || mb_strlen($ref) > 200 || preg_match('/^[A-Za-z0-9_.\-\/ ]+$/', $ref) !== 1) {
            throw new \InvalidArgumentException('Informe a referência mínima da comprovação humana de aptidão (3 a 200 caracteres).');
        }

        return $ref;
    }

    private function validarMotivo(string $motivo): string
    {
        $motivo = trim($motivo);
        if ($motivo === '' || mb_strlen($motivo) > 500) {
            throw new \InvalidArgumentException('Informe o motivo (até 500 caracteres).');
        }

        return $motivo;
    }
}
