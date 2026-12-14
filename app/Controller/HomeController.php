<?php

declare(strict_types=1);

namespace App\Controller;

use VLight\Application\View;

class HomeController
{
    #[\VLight\Attribute\Route(path: '/', name: 'home', methods: ['GET'])]
    public function home()
    {
        return View::render('home', [
            'phpVersion' => phpversion(),
            'vlightVersion' => \VLight\Application\App::version,
            'os' => PHP_OS,
            'server' => $_SERVER['SERVER_SOFTWARE'] ?? 'N/A',
            'memory' => memory_get_usage(true),
            'memoryLimit' => ini_get('memory_limit')
        ]);
    }
}
