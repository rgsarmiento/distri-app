<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Excluir rutas de API de la verificación CSRF
        $middleware->validateCsrfTokens(except: [
            '/products/store', 
            '/products/get',
            '/api/*', // Excluir todas las rutas de API
        ]);

        // Resolver dinámicamente la conexión si la empresa está aislada en BD dedicada
        $middleware->append(\App\Http\Middleware\ResolveTenantDatabase::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Manejar error 419 (Page Expired / CSRF expirado) sin mostrar pantalla de error cruda
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Tu sesión expiró. Recarga la página e intenta nuevamente.',
                ], 419);
            }

            // Si intentaba cerrar sesión con token expirado, llevar directo al login
            if ($request->routeIs('logout') || $request->is('logout')) {
                return redirect()->route('login')
                    ->with('status', 'Tu sesión ya había expirado.');
            }

            // Si no está autenticado (ej. formulario de login abierto mucho tiempo), volver al login
            if (!Auth::check()) {
                return redirect()->route('login')
                    ->withInput($request->except('password', '_token'))
                    ->withErrors(['email' => 'La página expiró por inactividad. Por favor intenta iniciar sesión nuevamente.']);
            }

            // Si está autenticado, recargar la página anterior con un token CSRF nuevo y aviso amigable
            return redirect()->back()
                ->withInput($request->except('password', '_token'))
                ->with('notification', [
                    'type'    => 'error',
                    'title'   => 'Sesión actualizada',
                    'message' => 'El formulario había expirado por inactividad. Se actualizó la seguridad; por favor intenta guardar nuevamente.',
                ]);
        });
    })->create();
