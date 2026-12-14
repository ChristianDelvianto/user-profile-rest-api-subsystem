<?php

namespace App\Jobs\Notification\Post;

use App\Enums\NotificationType;
use App\Jobs\Notification\UpdateGroupsCountCacheJob;
use App\Models\Notification;
use App\Models\Post;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class PostLikeTypeDetachUserJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public User $user,
        public Post $post
    ) {
        //
    }

    /**
     * Get the middleware the job should pass through.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("lock:post:{$this->post->id}:notification:post_like"))
                ->releaseAfter(60)
                ->expireAfter(240)
        ];
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // This query already use composite index
        // See: database/migrations/2026_11_09_132159_add_post_id_to_notifications_table.php
        $notification = Notification::query()
                        ->select('notifications.id', 'notifications.uuid')
                        ->join('notification_user', 'notifications.id', '=', 'notification_user.notification_id')
                        ->whereNotNull('notifications.post_id')
                        ->where('notifications.post_id', $this->post->id)
                        ->where('notifications.type', NotificationType::PostLike->value)
                        ->where('notification_user.user_id', $this->user->id)
                        ->first();

        // If notification is NULL, it's already deleted by cron / scheduler
        if ($notification && 1 === $notification->users()->detach($this->user->id)) {
            // Update groups count cache
            UpdateGroupsCountCacheJob::dispatch(notification: $notification, count: -1)->onQueue('high');
        }
    }
}
