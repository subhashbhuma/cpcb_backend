<?php

namespace App\Console\Commands;

use App\Models\Visitor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class TruncateVisitorsTable extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:truncate-visitors
                            {--force : Force truncation without asking for confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Truncate the visitors table and clear cached visitor stats';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $count = Visitor::count();

        if (!$this->option('force')) {
            if (!$this->confirm("Are you sure you want to truncate the visitors table ({$count} record(s))? This cannot be undone.")) {
                $this->info('Operation cancelled.');
                return self::SUCCESS;
            }
        }

        try {
            Visitor::truncate();

            Cache::forget('visitor_stats_footer');
            Cache::forget('layout_init_consolidated');

            $this->info("Visitors table truncated successfully ({$count} record(s) removed).");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Failed to truncate visitors table: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
