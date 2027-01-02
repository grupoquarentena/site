<?php

namespace App\Funcionalidades\Identidade;

use App\Models\Custodia;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Procedimento vertical de custódia da contingência (D7): preparar, rotacionar, recuperar e verificar fatores.
 * Nunca persiste nem registra o segredo/fator; somente referências e verificadores (HMAC).
 */
class PrepararCustodia
{
    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly VerificarFatores $fatores,
    ) {}

    /** @return array{habilitada: bool, pendencias: list<string>} */
    public function prontidao(): array
    {
        $pendencias = [];
        if (! (bool) config('identidade.custodia_habilitada', false)) {
            $pendencias[] = 'D7 pendente: contingência desabilitada até homologação institucional.';
        }
        if (trim((string) config('identidade.custodia_politica_versao', '')) === '') {
            $pendencias[] = 'Política D7 (versão) não homologada.';
        }
        if (Custodia::query()->where('estado', 'ativa')->doesntExist()) {
            $pendencias[] = 'Nenhuma custódia ativa provisionada.';
        }
        if (trim((string) config('identidade.custodia_prova_recuperacao_hash', '')) === '') {
            $pendencias[] = 'Prova independente de recuperação não homologada (D7).';
        }
        if (! (bool) config('identidade.custodia_ensaio_recuperacao_ok', false)) {
            $pendencias[] = 'Ensaio de recuperação não demonstrado.';
        }
        if ((int) config('identidade.custodia_ttl_horas', 0) <= 0) {
            $pendencias[] = 'TTL máximo de elevação/contingência não definido (D7).';
        }
        if ((int) config('identidade.custodia_inatividade_dias', 0) <= 0) {
            $pendencias[] = 'Prazo de inatividade não definido (D7).';
        }

        return ['habilitada' => $pendencias === [], 'pendencias' => $pendencias];
    }

    public function preparar(Usuario $ator, string $referenciaCofre, string $metodoMfa, string $fator, string $motivo, bool $reautenticado): Custodia
    {
        $politica = $this->exigirD7();
        $this->exigirReautenticacao($reautenticado);
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo do preparo da custódia.');
        }
        $referenciaCofre = trim($referenciaCofre);
        if ($referenciaCofre === '') {
            throw new \InvalidArgumentException('Informe a referência opaca do cofre.');
        }
        $this->validarMetodoEFator($metodoMfa, $fator);
        $instalacao = $this->identificacaoDaInstalacao();

        return DB::transaction(function () use ($ator, $referenciaCofre, $metodoMfa, $fator, $motivo, $politica, $instalacao): Custodia {
            $ator = $this->exigirElegivel($ator);
            if (Custodia::query()->where('instalacao_id', $instalacao)->where('usuario_id', $ator->getKey())->where('estado', 'ativa')->exists()) {
                throw new \InvalidArgumentException('Já existe custódia ativa para esta instalação e operador; use a rotação.');
            }
            $custodia = new Custodia;
            $custodia->instalacao_id = $instalacao;
            $custodia->usuario_id = $ator->getKey();
            $custodia->referencia_cofre = mb_substr($referenciaCofre, 0, 200);
            $custodia->politica_versao = mb_substr($politica, 0, 60);
            $custodia->versao = 1;
            $custodia->metodo_mfa = $metodoMfa;
            $custodia->verificador = $this->fatores->hash($fator);
            $custodia->estado = 'ativa';
            $custodia->revisao = 1;
            $custodia->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'cli',
                'modulo' => 'identidade',
                'acao' => 'custodia.preparada',
                'justificativa' => mb_substr($motivo, 0, 200),
                'entidade' => 'custodias',
                'entidade_id' => (string) $custodia->getKey(),
                'depois' => $this->redigir($custodia),
            ]);

            return $custodia->refresh();
        });
    }

    public function rotacionar(int $custodiaId, Usuario $ator, string $novoFator, string $motivo, bool $reautenticado): Custodia
    {
        $this->exigirD7();
        $this->exigirReautenticacao($reautenticado);
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo da rotação.');
        }
        $this->validarMetodoEFator(null, $novoFator);

        return DB::transaction(function () use ($custodiaId, $ator, $novoFator, $motivo): Custodia {
            $ator = $this->exigirElegivel($ator);
            $custodia = Custodia::query()->lockForUpdate()->find($custodiaId);
            if (! $custodia instanceof Custodia || $custodia->estado !== 'ativa') {
                throw new \InvalidArgumentException('Custódia inexistente ou não ativa; rotação não restaura vínculo revogado.');
            }
            if ((int) $custodia->usuario_id !== (int) $ator->getKey()) {
                throw new \InvalidArgumentException('Somente o custodiente pessoal da própria custódia pode rotacioná-la.');
            }
            if (hash_equals((string) $custodia->verificador, $this->fatores->hash($novoFator))) {
                throw new \InvalidArgumentException('Novo fator deve ser distinto do fator atual (reutilização rejeitada).');
            }
            $antes = $this->redigir($custodia);
            $custodia->versao = (int) $custodia->versao + 1;
            $custodia->verificador = $this->fatores->hash($novoFator);
            $custodia->revisao = (int) $custodia->revisao + 1;
            $custodia->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'cli',
                'modulo' => 'identidade',
                'acao' => 'custodia.rotacionada',
                'justificativa' => mb_substr($motivo, 0, 200),
                'entidade' => 'custodias',
                'entidade_id' => (string) $custodia->getKey(),
                'antes' => $antes,
                'depois' => $this->redigir($custodia),
            ]);

            return $custodia->refresh();
        });
    }

    public function recuperar(int $custodiaId, Usuario $ator, string $provaIndependente, string $novoFator, string $motivo, bool $reautenticado): Custodia
    {
        $politica = $this->exigirD7();
        $this->exigirReautenticacao($reautenticado);
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo da recuperação.');
        }
        $this->validarMetodoEFator(null, $novoFator);
        $provaEsperada = trim((string) config('identidade.custodia_prova_recuperacao_hash', ''));
        if ($provaEsperada === '') {
            throw new CustodiaIndisponivelException('Prova independente de recuperação não homologada (D7).');
        }
        if (trim($provaIndependente) === '' || ! hash_equals($provaEsperada, $this->fatores->hash($provaIndependente))) {
            throw new \InvalidArgumentException('Prova independente de recuperação inválida; reset pessoal não recupera custódia.');
        }
        $instalacao = $this->identificacaoDaInstalacao();

        return DB::transaction(function () use ($custodiaId, $ator, $novoFator, $motivo, $politica, $instalacao): Custodia {
            $ator = $this->exigirElegivel($ator);
            $custodia = Custodia::query()->lockForUpdate()->find($custodiaId);
            if (! $custodia instanceof Custodia || $custodia->estado !== 'ativa') {
                throw new \InvalidArgumentException('Custódia inexistente ou não ativa.');
            }
            if ((int) $custodia->usuario_id !== (int) $ator->getKey() || $custodia->instalacao_id !== $instalacao) {
                throw new \InvalidArgumentException('Custódia não pertence a esta instalação/operador.');
            }
            if (hash_equals((string) $custodia->verificador, $this->fatores->hash($novoFator))) {
                throw new \InvalidArgumentException('Novo fator deve ser distinto do material comprometido (reutilização rejeitada).');
            }
            $antes = $this->redigir($custodia);
            $custodia->estado = 'revogada';
            $custodia->revogada_em = CarbonImmutable::now()->utc();
            // Material comprometido é invalidado (verificador aleatório) ao revogar.
            $custodia->verificador = $this->fatores->hash('revogada:'.$custodia->getKey().':'.Str::random(32));
            $custodia->revisao = (int) $custodia->revisao + 1;
            $custodia->save();

            $nova = new Custodia;
            $nova->instalacao_id = $instalacao;
            $nova->usuario_id = $ator->getKey();
            $nova->referencia_cofre = $custodia->referencia_cofre;
            $nova->politica_versao = $politica;
            $nova->versao = (int) $custodia->versao + 1;
            $nova->metodo_mfa = $custodia->metodo_mfa;
            $nova->verificador = $this->fatores->hash($novoFator);
            $nova->estado = 'ativa';
            $nova->revisao = 1;
            $nova->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'cli',
                'modulo' => 'identidade',
                'acao' => 'custodia.recuperada',
                'justificativa' => mb_substr($motivo, 0, 200),
                'entidade' => 'custodias',
                'entidade_id' => (string) $nova->getKey(),
                'antes' => $antes,
                'depois' => $this->redigir($nova) + ['substitui_custodia_id' => $custodia->getKey()],
            ]);

            return $nova->refresh();
        });
    }

    public function verificarFator(Custodia $custodia, string $fatorFornecido): bool
    {
        return $this->fatores->verificar((string) $custodia->verificador, $fatorFornecido);
    }

    private function exigirD7(): string
    {
        if (! (bool) config('identidade.custodia_habilitada', false)) {
            throw new CustodiaIndisponivelException('D7 pendente: custódia da contingência indisponível até homologação (elegíveis, cofre, MFA, prova, TTL, rotação e recuperação).');
        }
        $politica = trim((string) config('identidade.custodia_politica_versao', ''));
        if ($politica === '') {
            throw new CustodiaIndisponivelException('Política D7 (versão) não homologada; custódia indisponível.');
        }
        if (trim((string) config('identidade.custodia_prova_recuperacao_hash', '')) === '') {
            throw new CustodiaIndisponivelException('Prova independente de recuperação não homologada (D7); custódia indisponível.');
        }
        if (! (bool) config('identidade.custodia_ensaio_recuperacao_ok', false)) {
            throw new CustodiaIndisponivelException('Ensaio de recuperação não demonstrado (D7); custódia indisponível.');
        }
        if ((int) config('identidade.custodia_ttl_horas', 0) <= 0 || (int) config('identidade.custodia_inatividade_dias', 0) <= 0) {
            throw new CustodiaIndisponivelException('TTL/inatividade não definidos (D7); custódia indisponível.');
        }

        return $politica;
    }

    private function exigirReautenticacao(bool $reautenticado): void
    {
        if (! $reautenticado) {
            throw new \InvalidArgumentException('Reautenticação pessoal obrigatória para operação de custódia.');
        }
    }

    private function validarMetodoEFator(?string $metodoMfa, string $fator): void
    {
        $metodos = config('identidade.custodia_metodos_mfa', ['totp_sintetico']);
        if ($metodoMfa !== null) {
            if (! is_array($metodos) || ! in_array($metodoMfa, $metodos, true)) {
                throw new \InvalidArgumentException('Método de fator não homologado (D7).');
            }
        }
        if (trim($fator) === '') {
            throw new \InvalidArgumentException('Fator ausente: método homologado exige fator independente.');
        }
    }

    private function identificacaoDaInstalacao(): string
    {
        $estado = EstadoInstalacao::atual();
        // Consome exclusivamente a identidade/evidência homologadas de 1.1 (inclui verificação de integridade).
        $estado->ler();

        return $estado->identificacao();
    }

    private function exigirElegivel(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $elegiveis = config('identidade.custodia_elegiveis', []);
        $elegivel = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && is_array($elegiveis)
            && (in_array((string) $atual->getAttribute('email'), $elegiveis, true) || in_array((string) $atual->getKey(), $elegiveis, true));
        if (! $elegivel) {
            throw new AuthorizationException('Operador não elegível para custódia (D7).');
        }

        return $atual;
    }

    /** @return array<string, mixed> */
    private function redigir(Custodia $custodia): array
    {
        $revogada = $custodia->getAttribute('revogada_em');
        $revogadaUtc = $revogada instanceof \DateTimeInterface ? CarbonImmutable::instance($revogada)->utc()->toIso8601String() : null;

        return [
            'instalacao_id' => $custodia->instalacao_id,
            'usuario_id' => $custodia->usuario_id,
            'referencia_cofre' => $custodia->referencia_cofre,
            'politica_versao' => $custodia->politica_versao,
            'versao' => (int) $custodia->versao,
            'metodo_mfa' => $custodia->metodo_mfa,
            'estado' => $custodia->estado,
            'revisao' => (int) $custodia->revisao,
            'revogada_em' => $revogadaUtc,
        ];
    }
}
