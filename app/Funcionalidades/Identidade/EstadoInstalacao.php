<?php

namespace App\Funcionalidades\Identidade;

use Carbon\CarbonImmutable;

/**
 * Evidência positiva de estado da instalação, mantida fora do PostgreSQL restaurável.
 * O arquivo é provisionado pela instituição (identidade + estado "não inicializada") e
 * recebe reserva/consumo sob lock de arquivo.
 */
class EstadoInstalacao
{
    public function __construct(
        private readonly string $instalacaoId,
        private readonly string $diretorio,
    ) {}

    public static function atual(): self
    {
        $instalacao = config('identidade.instalacao_id');
        $diretorio = config('identidade.estado_dir');
        if (! is_string($instalacao) || $instalacao === '') {
            throw new EstadoInstalacaoException('Instalação não identificada.');
        }
        if (! is_string($diretorio) || $diretorio === '') {
            throw new EstadoInstalacaoException('Diretório de estado da instalação não configurado.');
        }

        return new self($instalacao, $diretorio);
    }

    public function identificacao(): string
    {
        return $this->instalacaoId;
    }

    public function caminho(): string
    {
        return rtrim($this->diretorio, '/').'/'.hash('sha256', $this->instalacaoId).'.json';
    }

    /** @return array<string, mixed> */
    public function ler(): array
    {
        if (! is_file($this->caminho())) {
            throw new EstadoInstalacaoException('Evidência positiva de instalação ausente.');
        }
        $raw = file_get_contents($this->caminho());
        if ($raw === false) {
            throw new EstadoInstalacaoException('Não foi possível ler a evidência da instalação.');
        }

        return $this->decodificar($raw);
    }

    public function estaInicializada(): bool
    {
        return ($this->ler()['inicializada'] ?? false) === true;
    }

    public function exigirNaoInicializada(): void
    {
        $dados = $this->ler();
        if (($dados['inicializada'] ?? false) === true) {
            throw new InicializacaoRecusadaException('Inicialização já consumida para esta instalação.');
        }
        if (! empty($dados['reserva'])) {
            throw new EstadoInstalacaoException('Estado incerto: reserva não confirmada aguarda reconciliação.');
        }
    }

    /** Reserva a instalação antes do commit; retorna o token da reserva. */
    public function reservar(string $provaId, string $correlacaoId): string
    {
        $fp = $this->abrirTrava();
        try {
            $dados = $this->decodificar($this->lerDe($fp));
            if (($dados['inicializada'] ?? false) === true) {
                throw new InicializacaoRecusadaException('Inicialização já consumida para esta instalação.');
            }
            if (! empty($dados['reserva'])) {
                throw new EstadoInstalacaoException('Estado incerto: reserva não confirmada aguarda reconciliação.');
            }

            $token = bin2hex(random_bytes(16));
            $dados['reserva'] = [
                'token' => $token,
                'prova_id' => $provaId,
                'correlacao_id' => $correlacaoId,
                'reservado_em' => CarbonImmutable::now()->utc()->toIso8601String(),
            ];
            $this->escreverNo($fp, $dados);

            return $token;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /** @param array<string, mixed> $consumo */
    public function confirmar(string $token, array $consumo): void
    {
        $fp = $this->abrirTrava();
        try {
            $dados = $this->decodificar($this->lerDe($fp));
            if (($dados['reserva']['token'] ?? null) !== $token) {
                throw new EstadoInstalacaoException('Reserva de instalação não confere.');
            }
            $dados['inicializada'] = true;
            $dados['consumo'] = $consumo;
            unset($dados['reserva']);
            $this->escreverNo($fp, $dados);
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    public function liberarReserva(string $token): void
    {
        $fp = $this->abrirTrava();
        try {
            $dados = $this->decodificar($this->lerDe($fp));
            if (($dados['reserva']['token'] ?? null) === $token) {
                unset($dados['reserva']);
                $this->escreverNo($fp, $dados);
            }
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /** @return resource */
    private function abrirTrava(): mixed
    {
        if (! is_file($this->caminho())) {
            throw new EstadoInstalacaoException('Evidência positiva de instalação ausente.');
        }
        $fp = fopen($this->caminho(), 'c+');
        if ($fp === false) {
            throw new EstadoInstalacaoException('Não foi possível abrir a evidência da instalação.');
        }
        if (! flock($fp, LOCK_EX)) {
            fclose($fp);
            throw new EstadoInstalacaoException('Não foi possível travar a evidência da instalação.');
        }

        return $fp;
    }

    /** @param resource $fp */
    private function lerDe($fp): string
    {
        rewind($fp);
        $raw = stream_get_contents($fp);

        return $raw === false ? '' : $raw;
    }

    /** @param array<string, mixed> $dados */
    public function assinatura(array $dados): string
    {
        $chave = (string) config('identidade.estado_chave');
        if ($chave === '') {
            throw new EstadoInstalacaoException('Chave de integridade do estado da instalação ausente.');
        }
        unset($dados['hmac']);

        return hash_hmac(
            'sha256',
            json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $chave,
        );
    }

    /** @param resource $fp */
    private function escreverNo($fp, array $dados): void
    {
        $dados['hmac'] = $this->assinatura($dados);
        $conteudo = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (! ftruncate($fp, 0)) {
            throw new EstadoInstalacaoException('Falha ao truncar a evidência da instalação.');
        }
        rewind($fp);
        if (fwrite($fp, $conteudo) !== strlen($conteudo)) {
            throw new EstadoInstalacaoException('Falha ao gravar a evidência da instalação.');
        }
        if (! fflush($fp)) {
            throw new EstadoInstalacaoException('Falha ao sincronizar a evidência da instalação.');
        }
        if (function_exists('fsync') && ! fsync($fp)) {
            throw new EstadoInstalacaoException('Falha ao sincronizar a evidência da instalação.');
        }
    }

    /** @return array<string, mixed> */
    private function decodificar(string $raw): array
    {
        $dados = json_decode($raw, true);
        if (! is_array($dados) || ($dados['instalacao_id'] ?? null) !== $this->instalacaoId) {
            throw new EstadoInstalacaoException('Evidência de instalação inconsistente.');
        }
        $informado = $dados['hmac'] ?? null;
        if (! is_string($informado) || ! hash_equals($this->assinatura($dados), $informado)) {
            throw new EstadoInstalacaoException('Evidência de instalação inconsistente (integridade).');
        }

        return $dados;
    }
}
