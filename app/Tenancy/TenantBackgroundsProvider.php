<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Swis\Filament\Backgrounds\Contracts\ProvidesImages;
use Swis\Filament\Backgrounds\Image;
use Throwable;

final class TenantBackgroundsProvider implements ProvidesImages
{
    public static function make(): static
    {
        return new self;
    }

    public function getImage(): Image
    {
        $default = new Image('url("'.asset('images/backgrounds/default.png').'")');

        try {
            if (tenant('id')) {
                $files = collect(Storage::disk('public')->files('backgrounds'))
                    ->filter(fn (string $path): bool => $this->isSupportedImage($path))
                    ->sort()
                    ->values();

                if ($files->isNotEmpty()) {
                    $url = str_replace(' ', '%20', tenant_asset((string) $files->first()));

                    return new Image('url("'.$url.'")');
                }
            }

            $centralDir = storage_path('app/public/backgrounds');
            if (File::isDirectory($centralDir)) {
                $centralFiles = collect(File::files($centralDir))
                    ->filter(fn ($file): bool => $this->isSupportedImage($file->getFilename()))
                    ->sortBy(fn ($file): string => $file->getFilename())
                    ->values();

                if ($centralFiles->isNotEmpty()) {
                    $filename = $centralFiles->first()->getFilename();
                    $url = asset('storage/backgrounds/'.rawurlencode($filename));

                    return new Image('url("'.$url.'")');
                }
            }

            return $default;
        } catch (Throwable) {
            return $default;
        }
    }

    private function isSupportedImage(string $path): bool
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true);
    }
}
