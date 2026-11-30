<?php

namespace App\Http\Controllers;

use App\Exceptions\TermosNaoAceitosException;
use App\Services\SocialAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\FacebookProvider;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Login social (Google, Facebook, LinkedIn) via OAuth 2.0 authorization code, com o Socialite.
 *
 * GET /auth/login/{provider}          -> gera o "state", guarda em cookie httpOnly e redireciona ao provedor
 * GET /social-auth/callback/{provider} -> valida o "state", obtém o perfil e redireciona ao frontend
 *                                        com um código de uso único (trocado em POST /auth/social/exchange)
 *
 * A API não tem sessão: o Socialite roda em modo stateless e o "state" é conferido aqui pelo cookie.
 */
class SocialAuthController extends Controller
{
    private const STATE_COOKIE = 'oauth_state';

    private const STATE_TTL = 600;

    /** Aceite dos termos marcado na tela de login (vale só para criar a conta no callback) */
    private const ACEITE_COOKIE = 'oauth_aceite';

    /**
     * Nome do provedor na URL => driver do Socialite.
     */
    private const DRIVERS = [
        'google' => 'google',
        'facebook' => 'facebook',
        'linkedin' => 'linkedin-openid',
    ];

    private const SCOPES = [
        'google' => ['openid', 'email', 'profile'],
        'facebook' => ['email', 'public_profile'],
        'linkedin' => ['openid', 'profile', 'email'],
    ];

    public function __construct(private SocialAuthService $socialAuthService) {}

    public function login(Request $request, string $provider): RedirectResponse
    {
        $state = bin2hex(random_bytes(32));

        $url = $this->driver($provider, $request)
            ->with(['state' => $state])
            ->redirect()
            ->getTargetUrl();

        // LGPD: a tela de login só manda ?aceite=1 depois que a pessoa marca o aceite dos termos.
        // Ele vale para criar a conta no callback (quem já tem conta aceitou no cadastro).
        $aceite = filter_var($request->query('aceite'), FILTER_VALIDATE_BOOLEAN);

        return redirect()->away($url)
            ->withCookie($this->stateCookie($state, self::STATE_TTL))
            ->withCookie($this->cookie(self::ACEITE_COOKIE, $aceite ? '1' : '', $aceite ? self::STATE_TTL : -1));
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        $expectedState = (string) $request->cookie(self::STATE_COOKIE);
        $state = (string) $request->query('state');
        $code = (string) $request->query('code');

        if ($expectedState === '' || $state === '' || ! hash_equals($expectedState, $state) || $code === '') {
            return $this->failureRedirect('state inválido ou código ausente ('.$provider.')');
        }

        try {
            $perfil = $this->driver($provider, $request)->user();
            $userInfo = $this->normalizarPerfil($perfil->getRaw(), $perfil->getEmail(), $perfil->getName(), $perfil->getAvatar());

            if (empty($userInfo['email'])) {
                return $this->failureRedirect('perfil sem e-mail ('.$provider.')');
            }

            // Google e LinkedIn informam se o e-mail foi verificado; um e-mail não verificado no
            // provedor não prova que a pessoa é dona dele
            $verificado = $userInfo['email_verified'] ?? true;
            if ($verificado === false || $verificado === 'false') {
                return $this->failureRedirect('e-mail não verificado no provedor ('.$provider.')');
            }

            $aceite = $request->cookie(self::ACEITE_COOKIE) === '1';
            $userId = $this->socialAuthService->findOrCreateUser($userInfo, $aceite);
            $loginCode = $this->socialAuthService->createLoginCode($userId);
        } catch (TermosNaoAceitosException) {
            // Conta nova sem o aceite marcado na tela: volta para o login pedindo o aceite
            return $this->failureRedirect('conta nova sem aceite dos termos ('.$provider.')', 'termos_obrigatorios');
        } catch (\Throwable $e) {
            return $this->failureRedirect($e->getMessage());
        }

        return redirect()->away(config('beready.frontend_url').'oauth-callback?code='.$loginCode)
            ->withCookie($this->stateCookie('', -1))
            ->withCookie($this->cookie(self::ACEITE_COOKIE, '', -1));
    }

    /**
     * O SocialiteManager guarda a instância do driver; o request atual é passado sempre, porque com
     * o Octane (processo que atende várias requisições) a instância guardada teria um request antigo.
     */
    private function driver(string $provider, Request $request): Provider
    {
        /** @var AbstractProvider $driver */
        $driver = Socialite::driver(self::DRIVERS[$provider]);
        $driver->setRequest($request)->stateless()->scopes(self::SCOPES[$provider]);

        // A Graph API só devolve os campos pedidos (a foto inclusive)
        if ($driver instanceof FacebookProvider) {
            $driver->fields(['name', 'email', 'picture']);
        }

        return $driver;
    }

    /**
     * Perfil no formato que o SocialAuthService espera (o mesmo da versão em CakePHP: os campos do
     * provedor, com a foto do Facebook já como URL).
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalizarPerfil(array $raw, ?string $email, ?string $nome, ?string $avatar): array
    {
        if (isset($raw['picture']['data']['url'])) {
            $raw['picture'] = $raw['picture']['data']['url'];
        }

        return $raw + array_filter(['email' => $email, 'name' => $nome, 'picture' => $avatar]);
    }

    private function failureRedirect(string $reason, string $erro = 'social_auth_failed'): RedirectResponse
    {
        Log::warning('Falha no login social: '.$reason);

        return redirect()->away(config('beready.frontend_url').'login?error='.$erro)
            ->withCookie($this->stateCookie('', -1))
            ->withCookie($this->cookie(self::ACEITE_COOKIE, '', -1));
    }

    private function stateCookie(string $value, int $segundos): Cookie
    {
        return $this->cookie(self::STATE_COOKIE, $value, $segundos);
    }

    /**
     * Cookies do fluxo social (Path=/social-auth). Lax é necessário para o cookie voltar no
     * redirecionamento (GET top-level) do provedor. $segundos negativo expira o cookie.
     */
    private function cookie(string $nome, string $value, int $segundos): Cookie
    {
        return Cookie::create(
            $nome,
            $value,
            time() + $segundos,
            '/social-auth',
            null,
            (bool) config('beready.refresh_cookie.secure'),
            true,
            false,
            Cookie::SAMESITE_LAX,
        );
    }
}
