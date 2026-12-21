<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Support;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Symfony\Component\Yaml\Yaml;

class PageSectionRegistry
{
    public function path(): string
    {
        return resource_path('fieldsets/page_sections.yaml');
    }

    public function read(): array
    {
        if (! is_file($this->path())) {
            throw new InvalidArgumentException('Missing resources/fieldsets/page_sections.yaml.');
        }

        $configuration = Yaml::parseFile($this->path());
        if (($configuration['fields'][0]['handle'] ?? 'page_sections') !== 'page_sections'
            || ! is_array($configuration['fields'][0]['field']['sets'] ?? null)) {
            throw new InvalidArgumentException('Expected grouped sets on the first field in page_sections.yaml.');
        }

        return $configuration;
    }

    public function sets(array $configuration): array
    {
        $sets = [];

        foreach ($configuration['fields'][0]['field']['sets'] ?? [] as $group => $definition) {
            if (! is_array($definition['sets'] ?? null)) {
                throw new InvalidArgumentException("Expected a group of page sections: {$group}");
            }

            foreach ($definition['sets'] as $handle => $set) {
                if (isset($sets[$handle])) {
                    throw new InvalidArgumentException("Duplicate page-section handle: {$handle}");
                }

                if (! is_array($set)) {
                    throw new InvalidArgumentException("Invalid page-section set: {$handle}");
                }

                $sets[$handle] = [...$set, 'group' => $group];
            }
        }

        return $sets;
    }

    public function save(array $configuration): void
    {
        File::replace($this->path(), Yaml::dump($configuration, 24, 2));
    }
}
