<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Délimite les réponses JSON de /mcp par un Content-Length explicite.
 *
 * `php artisan serve` (le serveur de l'image Docker) n'en envoie pas : la fin de la réponse
 * n'est alors signalée que par la fermeture de la connexion. C'est valide en HTTP/1.1, mais
 * c'est le cas que les clients gèrent le moins bien (mcp-remote lancé par Claude Desktop
 * échouait sur « Invalid character in chunk size », issue #28). Les flux SSE de laravel/mcp
 * (StreamedResponse) ne sont pas touchés : leur longueur n'est pas connue à l'avance.
 */
class McpContentLength
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return $response;
        }

        if ($response->headers->has('Content-Length') || $response->headers->has('Transfer-Encoding')) {
            return $response;
        }

        $content = $response->getContent();

        if ($content !== false) {
            $response->headers->set('Content-Length', (string) strlen($content));
        }

        return $response;
    }
}
