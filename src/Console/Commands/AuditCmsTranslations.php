<?php

declare(strict_types=1);

namespace SuperInteractive\StatamicSuperSections\Console\Commands;

use Illuminate\Console\Command;
use SuperInteractive\StatamicSuperSections\Support\CmsMetadata;

final class AuditCmsTranslations extends Command
{
    protected $signature = 'cms:audit-translations';

    protected $description = 'Check English and Dutch translations for application-owned CMS metadata without changing content.';

    public function handle(CmsMetadata $metadata): int
    {
        $issues = $metadata->audit();

        foreach ($issues as $issue) {
            $this->warn($issue);
        }

        if ($issues !== []) {
            $this->error('Found '.count($issues).' CMS translation issue(s).');

            return self::FAILURE;
        }

        $this->info('All application-owned CMS metadata has English and Dutch translations.');

        return self::SUCCESS;
    }
}
