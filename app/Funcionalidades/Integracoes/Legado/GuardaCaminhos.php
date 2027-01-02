<?php

namespace App\Funcionalidades\Integracoes\Legado;

final class GuardaCaminhos
{
    public static function raizExistente(string $caminho, string $rotulo): string
    {
        self::rejeitarSintaxe($caminho);
        if (str_contains($caminho, '\\')) {
            throw new DiagnosticoLegadoException("Caminho de {$rotulo} inválido.", 'CAMINHO_INVALIDO');
        }
        if (! str_starts_with($caminho, '/')) {
            throw new DiagnosticoLegadoException("Caminho de {$rotulo} deve ser absoluto.", 'CAMINHO_INVALIDO');
        }
        if (is_link($caminho)) {
            throw new DiagnosticoLegadoException("Caminho de {$rotulo} contém link simbólico.", 'CAMINHO_INSEGURO');
        }
        self::verificarCaminhoSemLinks($caminho);
        $real = realpath($caminho);
        if ($real === false || ! is_dir($real)) {
            throw new DiagnosticoLegadoException("Raiz de {$rotulo} inexistente.", 'CAMINHO_INVALIDO');
        }

        return $real;
    }

    public static function validarRaizDestino(string $caminho, string $rotulo): string
    {
        self::rejeitarSintaxe($caminho);
        if (str_contains($caminho, '\\') || ! str_starts_with($caminho, '/')) {
            throw new DiagnosticoLegadoException("Caminho de {$rotulo} inválido.", 'CAMINHO_INVALIDO');
        }
        $normalizado = rtrim($caminho, '/');
        if ($normalizado === '' || preg_match('#(^|/)\.{1,2}(/|$)#', $normalizado) === 1) {
            throw new DiagnosticoLegadoException("Caminho de {$rotulo} inválido.", 'CAMINHO_INVALIDO');
        }
        self::verificarCaminhoSemLinks($normalizado);
        if (is_link($normalizado)) {
            throw new DiagnosticoLegadoException("Caminho de {$rotulo} contém link simbólico.", 'CAMINHO_INSEGURO');
        }
        if (file_exists($normalizado)) {
            if (! is_dir($normalizado)) {
                throw new DiagnosticoLegadoException("Raiz de {$rotulo} inválida.", 'CAMINHO_INVALIDO');
            }
            $perms = fileperms($normalizado);
            if ($perms !== false && ($perms & 0077) !== 0) {
                throw new DiagnosticoLegadoException("Raiz de {$rotulo} não é privada.", 'PERMISSAO_INSEGURA');
            }

            return $normalizado;
        }

        return $normalizado;
    }

    public static function criarRaizPrivada(string $caminho, string $rotulo): string
    {
        $destino = self::validarRaizDestino($caminho, $rotulo);
        if (! is_dir($destino)) {
            if (! @mkdir($destino, 0700, true) && ! is_dir($destino)) {
                throw new DiagnosticoLegadoException("Não foi possível criar raiz de {$rotulo}.", 'CAMINHO_INVALIDO');
            }
            @chmod($destino, 0700);
        }
        self::verificarCaminhoSemLinks($destino);
        if (is_link($destino) || ! is_dir($destino)) {
            throw new DiagnosticoLegadoException("Raiz de {$rotulo} inválida.", 'CAMINHO_INVALIDO');
        }
        $real = realpath($destino);
        if ($real === false || rtrim($real, '/') !== rtrim($destino, '/')) {
            throw new DiagnosticoLegadoException("Raiz de {$rotulo} resolveu para caminho divergente.", 'CAMINHO_INSEGURO');
        }
        $perms = fileperms($real);
        if ($perms !== false && ($perms & 0077) !== 0) {
            throw new DiagnosticoLegadoException("Raiz de {$rotulo} não é privada.", 'PERMISSAO_INSEGURA');
        }

        return $real;
    }

