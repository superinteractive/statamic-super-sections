<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Facades\Fieldset;
use Statamic\Statamic;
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

        ->toContain('missing nl translation for Untranslated Caption')
        ->toContain('Untranslated Placeholder')
        ->toContain('missing nl translation for Untranslated Option')
        ->not->toContain('Authored content');
});

it('checks literal Statamic labels rather than an invented cms key', function (): void {
    file_put_contents(lang_path('en.json'), '{"cms.Unusual Label for Audit":"Unusual Label for Audit"}');
    file_put_contents(lang_path('nl.json'), '{"cms.Unusual Label for Audit":"Titel","Footer":"Footer"}');
    $schema = ['fields' => [['handle' => 'title', 'field' => ['display' => 'Unusual Label for Audit']]]];
    expect(app(CmsMetadata::class)->issues($schema, 'literal'))->toContain('literal.fields.0.field.display: missing nl translation for Unusual Label for Audit');
    expect(app(CmsMetadata::class)->issues(['title' => 'Footer'], 'identity'))->toBe([]);
    expect(app(CmsMetadata::class)->issues(['title' => 'cms.Unusual Label for Audit'], 'explicit'))->toBe([]);
});

it('can skip translations without ignoring invalid imports', function (): void {
    $this->scaffoldPanel();
    unlink(lang_path('nl.json'));
    app('translator')->setLoaded([]);
    $this->artisan('sections:audit', ['--skip-previews' => true])->assertFailed();
    $this->artisan('sections:audit', ['--skip-previews' => true, '--skip-translations' => true])->assertSuccessful();
});

it('resolves nested and namespaced imports and reports empty fieldsets without crashing', function (): void {
    File::ensureDirectoryExists(resource_path('fieldsets/blocks'));
    File::ensureDirectoryExists(resource_path('vendor-fieldsets'));
    file_put_contents(resource_path('fieldsets/blocks/cta.yaml'), 'fields: [{handle: title, field: {type: text}}]');
    file_put_contents(resource_path('vendor-fieldsets/seo.yaml'), 'fields: [{handle: description, field: {type: text}}]');
    file_put_contents(resource_path('fieldsets/empty.yaml'), '');
    Fieldset::addNamespace('seo-pro', resource_path('vendor-fieldsets'));
    $issues = app(CmsMetadata::class)->issues([
        'fields' => [['import' => 'blocks.cta'], ['import' => 'seo-pro::seo'], ['import' => 'empty']],
    ], 'imports', checkTranslations: false);
    expect(implode("\n", $issues))->not->toContain('missing fieldset blocks.cta')
        ->not->toContain('missing fieldset seo-pro::seo')->toContain('fieldset empty');
});

it('inspects set and group handles named like field configuration keys', function (): void {
    $issues = app(CmsMetadata::class)->issues([
        'sets' => [
            'default' => ['sets' => [
                'show' => ['display' => 'Missing Show Panel Translation'],
                'hide' => ['display' => 'Missing Hide Panel Translation'],
            ]],
        ],
    ], 'groups');
    expect(implode("\n", $issues))->toContain('Missing Show Panel Translation')->toContain('Missing Hide Panel Translation');
});

it('makes CMS labels available in Dutch regions and English fallback locales without changing core translations', function (): void {
    file_put_contents(lang_path('en.json'), '{"cms.Section Panel":"Section Panel","Ordinary String":"Ordinary English"}');
    file_put_contents(lang_path('nl.json'), '{"cms.Section Panel":"Sectiepaneel","Ordinary String":"Gewone tekst"}');
    app('translator')->setLoaded([]);
    foreach (['nl_NL' => 'Sectiepaneel', 'de' => 'Section Panel', 'en_US' => 'Section Panel'] as $locale => $label) {
        app()->setLocale($locale);
        expect(Statamic::trans('cms.Section Panel'))->toBe($label)
            ->and(app('translator')->toJson()['*.cms.Section Panel'])->toBe($label)
            ->and(app('translator')->toJson()['*.Ordinary String'] ?? null)->toBeNull();
    }
});
