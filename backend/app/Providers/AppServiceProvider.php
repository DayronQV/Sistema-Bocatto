<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Crea un contexto de negocio independiente para cada ciclo de trabajo.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, static fn (): TenantContext => new TenantContext);
    }

    /**
     * Limita los intentos de acceso y las operaciones sensibles por negocio.
     */
    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        $response = static fn (Request $request, array $headers) => response()->json([
            'message' => 'Demasiados intentos. Espera un minuto antes de continuar.',
        ], 429, $headers);

        RateLimiter::for('account-login', static function (Request $request) use ($response): array {
            $email = $request->input('email');
            $key = app(TenantContext::class)->id().'|'.$request->ip();
            $identity = is_string($email) ? mb_strtolower(trim($email)) : '';

            return [
                Limit::perMinute(5)->by('login:'.$key.'|'.hash('sha256', $identity))->response($response),
                Limit::perMinute(30)->by('login-ip:'.$key)->response($response),
            ];
        });

        // En el dominio central aún no hay negocio identificado: se limita por dirección y correo.
        RateLimiter::for('central-login', static function (Request $request) use ($response): array {
            $email = $request->input('email');
            $identity = is_string($email) ? mb_strtolower(trim($email)) : '';

            return [
                Limit::perMinute(5)->by('central-login:'.$request->ip().'|'.hash('sha256', $identity))->response($response),
                Limit::perMinute(30)->by('central-login-ip:'.$request->ip())->response($response),
            ];
        });

        RateLimiter::for('account-register', static fn (Request $request): Limit => Limit::perMinute(5)
            ->by('register:'.app(TenantContext::class)->id().'|'.$request->ip())->response($response));
        // El cambio del código de acceso del personal y la lectura pública del menú tienen su propio límite.
        RateLimiter::for('handoff', static fn (Request $request): Limit => Limit::perMinute(10)
            ->by('handoff:'.app(TenantContext::class)->id().'|'.$request->ip())->response($response));
        RateLimiter::for('catalog', static fn (Request $request): Limit => Limit::perMinute(240)
            ->by('catalog:'.app(TenantContext::class)->id().'|'.$request->ip())->response($response));
        RateLimiter::for('account-sensitive', static fn (Request $request): Limit => Limit::perMinute(5)
            ->by('sensitive:'.app(TenantContext::class)->id().'|'.($request->user()?->id ?? $request->ip()))->response($response));
        // El superadministrador no pertenece a un negocio: su límite no usa el contexto de negocio.
        RateLimiter::for('platform-write', static fn (Request $request): Limit => Limit::perMinute(30)
            ->by('platform:'.($request->user()?->id ?? $request->ip()))->response($response));
        RateLimiter::for('payments', static fn (Request $request): Limit => Limit::perMinute(5)
            ->by('payments:'.app(TenantContext::class)->id().'|'.($request->user()?->id ?? $request->ip()))->response($response));
        RateLimiter::for('fulfillment', static fn (Request $request): Limit => Limit::perMinute(60)
            ->by('fulfillment:'.app(TenantContext::class)->id().'|'.($request->user()?->id ?? $request->ip()))->response($response));
    }
}
