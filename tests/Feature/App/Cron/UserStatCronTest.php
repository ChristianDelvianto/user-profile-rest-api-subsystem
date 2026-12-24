<?php

namespace Tests\Feature\App\Cron;

use App\Models\User;
use App\Models\UserStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Override;
use Tests\TestCase;

class UserStatCronTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected User $user;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        /**
         * Note:
         * CACHE_STORE must use 'redis', otherwise this test below will not work.
         * (Because we are using Redis SCAN)
         */
        config(['cache.default' => 'redis']);

        Cache::flush();

        $this->user = User::factory()->has(UserStat::factory(), 'stats')->create();
    }

    public function test_can_reconcile_followers_count_successfully(): void
    {
        $followersCount = 5000;

        $followersCountCacheKey = str_replace('*', $this->user->id, config('custom.cache.user_stat.pattern.followers_count'));

        Cache::put($followersCountCacheKey, $followersCount, now()->addSeconds(10));

        $this->assertTrue(Cache::has($followersCountCacheKey));

        $this->assertDatabaseHas(UserStat::class, [
            'user_id' => $this->user->id,
            'followers_count' => 0
        ]);

        $this->artisan('user_stat:sync-followers-count-value')
            ->assertExitCode(0);

        // Ensures cache removed
        $this->assertFalse(Cache::has($followersCountCacheKey));

        // Ensures followers_count value updated
        $this->assertDatabaseHas(UserStat::class, [
            'user_id' => $this->user->id,
            'followers_count' => $followersCount
        ]);
    }

    public function test_can_reconcile_following_count_successfully(): void
    {
        $followingCount = 50;

        $followingCountCacheKey = str_replace('*', $this->user->id, config('custom.cache.user_stat.pattern.following_count'));

        Cache::put($followingCountCacheKey, $followingCount, now()->addSeconds(10));

        $this->assertTrue(Cache::has($followingCountCacheKey));

        $this->assertDatabaseHas(UserStat::class, [
            'user_id' => $this->user->id,
            'following_count' => 0
        ]);

        $this->artisan('user_stat:sync-following-count-value')
            ->assertExitCode(0);

        // Ensures cache removed
        $this->assertFalse(Cache::has($followingCountCacheKey));

        // Ensures following_count value updated
        $this->assertDatabaseHas(UserStat::class, [
            'user_id' => $this->user->id,
            'following_count' => $followingCount
        ]);
    }

    public function test_can_reconcile_notifications_count_successfully(): void
    {
        $notificationsCount = 2500;

        $notificationsCountCacheKey = str_replace('*', $this->user->id, config('custom.cache.user_stat.pattern.notifications_count'));

        Cache::put($notificationsCountCacheKey, $notificationsCount, now()->addSeconds(10));

        $this->assertTrue(Cache::has($notificationsCountCacheKey));

        $this->assertDatabaseHas(UserStat::class, [
            'user_id' => $this->user->id,
            'notifications_count' => 0
        ]);

        $this->artisan('user_stat:sync-notifications-count-value')
            ->assertExitCode(0);

        // Ensures cache removed
        $this->assertFalse(Cache::has($notificationsCountCacheKey));

        // Ensures notifications_count value updated
        $this->assertDatabaseHas(UserStat::class, [
            'user_id' => $this->user->id,
            'notifications_count' => $notificationsCount
        ]);
    }
}
