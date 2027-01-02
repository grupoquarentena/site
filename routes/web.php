<?php

use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AutenticacaoController;
use App\Http\Controllers\AvisoProtocoloController;
use App\Http\Controllers\ConciliarMandatosController;
use App\Http\Controllers\ConfiguracaoController;
use App\Http\Controllers\ConsentimentoLembreteController;
use App\Http\Controllers\ConsultarTrilhaController;
use App\Http\Controllers\DelegarCapacidadeController;
use App\Http\Controllers\DesignarTitularController;
use App\Http\Controllers\DiagnosticoController;
use App\Http\Controllers\DivulgacaoController;
use App\Http\Controllers\ElevarSessaoController;
use App\Http\Controllers\EncerrarMandatoController;
use App\Http\Controllers\EscalaController;
use App\Http\Controllers\GerirContaController;
use App\Http\Controllers\IntegracaoController;
use App\Http\Controllers\LembreteMandatoController;
use App\Http\Controllers\ManterEncargoController;
use App\Http\Controllers\ManterPessoaController;
use App\Http\Controllers\MensagemSaidaController;
use App\Http\Controllers\ModeloMensagemController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\RecepcaoController;
use App\Http\Controllers\RecuperacaoEmailController;
use App\Http\Controllers\RecuperarSenhaController;
use App\Http\Controllers\RotinaController;
use App\Http\Controllers\TriagemController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PortalController::class, 'index'])->name('publico.inicio');

Route::get('/fale-conosco', [RecepcaoController::class, 'form'])->name('publico.faleconosco');
Route::post('/fale-conosco', [RecepcaoController::class, 'store'])->name('publico.faleconosco.enviar');

Route::middleware('guest')->group(function (): void {
    Route::get('/entrar', [AutenticacaoController::class, 'form'])->name('entrar.form');
    Route::post('/entrar', [AutenticacaoController::class, 'entrar'])
        ->middleware('throttle:6,1')->name('entrar.enviar');
    Route::get('/recuperar-senha', [RecuperacaoEmailController::class, 'form'])->name('recuperar-senha.form');
    Route::post('/recuperar-senha', [RecuperacaoEmailController::class, 'solicitar'])
        ->middleware('throttle:5,1')->name('recuperar-senha.solicitar');
});

Route::get('/redefinir-senha/{token}', [RecuperacaoEmailController::class, 'redefinirForm'])->name('recuperar-senha.redefinir');
Route::post('/redefinir-senha', [RecuperacaoEmailController::class, 'redefinir'])
    ->middleware('throttle:5,1')->name('recuperar-senha.salvar');

