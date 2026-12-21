<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Support;

use Illuminate\Support\Facades\Storage;
use Statamic\Facades\AssetContainer;

class SectionPreviews
{
    public function problem(): ?string
    {
        if (config('filesystems.disks.set_previews.root') !== resource_path('set-previews')) {
            return 'Use the package set_previews disk rooted at resources/set-previews (Statamic 6+). Remove any conflicting project disk.';
        }

        if (AssetContainer::find('set_previews')?->diskHandle() !== 'set_previews') {
            return 'Define the set_previews asset container using the set_previews disk.';
        }

        return null;
    }

    public function exists(string $name): bool
    {
        return basename($name) === $name && Storage::disk('set_previews')->exists($name);
    }

    public function put(string $name, string $jpeg): bool
    {
        return Storage::disk('set_previews')->put($name, $jpeg);
    }
}
