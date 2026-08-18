<?php

namespace App\Console\Commands;

use App\Services\PersonPhoneReviewInventory;
use Illuminate\Console\Command;

class PhoneInventoryReviewsCommand extends Command
{
    protected $signature = 'phone:inventory-reviews {--apply : Persist pending review snapshots}';

    protected $description = 'Inventory unclassified legacy person phones and optionally persist review snapshots';

    public function handle(PersonPhoneReviewInventory $inventory): int
    {
        $apply = (bool) $this->option('apply');
        $summary = $inventory->sync($apply);

        $this->info('Phone review inventory complete ('.($apply ? 'apply' : 'dry-run').').');
        $this->table(['Metric', 'Count'], collect($summary)->map(fn (int $count, string $name) => [str($name)->headline(), $count])->values()->all());

        return self::SUCCESS;
    }
}
