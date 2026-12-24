<?php

namespace Tests\Feature\App\Cron;

use App\Enums\NotificationType;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Override;
use Tests\TestCase;

class NotificationCronTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected User $user;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->user = User::factory()->has(UserStat::factory(), 'stats')->create();
    }

    public function test_can_delete_notifications_where_the_created_at_is_older_than_30_days(): void
    {
        $notificationsCount = 5;

        Notification::factory()
        ->has(
            User::factory()->has(UserStat::factory(), 'stats')
        , 'users')
        ->count($notificationsCount)
        ->create([
            'type' => NotificationType::AccountFollower->value,
            'user_id' => $this->user->id
        ]);

        /**
         * Since we use the '<' operator instead of '<=', we advance time by 31 days
         * rather than 30 to avoid inconsistent test results at the 30-day boundary.
         */
        $this->travel(31)->days();

        $this->assertDatabaseCount(Notification::class, $notificationsCount);

        // Run the cron
        $this->artisan('notification:daily-delete')
            ->assertExitCode(0);

        $this->assertDatabaseCount(Notification::class, 0);
    }

    public function test_can_delete_notifications_where_the_groups_count_value_equal_to_0(): void
    {
        $notificationsCount = 5;

        Notification::factory()
        ->count($notificationsCount)
        ->create([
            'type' => NotificationType::AccountFollower->value,
            'groups_count' => 0,
            'user_id' => $this->user->id
        ]);

        $this->assertDatabaseCount(Notification::class, $notificationsCount);

        $this->travel(1)->hour();

        // Run the cron
        $this->artisan('notification:stale-delete')
            ->assertExitCode(0);

        $this->assertDatabaseCount(Notification::class, 0);
    }

    /**
     * CACHE_STORE must use 'redis', otherwise this test below will not work.
     * (Because we are using Redis SCAN)
     */
    public function test_can_reconcile_groups_count_successfully(): void
    {
        config(['cache.default' => 'redis']);

        $usersCount = 3;

        $notification = Notification::factory()
                        ->has(
                            User::factory()
                            ->has(UserStat::factory(), 'stats')
                            ->count($usersCount)
                        , 'users')
                        ->create([
                            'type' => NotificationType::AccountFollower->value,
                            'user_id' => $this->user->id
                        ]);

        $groupsCountCacheKey = str_replace('*', $notification->uuid, config('custom.cache.notification.pattern.groups_count'));

        Cache::put($groupsCountCacheKey, $usersCount, now()->addSeconds(10));

        $this->assertTrue(Cache::has($groupsCountCacheKey));

        $this->assertDatabaseHas(Notification::class, [
            'uuid' => $notification->uuid,
            'groups_count' => 1
        ]);

        // Run the cron
        $this->artisan('notification:sync-groups-count-value')
            ->assertExitCode(0);

        // Ensures cache removed
        $this->assertFalse(Cache::has($groupsCountCacheKey));

        // Ensures grous_count value updated
        $this->assertDatabaseHas(Notification::class, [
            'uuid' => $notification->uuid,
            'groups_count' => $usersCount
        ]);
    }
}
