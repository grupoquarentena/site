<?php

namespace App\Funcionalidades\Servico;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManterEncargo
{
    private const TIPOS = ['mesa', 'moderacao'];

    private const UNIDADES = ['mes', 'ano'];

    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
    ) {}

    /** @return Collection<int, Encargo> */
    public function listar(): Collection
    {
        return Encargo::query()->orderBy('id')->get();
    }

    /** @param  array<string, mixed>  $dados */
    public function criar(array $dados, Usuario $ator): Encargo
    {
        $campos = $this->validarCampos($dados);
        if ($campos['decisao_ref'] === '') {
            throw new \InvalidArgumentException('Informe a decisão institucional registrada que autoriza a mudança.');
        }
        $motivo = trim((string) ($dados['motivo'] ?? ''));
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo da mudança.');
        }

        try {
            return DB::transaction(function () use ($campos, $ator, $motivo): Encargo {
                $ator = $this->exigirAutoridadeVigente($ator);
                if (Encargo::query()->where('codigo', $campos['codigo'])->orWhere('nome', $campos['nome'])->exists()) {
                    throw new \InvalidArgumentException('Já existe encargo com este código ou nome.');
                }
                $encargo = new Encargo;
                $encargo->codigo = $campos['codigo'];
                $encargo->nome = $campos['nome'];
                $encargo->tipo = $campos['tipo'];
                $encargo->ativo = true;
                $encargo->responsabilidades = $campos['responsabilidades'];
                $encargo->duracao_quantidade = $campos['duracao_quantidade'];
                $encargo->duracao_unidade = $campos['duracao_unidade'];
                $encargo->decisao_ref = $campos['decisao_ref'];
                $encargo->revisao = 1;
                $encargo->save();

                $this->auditoria->registrar([
                    'usuario_id' => $ator->getKey(),
                    'ator_tipo' => 'usuario',
                    'correlacao_id' => (string) Str::uuid(),
                    'origem' => 'web',
                    'modulo' => 'servico',
                    'acao' => 'encargo.criado',
                    'justificativa' => mb_substr($campos['decisao_ref'].' — '.$motivo, 0, 200),
                    'entidade' => 'encargos',
                    'entidade_id' => (string) $encargo->getKey(),
                    'depois' => $this->redigir($encargo),
                ]);

                return $encargo;
            });
        } catch (QueryException $e) {
            if ($this->ehColisaoDeUnicidade($e)) {
                throw new \InvalidArgumentException('Já existe encargo com este código ou nome.', 0, $e);
            }

            throw $e;
        }
    }

    /** @param  array<string, mixed>  $dados */
    public function atualizar(int $encargoId, array $dados, int $revisaoEsperada, Usuario $ator, bool $confirmouImpacto = false): Encargo
    {
        if (isset($dados['codigo'])) {
            throw new \InvalidArgumentException('O código do encargo é estável e não pode ser alterado.');
        }
        if (isset($dados['tipo'])) {
            throw new \InvalidArgumentException('O tipo do encargo é imutável.');
        }
        $campos = $this->validarCampos($dados, false);
        if ($campos['decisao_ref'] === '') {
            throw new \InvalidArgumentException('Informe a decisão institucional registrada que autoriza a mudança.');
        }
        $motivo = trim((string) ($dados['motivo'] ?? ''));
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo da mudança.');
        }

        return DB::transaction(function () use ($encargoId, $campos, $revisaoEsperada, $ator, $confirmouImpacto, $dados, $motivo): Encargo {
            $ator = $this->exigirAutoridadeVigente($ator);
            $encargo = Encargo::query()->lockForUpdate()->find($encargoId);
            if (! $encargo instanceof Encargo) {
                throw new \InvalidArgumentException('Encargo inexistente.');
            }
            if ((int) $encargo->revisao !== $revisaoEsperada) {
                throw new ConflitoRevisaoException('O encargo foi alterado por outra operação. Recarregue antes de salvar.');
            }

            $novoAtivo = array_key_exists('ativo', $dados) ? (bool) $dados['ativo'] : (bool) $encargo->ativo;
            $inativando = $encargo->ativo && ! $novoAtivo;
            if ($inativando) {
                if (! $confirmouImpacto) {
                    throw new \InvalidArgumentException('Explicite e confirme o impacto da inativação do encargo antes de salvar.');
                }
                if ($encargo->designacoes()->exists()) {
                    throw new EncargoEmUsoException('Encargo possui designações existentes; a inativação é negada até decisão específica sobre o efeito nos mandatos.');
                }
            }

            $antes = $this->redigir($encargo);
            if (array_key_exists('nome', $campos)) {
                $encargo->nome = $campos['nome'];
            }
            if (array_key_exists('responsabilidades', $campos)) {
                $encargo->responsabilidades = $campos['responsabilidades'];
            }
            if (array_key_exists('duracao_quantidade', $campos)) {
                $encargo->duracao_quantidade = $campos['duracao_quantidade'];
            }
            if (array_key_exists('duracao_unidade', $campos)) {
                $encargo->duracao_unidade = $campos['duracao_unidade'];
            }
            $encargo->decisao_ref = $campos['decisao_ref'];
            $encargo->ativo = $novoAtivo;
            $encargo->revisao = $revisaoEsperada + 1;
            $encargo->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'servico',
                'acao' => $inativando ? 'encargo.inativado' : 'encargo.actualizado',
                'justificativa' => mb_substr($campos['decisao_ref'].' — '.$motivo, 0, 200),
                'entidade' => 'encargos',
                'entidade_id' => (string) $encargo->getKey(),
                'antes' => $antes,
                'depois' => $this->redigir($encargo),
            ]);

            return $encargo->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function validarCampos(array $dados, bool $exigirBase = true): array
    {
        $campos = [];
        if (array_key_exists('codigo', $dados)) {
            $codigo = strtoupper(trim((string) $dados['codigo']));
            if (preg_match('/^[A-Z0-9][A-Z0-9-]{1,19}$/', $codigo) !== 1) {
                throw new \InvalidArgumentException('Código do encargo inválido (2 a 20 caracteres A-Z, 0-9 e hífen).');
            }
            $campos['codigo'] = $codigo;
        }
        if (array_key_exists('nome', $dados)) {
            $nome = trim((string) $dados['nome']);
            if (mb_strlen($nome) < 3 || mb_strlen($nome) > 120) {
                throw new \InvalidArgumentException('Informe o nome do encargo (3 a 120 caracteres).');
            }
            $campos['nome'] = $nome;
        }
        if (array_key_exists('tipo', $dados)) {
            $tipo = trim((string) $dados['tipo']);
            if (! in_array($tipo, self::TIPOS, true)) {
                throw new \InvalidArgumentException('Tipo de encargo inválido (use mesa ou moderacao).');
            }
            $campos['tipo'] = $tipo;
        }
        if (array_key_exists('responsabilidades', $dados)) {
            $lista = $dados['responsabilidades'];
            if (is_string($lista)) {
                $lista = preg_split('/\R/u', $lista) ?: [];
            }
            if (! is_array($lista)) {
                throw new \InvalidArgumentException('Informe as responsabilidades do encargo.');
            }
            $limpa = [];
            foreach ($lista as $linha) {
                $texto = trim((string) $linha);
                if ($texto === '') {
                    continue;
                }
                if (mb_strlen($texto) > 200) {
                    throw new \InvalidArgumentException('Cada responsabilidade deve ter até 200 caracteres.');
                }
                $limpa[] = $texto;
            }
            if ($limpa === [] || count($limpa) > 10) {
                throw new \InvalidArgumentException('Informe de 1 a 10 responsabilidades.');
            }
            $campos['responsabilidades'] = $limpa;
        }
        foreach (['duracao_quantidade' => [1, 60], 'duracao_unidade' => null] as $campo => $limites) {
            if (! array_key_exists($campo, $dados)) {
                continue;
            }
            if ($campo === 'duracao_quantidade') {
                $valor = filter_var($dados[$campo], FILTER_VALIDATE_INT);
                if ($valor === false || $valor < 1 || $valor > 60) {
                    throw new \InvalidArgumentException('Duração civil inválida (quantidade entre 1 e 60).');
                }
                $campos[$campo] = $valor;
            } else {
                $unidade = trim((string) $dados[$campo]);
                if (! in_array($unidade, self::UNIDADES, true)) {
                    throw new \InvalidArgumentException('Unidade de duração inválida (use mes ou ano).');
                }
                $campos[$campo] = $unidade;
            }
        }
        if (array_key_exists('decisao_ref', $dados)) {
            $decisao = trim((string) $dados['decisao_ref']);
            if (mb_strlen($decisao) > 200) {
                throw new \InvalidArgumentException('Referência da decisão deve ter até 200 caracteres.');
            }
            $campos['decisao_ref'] = $decisao;
        } elseif ($exigirBase) {
            $campos['decisao_ref'] = '';
        }

        if ($exigirBase) {
            foreach (['codigo', 'nome', 'tipo', 'responsabilidades', 'duracao_quantidade', 'duracao_unidade'] as $obrigatorio) {
                if (! array_key_exists($obrigatorio, $campos)) {
                    throw new \InvalidArgumentException('Preencha código, nome, tipo, responsabilidades e duração civil.');
                }
            }
        }

        return $campos;
    }

    /** @return array<string, mixed> */
    private function redigir(Encargo $encargo): array
    {
        return [
            'codigo' => $encargo->codigo,
            'nome' => $encargo->nome,
            'tipo' => $encargo->tipo,
            'ativo' => (bool) $encargo->ativo,
            'responsabilidades' => $encargo->responsabilidades,
            'duracao_quantidade' => $encargo->duracao_quantidade,
            'duracao_unidade' => $encargo->duracao_unidade,
            'decisao_ref' => $encargo->decisao_ref,
            'revisao' => (int) $encargo->revisao,
        ];
    }

    private function ehColisaoDeUnicidade(QueryException $e): bool
    {
        $sqlstate = (string) ($e->errorInfo[0] ?? $e->getCode());

        return in_array($sqlstate, ['23505', '23000'], true)
            || str_contains($e->getMessage(), 'UNIQUE constraint failed')
            || str_contains(mb_strtolower($e->getMessage()), 'duplicate key');
    }

    private function exigirAutoridadeVigente(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id);
        if (! $vigente) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }

        return $atual;
    }
}
