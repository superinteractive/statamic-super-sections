<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Statamic\Facades\Asset;
use SuperInteractive\StatamicSuperSections\Support\SectionPreviews;
use SuperInteractive\StatamicSuperSections\Tests\CommandTestCase;

uses(CommandTestCase::class);

beforeEach(function (): void {
    $this->setUpSetPreviews();
    $this->scaffoldPanel();
});

it('resizes a screenshot and registers a preview that passes the audit', function (): void {
    $source = UploadedFile::fake()->image('preview.png', 1600, 800);
    $this->artisan('sections:finish-preview', [
        'handle' => 'example_panel', 'source' => $source->getPathname(),
    ])->assertSuccessful();

    $asset = Asset::find('set_previews::example-panel-page-sections.jpg');
    expect($asset)->not->toBeNull()
        ->and(array_slice(getimagesizefromstring($asset->contents()), 0, 2))->toBe([1200, 600]);
    $this->artisan('sections:audit')->assertSuccessful();
});

it('rejects unknown sections', function (): void {
    $this->artisan('sections:finish-preview', ['handle' => 'unknown', 'source' => '/missing.png'])
        ->expectsOutputToContain('Unknown page-section handle')->assertFailed();
});

it('does not register an image when storage fails', function (): void {
    $this->mock(SectionPreviews::class, function ($mock): void {
        $mock->shouldReceive('problem')->andReturnNull();
        $mock->shouldReceive('put')->once()->andReturnFalse();
    });
    $source = UploadedFile::fake()->image('preview.png');
    $this->artisan('sections:finish-preview', [
        'handle' => 'example_panel', 'source' => $source->getPathname(),
    ])->expectsOutputToContain('Could not save')->assertFailed();
    expect(file_get_contents(resource_path('fieldsets/page_sections.yaml')))->not->toContain('image:');
});

it('reports conflicting project storage before writing', function (): void {
    config()->set('filesystems.disks.set_previews.root', storage_path('app/public/set-previews'));
    $this->artisan('sections:finish-preview', ['handle' => 'example_panel', 'source' => '/missing.png'])
        ->expectsOutputToContain('resources/set-previews')->assertFailed();
});
