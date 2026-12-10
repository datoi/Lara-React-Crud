<?php

namespace App\Console\Commands;

use App\Services\ListingFees;
use Illuminate\Console\Command;

/**
 * The daily listing-fee reminders (App\Services\ListingFees::remind): an SMS to
 * each tailor whose products' months end within three days, and one when
 * products leave the shop unpaid. Does nothing while LISTING_FEES_ON is off.
 */
class RemindListingFees extends Command
{
    protected $signature = 'listings:remind';

    protected $description = 'Text tailors whose product listing months are ending or have lapsed';

    public function handle(ListingFees $fees): int
    {
        if (! ListingFees::enabled()) {
            $this->line('Listing fees are off; nothing to do.');

            return self::SUCCESS;
        }

        $sent = $fees->remind();
        $this->info("Reminded {$sent['reminded']} tailor(s); told {$sent['lapsed']} about products off sale.");

        return self::SUCCESS;
    }
}
