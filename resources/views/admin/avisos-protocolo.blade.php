@extends('layouts.base')
@section('title', 'Avisos privados de protocolo — Administração')
@section('content')
<section class="painel">
    <h1>Avisos privados de protocolo</h1>
    <p>Projeção sanitizada: somente evento, papel, protocolo, categoria de catálogo, estado/motivo institucional e evidência técnica de aceite. Sem assunto, relato, contato, endereço, conteúdo de Kit ou mensagem original. Gate operacional: {{ $estado['gate'] ? 'habilitado' : 'desligado (pendências permanecem sem envio)' }}. Gates de continuidade/vacância/deduplicação física, E14 e homologação operacional permanecem pendentes; aceite SMTP não é prova de entrega humana.</p>
    <h2>Obrigações lógicas por evento e papel</h2>
    <table>
        <thead><tr><th>Evento</th><th>Papel</th><th>Protocolo</th><th>Categoria</th><th>Estado</th><th>Motivo</th><th>Tentativas</th><th>Evidência</th></tr></thead>
        <tbody>
        @forelse ($estado['obrigacoes'] as $o)
            <tr><td>{{ $o['evento_id'] }}</td><td>{{ $o['papel'] }}</td><td>{{ $o['protocolo'] }}</td><td>{{ $o['categoria'] }}</td><td>{{ $o['estado'] }}</td><td>{{ $o['motivo'] ?: '—' }}</td><td>{{ $o['tentativas'] }}</td><td>{{ $o['evidencia'] ?: '—' }}</td></tr>
        @empty
            <tr><td colspan="8">Nenhuma obrigação registrada; ausência de observação não é sucesso.</td></tr>
        @endforelse
        </tbody>
    </table>
    <h2>Avisos sanitizados ao grupo da Mesa</h2>
    <table>
        <thead><tr><th>Evento</th><th>Protocolo</th><th>Estado</th><th>Status da mensagem</th><th>Motivo</th><th>Mensagem</th></tr></thead>
        <tbody>
        @forelse ($estado['grupos'] as $g)
            <tr><td>{{ $g['evento_id'] }}</td><td>{{ $g['protocolo'] }}</td><td>{{ $g['estado'] }}</td><td>{{ $g['status_mensagem'] ?? '—' }}</td><td>{{ $g['motivo'] ?: '—' }}</td><td>{{ $g['mensagem_id'] ?? '—' }}</td></tr>
        @empty
            <tr><td colspan="6">Nenhum aviso de grupo registrado.</td></tr>
        @endforelse
        </tbody>
    </table>
    <p><small>Vacância, acúmulo de encargos ou troca de titular após resultado incerto mantêm a pendência privada e exigem procedimento institucional homologado; replay de obrigação já atendida não reabre aviso nem redireciona para grupo público. O mesmo indivíduo em CG e SG mantém duas obrigações lógicas.</small></p>
</section>
@endsection
