<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\Response;

final class FallbackNotFoundController
{
    public function __invoke(): Response
    {
        abort(404);
    }
}
