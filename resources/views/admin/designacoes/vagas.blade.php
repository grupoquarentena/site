@extends('layouts.base')
@section('title', 'Vagas e titulares — Administração')
@section('content')
<section class="painel">
    <p><a href="{{ route('admin.designacoes.index') }}">← Designações</a></p>
    <h1>Vagas e titulares atuais</h1>
    <p>Vaga é derivada da ausência de designação ativa vigente no instante da consulta — não existe registro VAGO.</p>
    <table>
        <thead><tr><th>Encargo</th><th>Duração aprovada</th><th>Situação atual</th></tr></thead>
        <tbody>
        @foreach ($vagas as $vaga)
            <tr>
                <td>{{ $vaga['encargo']->nome }} ({{ $vaga['encargo']->codigo }})</td>
                <td>{{ $vaga['encargo']->duracao_quantidade }} {{ $vaga['encargo']->duracao_unidade === 'ano' ? 'ano(s)' : 'mês(es)' }}</td>
                <td>
                    @if ($vaga['titular'])
                        {{ $vaga['titular']->nome_exibicao }} — até {{ $vaga['designacao']?->termino?->timezone('America/Bahia')->format('d/m/Y H:i') }}
                    @else
                        VAGO
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</section>
@endsection
