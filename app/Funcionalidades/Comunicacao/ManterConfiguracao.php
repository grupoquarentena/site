<?php

namespace App\Funcionalidades\Comunicacao;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\Configuracao;
use App\Models\Pessoa;
use App\Models\ReferenciaPublica;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Configuração institucional versionada e referências públicas (Story 2.1):
 * textos em puro (sem HTML), URLs https validadas estaticamente (sem SSRF), versão otimista sob lock,
 * autoridade CG/SG revalidada e trilha redigida na mesma transação.
 */
class ManterConfiguracao
{
    public const CHAVES = [
        'nome_grupo' => 'Nome do grupo',
        'conteudo_na' => 'Conteúdo sobre NA',
        'historia' => 'História do grupo',
        'texto_boas_vindas' => 'Texto de boas-vindas',
        'contato_institucional' => 'Contato institucional autorizado',
    ];

    public const CLASSIFICACOES = ['publica', 'restrita', 'privada'];

    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
    ) {}

    /**
     * @return array<string, array{valor: string, versao: int, autor_id: int, criado_em: ?string}>
     */
    public function atuais(): array
    {
        $resultado = [];
        foreach (array_keys(self::CHAVES) as $chave) {
            $registro = Configuracao::query()->where('chave', $chave)->orderByDesc('versao')->first();
            if ($registro instanceof Configuracao) {
                $valor = $registro->getAttribute('valor_publicavel');
                $criado = $registro->getAttribute('criado_em');
                $resultado[$chave] = [
                    'valor' => is_array($valor) ? (string) ($valor['texto'] ?? '') : '',
                    'versao' => (int) $registro->versao,
                    'autor_id' => (int) $registro->autor_id,
                    'criado_em' => $criado instanceof \DateTimeInterface ? CarbonImmutable::instance($criado)->utc()->toIso8601String() : null,
                ];
            }
        }

        return $resultado;
    }

    /** @return array<string, string> chave => texto mais recente (para o portal) */
    public function atuaisPublicos(): array
    {
        $saida = [];
        foreach ($this->atuais() as $chave => $item) {
            $saida[$chave] = $item['valor'];
        }

        return $saida;
    }

    public function salvar(string $chave, string $valor, int $versaoEsperada, Usuario $ator): Configuracao
    {
        if (! array_key_exists($chave, self::CHAVES)) {
            throw new \InvalidArgumentException('Chave de configuração desconhecida.');
        }
        $valor = trim($valor);
        if ($valor === '') {
            throw new \InvalidArgumentException('Informe o texto da configuração.');
        }
        if (mb_strlen($valor) > 2000) {
            throw new \InvalidArgumentException('Texto acima do limite de 2000 caracteres.');
        }
        if (preg_match('/[<>]/', $valor) === 1) {
            throw new \InvalidArgumentException('Texto não pode conter HTML/script; use texto puro.');
        }
        if (stripos($valor, 'javascript:') !== false || stripos($valor, 'data:') !== false) {
            throw new \InvalidArgumentException('Texto contém esquema ativo não permitido.');
        }

        return DB::transaction(function () use ($chave, $valor, $versaoEsperada, $ator): Configuracao {
            $ator = $this->exigirAutoridadeVigente($ator);
            $ultimo = Configuracao::query()->where('chave', $chave)->orderByDesc('versao')->lockForUpdate()->first();
            $versaoAtual = $ultimo instanceof Configuracao ? (int) $ultimo->versao : 0;
            if ($versaoAtual !== $versaoEsperada) {
                throw new ConflitoRevisaoException('A configuração foi alterada por outra sessão. Recarregue antes de salvar.');
            }

            $configuracao = new Configuracao;
            $configuracao->chave = $chave;
            $configuracao->versao = $versaoAtual + 1;
            $configuracao->setAttribute('valor_publicavel', ['texto' => $valor]);
            $configuracao->autor_id = $ator->getKey();
            $configuracao->criado_em = CarbonImmutable::now()->utc();
            $configuracao->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'configuracao.salva',
                'justificativa' => mb_substr('chave:'.$chave, 0, 200),
                'entidade' => 'configuracoes',
                'entidade_id' => (string) $configuracao->getKey(),
                'antes' => $ultimo instanceof Configuracao ? ['chave' => $chave, 'versao' => (int) $ultimo->versao] : null,
                'depois' => ['chave' => $chave, 'versao' => (int) $configuracao->versao, 'caracteres' => mb_strlen($valor)],
            ]);

            return $configuracao->refresh();
        });
    }

    /** @return Collection<int, ReferenciaPublica> */
    public function referencias(): Collection
    {
        return ReferenciaPublica::query()->with('autor')->orderByDesc('id')->limit(200)->get();
    }

    /** @return Collection<int, ReferenciaPublica> referências ativas e públicas resolvidas na renderização */
    public function referenciasPublicas(): Collection
    {
        return ReferenciaPublica::query()
            ->where('ativa', true)
            ->where('classificacao', 'publica')
            ->orderBy('id')
            ->get();
    }

    public function salvarReferencia(string $rotulo, string $url, string $classificacao, Usuario $ator): ReferenciaPublica
    {
        $rotulo = trim($rotulo);
        if ($rotulo === '' || mb_strlen($rotulo) > 120) {
            throw new \InvalidArgumentException('Informe um rótulo de até 120 caracteres.');
        }
        if (! in_array($classificacao, self::CLASSIFICACOES, true)) {
            throw new \InvalidArgumentException('Classificação inválida.');
        }
        $url = $this->validarUrlPublica($url);

        return DB::transaction(function () use ($rotulo, $url, $classificacao, $ator): ReferenciaPublica {
            $ator = $this->exigirAutoridadeVigente($ator);
            $referencia = new ReferenciaPublica;
            $referencia->rotulo = $rotulo;
            $referencia->url = $url;
            $referencia->classificacao = $classificacao;
            $referencia->ativa = true;
            $referencia->revisao = 1;
            $referencia->autor_id = $ator->getKey();
            $referencia->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'referencia_publica.criada',
                'entidade' => 'referencias_publicas',
                'entidade_id' => (string) $referencia->getKey(),
                'depois' => ['rotulo' => $rotulo, 'classificacao' => $classificacao, 'ativa' => true, 'revisao' => 1],
            ]);

            return $referencia->refresh();
        });
    }

    public function revogarReferencia(int $referenciaId, Usuario $ator, ?int $revisaoEsperada = null): ReferenciaPublica
    {
        return DB::transaction(function () use ($referenciaId, $ator, $revisaoEsperada): ReferenciaPublica {
            $ator = $this->exigirAutoridadeVigente($ator);
            $referencia = ReferenciaPublica::query()->lockForUpdate()->find($referenciaId);
            if (! $referencia instanceof ReferenciaPublica) {
                throw new \InvalidArgumentException('Referência inexistente.');
            }
            if ($revisaoEsperada !== null && (int) $referencia->revisao !== $revisaoEsperada) {
                throw new ConflitoRevisaoException('A referência foi alterada por outra sessão. Recarregue antes de executar.');
            }
            if (! $referencia->ativa) {
                throw new \InvalidArgumentException('Referência já revogada.');
            }
            $antes = ['rotulo' => $referencia->rotulo, 'classificacao' => $referencia->classificacao, 'ativa' => true, 'revisao' => (int) $referencia->revisao];
            $referencia->ativa = false;
            $referencia->revisao = (int) $referencia->revisao + 1;
            $referencia->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'referencia_publica.revogada',
                'entidade' => 'referencias_publicas',
                'entidade_id' => (string) $referencia->getKey(),
                'antes' => $antes,
                'depois' => ['rotulo' => $referencia->rotulo, 'ativa' => false, 'revisao' => (int) $referencia->revisao],
            ]);

            return $referencia->refresh();
        });
    }

    /** Validação estática de URL pública: https, host autorizado, sem credenciais, sem IP/localhost. Nunca faz requisição. */
    public function validarUrlPublica(string $url): string
    {
        $url = trim($url);
        if ($url === '' || mb_strlen($url) > 500) {
            throw new \InvalidArgumentException('Informe uma URL https válida de até 500 caracteres.');
        }
        if (preg_match('/[\x00-\x1F\x7F\s]/', $url) === 1 || stripos($url, 'javascript:') !== false) {
            throw new \InvalidArgumentException('URL contém caracteres ou esquema não permitido.');
        }
        $partes = parse_url($url);
        if (! is_array($partes) || strtolower((string) ($partes['scheme'] ?? '')) !== 'https') {
            throw new \InvalidArgumentException('A URL deve usar somente https://.');
        }
        if (isset($partes['user']) || isset($partes['pass'])) {
            throw new \InvalidArgumentException('A URL não pode conter credenciais.');
        }
        if (isset($partes['port']) && (int) $partes['port'] !== 443) {
            throw new \InvalidArgumentException('Porta não padrão não é permitida em referência pública.');
        }
        $host = strtolower((string) ($partes['host'] ?? ''));
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false || $host === 'localhost') {
            throw new \InvalidArgumentException('Host da referência não autorizado.');
        }
        $permitidos = config('comunicacao.hosts_permitidos', ['na.org.br', 'www.na.org.br']);
        $ok = false;
        if (is_array($permitidos)) {
            foreach ($permitidos as $permitido) {
                $permitido = strtolower(trim((string) $permitido));
                if ($permitido !== '' && $host === $permitido) {
                    $ok = true;
                    break;
                }
            }
        }
        if (! $ok) {
            throw new \InvalidArgumentException('Host da referência não autorizado (use apenas hosts institucionais homologados).');
        }
        // Bloqueio estático de redirecionadores abertos dentro do domínio autorizado (sem buscar a URL).
        $caminho = strtolower((string) ($partes['path'] ?? ''));
        $consulta = strtolower((string) ($partes['query'] ?? ''));
        if (str_contains($caminho, 'redirect') || str_contains($caminho, 'redir')) {
            throw new \InvalidArgumentException('URL de redirecionamento não é permitida como referência pública.');
        }
        if ($consulta !== '' && preg_match('/(^|&)(redirect|redir|url|next|return|return_to|dest|target)=/i', $consulta) === 1) {
            throw new \InvalidArgumentException('URL com parâmetro de redirecionamento não é permitida como referência pública.');
        }

        return $url;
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
