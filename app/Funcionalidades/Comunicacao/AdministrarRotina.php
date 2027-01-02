<?php

namespace App\Funcionalidades\Comunicacao;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\GrupoMensagem;
use App\Models\Pessoa;
use App\Models\RotinaProgramada;
use App\Models\Usuario;
use App\Policies\RotinaPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Administração de rotinas por dono e ação (Story 4.7); catálogo de donos no servidor. */
class AdministrarRotina
{
    /** @var array<string, string> */
    public const DONOS = ['comunicacao' => 'CG/SG', 'financeiro' => 'Tesouraria (TR)', 'kit' => 'Coordenação Kit (CKI)'];

    public function __construct(
        private readonly Capacidades $capacidades,
        private readonly RegistrarAuditoria $auditoria,
        private readonly EnviarMensagem $mensagens,
        private readonly VersionarModelo $versionar,
        private readonly ProgramarLembretes $lembretes,
        private readonly ProgramarDivulgacao $divulgacoes,
    ) {}

    /** @return array<string, mixed> */
    public function estado(Usuario $ator): array
    {
        $this->exigirLeitura($ator);
        $rotinas = RotinaProgramada::query()->orderBy('id')->limit(100)->get()->map(fn (RotinaProgramada $r): array => [
            'id' => (int) $r->getKey(), 'chave' => (string) $r->chave, 'nome' => (string) $r->nome,
            'dono_modulo' => (string) $r->dono_modulo, 'dono_rotulo' => self::DONOS[(string) $r->dono_modulo] ?? 'não catalogado',
            'ativo' => (bool) $r->ativo, 'versao' => (int) $r->versao,
            'permitido_agenda' => $this->permitido($ator, $r, 'editarAgenda'),
            'permitido_modelo' => $this->permitido($ator, $r, 'editarModelo'),
            'permitido_destino' => $this->permitido($ator, $r, 'editarDestino'),
            'permitido_habilitar' => $this->permitido($ator, $r, 'habilitar'),
            'permitido_disparar' => $this->permitido($ator, $r, 'disparar'),
        ])->all();

        return ['rotinas' => $rotinas, 'donos' => self::DONOS, 'gate_d6' => 'pendente', 'gate_homologacao' => 'pendente'];
    }

