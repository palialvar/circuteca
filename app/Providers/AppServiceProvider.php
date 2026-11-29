<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\ServiceProvider;

/**
 * Centraliza el registro y la inicialización de servicios de la aplicación.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Registra los servicios adicionales de la aplicación cuando se requieren.
     */
    public function register(): void
    {
        //
    }

    /**
     * Inicializa las personalizaciones de la aplicación después del registro de servicios.
     */
    public function boot(): void
    {
        ResetPassword::createUrlUsing(function ($user, string $token) {
            $query = http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ], '', '&', PHP_QUERY_RFC3986);

            return rtrim(config('frontend.url'), '/')
                . '/restablecer-contrasena?'
                . $query;
        });
    }
}