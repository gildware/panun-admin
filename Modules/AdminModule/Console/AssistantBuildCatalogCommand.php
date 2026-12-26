<?php

namespace Modules\AdminModule\Console;

use Illuminate\Console\Command;
use Modules\AdminModule\Services\Assistant\AdminKnowledgeService;

class AssistantBuildCatalogCommand extends Command
{
    protected $signature = 'assistant:build-catalog';

    protected $description = 'Rebuild the admin assistant page catalog';

    public function handle(AdminKnowledgeService $knowledge): int
    {
        $count = $knowledge->rebuild();
        $this->info('Assistant catalog rebuilt with '.$count.' pages.');

        return self::SUCCESS;
    }
}