    /** @param array<string, mixed> $dados */
    public function alterar(string $chave, string $acao, array $dados, int $revisaoEsperada, Usuario $ator): RotinaProgramada
    {
        if (! in_array($acao, RotinaPolicy::ACOES, true)) {
            throw new \InvalidArgumentException('Ação de rotina inválida.');
        }
        if (array_key_exists('dono_modulo', $dados) || array_key_exists('chave', $dados)) {
            throw new \InvalidArgumentException('Dono do módulo e chave são definidos pelo catálogo do servidor e não podem ser alterados.');
        }

        return DB::transaction(function () use ($chave, $acao, $dados, $revisaoEsperada, $ator): RotinaProgramada {
            $rotina = RotinaProgramada::query()->where('chave', $chave)->lockForUpdate()->first();
            if (! $rotina instanceof RotinaProgramada) {
                throw new \InvalidArgumentException('Rotina não encontrada no catálogo do servidor.');
            }
            $ator = $this->exigirAutoridade($ator);
            if (! $this->permitido($ator, $rotina, $acao) || ! $this->travarDonoVigente($ator, $rotina)) {
                throw new AuthorizationException('Ação não permitida para o dono do módulo, encargo ou vigência atuais.');
            }
            if ((int) $rotina->versao !== $revisaoEsperada) {
                throw new ConflitoRevisaoException('Rotina alterada por outra sessão. Recarregue antes de salvar.');
            }
            $agenda = is_array($rotina->getAttribute('agenda')) ? $rotina->getAttribute('agenda') : [];
            match ($acao) {
                'editarAgenda' => $this->aplicarAgenda($rotina, $agenda, $dados),
                'editarModelo' => $this->aplicarModelo($rotina, $agenda, $dados),
                'editarDestino' => $this->aplicarDestino($rotina, $agenda, $dados),
                'habilitar' => $this->aplicarHabilitar($rotina, $agenda, $dados),
                'disparar' => $this->disparar($rotina, $ator),
            };
            if ($acao !== 'disparar') {
                $rotina->setAttribute('agenda', $agenda);
                $rotina->versao = (int) $rotina->versao + 1;
                $rotina->save();
            }
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web', 'modulo' => 'comunicacao', 'acao' => 'rotina.'.$acao, 'entidade' => 'rotinas_programadas',
                'entidade_id' => (string) $rotina->getKey(),
                'depois' => ['rotina_id' => (int) $rotina->getKey(), 'chave' => (string) $rotina->chave, 'dono_modulo' => (string) $rotina->dono_modulo, 'acao' => $acao, 'versao' => (int) $rotina->versao, 'ativo' => (bool) $rotina->ativo],
            ]);

            return $rotina->refresh();
        });
    }

    /** @param array<string, mixed> $agenda */
    private function aplicarAgenda(RotinaProgramada $rotina, array &$agenda, array $dados): void
    {
        $permitidos = match ((string) $rotina->chave) {
            'divulgacoes_reuniao' => ['antecedencia_minutos'],
            'lembretes_mandato' => ['marcos'],
            default => [],
        };
        $extras = array_diff(array_keys($dados), $permitidos);
        if ($extras !== [] || $permitidos === []) {
            throw new \InvalidArgumentException('Parâmetros de agenda não permitidos para esta rotina; payload não aceita código nem campos arbitrários.');
        }
        foreach ($permitidos as $campo) {
            if (! array_key_exists($campo, $dados)) {
                throw new \InvalidArgumentException('Parâmetro de agenda ausente.');
            }
            $valor = $dados[$campo];
            if ($campo === 'antecedencia_minutos') {
                if (! is_int($valor) && ! (is_string($valor) && ctype_digit($valor))) {
                    throw new \InvalidArgumentException('Parâmetro de agenda deve ser inteiro permitido.');
                }
                $n = (int) $valor;
                if ($n < 1 || $n > 1440) {
                    throw new \InvalidArgumentException('Antecedência fora do intervalo permitido (1–1440).');
                }
                $agenda[$campo] = $n;
            }
            if ($campo === 'marcos') {
                if (! is_array($valor) || $valor === []) {
                    throw new \InvalidArgumentException('Marcos de lembrete devem ser uma lista não vazia do catálogo.');
                }
                $marcos = [];
                foreach ($valor as $item) {
                    if (! is_int($item) && ! (is_string($item) && ctype_digit($item))) {
                        throw new \InvalidArgumentException('Marco de lembrete inválido.');
                    }
                    $marcos[] = (int) $item;
                }
                $marcos = array_values(array_unique($marcos));
                sort($marcos);
                if (array_diff($marcos, ProgramarLembretes::MARCOS) !== []) {
                    throw new \InvalidArgumentException('Marco fora do catálogo permitido da Story 4.4.');
                }
                $agenda['marcos'] = $marcos;
            }
        }
        if ((string) $rotina->chave === 'divulgacoes_reuniao' && $rotina->modelo_chave !== null) {
            $agenda['modelo_chave'] = (string) $rotina->modelo_chave;
        }
    }

    /** @param array<string, mixed> $agenda */
    private function aplicarModelo(RotinaProgramada $rotina, array &$agenda, array $dados): void
    {
        $chave = $dados['modelo_chave'] ?? null;
        if (! is_string($chave) || preg_match('/^[a-z0-9_]{3,80}$/', $chave) !== 1) {
            throw new \InvalidArgumentException('Chave de modelo inválida.');
        }
        try {
            $modelo = $this->versionar->conteudoParaNovoEnvio($chave);
        } catch (MensagemIndisponivelException $e) {
            throw new \InvalidArgumentException($e->getMessage());
        }
        if ($modelo['modelo_id'] === null) {
            throw new \InvalidArgumentException('Rotina exige modelo próprio aprovado.');
        }
        $agenda['modelo_chave'] = $chave;
        $rotina->modelo_chave = $chave;
    }

    /** @param array<string, mixed> $agenda */
    private function aplicarDestino(RotinaProgramada $rotina, array &$agenda, array $dados): void
    {
        $grupoId = $dados['grupo_id'] ?? null;
        if (! is_int($grupoId) && ! (is_string($grupoId) && ctype_digit($grupoId))) {
            throw new \InvalidArgumentException('Destino deve ser grupo autorizado do servidor.');
        }
        $grupo = GrupoMensagem::query()->find((int) $grupoId);
        if (! $grupo instanceof GrupoMensagem || ! $grupo->ativo || (string) $grupo->finalidade !== 'servico') {
            throw new \InvalidArgumentException('Destino inválido, inativo ou fora da finalidade autorizada.');
        }
        $agenda['grupo_id'] = (int) $grupo->getKey();
        $rotina->setAttribute('destino_ref_cipher', (string) $grupo->getAttribute('identificador_cipher'));
    }

    /** @param array<string, mixed> $agenda */
    private function aplicarHabilitar(RotinaProgramada $rotina, array &$agenda, array $dados): void
    {
        $habilitar = $dados['ativo'] ?? null;
        if (! is_bool($habilitar)) {
            throw new \InvalidArgumentException('Estado de ativação deve ser booleano.');
        }
        if ($habilitar && ! $this->mensagens->habilitada()) {
            throw new \InvalidArgumentException('Gate operacional de envio desligado; habilitação bloqueada até homologação.');
        }
        if ($habilitar && (string) $rotina->chave === 'divulgacoes_reuniao') {
            $modeloChave = (string) ($agenda['modelo_chave'] ?? $rotina->modelo_chave ?? '');
            $modeloOk = false;
            if ($modeloChave !== '') {
                try {
                    $modeloOk = $this->versionar->conteudoParaNovoEnvio($modeloChave)['modelo_id'] !== null;
                } catch (MensagemIndisponivelException) {
                    $modeloOk = false;
                }
            }
            if (($agenda['grupo_id'] ?? null) === null || ! $modeloOk) {
                throw new \InvalidArgumentException('Habilitação de divulgação exige destino e modelo próprio aprovado.');
            }
        }
        if ($habilitar && (string) $rotina->chave === 'lembretes_mandato') {
            if (! is_array($agenda['marcos'] ?? null) || $agenda['marcos'] === []) {
                throw new \InvalidArgumentException('Habilitação de lembretes exige marcos válidos do catálogo 4.4.');
            }
        }
        $rotina->ativo = $habilitar;
        $rotina->proxima_execucao = $habilitar ? CarbonImmutable::now()->utc() : null;
    }

    private function disparar(RotinaProgramada $rotina, Usuario $ator): void
    {
        if (! (bool) $rotina->ativo) {
            throw new \InvalidArgumentException('Rotina desligada não pode ser disparada.');
        }
        match ((string) $rotina->chave) {
            'lembretes_mandato' => $this->lembretes->executar('rotina:disp'),
            'divulgacoes_reuniao' => $this->divulgacoes->executar('rotina:disp'),
            default => throw new \InvalidArgumentException('Sem handler de disparo para esta rotina; contrato financeiro/Kit é sintético.'),
        };
    }

    private function permitido(Usuario $ator, RotinaProgramada $rotina, string $acao): bool
    {
        $prefixo = match ((string) $rotina->dono_modulo) {
            'comunicacao' => '',
            'financeiro' => 'financeiro_',
            'kit' => 'kit_',
            default => null,
        };

        $sufixo = match ($acao) {
            'editarAgenda' => 'agenda',
            'editarModelo' => 'modelo',
            'editarDestino' => 'destino',
            'habilitar' => 'habilitar',
            'disparar' => 'disparar',
            default => null,
        };

        return $prefixo !== null && $sufixo !== null && $this->capacidades->pode((int) $ator->pessoa_id, 'rotina_'.$prefixo.$sufixo, null, 'gestao_completa');
    }

    private function exigirLeitura(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->find($ator->getKey());
        if (! $atual instanceof Usuario || ! $atual->ativo || ! $atual->pessoa?->ativo
            || ! $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id)
            || ! $this->capacidades->pode((int) $atual->pessoa_id, 'gestao_comunicacao', null, 'leitura')) {
            throw new AuthorizationException('Leitura de rotinas exige autoridade vigente.');
        }

        return $atual;
    }

    private function exigirAutoridade(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        if (! $atual instanceof Usuario || ! $pessoa instanceof Pessoa || ! $atual->ativo || ! $pessoa->ativo) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }

        return $atual;
    }

    private function travarDonoVigente(Usuario $ator, RotinaProgramada $rotina): bool
    {
        $codigos = match ((string) $rotina->dono_modulo) {
            'comunicacao' => ['CG', 'SG'],
            'financeiro' => ['TR'],
            'kit' => ['CKI'],
            default => [],
        };

        return $this->capacidades->travarEConfirmarEncargo((int) $ator->pessoa_id, $codigos);
    }
}
