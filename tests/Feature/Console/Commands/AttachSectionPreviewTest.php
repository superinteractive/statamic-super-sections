<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Statamic\Facades\Asset;
use Statamic\Facades\Glide;
use SuperInteractive\StatamicSuperSections\Support\SectionPreviews;
use SuperInteractive\StatamicSuperSections\Tests\CommandTestCase;

uses(CommandTestCase::class);

beforeEach(function (): void {
    $this->setUpSetPreviews();
    $this->scaffoldPanel();
});

it('resizes a screenshot and registers a preview that passes the audit', function (): void {
    $source = UploadedFile::fake()->image('preview.png', 1600, 800);
    $this->artisan('sections:attach-preview', [
        'handle' => 'example_panel', 'source' => $source->getPathname(),
    ])->assertSuccessful();

    $asset = Asset::find('set_previews::example-panel-page-sections.jpg');
    expect($asset)->not->toBeNull()
        ->and(array_slice(getimagesizefromstring($asset->contents()), 0, 2))->toBe([1200, 600]);
    $this->artisan('sections:audit')->assertSuccessful();
});

it('rejects unknown sections', function (): void {
    $this->artisan('sections:attach-preview', ['handle' => 'unknown', 'source' => '/missing.png'])
        ->expectsOutputToContain('Unknown page-section handle')->assertFailed();
});

it('does not register an image when storage fails', function (): void {
    $this->mock(SectionPreviews::class, function ($mock): void {
        $mock->shouldReceive('problem')->andReturnNull();
        $mock->shouldReceive('validName')->andReturnTrue();
        $mock->shouldReceive('exists')->andReturnFalse();
        $mock->shouldReceive('put')->once()->andReturnFalse();
    });
    $source = UploadedFile::fake()->image('preview.png');
    $this->artisan('sections:attach-preview', [
        'handle' => 'example_panel', 'source' => $source->getPathname(),
    ])->expectsOutputToContain('Could not save')->assertFailed();
    expect(file_get_contents(resource_path('fieldsets/page_sections.yaml')))->not->toContain('image:');
});

it('supports a custom preview disk root and subfolder', function (): void {
    Storage::fake('set_previews');
    $source = UploadedFile::fake()->image('preview.png');
    $this->artisan('sections:attach-preview', [
        'handle' => 'example_panel', 'source' => $source->getPathname(), '--name' => 'custom/panel.jpg',
    ])->assertSuccessful();
    expect(Asset::find('set_previews::custom/panel.jpg'))->not->toBeNull();
    $this->artisan('sections:audit')->assertSuccessful();
});

it('refuses another section preview name without overwriting the image', function (): void {
    $source = UploadedFile::fake()->image('preview.png', 100, 50);
    $this->registerSets([
        'example_panel' => ['fields' => [['import' => 'page_section_example_panel']]],
        'other' => ['image' => 'hero.jpg', 'fields' => []],
    ]);
    $disk = Storage::disk('set_previews');
    $original = $disk->get('hero.jpg');
    $this->artisan('sections:attach-preview', [
        'handle' => 'example_panel', 'source' => $source->getPathname(), '--name' => 'hero.jpg',
    ])->expectsOutputToContain('already used by other')->assertFailed();
    expect($disk->get('hero.jpg'))->toBe($original);
});

it('clears only the replaced asset glide cache', function (): void {
    $source = UploadedFile::fake()->image('preview.png', 400, 200);
    $this->registerSets(['example_panel' => ['image' => 'hero.jpg', 'fields' => [['import' => 'page_section_example_panel']]]]);
    Glide::shouldReceive('clearAsset')->once()->withArgs(fn ($asset) => $asset->id() === 'set_previews::hero.jpg');
    $this->artisan('sections:attach-preview', [
        'handle' => 'example_panel', 'source' => $source->getPathname(),
    ])->assertSuccessful();
});
