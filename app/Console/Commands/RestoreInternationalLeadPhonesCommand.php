<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Modules\WhatsAppModule\Support\LeadPhoneDisplay;

class RestoreInternationalLeadPhonesCommand extends Command
{
    protected $signature = 'leads:restore-international-phones';

    protected $description = 'Restore full international WhatsApp numbers on leads that still store last-10 digits';

    public function handle(): int
    {
        $updated = LeadPhoneDisplay::restoreStoredInternationalPhones();
        $this->info('Updated '.$updated.' lead phone'.($updated === 1 ? '' : 's').'.');

        return self::SUCCESS;
    }
}
