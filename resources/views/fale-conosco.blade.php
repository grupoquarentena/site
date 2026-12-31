@extends('layouts.base')
@section('title', 'Fale conosco — Grupo QuarenteNA')
@section('content')
<section class="painel">
    <h1>Fale conosco</h1>
    <p>Envie uma solicitação geral ao grupo. Não é necessário criar conta. Guarde o protocolo exibido após o envio: ele confirma apenas o recebimento local nesta página.</p>

    @if (! ($habilitada ?? false))
        <div role="alert">
            <p>Recepção de solicitações desabilitada no momento.</p>
            @if (! empty($pendente))
                <p>Pendência de homologação operacional (privacidade, chaves, antiabuso e percurso protegido). Nenhum dado foi recebido.</p>
            @endif
            <p><a href="{{ route('publico.inicio') }}">Voltar ao início</a></p>
        </div>
    @elseif ($recibo ?? null)
        <div role="status" aria-live="polite">
            <h2>Solicitação registrada</h2>
            <p><strong>Protocolo: {{ $recibo['protocolo'] }}</strong></p>
            <p>Guarde este protocolo. A confirmação em tela significa recebimento local da sua mensagem; não significa que houve resposta nem aviso às pessoas responsáveis. Este protocolo não permite consultar o conteúdo publicamente.</p>
            <p><a href="{{ route('publico.faleconosco') }}">Enviar outra solicitação</a> · <a href="{{ route('publico.inicio') }}">Voltar ao início</a></p>
        </div>
    @else
        @if ($errors->any())
            <ul role="alert">
                @foreach ($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach
            </ul>
        @endif
        @if (! empty($errosRate))
            <p role="alert">{{ $errosRate }}</p>
        @endif
        <p>Orientação: não inclua dados de Kit, endereços, telefones de terceiros ou informações de outras pessoas no relato. O conteúdo é protegido e lido apenas conforme o percurso homologado.</p>
        <form method="POST" action="{{ route('publico.faleconosco.enviar') }}" novalidate>
            @csrf
            <input type="hidden" name="chave_submissao" value="{{ $chaveSubmissao }}">
            <p>
                <label for="categoria">Categoria</label>
                <select id="categoria" name="categoria" required>
                    @foreach ($categorias as $categoria)
                        <option value="{{ $categoria }}" @selected(old('categoria') === $categoria)>{{ $categoria }}</option>
                    @endforeach
                </select>
            </p>
            <p>
                <label for="assunto">Assunto (opcional)</label>
                <input id="assunto" name="assunto" maxlength="{{ $limites['assunto'] ?? 120 }}">
            </p>
            <p>
                <label for="relato">Relato (obrigatório, até {{ $limites['relato'] ?? 4000 }} caracteres)</label>
                <textarea id="relato" name="relato" rows="6" maxlength="{{ $limites['relato'] ?? 4000 }}" required></textarea>
            </p>
            <p>
                <label for="contato">Contato de retorno (opcional: e-mail ou telefone)</label>
                <input id="contato" name="contato" maxlength="{{ $limites['contato'] ?? 200 }}">
                <small>Sem contato, não é possível retorno individual posterior.</small>
            </p>
            <button type="submit">Enviar solicitação</button>
        </form>
    @endif
</section>
@endsection
