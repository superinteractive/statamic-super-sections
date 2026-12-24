<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Support;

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
