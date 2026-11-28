<?php

namespace App\Services;

use App\Exceptions\EmailAlreadyExistsException;
use App\Exceptions\EmailNaoVerificadoException;
use App\Exceptions\InvalidTokenException;
use App\Exceptions\UserNotFoundException;
use App\Exceptions\ValidationException;
use App\Exceptions\WeakPasswordException;
use App\Mail\BoasVindas;
use App\Mail\RecuperarSenha;
use App\Mail\VerificarEmail;
use App\Models\Tag;
use App\Models\User;
use App\Support\NivelCefr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class UserService
{
    public const STATUS_ATIVO = 'ativo';

    public const EDITABLE_FIELDS = [
        'nome',
        'email',
        'telefone',
        'nivel_ingles',
        'idioma_preferido',
        'objetivos_aprendizado',
        'foto_perfil',
    ];

    /**
     * Campos do usuário devolvidos pela API (nunca a senha nem os tokens).
     */
    private const PUBLIC_FIELDS = [
        'id',
        'nome',
        'email',
        'role',
        'status',
        'telefone',
        'nivel_ingles',
        'nivel_cefr',
        'nivel_origem',
        'nivel_atualizado_em',
        'idioma_preferido',
        'objetivos_aprendizado',
        'foto_perfil',
        'uuid',
        'criado_em',
        'atualizado_em',
        'ultimo_login',
    ];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function register(array $data): array
    {
        if (empty($data['nome']) || empty($data['email']) || empty($data['senha'])) {
            throw new \InvalidArgumentException('Nome, e-mail e senha são obrigatórios');
        }

        $data['email'] = $this->validarEmail((string) $data['email']);

        // LGPD: o cadastro só segue com o aceite explícito dos termos e da política de privacidade
        if (! filter_var($data['aceite_termos'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw new ValidationException('Aceite os termos de uso e a política de privacidade para criar a conta', [
                'aceite_termos' => ['obrigatorio' => 'Aceite obrigatório'],
            ]);
        }

        if (strlen((string) $data['senha']) < 6) {
            throw new WeakPasswordException('A senha deve ter pelo menos 6 caracteres');
        }

        if ($this->emailExists((string) $data['email'])) {
            throw new EmailAlreadyExistsException;
        }

        $user = new User(array_intersect_key($data, array_flip(self::EDITABLE_FIELDS)));
        $this->declararNivel($user, $data);
        // Campos protegidos (fora do $fillable): atribuídos só aqui
        $user->forceFill([
            'senha_hash' => password_hash((string) $data['senha'], PASSWORD_DEFAULT),
            'role' => 'user',
            'status' => self::STATUS_ATIVO,
            'termos_versao' => (string) config('beready.termos_versao'),
            'termos_aceitos_em' => now(),
        ])->saveOrFail();

        // As boas-vindas saem depois da confirmação (verificarEmail)
        $this->enviarVerificacao($user);

        return $user->toArray();
    }

    /**
     * @return array<string, mixed>
     *
     * @throws \RuntimeException 401 (credenciais) ou 403 (conta inativa)
     */
    public function login(string $email, string $password): array
    {
        if ($email === '' || $password === '') {
            throw new \InvalidArgumentException('E-mail e senha são obrigatórios');
        }

        $user = $this->findPorEmail($email);
        // Sem conta, compara com um hash qualquer: o tempo de resposta não revela quais e-mails existem
        $hash = (string) ($user['senha_hash'] ?? self::hashFicticio());
        if (! password_verify($password, $hash) || ! $user) {
            throw new \RuntimeException('E-mail ou senha inválidos', 401);
        }

        if (! $this->isActive($user)) {
            throw new \RuntimeException('Conta inativa ou bloqueada', 403);
        }

        // Depois da senha conferida, para não revelar a quem não sabe a senha que a conta existe
        if (empty($user['email_verificado_em'])) {
            throw new EmailNaoVerificadoException;
        }

        $this->registerLogin((int) $user['id']);
        unset($user['senha_hash'], $user['email_verificado_em']);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $user
     */
    public function isActive(array $user): bool
    {
        return empty($user['status']) || $user['status'] === self::STATUS_ATIVO;
    }

    public function registerLogin(int $id): void
    {
        User::whereKey($id)->update(['ultimo_login' => now(), 'atualizado_em' => now()]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getUserById(int $id): array
    {
        $user = $this->findOne(['id' => $id]);
        if (! $user) {
            throw new UserNotFoundException;
        }
        unset($user['senha_hash'], $user['email_verificado_em']);

        return $user;
    }

    /**
     * Perfil resumido (consulta por UUID).
     *
     * @return array<string, mixed>
     */
    public function getUserByUuid(string $uuid): array
    {
        $user = User::query()
            ->select(['id', 'nome', 'email', 'role', 'status', 'foto_perfil', 'uuid'])
            ->where('uuid', $uuid)
            ->first();

        if (! $user) {
            throw new UserNotFoundException;
        }

        return $user->toArray();
    }

    /**
     * @param  array<string, mixed>  $data  campos editáveis (+ senha)
     * @param  array<string, mixed>  $protected  role/status, só quando quem edita é admin
     * @return array<string, mixed>
     */
    public function updateUser(int $id, array $data, array $protected = [], bool $exigirSenhaAtual = false): array
    {
        $user = User::find($id);
        if (! $user) {
            throw new UserNotFoundException;
        }

        if (isset($data['email'])) {
            $data['email'] = $this->validarEmail((string) $data['email']);
        }
        $trocaEmail = isset($data['email']) && $data['email'] !== mb_strtolower((string) $user->getAttribute('email'));
        $trocaSenha = isset($data['senha']) && $data['senha'] !== '';

        // Quem edita a própria conta confirma a senha atual para trocar e-mail ou senha: um token
        // roubado não basta para tomar a conta. Conta só com login social (sem senha) não precisa.
        if ($exigirSenhaAtual && ($trocaEmail || $trocaSenha) && ! empty($user->senha_hash)) {
            if (! password_verify((string) ($data['senha_atual'] ?? ''), (string) $user->senha_hash)) {
                throw new \InvalidArgumentException('Senha atual incorreta');
            }
        }

        if (isset($data['foto_perfil']) && $data['foto_perfil'] !== '' && ! str_starts_with((string) $data['foto_perfil'], 'https://')) {
            throw new \InvalidArgumentException('A foto de perfil deve ser um endereço https');
        }

        if ($trocaEmail && $this->emailExists((string) $data['email'], $id)) {
            throw new EmailAlreadyExistsException('Este e-mail já está em uso');
        }

        if (isset($data['senha']) && $data['senha'] !== '') {
            if (strlen((string) $data['senha']) < 6) {
                throw new WeakPasswordException('A senha deve ter pelo menos 6 caracteres');
            }
            $protected['senha_hash'] = password_hash((string) $data['senha'], PASSWORD_DEFAULT);
        }

        $user->fill(array_intersect_key($data, array_flip(self::EDITABLE_FIELDS)));
        $this->declararNivel($user, $data);
        if ($protected) {
            $user->forceFill($protected);
        }
        $user->saveOrFail();

        // E-mail novo precisa ser confirmado (a sessão atual continua; o próximo login pede a confirmação)
        if ($trocaEmail) {
            $user->forceFill(['email_verificado_em' => null])->saveOrFail();
            $this->enviarVerificacao($user);
        }

        return $user->toArray();
    }

    /**
     * Confere a senha do usuário. Conta só com login social (sem senha) não tem o que conferir.
     */
    public function confirmarSenha(int $id, string $senha): bool
    {
        $hash = User::whereKey($id)->value('senha_hash');

        return empty($hash) || password_verify($senha, (string) $hash);
    }

    public function deleteUser(int $id): bool
    {
        $user = User::find($id);
        if (! $user) {
            throw new UserNotFoundException;
        }

        return DB::transaction(function () use ($user) {
            // Tags do usuário saem junto: com ON DELETE SET NULL virariam "sem dono" e colidiriam
            // com o índice único de nome das tags sem dono quando outro usuário excluísse a conta
            Tag::where('criado_por', $user->id)->delete();

            return (bool) $user->delete();
        });
    }

    /**
     * Gera o token de recuperação (válido por 1 hora; no banco fica só o hash) e envia o e-mail.
     * E-mail desconhecido não gera erro, para não revelar quais e-mails têm conta.
     */
    public function forgotPassword(string $email): void
    {
        $user = User::whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
        if (! $user) {
            return;
        }

        $token = bin2hex(random_bytes(32));
        $user->forceFill([
            'reset_token' => hash('sha256', $token),
            'reset_token_expires' => now()->addHour(),
        ])->save();

        try {
            Mail::to($user->email)->send(new RecuperarSenha($user->nome, $token));
        } catch (\Throwable $e) {
            Log::error('Erro ao enviar e-mail de recuperação de senha: '.$e->getMessage());
        }
    }

    /**
     * @return int id do usuário cuja senha foi redefinida
     */
    public function resetPassword(string $token, string $newPassword): int
    {
        $user = User::where('reset_token', hash('sha256', $token))
            ->where('reset_token_expires', '>', now())
            ->first();

        if (! $user) {
            throw new InvalidTokenException('Token inválido ou expirado');
        }

        if (strlen($newPassword) < 6) {
            throw new WeakPasswordException('A senha deve ter pelo menos 6 caracteres');
        }

        $user->forceFill([
            'senha_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            'reset_token' => null,
            'reset_token_expires' => null,
        ])->saveOrFail();

        return (int) $user->id;
    }

    /**
     * Confirma o e-mail pelo token do link. Devolve o id do usuário.
     *
     * @throws InvalidTokenException
     */
    public function verificarEmail(string $token): int
    {
        $user = User::where('verificacao_token', hash('sha256', $token))
            ->where('verificacao_token_expira', '>', now())
            ->first();

        if (! $user) {
            throw new InvalidTokenException('Link de confirmação inválido ou expirado');
        }

        $primeiraVez = empty($user->getAttribute('email_verificado_em'));
        $user->forceFill([
            'email_verificado_em' => now(),
            'verificacao_token' => null,
            'verificacao_token_expira' => null,
        ])->saveOrFail();

        if ($primeiraVez) {
            $this->enviarBoasVindas($user);
        }

        return (int) $user->id;
    }

    /**
     * Reenvia o link de confirmação. E-mail desconhecido ou já confirmado não gera erro, para não
     * revelar quais e-mails têm conta.
     */
    public function reenviarVerificacao(string $email): void
    {
        $user = User::whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
        if (! $user || ! empty($user->getAttribute('email_verificado_em'))) {
            return;
        }

        $this->enviarVerificacao($user);
    }

    public function emailExists(string $email, ?int $excludeId = null): bool
    {
        return User::whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])
            ->when($excludeId, fn ($q) => $q->whereKeyNot($excludeId))
            ->exists();
    }

    /**
     * Usuário com os campos públicos + senha_hash (para conferir a senha); role vazia vira "user".
     *
     * @param  array<string, mixed>  $conditions
     * @return array<string, mixed>|null
     */
    private function findOne(array $conditions): ?array
    {
        $user = User::query()->select([...self::PUBLIC_FIELDS, 'senha_hash', 'email_verificado_em'])->where($conditions)->first();
        if (! $user) {
            return null;
        }

        $data = $user->toArray();
        $data['senha_hash'] = $user->senha_hash;
        $data['email_verificado_em'] = $user->getAttribute('email_verificado_em');
        if (empty($data['role'])) {
            $data['role'] = 'user';
        }

        return $data;
    }

    /**
     * Hash de uma senha aleatória, gerado uma vez por processo, só para igualar o tempo do login
     * quando o e-mail não tem conta.
     */
    private static function hashFicticio(): string
    {
        static $hash = null;

        return $hash ??= password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    }

    /**
     * E-mail em minúsculas e com formato válido (o banco compara com lower(email)).
     */
    /**
     * Nível do CEFR informado pelo próprio aluno (cadastro ou perfil). Vira a origem
     * "autodeclarado" até o próximo teste de nivelamento; a dificuldade usada no resto do app
     * (nivel_ingles) acompanha. Sem nivel_cefr nos dados, nada muda.
     *
     * @param  array<string, mixed>  $data
     */
    private function declararNivel(User $user, array $data): void
    {
        if (! array_key_exists('nivel_cefr', $data) || $data['nivel_cefr'] === null || $data['nivel_cefr'] === '') {
            return;
        }
        $nivel = $data['nivel_cefr'];
        if (! NivelCefr::valido($nivel)) {
            throw new ValidationException('Nível de inglês inválido', ['nivel_cefr' => ['inList' => 'Use A1, A2, B1, B2, C1 ou C2']]);
        }
        if ($nivel === $user->getAttribute('nivel_cefr')) {
            return;
        }

        $user->forceFill([
            'nivel_cefr' => $nivel,
            'nivel_origem' => NivelCefr::ORIGEM_AUTODECLARADO,
            'nivel_atualizado_em' => now(),
            'nivel_ingles' => NivelCefr::paraNivelIngles((string) $nivel),
        ]);
    }

    private function validarEmail(string $email): string
    {
        $email = mb_strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('E-mail inválido');
        }

        return $email;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findPorEmail(string $email): ?array
    {
        $user = User::query()->select(['id'])->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();

        return $user ? $this->findOne(['id' => $user->id]) : null;
    }

    /**
     * Gera um token novo (válido por 24 horas; no banco fica só o hash) e envia o link.
     */
    private function enviarVerificacao(User $user): void
    {
        $token = bin2hex(random_bytes(32));
        $user->forceFill([
            'verificacao_token' => hash('sha256', $token),
            'verificacao_token_expira' => now()->addDay(),
        ])->saveOrFail();

        try {
            Mail::to($user->getAttribute('email'))->send(new VerificarEmail($user->getAttribute('nome'), $token));
        } catch (\Throwable $e) {
            Log::error('Erro ao enviar e-mail de confirmação: '.$e->getMessage());
        }
    }

    private function enviarBoasVindas(User $user): void
    {
        try {
            Mail::to($user->email)->send(new BoasVindas((string) $user->nome));
        } catch (\Throwable $e) {
            // Não interrompe o registro se o e-mail falhar
            Log::error('Erro ao enviar e-mail de boas-vindas: '.$e->getMessage());
        }
    }
}
