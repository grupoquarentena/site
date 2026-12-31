<?php

namespace App\Funcionalidades\Reunioes;

use App\Funcionalidades\Comunicacao\ManterConfiguracao;
use App\Models\HorarioReuniao;
use App\Models\OcorrenciaReuniao;
use App\Models\ReferenciaPublica;
use App\Models\Reuniao;
use App\Models\TipoReuniao;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Projeção pública da landing (Story 2.4): lê configuração/referências públicas e a agenda
 * confirmada sem cache, sem login e sem serviço externo. Materializa a janela de 7 dias das
 * regras ativas na consulta (sem job) e nunca expõe escala, pessoas, contatos ou segredos.
 */
class ConsultarAgendaPublica
{
    public const FUSO = 'America/Bahia';

    private const DIAS_JANELA = 7;

    public function __construct(
        private readonly ManterConfiguracao $configuracao,
        private readonly ManterAgenda $agenda,
    ) {}

    /**
     * @return array{
     *   configuracoes: array<string, string>,
     *   referencias: Collection<int, ReferenciaPublica>,
     *   contexto: array<string, mixed>|null,
     *   contexto_tipo: string,
     *   dias: list<array{data_local: string, rotulo: string, itens: list<array<string, mixed>>}>,
     *   agora_local: string
     * }
     */
    public function consultar(): array
    {
        $tz = new DateTimeZone(self::FUSO);
        $agoraUtc = CarbonImmutable::now('UTC');
        $agoraLocal = $agoraUtc->setTimezone($tz);
        $hoje = $agoraLocal->format('Y-m-d');

        // Materializa a janela de 7 dias das regras ativas (idempotente, sem job); ocorrências canceladas são relidas como tal.
        $horarios = HorarioReuniao::query()
            ->where('ativo', true)
            ->whereHas('reuniao', fn ($q) => $q->where('ativo', true)->whereHas('tipoPadrao', fn ($t) => $t->where('ativo', true)))
            ->get();
        for ($i = 0; $i < self::DIAS_JANELA; $i++) {
            $data = $agoraLocal->startOfDay()->addDays($i)->format('Y-m-d');
            $dia = CarbonImmutable::parse($data, $tz)->dayOfWeekIso;
            foreach ($horarios as $horario) {
                if ((int) $horario->dia_semana !== $dia) {
                    continue;
                }
                try {
                    $this->agenda->obterOuCriarOcorrencia((int) $horario->id, $data);
                } catch (\InvalidArgumentException) {
                    // Regra desativada/cancelada/inválida na corrida: simplesmente não projeta.
                    continue;
                }
            }
        }

        $ultimoDia = $agoraLocal->startOfDay()->addDays(self::DIAS_JANELA - 1)->format('Y-m-d');
        // Snapshot único de leitura (no PostgreSQL, REPEATABLE READ): configuração, referências e agenda
        // são lidas do mesmo instante lógico; edição/cancelamento concorrente não gera HTML misto.
        $ler = function () use ($hoje, $ultimoDia): array {
            $configuracoes = $this->configuracao->atuaisPublicos();
            $referencias = $this->configuracao->referenciasPublicas();
            $ocorrencias = OcorrenciaReuniao::query()
                ->with(['reuniao.tipoPadrao', 'tipo', 'horario'])
                ->where('estado', 'ativa')
                ->where('data_local', '>=', $hoje)
                ->where('data_local', '<=', $ultimoDia)
                ->whereHas('reuniao', fn ($q) => $q->where('ativo', true))
                ->whereHas('horario', fn ($q) => $q->where('ativo', true))
                ->whereHas('tipo', fn ($q) => $q->where('ativo', true))
                ->orderBy('inicio_utc')
                ->get();

            return [$configuracoes, $referencias, $ocorrencias];
        };
        $nivelExterno = DB::transactionLevel();
        if (DB::connection()->getDriverName() === 'pgsql' && $nivelExterno === 0) {
            [$configuracoes, $referencias, $ocorrencias] = DB::transaction(function () use ($ler): array {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');

                return $ler();
            });
        } else {
            [$configuracoes, $referencias, $ocorrencias] = DB::transaction($ler);
        }

        $projetadas = [];
        foreach ($ocorrencias as $ocorrencia) {
            $projetadas[] = $this->projetar($ocorrencia);
        }

        $contexto = null;
        $contextoTipo = 'nenhum';
        foreach ($projetadas as $item) {
            if ($item['_inicio_utc'] <= $agoraUtc && $item['_fim_utc'] > $agoraUtc) {
                $contexto = $item;
                $contextoTipo = 'em_andamento';
                break;
            }
        }
        if ($contexto === null) {
            foreach ($projetadas as $item) {
                if ($item['_inicio_utc'] > $agoraUtc) {
                    $contexto = $item;
                    $contextoTipo = 'proxima';
                    break;
                }
            }
        }

        $dias = [];
        $rotulos = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
        foreach ($projetadas as $item) {
            $data = (string) $item['data_local'];
            if (! isset($dias[$data])) {
                $dt = CarbonImmutable::parse($data, $tz);
                $dias[$data] = [
                    'data_local' => $data,
                    'rotulo' => $rotulos[(int) $dt->dayOfWeek] ?? $data,
                    'itens' => [],
                ];
            }
            $dias[$data]['itens'][] = $this->publico($item);
        }

        return [
            'configuracoes' => $configuracoes,
            'referencias' => $referencias,
            'contexto' => $contexto !== null ? $this->publico($contexto) : null,
            'contexto_tipo' => $contextoTipo,
            'dias' => array_values($dias),
            'agora_local' => $agoraLocal->format('d/m/Y H:i'),
        ];
    }