Route::middleware(['auth', 'usuario.ativo'])->group(function (): void {
    Route::view('/admin', 'admin.inicio')->name('admin.inicio');
    Route::post('/sair', [AutenticacaoController::class, 'sair'])->name('sair');

    Route::get('/admin/pessoas', [ManterPessoaController::class, 'index'])->name('admin.pessoas.index');
    Route::post('/admin/pessoas', [ManterPessoaController::class, 'store'])->name('admin.pessoas.store');
    Route::get('/admin/pessoas/{pessoa}', [ManterPessoaController::class, 'show'])->name('admin.pessoas.show');
    Route::patch('/admin/pessoas/{pessoa}', [ManterPessoaController::class, 'update'])->name('admin.pessoas.update');

    Route::get('/admin/contas', [GerirContaController::class, 'index'])->name('admin.contas.index');
    Route::post('/admin/contas', [GerirContaController::class, 'store'])->name('admin.contas.store');
    Route::patch('/admin/contas/{usuario}/atividade', [GerirContaController::class, 'alterarAtividade'])->name('admin.contas.atividade');
    Route::post('/admin/contas/{usuario}/reenviar', [GerirContaController::class, 'reenviarCredencial'])->name('admin.contas.reenviar');

    Route::get('/admin/recuperacao/{usuario}', [RecuperarSenhaController::class, 'form'])->name('admin.recuperacao.form');
    Route::post('/admin/recuperacao/{usuario}', [RecuperarSenhaController::class, 'store'])->name('admin.recuperacao.store');

    Route::get('/admin/encargos', [ManterEncargoController::class, 'index'])->name('admin.encargos.index');
    Route::post('/admin/encargos', [ManterEncargoController::class, 'store'])->name('admin.encargos.store');
    Route::patch('/admin/encargos/{encargo}', [ManterEncargoController::class, 'update'])->name('admin.encargos.update');

    Route::get('/admin/designacoes', [DesignarTitularController::class, 'index'])->name('admin.designacoes.index');
    Route::get('/admin/designacoes/vagas', [DesignarTitularController::class, 'vagas'])->name('admin.designacoes.vagas');
    Route::post('/admin/designacoes', [DesignarTitularController::class, 'store'])->name('admin.designacoes.store');
    Route::get('/admin/designacoes/{designacao}', [DesignarTitularController::class, 'show'])->name('admin.designacoes.show');
    Route::patch('/admin/designacoes/{designacao}', [DesignarTitularController::class, 'update'])->name('admin.designacoes.update');

    Route::get('/admin/encerramentos/{designacao}', [EncerrarMandatoController::class, 'form'])->name('admin.encerramentos.form');
    Route::post('/admin/encerramentos/{designacao}', [EncerrarMandatoController::class, 'store'])->name('admin.encerramentos.store');

    Route::get('/admin/manutencao', [ConciliarMandatosController::class, 'index'])->name('admin.manutencao.index');
    Route::post('/admin/manutencao/confirmacoes', [ConciliarMandatosController::class, 'storeConfirmacao'])->name('admin.manutencao.confirmacoes.store');
    Route::post('/admin/manutencao/executar', [ConciliarMandatosController::class, 'executar'])->name('admin.manutencao.executar');
    Route::patch('/admin/manutencao/regras/{regra}', [ConciliarMandatosController::class, 'patchRegra'])->name('admin.manutencao.regras.update');
    Route::post('/admin/manutencao/{confirmacao}/cancelar', [ConciliarMandatosController::class, 'cancelar'])->name('admin.manutencao.cancelar');
    Route::post('/admin/manutencao/{confirmacao}/reprocessar', [ConciliarMandatosController::class, 'reprocessar'])->name('admin.manutencao.reprocessar');

    Route::get('/admin/delegacoes', [DelegarCapacidadeController::class, 'index'])->name('admin.delegacoes.index');
    Route::post('/admin/delegacoes', [DelegarCapacidadeController::class, 'store'])->name('admin.delegacoes.store');
    Route::post('/admin/delegacoes/{delegacao}/revogar', [DelegarCapacidadeController::class, 'revogar'])->name('admin.delegacoes.revogar');

    Route::get('/admin/trilha', [ConsultarTrilhaController::class, 'index'])->name('admin.trilha.index');
    Route::get('/admin/trilha/{auditoria}', [ConsultarTrilhaController::class, 'show'])->whereNumber('auditoria')->name('admin.trilha.show');

    Route::get('/admin/contingencia', [ElevarSessaoController::class, 'index'])->name('admin.contingencia.index');
    Route::post('/admin/contingencia/elevar', [ElevarSessaoController::class, 'elevar'])->name('admin.contingencia.elevar');
    Route::post('/admin/contingencia/sair', [ElevarSessaoController::class, 'sair'])->name('admin.contingencia.sair');
    Route::post('/admin/contingencia/{elevacao}/revogar', [ElevarSessaoController::class, 'revogar'])->whereNumber('elevacao')->name('admin.contingencia.revogar');

    Route::get('/admin/pedidos', [TriagemController::class, 'index'])->name('admin.pedidos.index');
    Route::get('/admin/pedidos/{solicitacao}', [TriagemController::class, 'show'])->whereNumber('solicitacao')->name('admin.pedidos.show');
    Route::post('/admin/pedidos/{solicitacao}/atribuir', [TriagemController::class, 'atribuir'])->whereNumber('solicitacao')->name('admin.pedidos.atribuir');
    Route::post('/admin/pedidos/{solicitacao}/conferir', [TriagemController::class, 'conferir'])->whereNumber('solicitacao')->name('admin.pedidos.conferir');
    Route::post('/admin/pedidos/{solicitacao}/liberar', [TriagemController::class, 'liberar'])->whereNumber('solicitacao')->name('admin.pedidos.liberar');
    Route::post('/admin/pedidos/{solicitacao}/vincular', [TriagemController::class, 'vincular'])->whereNumber('solicitacao')->name('admin.pedidos.vincular');
    Route::post('/admin/pedidos/{solicitacao}/decidir', [TriagemController::class, 'decidir'])->whereNumber('solicitacao')->name('admin.pedidos.decidir');
    Route::post('/admin/pedidos/{solicitacao}/encaminhar', [TriagemController::class, 'encaminhar'])->whereNumber('solicitacao')->name('admin.pedidos.encaminhar');
    Route::post('/admin/pedidos/{solicitacao}/executar', [TriagemController::class, 'executar'])->whereNumber('solicitacao')->name('admin.pedidos.executar');
    Route::post('/admin/pedidos/{solicitacao}/responder', [TriagemController::class, 'responder'])->whereNumber('solicitacao')->name('admin.pedidos.responder');
    Route::get('/admin/atendimento/recepcao', [RecepcaoController::class, 'adminIndex'])->name('admin.recepcao.index');
    Route::put('/admin/atendimento/recepcao', [RecepcaoController::class, 'adminUpdate'])->name('admin.recepcao.update');
    Route::get('/conta/consentimento-lembretes', [ConsentimentoLembreteController::class, 'index'])->name('conta.consentimento-lembretes.index');
    Route::post('/conta/consentimento-lembretes', [ConsentimentoLembreteController::class, 'salvar'])->name('conta.consentimento-lembretes.salvar');

    Route::get('/admin/avisos-protocolo', [AvisoProtocoloController::class, 'index'])->name('admin.avisos-protocolo.index');

    Route::get('/admin/rotinas', [RotinaController::class, 'index'])->name('admin.rotinas.index');
    Route::post('/admin/rotinas/{acao}', [RotinaController::class, 'executar'])->whereIn('acao', ['agenda', 'modelo', 'destino', 'habilitar', 'disparar'])->name('admin.rotinas.executar');

    Route::get('/admin/diagnosticos', [DiagnosticoController::class, 'index'])->name('admin.diagnosticos.index');
    Route::post('/admin/diagnosticos/{acao}', [DiagnosticoController::class, 'executar'])->whereIn('acao', ['reprocessar', 'reconciliar'])->name('admin.diagnosticos.executar');

    Route::get('/admin/divulgacoes', [DivulgacaoController::class, 'index'])->name('admin.divulgacoes.index');
    Route::post('/admin/divulgacoes/{acao}', [DivulgacaoController::class, 'executar'])->whereIn('acao', ['antecedencia', 'destino', 'modelo', 'habilitar', 'desabilitar'])->name('admin.divulgacoes.executar');

    Route::get('/admin/lembretes', [LembreteMandatoController::class, 'index'])->name('admin.lembretes.index');
    Route::post('/admin/lembretes/{acao}', [LembreteMandatoController::class, 'executar'])->whereIn('acao', ['configurar', 'habilitar', 'desabilitar'])->name('admin.lembretes.executar');

    Route::get('/admin/modelos', [ModeloMensagemController::class, 'index'])->name('admin.modelos.index');
    Route::post('/admin/modelos/{acao}', [ModeloMensagemController::class, 'executar'])->whereIn('acao', ['salvar', 'aprovar', 'desativar', 'previa', 'testar'])->name('admin.modelos.executar');

    Route::get('/admin/mensagens', [MensagemSaidaController::class, 'index'])->name('admin.mensagens.index');
    Route::post('/admin/mensagens/{acao}', [MensagemSaidaController::class, 'executar'])->whereIn('acao', ['grupo', 'teste', 'reprocessar'])->name('admin.mensagens.executar');

    Route::get('/admin/integracoes', [IntegracaoController::class, 'index'])->name('admin.integracoes.index');
    Route::post('/admin/integracoes/{acao}', [IntegracaoController::class, 'executar'])->whereIn('acao', ['salvar', 'rotacionar', 'testar'])->name('admin.integracoes.executar');

    Route::get('/admin/configuracao', [ConfiguracaoController::class, 'index'])->name('admin.configuracao.index');
    Route::put('/admin/configuracao', [ConfiguracaoController::class, 'update'])->name('admin.configuracao.update');
    Route::post('/admin/configuracao/referencias', [ConfiguracaoController::class, 'storeReferencia'])->name('admin.configuracao.referencias.store');
    Route::post('/admin/configuracao/referencias/{referencia}/revogar', [ConfiguracaoController::class, 'revogarReferencia'])->whereNumber('referencia')->name('admin.configuracao.referencias.revogar');

    Route::get('/admin/agenda', [AgendaController::class, 'index'])->name('admin.agenda.index');
    Route::post('/admin/agenda/tipos', [AgendaController::class, 'storeTipo'])->name('admin.agenda.tipos.store');
    Route::patch('/admin/agenda/tipos/{tipo}', [AgendaController::class, 'updateTipo'])->whereNumber('tipo')->name('admin.agenda.tipos.update');
    Route::post('/admin/agenda/reunioes', [AgendaController::class, 'storeReuniao'])->name('admin.agenda.reunioes.store');
    Route::patch('/admin/agenda/reunioes/{reuniao}', [AgendaController::class, 'updateReuniao'])->whereNumber('reuniao')->name('admin.agenda.reunioes.update');
    Route::post('/admin/agenda/horarios', [AgendaController::class, 'storeHorario'])->name('admin.agenda.horarios.store');
    Route::patch('/admin/agenda/horarios/{horario}', [AgendaController::class, 'updateHorario'])->whereNumber('horario')->name('admin.agenda.horarios.update');
    Route::post('/admin/agenda/ocorrencias/{ocorrencia}/cancelar', [AgendaController::class, 'cancelarOcorrencia'])->whereNumber('ocorrencia')->name('admin.agenda.ocorrencias.cancelar');

    Route::get('/admin/escalas', [EscalaController::class, 'index'])->name('admin.escalas.index');
    Route::get('/admin/ocorrencias/{ocorrencia}/escala', [EscalaController::class, 'show'])->whereNumber('ocorrencia')->name('admin.escalas.show');
    Route::put('/admin/ocorrencias/{ocorrencia}/escala', [EscalaController::class, 'atualizar'])->whereNumber('ocorrencia')->name('admin.escalas.atualizar');
    Route::post('/admin/ocorrencias/{ocorrencia}/escala/alternar', [EscalaController::class, 'alternar'])->whereNumber('ocorrencia')->name('admin.escalas.alternar');
    Route::post('/admin/ocorrencias/{ocorrencia}/escala/substituir', [EscalaController::class, 'substituir'])->whereNumber('ocorrencia')->name('admin.escalas.substituir');
});