    public static function resolverRelativoSeguro(string $raizReal, string $relativo, bool $exigirArquivo = true): string
    {
        self::rejeitarSintaxe($relativo);
        if ($relativo === '' || str_contains($relativo, '\\') || str_starts_with($relativo, '/')) {
            throw new DiagnosticoLegadoException('Caminho relativo inválido.', 'CAMINHO_INVALIDO');
        }
        $partes = explode('/', $relativo);
        $atual = $raizReal;
        foreach ($partes as $parte) {
            if ($parte === '' || $parte === '.' || $parte === '..') {
                throw new DiagnosticoLegadoException('Caminho relativo inválido.', 'CAMINHO_INVALIDO');
            }
            $atual .= DIRECTORY_SEPARATOR.$parte;
            if (is_link($atual)) {
                throw new DiagnosticoLegadoException('Caminho contém link simbólico.', 'CAMINHO_INSEGURO');
            }
        }
        if (! file_exists($atual)) {
            throw new DiagnosticoLegadoException('Artefato referenciado ausente.', 'ARQUIVO_AUSENTE');
        }
        if ($exigirArquivo && ! is_file($atual)) {
            throw new DiagnosticoLegadoException('Artefato referenciado inválido.', 'CAMINHO_INVALIDO');
        }
        $real = realpath($atual);
        $prefixo = rtrim($raizReal, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        if ($real === false || ! str_starts_with($real, $prefixo)) {
            throw new DiagnosticoLegadoException('Caminho escapa da raiz autorizada.', 'CAMINHO_INSEGURO');
        }

        return $real;
    }

    public static function escreverExclusivo(string $caminho, string $conteudo): void
    {
        $dir = dirname($caminho);
        if (! is_dir($dir) || is_link($dir)) {
            throw new DiagnosticoLegadoException('Destino de gravação inválido.', 'CAMINHO_INVALIDO');
        }
        $umaskAnterior = umask(0077);
        try {
            $fp = @fopen($caminho, 'xb');
        } finally {
            umask($umaskAnterior);
        }
        if ($fp === false) {
            throw new DiagnosticoLegadoException('Não foi possível criar arquivo exclusivo.', 'GRAVACAO_FALHA');
        }
        try {
            $statFp = fstat($fp);
            if ($statFp === false || (int) $statFp['nlink'] !== 1 || (($statFp['mode'] & 0170000) !== 0100000)) {
                throw new DiagnosticoLegadoException('Arquivo criado em condição insegura.', 'CAMINHO_INSEGURO');
            }
            $escrito = 0;
            $total = strlen($conteudo);
            while ($escrito < $total) {
                $n = fwrite($fp, substr($conteudo, $escrito));
                if ($n === false || $n === 0) {
                    throw new DiagnosticoLegadoException('Falha ao gravar arquivo de diagnóstico.', 'GRAVACAO_FALHA');
                }
                $escrito += $n;
            }
            if (! fflush($fp)) {
                throw new DiagnosticoLegadoException('Falha ao confirmar gravação de diagnóstico.', 'GRAVACAO_FALHA');
            }
        } finally {
            fclose($fp);
        }
    }

    /**
     * @return array{conteudo: string, sha256: string, bytes: int}
     */
    public static function lerArquivoEstavel(string $caminho, ?int $limite = null): array
    {
        self::rejeitarSintaxe($caminho);
        self::verificarCaminhoSemLinks($caminho);
        $antes = lstat($caminho);
        if ($antes === false || is_link($caminho) || ! is_file($caminho)) {
            throw new DiagnosticoLegadoException('Arquivo de entrada inválido.', 'CAMINHO_INSEGURO');
        }
        if ($limite !== null && $antes['size'] > $limite) {
            throw new DiagnosticoLegadoException('Arquivo excede o limite permitido.', 'LIMITE_BYTES_EXCEDIDO');
        }
        $fp = @fopen($caminho, 'rb');
        if ($fp === false) {
            throw new DiagnosticoLegadoException('Arquivo de entrada ilegível.', 'LEITURA_FALHA');
        }
        $conteudo = '';
        $hash = hash_init('sha256');
        $fstat = null;
        try {
            $fstat = fstat($fp);
            if ($fstat === false || (int) $fstat['ino'] !== (int) $antes['ino'] || (int) $fstat['dev'] !== (int) $antes['dev']) {
                throw new DiagnosticoLegadoException('Arquivo de entrada mudou antes da leitura.', 'ARQUIVO_ALTERADO');
            }
            if ($limite !== null && $fstat['size'] > $limite) {
                throw new DiagnosticoLegadoException('Arquivo excede o limite permitido.', 'LIMITE_BYTES_EXCEDIDO');
            }
            while (! feof($fp)) {
                $bloco = fread($fp, 8192);
                if ($bloco === false) {
                    throw new DiagnosticoLegadoException('Falha de leitura do arquivo de entrada.', 'LEITURA_FALHA');
                }
                if ($bloco === '') {
                    continue;
                }
                hash_update($hash, $bloco);
                $conteudo .= $bloco;
                if ($limite !== null && strlen($conteudo) > $limite) {
                    throw new DiagnosticoLegadoException('Arquivo excede o limite permitido.', 'LIMITE_BYTES_EXCEDIDO');
                }
            }
            $depoisHandle = fstat($fp);
            $bytes = strlen($conteudo);
            if ($depoisHandle === false || (int) $depoisHandle['size'] !== $bytes || (int) $depoisHandle['ino'] !== (int) $antes['ino'] || (int) $depoisHandle['dev'] !== (int) $antes['dev']) {
                throw new DiagnosticoLegadoException('Arquivo de entrada mudou durante a leitura.', 'ARQUIVO_ALTERADO');
            }
        } finally {
            fclose($fp);
        }
        clearstatcache(true, $caminho);
        $depois = lstat($caminho);
        if ($depois === false || is_link($caminho) || (int) $depois['ino'] !== (int) $antes['ino'] || (int) $depois['dev'] !== (int) $antes['dev'] || (int) $depois['size'] !== $bytes) {
            throw new DiagnosticoLegadoException('Arquivo de entrada mudou após a leitura.', 'ARQUIVO_ALTERADO');
        }
        $sha = hash_final($hash);
        $hashReler = hash_file('sha256', $caminho);
        if ($hashReler === false || ! hash_equals($sha, $hashReler)) {
            throw new DiagnosticoLegadoException('Arquivo de entrada mudou durante a análise.', 'ARQUIVO_ALTERADO');
        }

        return ['conteudo' => $conteudo, 'sha256' => $sha, 'bytes' => $bytes];
    }

    /**
     * @return list<string>
     */
    public static function listarArquivos(string $raizReal, ?int $limiteArquivos = null): array
    {
        $arquivos = [];
        $dirs = 0;
        $fila = [''];
        while ($fila !== []) {
            $dirs++;
            if ($dirs > 1000) {
                throw new DiagnosticoLegadoException('Limite de diretórios da entrada excedido.', 'LIMITE_ARQUIVOS_EXCEDIDO');
            }
            $rel = array_shift($fila);
            $dir = $rel === '' ? $raizReal : $raizReal.DIRECTORY_SEPARATOR.$rel;
            $itens = scandir($dir);
            if ($itens === false) {
                throw new DiagnosticoLegadoException('Não foi possível ler a raiz de entrada.', 'LEITURA_FALHA');
            }
            foreach ($itens as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $relItem = $rel === '' ? $item : $rel.'/'.$item;
                $caminho = $dir.DIRECTORY_SEPARATOR.$item;
                if (is_link($caminho)) {
                    throw new DiagnosticoLegadoException('A raiz de entrada contém link simbólico.', 'CAMINHO_INSEGURO');
                }
                if (is_dir($caminho)) {
                    $fila[] = $relItem;
                } elseif (is_file($caminho)) {
                    $arquivos[] = $relItem;
                    if ($limiteArquivos !== null && count($arquivos) > $limiteArquivos) {
                        throw new DiagnosticoLegadoException('Limite total de arquivos da entrada excedido.', 'LIMITE_ARQUIVOS_EXCEDIDO');
                    }
                } else {
                    throw new DiagnosticoLegadoException('Tipo de entrada não suportado na raiz.', 'CAMINHO_INSEGURO');
                }
            }
        }
        sort($arquivos);

        return $arquivos;
    }

    public static function verificarCaminhoSemLinks(string $caminho): void
    {
        self::rejeitarSintaxe($caminho);
        if (! str_starts_with($caminho, '/')) {
            throw new DiagnosticoLegadoException('Caminho precisa ser absoluto.', 'CAMINHO_INVALIDO');
        }
        $partes = explode('/', trim($caminho, '/'));
        $atual = '';
        foreach ($partes as $parte) {
            if ($parte === '') {
                continue;
            }
            $atual .= '/'.$parte;
            if (is_link($atual)) {
                throw new DiagnosticoLegadoException('Caminho contém link simbólico.', 'CAMINHO_INSEGURO');
            }
        }
    }

    private static function rejeitarSintaxe(string $caminho): void
    {
        if ($caminho === '' || str_contains($caminho, "\0") || preg_match('/[\x00-\x1F]/', $caminho) === 1) {
            throw new DiagnosticoLegadoException('Caminho inválido.', 'CAMINHO_INVALIDO');
        }
    }
}
