<?php

namespace App\Funcionalidades\Reunioes;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Encargo;
use App\Models\HorarioReuniao;
use App\Models\OcorrenciaReuniao;
use App\Models\Pessoa;
use App\Models\Reuniao;
use App\Models\TipoReuniao;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Agenda institucional (Story 2.2): tipos, reuniões, horários recorrentes e ocorrências com
 * identidade estável. Instantes são calculados pela zona IANA e persistidos em UTC; nunca há job
 * para consultar; senha de anfitrião/admin nunca é aceita; versão otimista e autoridade CG/SG sob lock.
 */
class ManterAgenda
{
    public const FORMATOS = ['online', 'presencial', 'hibrida'];

    public const ELEGIBILIDADES = ['aberta', 'fechada', 'estudo'];

    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
    ) {}

    /** @return Collection<int, TipoReuniao> */
    public function tipos(): Collection
    {
        return TipoReuniao::query()->orderBy('nome')->get();
    }

    /** @return Collection<int, Reuniao> */
    public function reunioes(): Collection
    {
        return Reuniao::query()->with('tipoPadrao')->orderBy('nome')->get();
    }

    /** @return Collection<int, HorarioReuniao> */
    public function horarios(): Collection
    {
        return HorarioReuniao::query()->with(['reuniao', 'encargo'])->orderBy('dia_semana')->orderBy('inicio_local')->get();
    }

    /** @return Collection<int, OcorrenciaReuniao> */
    public function ocorrenciasRecentes(): Collection
    {
        return OcorrenciaReuniao::query()->with(['reuniao', 'tipo'])->orderByDesc('inicio_utc')->limit(50)->get();
    }

    public function criarTipo(string $nome, string $formato, string $elegibilidade, Usuario $ator): TipoReuniao
    {
        $this->validarTipo($nome, $formato, $elegibilidade);

        return DB::transaction(function () use ($nome, $formato, $elegibilidade, $ator): TipoReuniao {
            $ator = $this->exigirAutoridadeVigente($ator);
            $tipo = new TipoReuniao;
            $tipo->nome = trim($nome);
            $tipo->formato = $formato;
            $tipo->elegibilidade = $elegibilidade;
            $tipo->ativo = true;
            $tipo->versao = 1;
            $tipo->save();
            $this->auditar($ator, 'tipo_reuniao.criado', 'tipos_reuniao', $tipo->getKey(), null, ['nome' => $tipo->nome, 'formato' => $formato, 'elegibilidade' => $elegibilidade, 'ativo' => true, 'versao' => 1]);

            return $tipo->refresh();
        });
    }

    public function atualizarTipo(int $id, string $nome, string $formato, string $elegibilidade, bool $ativo, int $versaoEsperada, Usuario $ator): TipoReuniao
    {
        $this->validarTipo($nome, $formato, $elegibilidade);

        return DB::transaction(function () use ($id, $nome, $formato, $elegibilidade, $ativo, $versaoEsperada, $ator): TipoReuniao {
            $ator = $this->exigirAutoridadeVigente($ator);
            $tipo = TipoReuniao::query()->lockForUpdate()->find($id);
            if (! $tipo instanceof TipoReuniao) {
                throw new \InvalidArgumentException('Tipo de reunião inexistente.');
            }
            $this->conferirVersao((int) $tipo->versao, $versaoEsperada);
            $antes = ['nome' => $tipo->nome, 'formato' => $tipo->formato, 'elegibilidade' => $tipo->elegibilidade, 'ativo' => (bool) $tipo->ativo, 'versao' => (int) $tipo->versao];
            $tipo->nome = trim($nome);
            $tipo->formato = $formato;
            $tipo->elegibilidade = $elegibilidade;
            $tipo->ativo = $ativo;
            $tipo->versao = (int) $tipo->versao + 1;
            $tipo->save();
            $afetadas = $this->cancelarFuturas(
                OcorrenciaReuniao::query()->where('tipo_reuniao_id', $tipo->getKey()),
                $ator,
                ($ativo ? 'Tipo alterado: ' : 'Tipo inativado: ').$nome,
            );
            $this->auditar($ator, 'tipo_reuniao.atualizado', 'tipos_reuniao', $tipo->getKey(), $antes, ['nome' => $tipo->nome, 'formato' => $formato, 'elegibilidade' => $elegibilidade, 'ativo' => $ativo, 'versao' => (int) $tipo->versao, 'ocorrencias_futuras_canceladas' => $afetadas]);

            return $tipo->refresh();
        });
    }

    /**
     * @param  array{zoom_url_publica?: ?string, zoom_id_publico?: ?string, orientacao_publica?: ?string}  $dados
     */
    public function criarReuniao(string $nome, int $tipoPadraoId, array $dados, Usuario $ator): Reuniao
    {
        $nome = trim($nome);
        if ($nome === '' || mb_strlen($nome) > 120) {
            throw new \InvalidArgumentException('Informe um nome de reunião de até 120 caracteres.');
        }
        $zoomUrl = $this->validarZoomUrlOpcional($dados['zoom_url_publica'] ?? null);
        $zoomId = $this->validarTextoOpcional($dados['zoom_id_publico'] ?? null, 60, 'ID público do Zoom');
        $orientacao = $this->validarTextoOpcional($dados['orientacao_publica'] ?? null, 500, 'Orientação pública');

        return DB::transaction(function () use ($nome, $tipoPadraoId, $zoomUrl, $zoomId, $orientacao, $ator): Reuniao {
            $ator = $this->exigirAutoridadeVigente($ator);
            $tipo = TipoReuniao::query()->find($tipoPadraoId);
            if (! $tipo instanceof TipoReuniao) {
                throw new \InvalidArgumentException('Tipo padrão inexistente.');
            }
            $reuniao = new Reuniao;
            $reuniao->tipo_padrao_id = $tipo->getKey();
            $reuniao->nome = $nome;
            $reuniao->ativo = true;
            $reuniao->zoom_url_publica = $zoomUrl;
            $reuniao->zoom_id_publico = $zoomId;
            $reuniao->orientacao_publica = $orientacao;
            $reuniao->versao = 1;
            $reuniao->save();
            $this->auditar($ator, 'reuniao.criada', 'reunioes', $reuniao->getKey(), null, ['nome' => $nome, 'tipo_padrao_id' => $tipoPadraoId, 'ativo' => true, 'versao' => 1, 'tem_zoom_url' => $zoomUrl !== null]);

            return $reuniao->refresh();
        });
    }

    /**
     * @param  array{zoom_url_publica?: ?string, zoom_id_publico?: ?string, orientacao_publica?: ?string}  $dados
     */
    public function atualizarReuniao(int $id, string $nome, int $tipoPadraoId, array $dados, bool $ativo, int $versaoEsperada, Usuario $ator): Reuniao
    {
        $nome = trim($nome);
        if ($nome === '' || mb_strlen($nome) > 120) {
            throw new \InvalidArgumentException('Informe um nome de reunião de até 120 caracteres.');
        }
        $zoomUrl = $this->validarZoomUrlOpcional($dados['zoom_url_publica'] ?? null);
        $zoomId = $this->validarTextoOpcional($dados['zoom_id_publico'] ?? null, 60, 'ID público do Zoom');
        $orientacao = $this->validarTextoOpcional($dados['orientacao_publica'] ?? null, 500, 'Orientação pública');

        return DB::transaction(function () use ($id, $nome, $tipoPadraoId, $zoomUrl, $zoomId, $orientacao, $ativo, $versaoEsperada, $ator): Reuniao {
            $ator = $this->exigirAutoridadeVigente($ator);
            $reuniao = Reuniao::query()->lockForUpdate()->find($id);
            if (! $reuniao instanceof Reuniao) {
                throw new \InvalidArgumentException('Reunião inexistente.');
            }
            $this->conferirVersao((int) $reuniao->versao, $versaoEsperada);
            if (! TipoReuniao::query()->whereKey($tipoPadraoId)->exists()) {
                throw new \InvalidArgumentException('Tipo padrão inexistente.');
            }
            $antes = ['nome' => $reuniao->nome, 'tipo_padrao_id' => (int) $reuniao->tipo_padrao_id, 'ativo' => (bool) $reuniao->ativo, 'versao' => (int) $reuniao->versao];
            $reuniao->nome = $nome;
            $reuniao->tipo_padrao_id = $tipoPadraoId;
            $reuniao->zoom_url_publica = $zoomUrl;
            $reuniao->zoom_id_publico = $zoomId;
            $reuniao->orientacao_publica = $orientacao;
            $reuniao->ativo = $ativo;
            $reuniao->versao = (int) $reuniao->versao + 1;
            $reuniao->save();
            $afetadas = 0;
            if (! $ativo || $tipoPadraoId !== (int) $antes['tipo_padrao_id']) {
                $afetadas = $this->cancelarFuturas(
                    OcorrenciaReuniao::query()->where('reuniao_id', $reuniao->getKey()),
                    $ator,
                    $ativo ? 'Reunião alterada (tipo/identidade): '.$nome : 'Reunião inativada: '.$nome,
                );
            }
            $this->auditar($ator, 'reuniao.atualizada', 'reunioes', $reuniao->getKey(), $antes, ['nome' => $nome, 'tipo_padrao_id' => $tipoPadraoId, 'ativo' => $ativo, 'versao' => (int) $reuniao->versao, 'tem_zoom_url' => $zoomUrl !== null, 'ocorrencias_futuras_canceladas' => $afetadas]);

            return $reuniao->refresh();
        });
    }

    public function criarHorario(int $reuniaoId, int $encargoId, int $diaSemana, string $inicioLocal, string $fimLocal, string $fuso, Usuario $ator): HorarioReuniao
    {
        [$inicio, $fim] = $this->validarHorario($diaSemana, $inicioLocal, $fimLocal, $fuso);

        return DB::transaction(function () use ($reuniaoId, $encargoId, $diaSemana, $inicio, $fim, $fuso, $ator): HorarioReuniao {
            $ator = $this->exigirAutoridadeVigente($ator);
            if (! Reuniao::query()->whereKey($reuniaoId)->exists()) {
                throw new \InvalidArgumentException('Reunião inexistente.');
            }
            if (! Encargo::query()->whereKey($encargoId)->exists()) {
                throw new \InvalidArgumentException('Encargo pertinente inexistente.');
            }
            $horario = new HorarioReuniao;
            $horario->reuniao_id = $reuniaoId;
            $horario->encargo_id = $encargoId;
            $horario->dia_semana = $diaSemana;
            $horario->inicio_local = $inicio;
            $horario->fim_local = $fim;
            $horario->fuso = $fuso;
            $horario->ativo = true;
            $horario->versao = 1;
            $horario->save();
            $this->auditar($ator, 'horario_reuniao.criado', 'horarios_reuniao', $horario->getKey(), null, [
                'reuniao_id' => $reuniaoId, 'encargo_id' => $encargoId, 'dia_semana' => $diaSemana,
                'inicio_local' => $inicio, 'fim_local' => $fim, 'fuso' => $fuso, 'ativo' => true, 'versao' => 1,
            ]);

            return $horario->refresh();
        });
    }

    public function atualizarHorario(int $id, int $reuniaoId, int $encargoId, int $diaSemana, string $inicioLocal, string $fimLocal, string $fuso, bool $ativo, int $versaoEsperada, string $motivo, Usuario $ator): HorarioReuniao
    {
        [$inicio, $fim] = $this->validarHorario($diaSemana, $inicioLocal, $fimLocal, $fuso);
        $motivo = trim($motivo);
        if ($motivo === '' || mb_strlen($motivo) > 500) {
            throw new \InvalidArgumentException('Informe o motivo da alteração (até 500 caracteres).');
        }

        return DB::transaction(function () use ($id, $reuniaoId, $encargoId, $diaSemana, $inicio, $fim, $fuso, $ativo, $versaoEsperada, $motivo, $ator): HorarioReuniao {
            $ator = $this->exigirAutoridadeVigente($ator);
            $horario = HorarioReuniao::query()->lockForUpdate()->find($id);
            if (! $horario instanceof HorarioReuniao) {
                throw new \InvalidArgumentException('Horário inexistente.');
            }
            $this->conferirVersao((int) $horario->versao, $versaoEsperada);
            if (! Reuniao::query()->whereKey($reuniaoId)->exists()) {
                throw new \InvalidArgumentException('Reunião inexistente.');
            }
            if (! Encargo::query()->whereKey($encargoId)->exists()) {
                throw new \InvalidArgumentException('Encargo pertinente inexistente.');
            }
            $regraMudou = $reuniaoId !== (int) $horario->reuniao_id
                || $encargoId !== (int) $horario->encargo_id
                || $diaSemana !== (int) $horario->dia_semana
                || $inicio !== (string) $horario->inicio_local
                || $fim !== (string) $horario->fim_local
                || $fuso !== (string) $horario->fuso;

            $antes = ['reuniao_id' => (int) $horario->reuniao_id, 'encargo_id' => (int) $horario->encargo_id, 'dia_semana' => (int) $horario->dia_semana,
                'inicio_local' => $horario->inicio_local, 'fim_local' => $horario->fim_local, 'fuso' => $horario->fuso, 'ativo' => (bool) $horario->ativo, 'versao' => (int) $horario->versao];
            $horario->reuniao_id = $reuniaoId;
            $horario->encargo_id = $encargoId;
            $horario->dia_semana = $diaSemana;
            $horario->inicio_local = $inicio;
            $horario->fim_local = $fim;
            $horario->fuso = $fuso;
            $horario->ativo = $ativo;
            $horario->versao = (int) $horario->versao + 1;
            $horario->save();

            // Ocorrências futuras afetadas são canceladas (preservadas, nunca reidentificadas); passadas ficam intactas.
            $afetadas = 0;
            if ($regraMudou || ! $ativo) {
                $afetadas = $this->cancelarFuturas(
                    OcorrenciaReuniao::query()->where('horario_reuniao_id', $horario->getKey()),
                    $ator,
                    ($ativo ? 'Regra alterada: ' : 'Horário inativado: ').$motivo,
                );
            }

            $this->auditar($ator, 'horario_reuniao.atualizado', 'horarios_reuniao', $horario->getKey(), $antes, [
                'reuniao_id' => $reuniaoId, 'encargo_id' => $encargoId, 'dia_semana' => $diaSemana,
                'inicio_local' => $inicio, 'fim_local' => $fim, 'fuso' => $fuso, 'ativo' => $ativo, 'versao' => (int) $horario->versao,
                'ocorrencias_futuras_canceladas' => $afetadas, 'motivo' => $motivo,
            ]);

            return $horario->refresh();
        });
    }

    /**
     * Gera ou relê a ocorrência de um horário em determinada data local (idempotente e à prova de disputa).
     * Bloqueia a regra (FOR UPDATE) e revalida estado/versões dentro da transação: nunca materializa com dados
     * antigos em corrida com alteração/inativação. Única por (horário, data local, origem); sem job.
     */
    public function obterOuCriarOcorrencia(int $horarioId, string $dataLocal, string $origem = 'recorrente'): OcorrenciaReuniao
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataLocal) !== 1) {
            throw new \InvalidArgumentException('Data local deve estar no formato AAAA-MM-DD.');
        }
        if (preg_match('/^[a-z0-9_\-]{1,64}$/', $origem) !== 1) {
            throw new \InvalidArgumentException('Origem inválida.');
        }

        try {
            return DB::transaction(function () use ($horarioId, $dataLocal, $origem): OcorrenciaReuniao {
                $horario = HorarioReuniao::query()->with('reuniao')->lockForUpdate()->find($horarioId);
                if (! $horario instanceof HorarioReuniao || ! $horario->reuniao instanceof Reuniao) {
                    throw new \InvalidArgumentException('Horário inexistente.');
                }
                $existente = OcorrenciaReuniao::query()
                    ->where('horario_reuniao_id', $horario->getKey())
                    ->where('data_local', $dataLocal)
                    ->where('origem', $origem)
                    ->first();
                if ($existente instanceof OcorrenciaReuniao) {
                    return $existente;
                }
                if (! $horario->ativo) {
                    throw new \InvalidArgumentException('Horário inativado não gera novas ocorrências.');
                }
                $reuniao = $horario->reuniao;
                if (! $reuniao->ativo) {
                    throw new \InvalidArgumentException('Reunião inativa não gera novas ocorrências.');
                }
                $tipo = TipoReuniao::query()->find($reuniao->tipo_padrao_id);
                if (! $tipo instanceof TipoReuniao || ! $tipo->ativo) {
                    throw new \InvalidArgumentException('Tipo de reunião inativo não gera novas ocorrências.');
                }
                $dia = CarbonImmutable::parse($dataLocal, new DateTimeZone((string) $horario->fuso))->dayOfWeekIso;
                if ($dia !== (int) $horario->dia_semana) {
                    throw new \InvalidArgumentException('A data local não corresponde ao dia da semana da regra.');
                }

                [$inicioUtc, $fimUtc] = $this->instantesUtc((string) $horario->fuso, $dataLocal, substr((string) $horario->inicio_local, 0, 5), substr((string) $horario->fim_local, 0, 5));

                $ocorrencia = new OcorrenciaReuniao;
                $ocorrencia->horario_reuniao_id = $horario->getKey();
                $ocorrencia->reuniao_id = (int) $horario->reuniao_id;
                $ocorrencia->tipo_reuniao_id = (int) $reuniao->tipo_padrao_id;
                $ocorrencia->origem = $origem;
                $ocorrencia->data_local = $dataLocal;
                $ocorrencia->fuso = $horario->fuso;
                $ocorrencia->inicio_utc = $inicioUtc;
                $ocorrencia->fim_utc = $fimUtc;
                $ocorrencia->estado = 'ativa';
                $ocorrencia->versao = 1;
                $ocorrencia->tipo_versao = (int) $tipo->versao;
                $ocorrencia->reuniao_versao = (int) $reuniao->versao;
                $ocorrencia->save();

                $this->auditoria->registrar([
                    'usuario_id' => null,
                    'ator_tipo' => 'sistema',
                    'correlacao_id' => (string) Str::uuid(),
                    'origem' => 'sistema',
                    'modulo' => 'agenda',
                    'acao' => 'ocorrencia_reuniao.gerada',
                    'entidade' => 'ocorrencias_reuniao',
                    'entidade_id' => (string) $ocorrencia->getKey(),
                    'depois' => [
                        'horario_reuniao_id' => (int) $horario->getKey(), 'data_local' => $dataLocal,
                        'inicio_utc' => $inicioUtc->format('Y-m-d H:i:s'), 'fim_utc' => $fimUtc->format('Y-m-d H:i:s'),
                        'estado' => 'ativa', 'versao' => 1, 'tipo_versao' => (int) $tipo->versao, 'reuniao_versao' => (int) $reuniao->versao,
                    ],
                ]);

                return $ocorrencia->refresh();
            });
        } catch (QueryException $e) {
            // Disputa: outra conexão inseriu a mesma chave lógica; relê a linha vencedora.
            $vencedora = OcorrenciaReuniao::query()
                ->where('horario_reuniao_id', $horarioId)
                ->where('data_local', $dataLocal)
                ->where('origem', $origem)
                ->first();
            if ($vencedora instanceof OcorrenciaReuniao) {
                return $vencedora;
            }
            throw $e;
        }
    }

    public function cancelarOcorrencia(int $id, string $motivo, int $versaoEsperada, Usuario $ator): OcorrenciaReuniao
    {
        $motivo = trim($motivo);
        if ($motivo === '' || mb_strlen($motivo) > 500) {
            throw new \InvalidArgumentException('Informe o motivo do cancelamento (até 500 caracteres).');
        }

        return DB::transaction(function () use ($id, $motivo, $versaoEsperada, $ator): OcorrenciaReuniao {
            $ator = $this->exigirAutoridadeVigente($ator);
            $ocorrencia = OcorrenciaReuniao::query()->lockForUpdate()->find($id);
            if (! $ocorrencia instanceof OcorrenciaReuniao) {
                throw new \InvalidArgumentException('Ocorrência inexistente.');
            }
            $this->conferirVersao((int) $ocorrencia->versao, $versaoEsperada);
            if ($ocorrencia->estado === 'cancelada') {
                if ((string) $ocorrencia->motivo_cancelamento === $motivo) {
                    return $ocorrencia;
                }
                throw new \InvalidArgumentException('Ocorrência já cancelada com outro motivo.');
            }
            $antes = ['estado' => $ocorrencia->estado, 'versao' => (int) $ocorrencia->versao];
            $ocorrencia->estado = 'cancelada';
            $ocorrencia->motivo_cancelamento = $motivo;
            $ocorrencia->versao = (int) $ocorrencia->versao + 1;
            $ocorrencia->save();
            $this->auditar($ator, 'ocorrencia_reuniao.cancelada', 'ocorrencias_reuniao', $ocorrencia->getKey(), $antes, ['estado' => 'cancelada', 'versao' => (int) $ocorrencia->versao], $motivo);

            return $ocorrencia->refresh();
        });
    }

    /**
     * Cancela ocorrências futuras ativas de uma consulta (preservando histórico/ID), com auditoria individual.
     *
     * @param  Builder<OcorrenciaReuniao>  $consulta
     */
    private function cancelarFuturas($consulta, Usuario $ator, string $motivo): int
    {
        $agora = CarbonImmutable::now()->utc();
        $futuras = $consulta
            ->where('estado', 'ativa')
            ->where('inicio_utc', '>=', $agora)
            ->lockForUpdate()
            ->get();
        $afetadas = 0;
        foreach ($futuras as $ocorrencia) {
            $antes = ['estado' => $ocorrencia->estado, 'versao' => (int) $ocorrencia->versao];
            $ocorrencia->estado = 'cancelada';
            $ocorrencia->motivo_cancelamento = mb_substr($motivo, 0, 500);
            $ocorrencia->versao = (int) $ocorrencia->versao + 1;
            $ocorrencia->save();
            $this->auditar($ator, 'ocorrencia_reuniao.cancelada', 'ocorrencias_reuniao', $ocorrencia->getKey(), $antes, [
                'estado' => 'cancelada', 'versao' => (int) $ocorrencia->versao, 'motivo' => mb_substr($motivo, 0, 500),
            ], mb_substr($motivo, 0, 500));
            $afetadas++;
        }

        return $afetadas;
    }

    /** Aceita null; valida https, host de Zoom homologado e recusa credenciais/senha embutida (pwd=). */
    public function validarZoomUrlOpcional(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }
        $url = trim($url);
        if (mb_strlen($url) > 500 || preg_match('/[\x00-\x1F\x7F\s]/', $url) === 1) {
            throw new \InvalidArgumentException('URL pública do Zoom inválida.');
        }
        $partes = parse_url($url);
        if (! is_array($partes) || strtolower((string) ($partes['scheme'] ?? '')) !== 'https') {
            throw new \InvalidArgumentException('A URL pública do Zoom deve usar https://.');
        }
        if (isset($partes['user']) || isset($partes['pass']) || (isset($partes['port']) && (int) $partes['port'] !== 443)) {
            throw new \InvalidArgumentException('A URL pública do Zoom não pode conter credenciais ou porta não padrão.');
        }
        $host = strtolower((string) ($partes['host'] ?? ''));
        $permitidos = config('agenda.hosts_zoom', ['zoom.us']);
        $ok = false;
        if (is_array($permitidos)) {
            foreach ($permitidos as $permitido) {
                if ($host === strtolower(trim((string) $permitido)) && $host !== '') {
                    $ok = true;
                    break;
                }
            }
        }
        if (! $ok) {
            throw new \InvalidArgumentException('Host da URL pública do Zoom não autorizado.');
        }
        $query = strtolower((string) ($partes['query'] ?? ''));
        if ($query !== '' && preg_match('/(^|&)(pwd|senha|password|passcode)=/i', $query) === 1) {
            throw new \InvalidArgumentException('Link com senha/credencial embutida não pode ser divulgado como público.');
        }

        return $url;
    }

    /** @return array{0: string, 1: string} */
    private function validarHorario(int $diaSemana, string $inicioLocal, string $fimLocal, string $fuso): array
    {
        if ($diaSemana < 1 || $diaSemana > 7) {
            throw new \InvalidArgumentException('Dia da semana deve estar entre 1 (segunda) e 7 (domingo).');
        }
        $inicio = $this->normalizarHora($inicioLocal);
        $fim = $this->normalizarHora($fimLocal);
        if ($fim <= $inicio) {
            throw new \InvalidArgumentException('O fim deve ser posterior ao início no mesmo dia local.');
        }
        if (! in_array($fuso, DateTimeZone::listIdentifiers(), true)) {
            throw new \InvalidArgumentException('Fuso IANA inválido.');
        }

        return [$inicio, $fim];
    }

    private function normalizarHora(string $hora): string
    {
        $hora = trim($hora);
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hora) === 1) {
            return $hora.':00';
        }
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d):([0-5]\d)$/', $hora) === 1) {
            return $hora;
        }
        throw new \InvalidArgumentException('Horário inválido (use HH:MM).');
    }

    /**
     * Converte data/horário local para UTC; recusa horário local inexistente ou ambíguo (DST).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function instantesUtc(string $fuso, string $dataLocal, string $inicioHm, string $fimHm): array
    {
        $inicio = $this->localParaUtc($fuso, $dataLocal, $inicioHm);
        $fim = $this->localParaUtc($fuso, $dataLocal, $fimHm);

        return [$inicio, $fim];
    }

    private function localParaUtc(string $fuso, string $dataLocal, string $horaHm): CarbonImmutable
    {
        $tz = new DateTimeZone($fuso);
        $alvo = $dataLocal.' '.$horaHm;
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $alvo, $tz);
        $erros = DateTimeImmutable::getLastErrors();
        if (! $dt instanceof DateTimeImmutable || (is_array($erros) && ($erros['warning_count'] > 0 || $erros['error_count'] > 0))) {
            throw new \InvalidArgumentException('Data/horário local inválido.');
        }
        if ($dt->format('Y-m-d H:i') !== $alvo) {
            throw new \InvalidArgumentException('Horário local inexistente no fuso informado.');
        }
        $ts = $dt->getTimestamp();
        foreach ([-3600, 1800, 3600] as $delta) {
            $outro = (new DateTimeImmutable('@'.($ts + $delta)))->setTimezone($tz);
            if ($outro->format('Y-m-d H:i') === $alvo) {
                throw new \InvalidArgumentException('Horário local ambíguo no fuso informado; escolha outro horário.');
            }
        }

        return CarbonImmutable::instance($dt->setTimezone(new DateTimeZone('UTC')));
    }

    private function validarTipo(string $nome, string $formato, string $elegibilidade): void
    {
        $nome = trim($nome);
        if ($nome === '' || mb_strlen($nome) > 80) {
            throw new \InvalidArgumentException('Informe um nome de tipo de até 80 caracteres.');
        }
        if (! in_array($formato, self::FORMATOS, true)) {
            throw new \InvalidArgumentException('Formato inválido (online, presencial ou híbrida).');
        }
        if (! in_array($elegibilidade, self::ELEGIBILIDADES, true)) {
            throw new \InvalidArgumentException('Elegibilidade inválida (aberta, fechada ou estudo).');
        }
    }

    private function validarTextoOpcional(?string $texto, int $max, string $campo): ?string
    {
        if ($texto === null || trim($texto) === '') {
            return null;
        }
        $texto = trim($texto);
        if (mb_strlen($texto) > $max) {
            throw new \InvalidArgumentException($campo.' acima do limite de '.$max.' caracteres.');
        }
        if (preg_match('/[<>]/', $texto) === 1 || stripos($texto, 'javascript:') !== false) {
            throw new \InvalidArgumentException($campo.' deve ser texto puro, sem HTML/script.');
        }

        return $texto;
    }

    private function conferirVersao(int $atual, int $esperada): void
    {
        if ($atual !== $esperada) {
            throw new ConflitoRevisaoException('O registro foi alterado por outra sessão. Recarregue antes de salvar.');
        }
    }

    private function exigirAutoridadeVigente(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id)
            && $this->capacidades->pode((int) $atual->pessoa_id, 'gestao_agenda');
        if (! $vigente) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }

        return $atual;
    }

    /** @param array<string, mixed>|null $antes @param array<string, mixed>|null $depois */
    private function auditar(Usuario $ator, string $acao, string $entidade, int|string $id, ?array $antes, ?array $depois, ?string $motivo = null): void
    {
        $this->auditoria->registrar([
            'usuario_id' => $ator->getKey(),
            'ator_tipo' => 'usuario',
            'correlacao_id' => (string) Str::uuid(),
            'origem' => 'web',
            'modulo' => 'agenda',
            'acao' => $acao,
            'justificativa' => $motivo !== null ? mb_substr($motivo, 0, 500) : null,
            'entidade' => $entidade,
            'entidade_id' => (string) $id,
            'antes' => $antes,
            'depois' => $depois,
        ]);
    }
}
