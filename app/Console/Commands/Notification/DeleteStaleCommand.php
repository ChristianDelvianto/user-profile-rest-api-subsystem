<?php

namespace App\Console\Commands\Notification;

use App\Models\Notification;
use Illuminate\Console\Command;

class DeleteStaleCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notification:stale-delete';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete notifications with groups_count value equal to 0';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Delete stale notifications with groups_count value equal to 0
        Notification::where('created_at', '<', now()->subMinutes(30))
        ->where('groups_count', '=', 0)
        ->delete();
    }
}
