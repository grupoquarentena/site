<?php

namespace App\Funcionalidades\Comunicacao;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\ModeloMensagem;
use App\Models\Pessoa;
use App\Models\PreviaModelo;
use App\Models\Usuario;
use App\Models\VersaoModelo;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Catálogo versionado de modelos de mensagem/comando (Story 4.3). Sem avaliação de expressões, sem HTML. */
class VersionarModelo
{
    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
    ) {}

    /** @return array{conteudo: string, variaveis: list<string>} */
    public function validarConteudo(string $conteudo, string $tipo): array
    {
        $conteudo = trim($conteudo);
        $limite = max(100, (int) config('comunicacao.modelos.limite_conteudo', 4000));
        if ($conteudo === '' || mb_strlen($conteudo) > $limite) {
            throw new \InvalidArgumentException('Informe o texto do modelo dentro do limite permitido.');
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $conteudo) === 1) {
            throw new \InvalidArgumentException('Texto contém caracteres de controle não permitidos.');
        }
        $proibidos = [
            '/<\?/i', '/<script/i', '/<\/?[a-z][^>]*>/i', '/javascript\s*:/i', '/data\s*:/i', '/`/', '/\$\(/',
            '/\$\{/', '/;/', '/&&/', '/\|\|/', '/\/\*/', '/\*\//',
            '/\b(select|insert|update|delete|drop|truncate|alter|create)\b/i',
            '/\b(rm|bash|sh|zsh|curl|wget|sudo|nc|ncat|python3?|perl|ruby|node|chmod|chown|kill|eval|exec)\b/i',
            '/\b(on\w+)\s*=/i',
        ];
        foreach ($proibidos as $padrao) {
            if (preg_match($padrao, $conteudo) === 1) {
                throw new \InvalidArgumentException('Texto contém HTML/código/expressão não permitida; use somente texto puro e variáveis do catálogo.');
            }
        }
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $conteudo) === 1
            || preg_match('/\b(?:\+?55\s?)?(?:\(?\d{2}\)?\s?)?9?\d{4}[-\s]?\d{4}\b/', $conteudo) === 1
            || preg_match('/\b\d{10,13}\b/', $conteudo) === 1
            || preg_match('/\b\d{3}\.\d{3}\.\d{3}-\d{2}\b/', $conteudo) === 1
            || preg_match('/\b\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}\b/', $conteudo) === 1
            || preg_match('/https?:\/\//i', $conteudo) === 1
            || preg_match('/\b(senha|segredo|token|cpf|cnpj)\b/i', $conteudo) === 1) {
            throw new \InvalidArgumentException('Texto não pode conter contato, URL literal ou segredo; use variáveis do catálogo.');
        }
        if ($tipo === 'comando') {
            if (preg_match('/^!([a-z0-9_]{2,30})\b/', $conteudo, $cmd) !== 1
                || ! in_array($cmd[1], (array) config('comunicacao.modelos.comandos_permitidos', []), true)) {
                throw new \InvalidArgumentException('Comando fora do catálogo institucional autorizado.');
            }
        }
        $variaveis = [];
        preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', $conteudo, $m);
        $permitidas = (array) config('comunicacao.modelos.variaveis', []);
        $privadas = (array) config('comunicacao.modelos.variaveis_privadas', []);
        foreach ($m[1] as $nome) {
            $chave = strtolower((string) $nome);
            if (in_array($chave, $privadas, true) || ! array_key_exists($chave, $permitidas)) {
                throw new \InvalidArgumentException('Variável desconhecida, privada ou fora da allowlist: '.$chave);
            }
            $variaveis[$chave] = $chave;
        }
        $semTokens = preg_replace('/\{\{\s*[a-zA-Z0-9_]+\s*\}\}/', '', $conteudo) ?? '';
        if (str_contains($semTokens, '{{') || str_contains($semTokens, '}}')) {
            throw new \InvalidArgumentException('Sintaxe de variável inválida.');
        }

        return ['conteudo' => $conteudo, 'variaveis' => array_values($variaveis)];
    }

    /** Prévia/teste restrito: usa somente fixtures sintéticas, sem PII e sem efeito externo. */
    public function renderizarPrevia(string $conteudo): string
    {
        $valido = $this->validarConteudo($conteudo, 'mensagem');
        $permitidas = (array) config('comunicacao.modelos.variaveis', []);

        return (string) preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', function (array $m) use ($permitidas): string {
            $chave = strtolower((string) $m[1]);
            $item = $permitidas[$chave] ?? null;

            return is_array($item) ? (string) ($item['sintetico'] ?? '[sintético]') : '[sintético]';
        }, $valido['conteudo']);
    }

    /** @param array<string, scalar> $contexto */
    public function renderizarComContexto(string $conteudo, array $contexto): string
    {
        $valido = $this->validarConteudo($conteudo, 'mensagem');
        $permitidas = (array) config('comunicacao.modelos.variaveis', []);

        return (string) preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', function (array $m) use ($contexto, $permitidas): string {
            $chave = strtolower((string) $m[1]);
            if (! array_key_exists($chave, $permitidas) || ! array_key_exists($chave, $contexto)) {
                throw new MensagemIndisponivelException('Variável do modelo sem contexto autorizado: '.$chave);
            }
            $valor = (string) $contexto[$chave];
            if (preg_match('/[<>\x00-\x1F\x7F]/', $valor) === 1) {
                throw new MensagemIndisponivelException('Valor de variável contém caracteres não permitidos.');
            }

            return $valor;
        }, $valido['conteudo']);
    }

    public function salvar(string $chave, string $nome, string $tipo, string $conteudo, int $versaoEsperada, Usuario $ator): VersaoModelo
    {
        $chave = trim($chave);
        if (preg_match('/^[a-z0-9_]{3,80}$/', $chave) !== 1) {
            throw new \InvalidArgumentException('Chave de modelo inválida.');
        }
        $nome = trim($nome);
        if ($nome === '' || mb_strlen($nome) > 120) {
            throw new \InvalidArgumentException('Informe nome de até 120 caracteres.');
        }
        if (! in_array($tipo, ['mensagem', 'comando'], true)) {
            throw new \InvalidArgumentException('Tipo de modelo inválido.');
        }
        $valido = $this->validarConteudo($conteudo, $tipo);

        return DB::transaction(function () use ($chave, $nome, $tipo, $valido, $versaoEsperada, $ator): VersaoModelo {
            $ator = $this->exigirAutoridade($ator);
            if (DB::getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(hashtext(?)::bigint)', ['quarentena:modelo:'.$chave]);
            }
            $modelo = ModeloMensagem::query()->where('chave', $chave)->lockForUpdate()->first();
            if (! $modelo instanceof ModeloMensagem) {
                if ($versaoEsperada !== 0) {
                    throw new ConflitoRevisaoException('Modelo inexistente para a revisão informada. Recarregue.');
                }
                $modelo = new ModeloMensagem;
                $modelo->chave = $chave;
                $modelo->nome = $nome;
                $modelo->tipo = $tipo;
                $modelo->ativo = false;
                $modelo->setAttribute('variaveis', []);
                $modelo->versao = 0;
                $modelo->revisao = 0;
                $modelo->autor_id = $ator->getKey();
                $modelo->save();
            } elseif ((int) $modelo->revisao !== $versaoEsperada) {
                throw new ConflitoRevisaoException('O modelo foi alterado por outra sessão. Recarregue antes de salvar.');
            } elseif ((string) $modelo->nome !== $nome || (string) $modelo->tipo !== $tipo) {
                throw new \InvalidArgumentException('Nome e tipo do modelo são imutáveis; salve apenas nova versão de conteúdo.');
            }
            if ((int) $modelo->revisao !== $versaoEsperada) {
                throw new ConflitoRevisaoException('O modelo foi alterado por outra sessão. Recarregue antes de salvar.');
            }
            $proxima = (int) (VersaoModelo::query()->where('modelo_id', $modelo->getKey())->max('versao') ?? 0) + 1;
            $versao = new VersaoModelo;
            $versao->modelo_id = $modelo->getKey();
            $versao->versao = $proxima;
            $versao->setAttribute('conteudo_cipher', $valido['conteudo']);
            $versao->setAttribute('variaveis', $valido['variaveis']);
            $versao->autor_id = $ator->getKey();
            $versao->criado_em = CarbonImmutable::now()->utc();
            $versao->aprovado_em = null;
            $versao->save();
            $modelo->revisao = (int) $modelo->revisao + 1;
            $modelo->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'modelo.versao_salva',
                'entidade' => 'versoes_modelo',
                'entidade_id' => (string) $versao->getKey(),
                'depois' => ['modelo_id' => (int) $modelo->getKey(), 'chave' => $chave, 'versao' => $proxima, 'revisao' => (int) $modelo->revisao, 'variaveis' => $valido['variaveis']],
            ]);

            return $versao->refresh();
        });
    }

    public function registrarPrevia(int $modeloId, int $versao, Usuario $ator): PreviaModelo
    {
        return DB::transaction(function () use ($modeloId, $versao, $ator): PreviaModelo {
            $ator = $this->exigirAutoridadeLeitura($ator);
            $modelo = ModeloMensagem::query()->find($modeloId);
            if (! $modelo instanceof ModeloMensagem) {
                throw new \InvalidArgumentException('Modelo inexistente.');
            }
            $registro = VersaoModelo::query()->where('modelo_id', $modeloId)->where('versao', $versao)->first();
            if (! $registro instanceof VersaoModelo) {
                throw new \InvalidArgumentException('Versão de rascunho inexistente para prévia.');
            }
            $conteudo = (string) $registro->getAttribute('conteudo_cipher');
            $this->validarConteudo($conteudo, (string) $modelo->tipo);
            $previa = new PreviaModelo;
            $previa->modelo_id = $modeloId;
            $previa->versao = $versao;
            $previa->hash_conteudo = hash('sha256', $conteudo);
            $previa->operador_id = $ator->getKey();
            $previa->criado_em = CarbonImmutable::now()->utc();
            $previa->usado_em = null;
            $previa->save();
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web', 'modulo' => 'comunicacao', 'acao' => 'modelo.previa_emitida',
                'entidade' => 'previas_modelo', 'entidade_id' => (string) $previa->getKey(),
                'depois' => ['previa_id' => (int) $previa->getKey(), 'modelo_id' => $modeloId, 'versao' => $versao, 'operador_id' => (int) $ator->getKey()],
            ]);

            return $previa->refresh();
        });
    }

    public function aprovar(int $modeloId, int $versao, int $revisaoEsperada, Usuario $ator, int $previaId): VersaoModelo
    {
        return DB::transaction(function () use ($modeloId, $versao, $revisaoEsperada, $ator, $previaId): VersaoModelo {
            $ator = $this->exigirAutoridade($ator);
            $modelo = ModeloMensagem::query()->lockForUpdate()->find($modeloId);
            if (! $modelo instanceof ModeloMensagem) {
                throw new \InvalidArgumentException('Modelo inexistente.');
            }
            if ((int) $modelo->revisao !== $revisaoEsperada) {
                throw new ConflitoRevisaoException('O modelo foi alterado por outra sessão. Recarregue antes de aprovar.');
            }
            $registro = VersaoModelo::query()->where('modelo_id', $modelo->getKey())->where('versao', $versao)->lockForUpdate()->first();
            if (! $registro instanceof VersaoModelo) {
                throw new \InvalidArgumentException('Versão de modelo inexistente.');
            }
            if ($registro->aprovado_em !== null) {
                throw new \InvalidArgumentException('Versão já aprovada é imutável.');
            }
            $conteudo = (string) $registro->getAttribute('conteudo_cipher');
            $previa = PreviaModelo::query()->where('id', $previaId)->where('modelo_id', $modeloId)->where('versao', $versao)->where('operador_id', $ator->getKey())->whereNull('usado_em')->lockForUpdate()->first();
            if (! $previa instanceof PreviaModelo || ! hash_equals((string) $previa->hash_conteudo, hash('sha256', $conteudo))) {
                throw new \InvalidArgumentException('Prévia emitida pelo servidor não corresponde ao operador/versão/conteúdo; gere nova prévia.');
            }
            $valido = $this->validarConteudo($conteudo, (string) $modelo->tipo);
            $agora = CarbonImmutable::now()->utc();
            $previa->usado_em = $agora;
            $previa->save();
            $registro->aprovado_em = $agora;
            $registro->save();
            $modelo->setAttribute('conteudo_cipher', $valido['conteudo']);
            $modelo->setAttribute('variaveis', $valido['variaveis']);
            $modelo->versao = (int) $versao;
            $modelo->ativo = true;
            $modelo->aprovado_em = $agora;
            $modelo->revisao = (int) $modelo->revisao + 1;
            $modelo->autor_id = $ator->getKey();
            $modelo->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'modelo.versao_aprovada',
                'entidade' => 'modelos_mensagem',
                'entidade_id' => (string) $modelo->getKey(),
                'depois' => ['modelo_id' => (int) $modelo->getKey(), 'chave' => (string) $modelo->chave, 'versao' => (int) $versao, 'revisao' => (int) $modelo->revisao],
            ]);

            return $registro->refresh();
        });
    }

    public function desativar(int $modeloId, int $revisaoEsperada, Usuario $ator): ModeloMensagem
    {
        return DB::transaction(function () use ($modeloId, $revisaoEsperada, $ator): ModeloMensagem {
            $ator = $this->exigirAutoridade($ator);
            $modelo = ModeloMensagem::query()->lockForUpdate()->find($modeloId);
            if (! $modelo instanceof ModeloMensagem) {
                throw new \InvalidArgumentException('Modelo inexistente.');
            }
            if ((int) $modelo->revisao !== $revisaoEsperada) {
                throw new ConflitoRevisaoException('O modelo foi alterado por outra sessão. Recarregue.');
            }
            $modelo->ativo = false;
            $modelo->revisao = (int) $modelo->revisao + 1;
            $modelo->save();
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'modelo.desativado',
                'entidade' => 'modelos_mensagem',
                'entidade_id' => (string) $modelo->getKey(),
                'depois' => ['modelo_id' => (int) $modelo->getKey(), 'chave' => (string) $modelo->chave, 'ativo' => false, 'revisao' => (int) $modelo->revisao],
            ]);

            return $modelo->refresh();
        });
    }

    /** @return array{modelo_id: ?int, versao: int, conteudo: string} */
    public function conteudoParaNovoEnvio(string $chave): array
    {
        $modelo = ModeloMensagem::query()->where('chave', $chave)->where('ativo', true)->whereNotNull('aprovado_em')->where('versao', '>=', 1)->first();
        if ($modelo instanceof ModeloMensagem) {
            $versao = VersaoModelo::query()->where('modelo_id', $modelo->getKey())->where('versao', (int) $modelo->versao)->whereNotNull('aprovado_em')->first();
            if (! $versao instanceof VersaoModelo) {
                throw new MensagemIndisponivelException('Versão aprovada do modelo indisponível.');
            }
            $conteudo = (string) $versao->getAttribute('conteudo_cipher');

            return ['modelo_id' => (int) $modelo->getKey(), 'versao' => (int) $versao->versao, 'conteudo' => $conteudo];
        }
        if (ModeloMensagem::query()->where('chave', $chave)->exists()) {
            throw new MensagemIndisponivelException('Modelo cadastrado sem versão aprovada/ativo.');
        }
        $legado = (array) config('comunicacao.mensagens.modelos.'.$chave, []);
        if ((int) ($legado['versao'] ?? 0) >= 1 && trim((string) ($legado['conteudo'] ?? '')) !== '') {
            return ['modelo_id' => null, 'versao' => (int) $legado['versao'], 'conteudo' => (string) $legado['conteudo']];
        }
        throw new MensagemIndisponivelException('Nenhum modelo aprovado disponível para '.$chave.'.');
    }

    /** Política explícita: mensagem já enfileirada conserva a versão aprovada capturada; não migra para versão nova. */
    public function conteudoParaEnvio(string $chave, ?int $modeloId, int $versao): string
    {
        if ($modeloId === null) {
            $legado = (array) config('comunicacao.mensagens.modelos.'.$chave, []);
            if ((int) ($legado['versao'] ?? 0) !== $versao || trim((string) ($legado['conteudo'] ?? '')) === '') {
                throw new MensagemIndisponivelException('Versão fixa do modelo não está mais vigente.');
            }

            return (string) $legado['conteudo'];
        }
        $modelo = ModeloMensagem::query()->find($modeloId);
        if (! $modelo instanceof ModeloMensagem || ! $modelo->ativo || (string) $modelo->chave !== $chave) {
            throw new MensagemIndisponivelException('Modelo desativado ou incompatível no momento do envio.');
        }
        $registro = VersaoModelo::query()->where('modelo_id', $modeloId)->where('versao', $versao)->whereNotNull('aprovado_em')->first();
        if (! $registro instanceof VersaoModelo) {
            throw new MensagemIndisponivelException('Versão do modelo não aprovada.');
        }

        return (string) $registro->getAttribute('conteudo_cipher');
    }

    /** @return list<array<string, mixed>> */
    public function listarSanitizado(): array
    {
        $saida = [];
        foreach (ModeloMensagem::query()->with('versoes')->orderBy('id')->limit(100)->get() as $modelo) {
            $versoes = [];
            foreach ($modelo->versoes as $v) {
                $versoes[] = ['id' => (int) $v->getKey(), 'versao' => (int) $v->versao, 'autor_id' => (int) $v->autor_id, 'aprovado' => $v->aprovado_em !== null, 'criado_em' => $this->comoUtc($v->getAttribute('criado_em'))?->toIso8601String(), 'aprovado_em' => $this->comoUtc($v->getAttribute('aprovado_em'))?->toIso8601String()];
            }
            $saida[] = [
                'id' => (int) $modelo->getKey(),
                'chave' => (string) $modelo->chave,
                'nome' => (string) $modelo->nome,
                'tipo' => (string) $modelo->tipo,
                'ativo' => (bool) $modelo->ativo,
                'versao' => (int) $modelo->versao,
                'revisao' => (int) $modelo->revisao,
                'aprovado_em' => $this->comoUtc($modelo->getAttribute('aprovado_em'))?->toIso8601String(),
                'autor_id' => (int) ($modelo->autor_id ?? 0), 'versoes' => $versoes,
            ];
        }

        return $saida;
    }

    private function comoUtc(mixed $valor): ?CarbonImmutable
    {
        if ($valor instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($valor)->utc();
        }
        if (is_string($valor) && $valor !== '') {
            try {
                return CarbonImmutable::parse($valor)->utc();
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function exigirAutoridadeLeitura(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id)
            && $this->capacidades->pode((int) $atual->pessoa_id, 'gestao_comunicacao', null, 'leitura');
        if (! $vigente) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }

        return $atual;
    }

    private function exigirAutoridade(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id)
            && $this->capacidades->pode((int) $atual->pessoa_id, 'gestao_comunicacao', null, 'gestao_completa');
        if (! $vigente) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }

        return $atual;
    }
}
