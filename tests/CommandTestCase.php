<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Tests;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Statamic\Facades\Fieldset;
use Symfony\Component\Yaml\Yaml;

abstract class CommandTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $directory = sys_get_temp_dir().'/sections-'.Str::random(12);
        $this->app->setBasePath($directory);
        $this->app->useLangPath($directory.'/lang');
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($directory));
        File::ensureDirectoryExists(resource_path('fieldsets'));
        Fieldset::setDirectory(resource_path('fieldsets'));
        app('translator')->getLoader()->addJsonPath(lang_path());
        app('translator')->setLoaded([]);
        File::put(base_path('composer.json'), '{"autoload":{"psr-4":{"App\\\\":"app/"}}}');
        File::ensureDirectoryExists(lang_path());
        File::ensureDirectoryExists(app_path());
        File::ensureDirectoryExists(storage_path('framework/cache'));
        config()->set('filesystems.disks.set_previews.root', resource_path('set-previews'));

        $this->registerSets([]);
        File::put(resource_path('fieldsets/simple_content.yaml'), 'fields: [{handle: simple_content, field: {type: bard}}]');
    }

    protected function registerSets(array $sets): void
    {
        File::put(resource_path('fieldsets/page_sections.yaml'), Yaml::dump([
            'fields' => [['handle' => 'page_sections', 'field' => [
                'type' => 'replicator',
                'sets' => ['storytelling' => ['sets' => $sets], 'headers' => ['sets' => []]],
            ]]],
        ], 12, 2));
    }

    protected function scaffoldPanel(): void
    {
        $this->artisan('make:page-section', [
            'name' => 'example_panel',
            '--test' => true,
            '--group' => 'storytelling',
            '--display' => 'Example Panel',
            '--display-nl' => 'Voorbeeldpaneel',
            '--field' => ['title:text:Title'],
            '--field-nl' => ['title:Titel'],
        ])->assertSuccessful();
    }
}
