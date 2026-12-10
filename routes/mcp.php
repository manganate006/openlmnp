<?php

use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp', \App\Mcp\OpenLmnpServer::class)
    ->middleware([
        \App\Http\Middleware\McpContentLength::class, // en premier : couvre aussi les 401/403/404
        \App\Http\Middleware\DemoTokenQuery::class, // requête sans Authorization → jeton démo (avant auth)
        'auth:sanctum',
        \App\Http\Middleware\McpGuard::class,
    ]);

// Transport stdio pour un usage local self-hosté (`php artisan mcp:start openlmnp`) :
// pas de HTTP ni de token — réservé à un opérateur ayant déjà accès au serveur.
Mcp::local('openlmnp', \App\Mcp\OpenLmnpServer::class);
