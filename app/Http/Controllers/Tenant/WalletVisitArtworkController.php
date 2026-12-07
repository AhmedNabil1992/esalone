<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Services\Tenant\GoogleWalletDesign;
use Illuminate\Http\Response;

final class WalletVisitArtworkController
{
    public function __invoke(string $theme, string $style, int $slots, int $filled, GoogleWalletDesign $design): Response
    {
        abort_unless(
            isset(GoogleWalletDesign::themes()[$theme])
            && array_key_exists($style, GoogleWalletDesign::stampStyles())
            && $slots >= 1
            && $slots <= GoogleWalletDesign::STAMP_LIMIT
            && $filled >= 0
            && $filled <= $slots
            && function_exists('imagecreatetruecolor'),
            404,
        );

        $request = request();
        $bg = GoogleWalletDesign::normalizeHex($request->query('bg'));
        $bg2 = GoogleWalletDesign::normalizeHex($request->query('bg2'));
        $accent = GoogleWalletDesign::normalizeHex($request->query('accent'));

        return response($design->render($theme, $style, $slots, $filled, $bg, $accent, $bg2), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
