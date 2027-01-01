@extends('layouts.base')
@section('title', 'Pedido — Triagem — Administração')
@section('content')
<section class="painel">
    @if (! $habilitada)
        <h1>Pedido</h1>
        <div role="alert"><p>Triagem de pedidos desabilitada (pendente de homologação E2-K/allowlist/canal). Nenhum conteúdo é exibido.</p></div>
    @else
        <h1>Pedido {{ $solicitacao->protocolo }}</h1>
        <p><a href="{{ route('admin.pedidos.index') }}">← Voltar aos pedidos</a></p>
        @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
        @if ($responsavelAlerta)<p role="alert">{{ $responsavelAlerta }}</p>@endif

        <h2>Metadados</h2>
        <ul>
            <li>Protocolo: {{ $solicitacao->protocolo }} · categoria: {{ $solicitacao->categoria }} · estado: {{ $solicitacao->estado }} · versão: {{ $solicitacao->versao }}</li>
            <li>Recebido em (UTC): {{ $solicitacao->recebida_em?->utc()->format('d/m/Y H:i') }} · correlação: {{ $solicitacao->correlacao }}</li>
            <li>Responsável: {{ $solicitacao->responsavel_id ?? 'não atribuído' }} · pendência: {{ $solicitacao->pendencia ?? '—' }}</li>
            <li>Alvo: {{ $solicitacao->alvo_tipo ? $solicitacao->alvo_tipo.' #'.$solicitacao->alvo_id : 'sem alvo (dúvida geral)' }}</li>
        </ul>

        <h2>Projeção sanitizada</h2>
        @if ($projecao !== null)
            <p>{{ $projecao }}</p>
            <p><small>Liberada para CG/SG conforme conferência humana registrada ({{ $solicitacao->conferencia_ref }}). Original permanece protegido.</small></p>
        @elseif ($solicitacao->projecao_liberada_em === null && $solicitacao->conferencia_ref !== null)
            <p>Conferência registrada; projeção aguarda liberação.</p>
        @else
            <p>Conteúdo aguardando conferência humana (E2-K). Assunto/relato originais não são exibidos a CG/SG.</p>
        @endif

        @if ($podeVerOriginal && $original !== null)
            <h2>Original (restrito ao conferente legitimado)</h2>
            <p>Esta leitura foi auditada (original_lido). Não copie conteúdo privativo do Kit para a projeção.</p>
            <dl>
                <dt>Assunto</dt><dd>{{ $original['assunto'] ?? '—' }}</dd>
                <dt>Relato</dt><dd>{{ $original['relato'] ?? '—' }}</dd>
                <dt>Contato</dt><dd>{{ $original['contato'] ?? '—' }}</dd>
            </dl>
        @endif

        @if ($contatoLiberado !== null)
            <h2>Contato de retorno liberado ao operador</h2>
            <p>{{ $contatoLiberado }}</p>
            <p><small>Leitura auditada (contato_lido); não usar para outros fins.</small></p>
        @endif

        @if ($podeConferir)
            <h2>Conferência humana (E2-K)</h2>
            <form method="POST" action="{{ route('admin.pedidos.conferir', $solicitacao->id) }}">
                @csrf
                <input type="hidden" name="versao" value="{{ $solicitacao->versao }}">
                <p><label>Referência da conferência <input name="conferencia_ref" maxlength="200" required></label></p>
                <p><label>Projeção sanitizada (texto puro, sem dados de Kit) <textarea name="projecao_sanitizada" rows="4" maxlength="4000" required></textarea></label></p>
                <button type="submit">Registrar conferência</button>
            </form>
            <form method="POST" action="{{ route('admin.pedidos.liberar', $solicitacao->id) }}">
                @csrf
                <input type="hidden" name="versao" value="{{ $solicitacao->versao }}">
                <label><input type="checkbox" name="liberar_contato" value="1"> Liberar contato próprio de retorno ao operador do pedido</label>
                <button type="submit">Liberar projeção para CG/SG</button>
            </form>
        @endif

        @if ($podeGerir)
            <h2>Atribuição</h2>
            <form method="POST" action="{{ route('admin.pedidos.atribuir', $solicitacao->id) }}">
                @csrf
                <input type="hidden" name="versao" value="{{ $solicitacao->versao }}">
                <p><label>Responsável <select name="responsavel_id" required>
                    @foreach ($responsaveis as $r)<option value="{{ $r->id }}">{{ $r->pessoa?->nome_exibicao ?? ('#'.$r->id) }}</option>@endforeach
                </select></label></p>
                <p><label>Motivo <input name="motivo" maxlength="1000" required></label></p>
                <button type="submit">Atribuir</button>
            </form>

            <h2>Vincular alvo (allowlist homologada)</h2>
            <form method="POST" action="{{ route('admin.pedidos.vincular', $solicitacao->id) }}">
                @csrf
                <input type="hidden" name="versao" value="{{ $solicitacao->versao }}">
                <p><label>Tipo <input name="alvo_tipo" maxlength="60" value="referencia_publica"></label></p>
                <p><label>ID <input name="alvo_id" maxlength="120"></label></p>
                <p><label>Motivo <input name="motivo" maxlength="1000" required></label></p>
                <button type="submit">Vincular</button>
            </form>

            <h2>Encaminhamento</h2>
            <form method="POST" action="{{ route('admin.pedidos.encaminhar', $solicitacao->id) }}">
                @csrf
                <input type="hidden" name="versao" value="{{ $solicitacao->versao }}">
                <p><label>Referência do encaminhamento <input name="encaminhamento_ref" maxlength="200" required></label></p>
                <p><label>Resultado <select name="encaminhamento_resultado" required>
                    <option value="concluido">concluído (providência confirmada)</option>
                    <option value="pendente">pendente de confirmação</option>
                </select></label></p>
                <p><label>Motivo <input name="motivo" maxlength="1000" required></label></p>
                <button type="submit">Registrar encaminhamento</button>
            </form>

            <h2>Efeito pelo dono (fonte permitida)</h2>
            <form method="POST" action="{{ route('admin.pedidos.executar', $solicitacao->id) }}">
                @csrf
                <input type="hidden" name="versao" value="{{ $solicitacao->versao }}">
                <p><label>Revisão esperada da fonte <input type="number" name="alvo_revisao" min="1" required></label></p>
                <p><label>Motivo <input name="motivo" maxlength="1000"></label></p>
                <button type="submit">Executar efeito na fonte</button>
            </form>

            <h2>Decisão</h2>
            <form method="POST" action="{{ route('admin.pedidos.decidir', $solicitacao->id) }}">
                @csrf
                <input type="hidden" name="versao" value="{{ $solicitacao->versao }}">
                <p><label>Decisão <select name="decisao" required>
                    <option value="procedente">procedente</option><option value="improcedente">improcedente</option>
                </select></label></p>
                <p><label>Situação de resposta <select name="resposta_situacao" required>
                    <option value="pendente">pendente</option><option value="inviavel">inviável (sem contato)</option><option value="registrada">registrada</option>
                </select></label></p>
                <p><label>Motivo <input name="motivo" maxlength="1000" required></label></p>
                <button type="submit">Registrar decisão</button>
            </form>
        @endif

        @if ($podeResponder)
            <h2>Resposta manual</h2>
            @if (! $respostaHabilitada)
                <p role="alert">Resposta manual pendente de homologação de canal/procedimento; nenhum envio é feito pelo sistema.</p>
            @endif
            <form method="POST" action="{{ route('admin.pedidos.responder', $solicitacao->id) }}">
                @csrf
                <input type="hidden" name="versao" value="{{ $solicitacao->versao }}">
                <p><label>Resposta <textarea name="resposta" rows="4" maxlength="4000" required></textarea></label></p>
                <p><label>Destino/canal institucional <input name="destino_canal" maxlength="200" required></label></p>
                <p><label>Resultado <select name="resultado" required>
                    <option value="preparada">preparada</option><option value="tentativa">tentativa</option>
                    <option value="entregue">entregue (comprovável)</option><option value="falha">falha</option><option value="desconhecido">desconhecido</option>
                </select></label></p>
                <p><label>Referência de evidência (obrigatória para entregue; sem contato/endereço) <input name="evidencia_ref" maxlength="200"></label></p>
                <p><label>Observação <input name="motivo" maxlength="1000"></label></p>
                <button type="submit">Registrar resposta manual</button>
            </form>
        @endif

        <h2>Histórico permitido</h2>
        @if ($historico->isEmpty())
            <p>Nenhum tratamento registrado.</p>
        @else
            <table>
                <thead><tr><th>Versão</th><th>Ação</th><th>Estado</th><th>Decisão</th><th>Resultado</th><th>Referências</th><th>Motivo</th><th>Evidência</th><th>Autor</th><th>Instante (UTC)</th></tr></thead>
                <tbody>
                @foreach ($historico as $h)
                    <tr>
                        <td>{{ $h->versao }}</td>
                        <td>{{ $h->acao }}</td>
                        <td>{{ $h->estado }}</td>
                        <td>{{ $h->decisao ?? '—' }}</td>
                        <td>{{ $h->resultado ?? '—' }}</td>
                        <td>{{ $h->conferencia_ref ?? $h->efeito_ref ?? $h->encaminhamento_ref ?? '—' }}</td>
                        <td>{{ $h->motivo ?? '—' }}</td>
                        <td>{{ $h->evidencia_ref ?? '—' }}</td>
                        <td>{{ $h->autor?->email ?? ('#'.$h->autor_id) }}</td>
                        <td>{{ $h->instante_utc?->utc()->format('d/m/Y H:i') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    @endif
</section>
@endsection
