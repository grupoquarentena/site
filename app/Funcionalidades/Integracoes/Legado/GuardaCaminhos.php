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
        self::verificarComponentesSemLink($caminho);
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
        $partes = explode('/', rtrim($caminho, '/'));
        foreach ($partes as $parte) {
            if ($parte === '' || $parte === '.' || $parte === '..') {
                if ($parte === '..' || $parte === '.') {
                    throw new DiagnosticoLegadoException("Caminho de {$rotulo} inválido.", 'CAMINHO_INVALIDO');
                }

                continue;
            }
        }
        if (is_link($caminho)) {
            throw new DiagnosticoLegadoException("Caminho de {$rotulo} contém link simbólico.", 'CAMINHO_INSEGURO');
        }
        $existente = rtrim($caminho, '/');
        $pai = dirname($existente);
        if (file_exists($pai)) {
            self::verificarComponentesSemLink($pai);
        }
        if (file_exists($existente)) {
            if (! is_dir($existente) || is_link($existente)) {
                throw new DiagnosticoLegadoException("Raiz de {$rotulo} inválida.", 'CAMINHO_INVALIDO');
            }
            $perms = fileperms($existente);
            if ($perms !== false && ($perms & 0077) !== 0) {
                throw new DiagnosticoLegadoException("Raiz de {$rotulo} não é privada.", 'PERMISSAO_INSEGURA');
            }

            return $existente;
        }

        return rtrim($caminho, '/');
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
        if (is_link($destino) || ! is_dir($destino)) {
            throw new DiagnosticoLegadoException("Raiz de {$rotulo} inválida.", 'CAMINHO_INVALIDO');
        }
        $real = realpath($destino);
        if ($real === false) {
            throw new DiagnosticoLegadoException("Raiz de {$rotulo} inválida.", 'CAMINHO_INVALIDO');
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
        $fp = @fopen($caminho, 'xb');
        if ($fp === false) {
            throw new DiagnosticoLegadoException('Não foi possível criar arquivo exclusivo.', 'GRAVACAO_FALHA');
        }
        try {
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
        @chmod($caminho, 0600);
    }

    public static function listarArquivos(string $raizReal): array
    {
        $arquivos = [];
        $fila = [''];
        while ($fila !== []) {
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
                } else {
                    throw new DiagnosticoLegadoException('Tipo de entrada não suportado na raiz.', 'CAMINHO_INSEGURO');
                }
            }
        }
        sort($arquivos);

        return $arquivos;
    }

    private static function rejeitarSintaxe(string $caminho): void
    {
        if ($caminho === '' || str_contains($caminho, "\0") || preg_match('/[\x00-\x1F]/', $caminho) === 1) {
            throw new DiagnosticoLegadoException('Caminho inválido.', 'CAMINHO_INVALIDO');
        }
    }

    private static function verificarComponentesSemLink(string $caminho): void
    {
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
}
