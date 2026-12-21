<?php

declare(strict_types=1);

use SuperInteractive\StatamicSuperSections\Support\CmsMetadata;
use SuperInteractive\StatamicSuperSections\Tests\CommandTestCase;

uses(CommandTestCase::class);

it('reports missing translations in nested fields and imports while ignoring content defaults', function (): void {
    $issues = app(CmsMetadata::class)->issues([
        'fields' => [
            ['import' => 'nonexistent_localization_fieldset'],
            ['handle' => 'cards', 'field' => [
                'type' => 'replicator',
                'display' => 'Cards',
                'sets' => ['cards' => ['display' => 'Cards', 'fields' => [
                    ['handle' => 'caption', 'field' => [
                        'type' => 'text',
                        'display' => 'Untranslated Caption',
                        'placeholder' => 'Untranslated Placeholder',
                        'options' => [['key' => 'option_one', 'value' => 'Untranslated Option']],
                        'default' => ['display' => 'Authored content'],
                    ]],
                ]]]],
            ],
        ],
    ], 'example.yaml');

    expect(implode("\n", $issues))
        ->toContain('example.yaml.fields.0.import: missing fieldset nonexistent_localization_fieldset')
        ->toContain('missing en translation for Untranslated Caption')
        ->toContain('missing nl translation for Untranslated Caption')
        ->toContain('Untranslated Placeholder')
        ->toContain('missing nl translation for Untranslated Option')
        ->not->toContain('Authored content');
});

it('accepts explicit identity translations and legacy stored labels', function (): void {
    file_put_contents(lang_path('cms-source.json'), '{"E-mailadres":"Email"}');
    file_put_contents(lang_path('en.json'), '{"cms.Footer":"Footer","cms.Email":"Email"}');
    file_put_contents(lang_path('nl.json'), '{"cms.Footer":"Footer","cms.Email":"E-mailadres"}');
    expect(app(CmsMetadata::class)->issues([
        'title' => 'Footer',
        'fields' => [['handle' => 'email', 'field' => ['display' => 'E-mailadres']]],
    ], 'legacy'))->toBe([]);
});

it('translates option labels while preserving stored option keys and content defaults', function (): void {
    file_put_contents(lang_path('en.json'), '{"cms.Title":"Title"}');
    $schema = app(CmsMetadata::class)->withTranslationKeys([
        'options' => [['key' => 'option_one', 'value' => 'Title']],
        'default' => ['display' => 'Title'],
    ]);

    expect($schema['options'])->toBe([['key' => 'option_one', 'value' => 'cms.Title']])
        ->and($schema['default'])->toBe(['display' => 'Title']);
});

it('audits application fieldsets without requiring optional resource directories', function (): void {
    $this->setUpSetPreviews();
    $this->scaffoldPanel();
    $this->artisan('cms:audit-translations')->assertSuccessful();
    unlink(lang_path('nl.json'));
    $this->artisan('cms:audit-translations')->expectsOutputToContain('missing nl translation for cms.Title')->assertFailed();
});
