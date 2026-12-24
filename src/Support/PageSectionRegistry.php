<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Support;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Symfony\Component\Yaml\Exception\ParseException;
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
        File::replace($this->path(), $this->render($configuration), fileperms($this->path()) & 0777);
    }

    /**
     * Patch just the changed set in block-style YAML, retaining surrounding
     * formatting and comments. Never silently discard comments in other layouts.
     */
    public function render(array $configuration): string
    {
        $original = File::get($this->path());
        $current = $this->read();
        if ($current === $configuration) {
            return $original;
        }

        $oldGroups = $current['fields'][0]['field']['sets'];
        $newGroups = $configuration['fields'][0]['field']['sets'];
        foreach ($newGroups as $group => $definition) {
            foreach ($definition['sets'] as $handle => $set) {
                $oldSet = $oldGroups[$group]['sets'][$handle] ?? null;
                if ($oldSet === $set) {
                    continue;
                }

                $candidate = $this->patchSet($original, $group, $handle, $oldSet, $set);
                try {
                    if ($candidate !== null && Yaml::parse($candidate) === $configuration) {
                        return $candidate;
                    }
                } catch (ParseException) {
                    // Try a safe fallback below, without dropping comments.
                }
            }
        }

        if (preg_match('/(^|\s)#/m', $original)) {
            throw new InvalidArgumentException('Cannot safely edit the page section registration without losing YAML comments.');
        }

        return Yaml::dump($configuration, 24, 2);
    }

    private function patchSet(string $original, string $group, string $handle, ?array $oldSet, array $set): ?string
    {
        $newline = str_contains($original, "\r\n") ? "\r\n" : "\n";
        $lines = explode($newline, $original);
        $groupIndex = $this->keyIndex($lines, $group, 0, count($lines));
        if ($groupIndex === null) {
            return null;
        }
        $groupEnd = $this->blockEnd($lines, $groupIndex);
        $setsIndex = $this->keyIndex($lines, 'sets', $groupIndex + 1, $groupEnd);
        if ($setsIndex === null) {
            return null;
        }
        $setsEnd = $this->blockEnd($lines, $setsIndex);
        $indent = strspn($lines[$setsIndex], ' ') + 2;
        $setIndex = $this->keyIndex($lines, $handle, $setsIndex + 1, $setsEnd);

        if ($oldSet === null) {
            // An empty inline mapping must first become a block mapping.
            $lines[$setsIndex] = preg_replace('/(sets:)\s*(?:\{\}|\[\])(?=\s*(?:#|$))/', '$1', $lines[$setsIndex]);
            $addition = explode("\n", rtrim(Yaml::dump([$handle => $set], 24, 2), "\n"));
            array_splice($lines, $setsEnd, 0, array_map(fn ($line) => str_repeat(' ', $indent).$line, $addition));
        } elseif ($setIndex !== null) {
            $end = $this->blockEnd($lines, $setIndex);
            $indent = strspn($lines[$setIndex], ' ');
            if (! isset($oldSet['image']) && isset($set['image']) && array_diff_key($set, ['image' => null]) === $oldSet) {
                array_splice($lines, $end, 0, [str_repeat(' ', $indent + 2).trim(Yaml::dump(['image' => $set['image']], 2, 2))]);
            } elseif (isset($oldSet['image'], $set['image']) && array_diff_key($oldSet, ['image' => null]) === array_diff_key($set, ['image' => null])) {
                $imageIndex = $this->keyIndex($lines, 'image', $setIndex + 1, $end);
                if ($imageIndex === null) {
                    return null;
                }
                $comment = preg_match('/\s+#.*$/', $lines[$imageIndex], $match) ? $match[0] : '';
                $lines[$imageIndex] = str_repeat(' ', strspn($lines[$imageIndex], ' ')).trim(Yaml::dump(['image' => $set['image']], 2, 2)).$comment;
            } else {
                $block = implode($newline, array_slice($lines, $setIndex, $end - $setIndex));
                if (preg_match('/(^|\s)#/m', $block)) {
                    return null;
                }
                $replacement = explode("\n", rtrim(Yaml::dump([$handle => $set], 24, 2), "\n"));
                array_splice($lines, $setIndex, $end - $setIndex, array_map(fn ($line) => str_repeat(' ', $indent).$line, $replacement));
            }
        } else {
            return null;
        }

        return implode($newline, $lines);
    }

    private function keyIndex(array $lines, string $key, int $start, int $end): ?int
    {
        $pattern = '/^ +[\"\']?'.preg_quote($key, '/').'[\"\']?:/';
        for ($i = $start; $i < $end; $i++) {
            if (preg_match($pattern, $lines[$i])) {
                return $i;
            }
        }

        return null;
    }

    private function blockEnd(array $lines, int $index): int
    {
        $indent = strspn($lines[$index], ' ');
        for ($i = $index + 1; $i < count($lines); $i++) {
            if (trim($lines[$i]) !== '' && ! str_starts_with(ltrim($lines[$i]), '#') && strspn($lines[$i], ' ') <= $indent) {
                break;
            }
        }

        // Keep comments and blank lines preceding the next sibling in place.
        while ($i > $index + 1 && (trim($lines[$i - 1]) === '' || str_starts_with(ltrim($lines[$i - 1]), '#'))) {
            $i--;
        }

        return $i;
    }
}
