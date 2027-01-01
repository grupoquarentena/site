<?php

namespace App\Funcionalidades\Integracoes;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\CredencialIntegracao;
use App\Models\Integracao;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Configuração e teste técnico de integração de saída (Story 4.1).
 * Segredos são cifrados em repouso, nunca retornados em projeções/trilha/log;
 * destinos passam por allowlist, resolução de endereços e bloqueio de redirecionamento.
 */
class ValidarIntegracao
{
    public const CHAVE_INICIAL = 'evolution';

    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
        private readonly ResolverEnderecos $resolver,
    ) {}

    /** @return list<array<string, mixed>> */
    public function listar(): array
    {
        $integracoes = Integracao::query()->with('credenciais')->orderBy('id')->get();
        $saida = [];
        foreach ($integracoes as $integracao) {
            $saida[] = $this->projecao($integracao);
        }
        if ($integracoes->where('chave', self::CHAVE_INICIAL)->isEmpty()) {
            array_unshift($saida, [
                'id' => null,
                'chave' => self::CHAVE_INICIAL,
                'nome' => 'Evolution API',
                'endpoint' => null,
                'versao_api' => 'v1',
                'webhook_url' => null,
                'parametros' => [],
                'ativo' => false,
                'editavel_por' => 'CG,SG',
                'escopo' => 'comunicacao',
                'revisao' => 0,
                'credencial_confirmada' => null,
                'credencial_pendente' => null,
            ]);
        }

        return $saida;
    }

    /** @param array{endpoint?: ?string, versao_api?: ?string, webhook_url?: ?string, parametros?: array<string, mixed>, ativo?: bool} $dados */
    public function salvar(string $chave, array $dados, int $revisaoEsperada, Usuario $ator): Integracao
    {
        $chave = trim($chave);
        $chavesPermitidas = (array) config('comunicacao.integracoes.chaves', [self::CHAVE_INICIAL]);
        if (! in_array($chave, $chavesPermitidas, true)) {
            throw new \InvalidArgumentException('Integração desconhecida ou não homologada para configuração.');
        }
        $endpoint = trim((string) ($dados['endpoint'] ?? ''));
        $webhook = trim((string) ($dados['webhook_url'] ?? ''));
        $versaoApi = trim((string) ($dados['versao_api'] ?? 'v1'));
        if ($versaoApi === '') {
            $versaoApi = 'v1';
        }
        if (preg_match('/^[A-Za-z0-9._-]{1,20}$/', $versaoApi) !== 1) {
            throw new \InvalidArgumentException('Versão da API inválida.');
        }
        $parametros = $this->validarParametros($dados['parametros'] ?? []);
        $ativo = (bool) ($dados['ativo'] ?? false);
        if ($endpoint !== '') {
            $endpoint = $this->validarEndpoint($endpoint);
        }
        if ($webhook !== '') {
            $webhook = $this->validarEndpoint($webhook);
        }
        if ($ativo && $endpoint === '') {
            throw new \InvalidArgumentException('Informe o endpoint antes de ativar a integração.');
        }

        return DB::transaction(function () use ($chave, $endpoint, $webhook, $versaoApi, $parametros, $ativo, $revisaoEsperada, $ator): Integracao {
            $ator = $this->exigirAutoridade($ator);
            if (DB::getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(hashtext(?)::bigint)', ['quarentena:integracao:'.$chave]);
            }
            $integracao = Integracao::query()->where('chave', $chave)->lockForUpdate()->first();
            $revisaoAtual = $integracao instanceof Integracao ? (int) $integracao->revisao : 0;
            if ($revisaoAtual !== $revisaoEsperada) {
                throw new ConflitoRevisaoException('A integração foi alterada por outra sessão. Recarregue antes de salvar.');
            }
            $credencialConfirmada = $integracao instanceof Integracao ? $this->credencialAtivaPara($integracao, $endpoint) : null;
            $endpointAnterior = $integracao instanceof Integracao ? (string) ($integracao->getAttribute('endpoint') ?? '') : '';
            if ($ativo && $credencialConfirmada === null) {
                throw new \InvalidArgumentException('Execute o teste técnico com uma credencial válida antes de ativar a integração.');
            }
            if ($ativo && $endpointAnterior !== $endpoint) {
                throw new \InvalidArgumentException('Endpoint alterado: salve a configuração inativa e execute o teste técnico antes de reativar.');
            }

            if ($revisaoAtual === 0) {
                $novo = true;
                $integracao = new Integracao;
                $integracao->chave = $chave;
                $integracao->nome = $chave === self::CHAVE_INICIAL ? 'Evolution API' : $chave;
                $integracao->editavel_por = 'CG,SG';
                $integracao->escopo = 'comunicacao';
                $integracao->revisao = 1;
            } else {
                $novo = false;
                $integracao->revisao = (int) $integracao->revisao + 1;
            }
            $antes = $novo ? null : [
                'versao_api' => (string) $integracao->versao_api,
                'ativo' => (bool) $integracao->ativo,
                'revisao' => (int) $integracao->revisao - 1,
                'endpoint_host' => $endpointAnterior !== '' ? (string) parse_url($endpointAnterior, PHP_URL_HOST) : null,
            ];
            $integracao->endpoint = $endpoint === '' ? null : $endpoint;
            $integracao->webhook_url = $webhook === '' ? null : $webhook;
            $integracao->versao_api = $versaoApi;
            $integracao->setAttribute('parametros', $parametros);
            $integracao->ativo = $ativo;
            $integracao->modificado_por = $ator->getKey();
            $integracao->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => $novo ? 'integracao.configurada' : 'integracao.atualizada',
                'entidade' => 'integracoes',
                'entidade_id' => (string) $integracao->getKey(),
                'antes' => $antes,
                'depois' => [
                    'chave' => $chave,
                    'versao_api' => $versaoApi,
                    'ativo' => $ativo,
                    'revisao' => (int) $integracao->revisao,
                    'parametros' => array_keys($parametros),
                ],
            ]);

            return $integracao->refresh();
        });
    }

    public function rotacionar(int $integracaoId, string $segredo, int $revisaoEsperada, Usuario $ator): CredencialIntegracao
    {
        $segredo = trim($segredo);
        if (strlen($segredo) < 8 || strlen($segredo) > 500 || preg_match('/\s/', $segredo) === 1) {
            throw new \InvalidArgumentException('Informe uma credencial de 8 a 500 caracteres, sem espaços ou quebras de linha.');
        }

        return DB::transaction(function () use ($integracaoId, $segredo, $revisaoEsperada, $ator): CredencialIntegracao {
            $ator = $this->exigirAutoridade($ator);
            $integracao = Integracao::query()->lockForUpdate()->find($integracaoId);
            if (! $integracao instanceof Integracao) {
                throw new \InvalidArgumentException('Integração inexistente.');
            }
            if ((int) $integracao->revisao !== $revisaoEsperada) {
                throw new ConflitoRevisaoException('A integração foi alterada por outra sessão. Recarregue antes de rotacionar.');
            }
            $ultimaVersao = (int) CredencialIntegracao::query()->where('integracao_id', $integracao->getKey())->max('versao');
            $credencial = new CredencialIntegracao;
            $credencial->integracao_id = $integracao->getKey();
            $credencial->provedor = $integracao->chave;
            $credencial->segredo_ref = 'db:credencial_integracao';
            $credencial->setAttribute('segredo_cifrado', $segredo);
            $credencial->rotacionado_em = CarbonImmutable::now()->utc();
            $credencial->versao = $ultimaVersao + 1;
            $credencial->confirmada_em = null;
            $credencial->criado_por = $ator->getKey();
            $credencial->save();

            $integracao->revisao = (int) $integracao->revisao + 1;
            // Nova credencial pendente desativa o uso até o teste técnico confirmar a versão.
            $integracao->ativo = false;
            $integracao->modificado_por = $ator->getKey();
            $integracao->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'integracao.segredo_rotacionado',
                'entidade' => 'credenciais_integracao',
                'entidade_id' => (string) $credencial->getKey(),
                'antes' => ['integracao_id' => (int) $integracao->getKey(), 'versao_anterior' => $ultimaVersao],
                'depois' => ['integracao_id' => (int) $integracao->getKey(), 'credencial_versao' => (int) $credencial->versao, 'confirmada' => false],
            ]);

            return $credencial->refresh();
        });
    }

    /** @return array{estado: string, http_status: ?int, mensagem: string, credencial_versao: int} */
    public function testar(int $integracaoId, ?int $credencialVersao, Usuario $ator): array
    {
        $this->exigirAutoridadeLeitura($ator);
        $integracao = Integracao::query()->find($integracaoId);
        if (! $integracao instanceof Integracao) {
            throw new \InvalidArgumentException('Integração inexistente.');
        }
        $endpoint = trim((string) ($integracao->getAttribute('endpoint') ?? ''));
        if ($endpoint === '') {
            throw new \InvalidArgumentException('Configure o endpoint antes de testar a integração.');
        }
        $destino = $this->analisarEndpoint($endpoint);
        $consulta = CredencialIntegracao::query()->where('integracao_id', $integracao->getKey());
        if ($credencialVersao !== null) {
            $consulta->where('versao', $credencialVersao);
        }
        $credencial = $consulta->orderByDesc('versao')->first();
        if (! $credencial instanceof CredencialIntegracao) {
            throw new \InvalidArgumentException('Rotacione uma credencial antes do teste técnico.');
        }
        $segredo = (string) $credencial->getAttribute('segredo_cifrado');
        if ($segredo === '') {
            throw new \InvalidArgumentException('Credencial indisponível para teste.');
        }
        $revisaoBase = (int) $integracao->revisao;
        $seqBase = (int) $integracao->getAttribute('teste_seq');
        $url = rtrim($destino['url'], '/').'/'.ltrim((string) config('comunicacao.integracoes.verify_path', '/instance/fetchInstances'), '/');
        $timeout = $this->timeoutEfetivo($integracao);
        $estado = 'falha';
        $httpStatus = null;
        $mensagem = 'Não foi possível concluir o teste técnico.';
        try {
            $cliente = Http::withHeaders([
                'apikey' => $segredo,
                'Authorization' => 'Bearer '.$segredo,
            ])->withoutRedirecting()->acceptJson()->timeout($timeout);
            if (filter_var($destino['host'], FILTER_VALIDATE_IP) === false) {
                if (! defined('CURLOPT_RESOLVE') || ! function_exists('curl_init') || $destino['ip'] === null) {
                    throw new \RuntimeException('Transporte sem suporte a pinning de endereço; teste bloqueado.');
                }
                // Fixa a conexão ao IP previamente validado, preservando Host/SNI (evita rebinding DNS).
                $cliente = $cliente->withOptions(['curl' => [constant('CURLOPT_RESOLVE') => [$destino['host'].':'.$destino['port'].':'.$destino['ip']]]]);
            }
            $resposta = $cliente->get($url);
            $httpStatus = $resposta->status();
            if ($httpStatus >= 200 && $httpStatus < 300) {
                $contentType = strtolower((string) $resposta->header('Content-Type'));
                $decodificado = json_decode($resposta->body(), false);
                if (! str_contains($contentType, 'application/json') || ! is_array($decodificado) || ! array_is_list($decodificado)) {
                    $estado = 'falha';
                    $mensagem = 'Resposta 2xx não compatível com o contrato JSON de lista autenticado; credencial não confirmada.';
                } else {
                    $estado = 'sucesso';
                    $mensagem = 'Contrato técnico autenticado aceito pelo endpoint configurado (aceite técnico, não prova de entrega de mensagem).';
                }
            } elseif ($httpStatus >= 300 && $httpStatus < 400) {
                $mensagem = 'Redirecionamento bloqueado pela política de destino; informe o endpoint final homologado.';
            } elseif (in_array($httpStatus, [401, 403], true)) {
                $mensagem = 'Credencial rejeitada pelo serviço.';
            } elseif ($httpStatus === 429 || $httpStatus >= 500) {
                $estado = 'indisponivel';
                $mensagem = 'Serviço temporariamente indisponível; tente novamente dentro da política de retry.';
            } else {
                $mensagem = 'Resposta HTTP inesperada no teste técnico.';
            }
        } catch (ConnectionException) {
            $estado = 'indisponivel';
            $mensagem = 'Serviço não respondeu dentro do tempo limite.';
        } catch (\Throwable) {
            $estado = 'falha';
            $mensagem = 'Não foi possível concluir o teste técnico.';
        }

        DB::transaction(function () use ($integracao, $credencial, $estado, $httpStatus, $mensagem, $revisaoBase, $seqBase, $ator, $destino): void {
            $ator = $this->exigirAutoridade($ator);
            $atual = Integracao::query()->lockForUpdate()->find($integracao->getKey());
            if (! $atual instanceof Integracao || (int) $atual->revisao !== $revisaoBase || (int) $atual->getAttribute('teste_seq') !== $seqBase) {
                throw new ConflitoRevisaoException('A integração ou o resultado do teste foi alterado durante a execução. Recarregue antes de continuar.');
            }
            $atual->setAttribute('teste_seq', $seqBase + 1);
            if ($estado === 'sucesso') {
                $credencialAtual = CredencialIntegracao::query()->lockForUpdate()->find($credencial->getKey());
                if ($credencialAtual instanceof CredencialIntegracao) {
                    $credencialAtual->confirmada_em = CarbonImmutable::now()->utc();
                    $credencialAtual->endpoint_confirmado = $destino['url'];
                    $credencialAtual->save();
                }
            } elseif (in_array($httpStatus, [401, 403], true)) {
                $credencialAtual = CredencialIntegracao::query()->lockForUpdate()->find($credencial->getKey());
                if ($credencialAtual instanceof CredencialIntegracao) {
                    $credencialAtual->confirmada_em = null;
                    $credencialAtual->endpoint_confirmado = null;
                    $credencialAtual->save();
                }
                $atual->ativo = false;
            }
            $atual->save();
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'integracao.testada',
                'entidade' => 'integracoes',
                'entidade_id' => (string) $atual->getKey(),
                'depois' => [
                    'integracao_id' => (int) $atual->getKey(),
                    'credencial_versao' => (int) $credencial->versao,
                    'estado' => $estado,
                    'http_status' => $httpStatus,
                    'mensagem' => $mensagem,
                ],
            ]);
        });

        return ['estado' => $estado, 'http_status' => $httpStatus, 'mensagem' => $mensagem, 'credencial_versao' => (int) $credencial->versao];
    }

    public function credencialAtivaPara(Integracao $integracao, string $endpoint): ?CredencialIntegracao
    {
        $ultima = CredencialIntegracao::query()
            ->where('integracao_id', $integracao->getKey())
            ->orderByDesc('versao')
            ->first();
        if (! $ultima instanceof CredencialIntegracao || $ultima->confirmada_em === null) {
            return null;
        }
        if ((string) ($ultima->getAttribute('endpoint_confirmado') ?? '') !== $endpoint) {
            return null;
        }

        return $ultima;
    }

    /** @param array<string, mixed> $dados
     *  @return array<string, int> */
    private function validarParametros(array $dados): array
    {
        $saida = [];
        $timeout = $dados['timeout_segundos'] ?? null;
        if ($timeout !== null && $timeout !== '') {
            if (! is_numeric($timeout) || (int) $timeout < 1 || (int) $timeout > 30) {
                throw new \InvalidArgumentException('Timeout deve ficar entre 1 e 30 segundos.');
            }
            $saida['timeout_segundos'] = (int) $timeout;
        }
        $tentativas = $dados['max_tentativas'] ?? null;
        if ($tentativas !== null && $tentativas !== '') {
            if (! is_numeric($tentativas) || (int) $tentativas < 0 || (int) $tentativas > 5) {
                throw new \InvalidArgumentException('Máximo de tentativas deve ficar entre 0 e 5.');
            }
            $saida['max_tentativas'] = (int) $tentativas;
        }

        return $saida;
    }

    /** @return array{url: string, host: string, port: int, ip: ?string} */
    public function analisarEndpoint(string $url): array
    {
        $url = trim($url);
        if ($url === '' || mb_strlen($url) > 500 || preg_match('/[\x00-\x1F\x7F\s]/', $url) === 1) {
            throw new \InvalidArgumentException('Informe um endpoint https válido de até 500 caracteres.');
        }
        $partes = parse_url($url);
        if (! is_array($partes) || strtolower((string) ($partes['scheme'] ?? '')) !== 'https') {
            throw new \InvalidArgumentException('O endpoint deve usar somente https://.');
        }
        if (isset($partes['user']) || isset($partes['pass']) || isset($partes['query']) || isset($partes['fragment'])) {
            throw new \InvalidArgumentException('O endpoint não pode conter credenciais, query string ou fragmento.');
        }
        $host = strtolower(rtrim((string) ($partes['host'] ?? ''), '.'));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost') || $host === 'metadata.google.internal') {
            throw new \InvalidArgumentException('Host do endpoint não autorizado.');
        }
        $porta = isset($partes['port']) ? (int) $partes['port'] : 443;
        $hostPorta = $porta === 443 ? $host : $host.':'.$porta;
        $publicos = array_map('strtolower', array_map('trim', (array) config('comunicacao.integracoes.hosts_permitidos', [])));
        $privados = array_map('strtolower', array_map('trim', (array) config('comunicacao.integracoes.servicos_privados_autorizados', [])));
        $ipsPrivados = array_map('trim', (array) config('comunicacao.integracoes.ips_privados_autorizados', []));
        $autorizadoPrivado = in_array($hostPorta, $privados, true) || ($porta === 443 && in_array($host, $privados, true));
        $autorizadoPublico = in_array($hostPorta, $publicos, true) || ($porta === 443 && in_array($host, $publicos, true));
        if (! $autorizadoPrivado && ! $autorizadoPublico) {
            throw new \InvalidArgumentException('Host do endpoint fora da allowlist homologada.');
        }
        if ($porta !== 443 && ! $autorizadoPrivado && ! in_array($hostPorta, $publicos, true)) {
            throw new \InvalidArgumentException('Porta do endpoint não autorizada.');
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $this->validarIp($host, $autorizadoPrivado, $ipsPrivados);

            return ['url' => $url, 'host' => $host, 'port' => $porta, 'ip' => $host];
        }
        $enderecos = $this->resolver->resolver($host);
        if ($enderecos === []) {
            throw new \InvalidArgumentException('Host do endpoint não pôde ser resolvido no momento.');
        }
        $ipPublico = null;
        $ipPrivado = null;
        foreach ($enderecos as $ip) {
            $this->validarIp($ip, $autorizadoPrivado, $ipsPrivados);
            if ($this->ipPublico($ip)) {
                $ipPublico ??= $ip;
            } else {
                $ipPrivado ??= $ip;
            }
        }
        $ipPinned = $ipPublico ?? $ipPrivado;

        return ['url' => $url, 'host' => $host, 'port' => $porta, 'ip' => $ipPinned];
    }

    /** Validação estática + resolução DNS; nunca usa URL fornecida por visitante nem segue redirect. */
    public function validarEndpoint(string $url): string
    {
        return $this->analisarEndpoint($url)['url'];
    }

    /** @param list<string> $ipsPrivados */
    private function validarIp(string $ip, bool $autorizadoPrivado, array $ipsPrivados): void
    {
        $normal = strtolower(trim($ip));
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $normal, $m) === 1) {
            $normal = $m[1];
        } elseif (preg_match('/^::ffff:([0-9a-f]{1,4}):([0-9a-f]{1,4})$/i', $normal, $m) === 1) {
            $normal = long2ip(((int) hexdec($m[1]) << 16) | (int) hexdec($m[2])) ?: $normal;
        }
        if ($normal === '::' || $normal === '0.0.0.0' || $normal === '127.0.0.1' || $normal === '::1'
            || str_starts_with($normal, '127.') || str_starts_with($normal, '169.254.')
            || str_starts_with($normal, 'fe80:') || $normal === '169.254.169.254'
            || $normal === '::ffff:169.254.169.254') {
            throw new \InvalidArgumentException('Destino loopback, link-local ou metadados bloqueado.');
        }
        if ($this->ipPublico($normal)) {
            return;
        }
        $privadoPermitido = $autorizadoPrivado && in_array($normal, $ipsPrivados, true);
        if (! $privadoPermitido || ! $this->ipPrivadoAutorizavel($normal)) {
            throw new \InvalidArgumentException('Endpoint resolve para endereço privado/reservado fora de autorização explícita.');
        }
    }

    private function ipPublico(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    private function ipPrivadoAutorizavel(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) !== false) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        return true;
    }

    public function timeoutEfetivo(Integracao $integracao): int
    {
        $parametros = $integracao->getAttribute('parametros');
        $valor = is_array($parametros) ? ($parametros['timeout_segundos'] ?? null) : null;
        if (! is_numeric($valor)) {
            $valor = config('comunicacao.integracoes.timeout_segundos', 5);
        }

        return max(1, min(30, (int) $valor));
    }

    /** @return array<string, mixed> */
    private function projecao(Integracao $integracao): array
    {
        $confirmadas = $integracao->credenciais->whereNotNull('confirmada_em')->sortByDesc('versao');
        $ultimaConfirmada = $confirmadas->first();
        $ultima = $integracao->credenciais->sortByDesc('versao')->first();

        return [
            'id' => (int) $integracao->getKey(),
            'chave' => (string) $integracao->chave,
            'nome' => (string) $integracao->nome,
            'endpoint' => $integracao->getAttribute('endpoint'),
            'versao_api' => (string) $integracao->versao_api,
            'webhook_url' => $integracao->getAttribute('webhook_url'),
            'parametros' => is_array($integracao->getAttribute('parametros')) ? $integracao->getAttribute('parametros') : [],
            'ativo' => (bool) $integracao->ativo,
            'editavel_por' => (string) $integracao->editavel_por,
            'escopo' => (string) $integracao->escopo,
            'revisao' => (int) $integracao->revisao,
            'credencial_confirmada' => $ultimaConfirmada instanceof CredencialIntegracao ? [
                'versao' => (int) $ultimaConfirmada->versao,
                'confirmada_em' => $this->comoIso($ultimaConfirmada->confirmada_em),
            ] : null,
            'credencial_pendente' => $ultima instanceof CredencialIntegracao && $ultima->confirmada_em === null ? [
                'versao' => (int) $ultima->versao,
                'rotacionado_em' => $this->comoIso($ultima->rotacionado_em),
            ] : null,
        ];
    }

    private function exigirAutoridade(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id)
            && $this->capacidades->pode((int) $atual->pessoa_id, 'gestao_configuracao', null, 'gestao_completa');
        if (! $vigente) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }

        return $atual;
    }

    private function exigirAutoridadeLeitura(Usuario $ator): void
    {
        if (! $ator->ativo || ! $ator->pessoa?->ativo
            || ! $this->capacidades->pode((int) $ator->pessoa_id, 'gestao_configuracao', null, 'gestao_completa')) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }
    }

    private function comoIso(mixed $valor): ?string
    {
        if ($valor instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($valor)->utc()->toIso8601String();
        }
        if (is_string($valor) && $valor !== '') {
            return CarbonImmutable::parse($valor, 'UTC')->toIso8601String();
        }

        return null;
    }
}