    private function utc(mixed $valor): CarbonImmutable
    {
        if ($valor instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($valor)->utc();
        }

        return CarbonImmutable::parse((string) $valor, 'UTC')->utc();
    }

    /** @return array<string, mixed> */
    private function projetar(OcorrenciaReuniao $ocorrencia): array
    {
        $tz = new DateTimeZone(self::FUSO);
        $inicioUtc = $this->utc($ocorrencia->getAttribute('inicio_utc'));
        $fimUtc = $this->utc($ocorrencia->getAttribute('fim_utc'));
        $inicioLocal = $inicioUtc->setTimezone($tz);
        $fimLocal = $fimUtc->setTimezone($tz);
        $reuniao = $ocorrencia->reuniao;
        $tipo = $ocorrencia->tipo;

        return [
            '_inicio_utc' => $inicioUtc,
            '_fim_utc' => $fimUtc,
            'id' => (int) $ocorrencia->getKey(),
            'data_local' => (string) $ocorrencia->data_local,
            'data_formatada' => $inicioLocal->format('d/m/Y'),
            'inicio_local' => $inicioLocal->format('H:i'),
            'fim_local' => $fimLocal->format('H:i'),
            'fuso' => self::FUSO,
            'reuniao_nome' => $reuniao instanceof Reuniao ? $reuniao->nome : 'Reunião',
            'tipo_nome' => $tipo instanceof TipoReuniao ? $tipo->nome : 'Reunião',
            'elegibilidade' => $tipo instanceof TipoReuniao ? $tipo->elegibilidade : 'fechada',
            'formato' => $tipo instanceof TipoReuniao ? $tipo->formato : 'online',
            'zoom_url' => $reuniao instanceof Reuniao ? $reuniao->zoom_url_publica : null,
            'zoom_id' => $reuniao instanceof Reuniao ? $reuniao->zoom_id_publico : null,
            'orientacao' => $reuniao instanceof Reuniao ? $reuniao->orientacao_publica : null,
        ];
    }

    /** @param array<string, mixed> $item @return array<string, mixed> */
    private function publico(array $item): array
    {
        unset($item['_inicio_utc'], $item['_fim_utc']);

        return $item;
    }
}
