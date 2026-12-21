<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Support;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;

class CmsTranslations
{
    private array $catalogs = [];

    public function catalog(string $locale): array
    {
        return $this->catalogs[$locale] ??= is_file($path = lang_path("{$locale}.json"))
            ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR)
            : [];
    }

    public function source(string $label): string
    {
        $label = str_starts_with($label, 'cms.') ? mb_substr($label, 4) : $label;

        return $this->catalog('cms-source')[$label] ?? $label;
    }

    public function metadataKey(string $label): string
    {
        $key = 'cms.'.$this->source($label);

        return isset($this->catalog('en')[$key]) ? $key : $label;
    }

    public function forLocale(string $locale): array
    {
        $language = explode('_', str_replace('-', '_', mb_strtolower($locale)))[0];
        $catalog = array_filter($this->catalog($language === 'nl' ? 'nl' : 'en'), static fn (string $key): bool => str_starts_with($key, 'cms.'), ARRAY_FILTER_USE_KEY);

        // Existing stored metadata and personal navigation preferences can still use Dutch source labels.
        foreach ($this->catalog('cms-source') as $legacy => $source) {
            if (isset($catalog['cms.'.$source])) {
                $catalog[$legacy] = $catalog['cms.'.$source];
            }
        }

        foreach ($this->catalog('en') as $key => $source) {
            if (isset($catalog[$key])) {
                $catalog[$source] ??= $catalog[$key];
            }
        }

        return $catalog;
    }

    public function merge(array $translations): void
    {
        $catalogs = $this->merged($translations);

        File::ensureDirectoryExists(lang_path());

        foreach ($catalogs as $locale => $catalog) {
            ksort($catalog);
            file_put_contents(lang_path("{$locale}.json"), json_encode($catalog, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", LOCK_EX);
        }

        $this->catalogs = [];
    }

    public function merged(array $translations): array
    {
        $catalogs = ['en' => $this->catalog('en'), 'nl' => $this->catalog('nl')];

        foreach ($translations as $english => $dutch) {
            $key = 'cms.'.$english;
            foreach (['en' => $english, 'nl' => $dutch] as $locale => $value) {
                if (! is_string($value) || mb_trim($value) === '') {
                    throw new InvalidArgumentException("Missing {$locale} translation for {$english}.");
                }

                if (isset($catalogs[$locale][$key]) && $catalogs[$locale][$key] !== $value) {
                    throw new InvalidArgumentException("Conflicting {$locale} translation for {$english}.");
                }

                $catalogs[$locale][$key] = $value;
            }
        }

        return $catalogs;
    }
}
