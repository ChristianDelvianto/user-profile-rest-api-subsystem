<?php

namespace App\Console\Commands\Notification;

use App\Models\Notification;
use Illuminate\Console\Command;

class DeleteDailyCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notification:daily-delete';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete notifications past 30 days';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Delete notifications that are older than 30 days to keep the notification list clean
        Notification::where('created_at', '<', now()->subDays(30))
        ->delete();
    }
}
