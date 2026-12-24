<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Console\Commands;

use GdImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use SuperInteractive\StatamicSuperSections\Support\PageSectionRegistry;
use SuperInteractive\StatamicSuperSections\Support\SectionPreviews;

final class AttachSectionPreview extends Command
{
    protected $signature = 'sections:attach-preview
    {handle : Registered snake-case page-section handle}
    {source : Local rendered-section screenshot}
    {--name= : Destination relative JPG path, reusing the current path when available}';

    protected $description = 'Compress a rendered section screenshot and attach it as the CMS set preview.';

    public function handle(PageSectionRegistry $registry, SectionPreviews $previews): int
    {
        $handle = (string) $this->argument('handle');
        $source = (string) $this->argument('source');
        $configuration = $registry->read();
        $sets = $registry->sets($configuration);

        if (! isset($sets[$handle])) {
            $this->error(__('Unknown page-section handle.'));

            return self::FAILURE;
        }

        $name = $this->option('name') ?: ($sets[$handle]['image'] ?? str_replace('_', '-', $handle).'-page-sections.jpg');

        if ($problem = $previews->problem()) {
            $this->error($problem);

            return self::FAILURE;
        }

        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            $this->error('PHP GD with JPEG support is required.');

            return self::FAILURE;
        }

        if (! $previews->validName($name)) {
            $this->error(__('The preview must have a safe relative .jpg path.'));

            return self::FAILURE;
        }

        foreach ($sets as $otherHandle => $set) {
            if ($otherHandle !== $handle && ($set['image'] ?? null) === $name) {
                $this->error("Preview {$name} is already used by {$otherHandle}.");

                return self::FAILURE;
            }
        }

        if (($sets[$handle]['image'] ?? null) !== $name && $previews->exists($name)) {
            $this->error("Preview {$name} already exists.");

            return self::FAILURE;
        }

        if (! File::isFile($source)) {
            $this->error(__('The source screenshot does not exist.'));

            return self::FAILURE;
        }

        $image = @imagecreatefromstring(File::get($source));

        if (! $image instanceof GdImage) {
            $this->error(__('The source screenshot is not a supported image.'));

            return self::FAILURE;
        }

        $jpeg = $this->compress($image);

        $group = $sets[$handle]['group'];
        $configuration['fields'][0]['field']['sets'][$group]['sets'][$handle]['image'] = $name;
        $registry->render($configuration);

        if ($jpeg === '' || ! $previews->put($name, $jpeg)) {
            $this->error("Could not save preview {$name}.");

            return self::FAILURE;
        }

        $registry->save($configuration);

        $this->info(__('Preview attached to :handle: :path (:size KB).', [
            'handle' => $handle,
            'path' => $name,
            'size' => round(mb_strlen($jpeg, '8bit') / 1024),
        ]));

        return self::SUCCESS;
    }

    private function compress(GdImage $source): string
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $targetWidth = min(1200, $width);
        $targetHeight = max(1, (int) round($height * $targetWidth / $width));
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        $jpeg = '';

        foreach ([80, 75, 70, 65, 60] as $quality) {
            ob_start();
            imagejpeg($canvas, null, $quality);
            $jpeg = (string) ob_get_clean();

            if (mb_strlen($jpeg, '8bit') <= 100 * 1024) {
                break;
            }
        }

        return $jpeg;
    }
}
