<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Services\Tenant\GoogleWalletDesign;
use Illuminate\Http\Response;

final class WalletVisitArtworkController
{
    public function __invoke(string $theme, string $style, int $slots, int $filled, GoogleWalletDesign $design): Response
    {
        abort_unless(isset(GoogleWalletDesign::themes()[$theme]) && in_array($style, ['sparkle', 'rings'], true)
            && $slots >= 1 && $slots <= GoogleWalletDesign::STAMP_LIMIT && $filled >= 0 && $filled <= $slots
            && function_exists('imagecreatetruecolor'), 404);

        return response($design->render($theme, $style, $slots, $filled), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
