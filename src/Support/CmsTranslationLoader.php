<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Support;

use Statamic\Extensions\Translation\Loader;

/**
 * Extend only the package's collision-safe CMS JSON labels to other CP locales.
 * Both Laravel's server translator and Statamic's JS catalog use this loader.
 */
final class CmsTranslationLoader extends Loader
{
    public function load($locale, $group, $namespace = null)
    {
        $lines = parent::load($locale, $group, $namespace);

        if ($group !== '*' || $namespace !== '*' || in_array($locale, ['en', 'nl'], true)) {
            return $lines;
        }

        $language = explode('_', str_replace('-', '_', mb_strtolower($locale)))[0] === 'nl' ? 'nl' : 'en';
        $fallback = array_filter(
            parent::load($language, '*', '*'),
            static fn ($key): bool => is_string($key) && str_starts_with($key, 'cms.'),
            ARRAY_FILTER_USE_KEY,
        );

        return $lines + $fallback;
    }

    public function paths(): array
    {
        return method_exists($this->loader, 'paths') ? $this->loader->paths() : parent::paths();
    }
}
