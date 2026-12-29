<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Support;

use Illuminate\Support\Facades\Storage;
use Statamic\Facades\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Glide;

class SectionPreviews
{
    public function problem(): ?string
    {
        if (! config('filesystems.disks.set_previews')) {
            return 'Set previews require the set_previews disk (Statamic 6+).';
        }

        if (AssetContainer::find('set_previews')?->diskHandle() !== 'set_previews') {
            return 'Define the set_previews asset container using the set_previews disk.';
        }

        return null;
    }

    public function validName(string $name): bool
    {
        return (bool) preg_match('#^(?:[a-z0-9][a-z0-9_-]*/)*[a-z0-9][a-z0-9_-]*\.jpg$#', $name);
    }

    public function exists(string $name): bool
    {
        $segments = explode('/', $name);

        return ! str_contains($name, '\\')
            && ! preg_match('/[\x00-\x1F]/', $name)
            && ! array_intersect(['', '.', '..'], $segments)
            && Storage::disk('set_previews')->exists($name);
    }

    public function put(string $name, string $jpeg): bool
    {
        $asset = $this->exists($name) ? Asset::find('set_previews::'.$name) : null;

        if (! Storage::disk('set_previews')->put($name, $jpeg)) {
            return false;
        }
        if ($asset) {
            Glide::clearAsset($asset);
        }

        return true;
    }
}
