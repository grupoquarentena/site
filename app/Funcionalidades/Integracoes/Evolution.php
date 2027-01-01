<?php

namespace App\Funcionalidades\Integracoes;

use App\Models\Integracao;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Adaptador homologado inicial Evolution API/WhatsApp (Story 4.2). Sem log de payload/contato. */
class Evolution
{
    public function __construct(private readonly ValidarIntegracao $validar) {}

    /** @return array{estado: string, http_status: ?int, externo_id: ?string, erro_redigido: ?string, retryable: bool} */
    public function enviarTexto(string $destino, string $texto, string $correlacao, ?int $timeout = null): array
    {
        $integracao = Integracao::query()->where('chave', ValidarIntegracao::CHAVE_INICIAL)->first();
        if (! $integracao instanceof Integracao || ! $integracao->ativo) {
            return ['estado' => 'falha', 'http_status' => null, 'externo_id' => null, 'erro_redigido' => 'Integração Evolution inativa.', 'retryable' => true];
        }
        $endpoint = trim((string) ($integracao->getAttribute('endpoint') ?? ''));
        if ($endpoint === '') {
            return ['estado' => 'falha', 'http_status' => null, 'externo_id' => null, 'erro_redigido' => 'Endpoint da integração ausente.', 'retryable' => true];
        }
        $credencial = $this->validar->credencialAtivaPara($integracao, $endpoint);
        if ($credencial === null) {
            return ['estado' => 'falha', 'http_status' => null, 'externo_id' => null, 'erro_redigido' => 'Credencial confirmada ausente para o endpoint atual.', 'retryable' => true];
        }
        $segredo = (string) $credencial->getAttribute('segredo_cifrado');
        if ($segredo === '') {
            return ['estado' => 'falha', 'http_status' => null, 'externo_id' => null, 'erro_redigido' => 'Credencial indisponível.', 'retryable' => true];
        }
        try {
            $destinoValidado = $this->validar->analisarEndpoint($endpoint);
        } catch (\Throwable) {
            return ['estado' => 'falha', 'http_status' => null, 'externo_id' => null, 'erro_redigido' => 'Endpoint fora da allowlist homologada.', 'retryable' => false];
        }
        $instancia = rawurlencode((string) config('comunicacao.mensagens.evolution_instance', 'quarentena'));
        $url = rtrim($destinoValidado['url'], '/').'/message/sendText/'.$instancia;
        $timeoutSegundos = max(1, min(30, $timeout ?? $this->validar->timeoutEfetivo($integracao)));
        try {
            $cliente = Http::withHeaders(['apikey' => $segredo, 'Authorization' => 'Bearer '.$segredo])
                ->withoutRedirecting()->acceptJson()->timeout($timeoutSegundos);
            if (filter_var($destinoValidado['host'], FILTER_VALIDATE_IP) === false) {
                if (! defined('CURLOPT_RESOLVE') || ! function_exists('curl_init') || $destinoValidado['ip'] === null) {
                    return ['estado' => 'falha', 'http_status' => null, 'externo_id' => null, 'erro_redigido' => 'Transporte sem suporte a pinning de endereço.', 'retryable' => false];
                }
                $cliente = $cliente->withOptions(['curl' => [constant('CURLOPT_RESOLVE') => [$destinoValidado['host'].':'.$destinoValidado['port'].':'.$destinoValidado['ip']]]]);
            }
            $resposta = $cliente->post($url, ['number' => $destino, 'text' => $texto]);
            $status = $resposta->status();
            if ($status >= 200 && $status < 300) {
                $json = json_decode($resposta->body(), true);
                if (! is_array($json)) {
                    return ['estado' => 'desconhecido', 'http_status' => $status, 'externo_id' => null, 'erro_redigido' => 'Aceite HTTP sem contrato JSON; reconciliar antes de repetir.', 'retryable' => false];
                }
                $externo = data_get($json, 'key.id');
                $externoId = is_string($externo) && $externo !== '' ? mb_substr($externo, 0, 120) : null;
                if ($externoId === null) {
                    return ['estado' => 'desconhecido', 'http_status' => $status, 'externo_id' => null, 'erro_redigido' => 'Aceite 2xx sem ID externo mínimo; reconciliar antes de repetir.', 'retryable' => false];
                }

                return ['estado' => 'aceito_tecnico', 'http_status' => $status, 'externo_id' => $externoId, 'erro_redigido' => null, 'retryable' => false];
            }
            if (in_array($status, [401, 403], true)) {
                return ['estado' => 'falha', 'http_status' => $status, 'externo_id' => null, 'erro_redigido' => 'Credencial rejeitada pelo provedor.', 'retryable' => false];
            }
            if ($status >= 300 && $status < 400) {
                return ['estado' => 'falha', 'http_status' => $status, 'externo_id' => null, 'erro_redigido' => 'Redirecionamento bloqueado no provedor.', 'retryable' => false];
            }
            if (in_array($status, [408, 502, 504], true)) {
                return ['estado' => 'desconhecido', 'http_status' => $status, 'externo_id' => null, 'erro_redigido' => 'Resposta ambígua após possível aceite; reconciliar antes de repetir.', 'retryable' => false];
            }
            if ($status === 429 || $status === 500 || $status === 503) {
                return ['estado' => 'falha', 'http_status' => $status, 'externo_id' => null, 'erro_redigido' => 'Provedor temporariamente indisponível ou limitado.', 'retryable' => true];
            }

            return ['estado' => 'falha', 'http_status' => $status, 'externo_id' => null, 'erro_redigido' => 'Resposta HTTP inesperada do provedor.', 'retryable' => true];
        } catch (ConnectionException) {
            return ['estado' => 'desconhecido', 'http_status' => null, 'externo_id' => null, 'erro_redigido' => 'Tempo limite/incerteza após envio; reconciliar antes de repetir.', 'retryable' => false];
        } catch (\Throwable) {
            return ['estado' => 'desconhecido', 'http_status' => null, 'externo_id' => null, 'erro_redigido' => 'Falha incerta no transporte; reconciliar antes de repetir.', 'retryable' => false];
        }
    }
}
