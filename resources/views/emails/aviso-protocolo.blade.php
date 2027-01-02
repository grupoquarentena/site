Novo protocolo registrado: {{ $protocolo }}
Categoria: {{ $categoria }}

Este aviso privado é sanitizado e não contém assunto, relato ou contato originais.
Consulte a caixa restrita autorizada: {{ rtrim((string) config('app.url'), '/') }}{{ (string) config('comunicacao.avisos_protocolo.caminho_caixa', '/admin/avisos-protocolo') }}
