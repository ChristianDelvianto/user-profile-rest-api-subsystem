<?php

namespace Tests\Feature\App\Cron;

use App\Models\Post;
use App\Models\PostStat;
use App\Models\User;
use App\Models\UserStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Override;
use Tests\TestCase;

class PostStatCronTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected Post $post;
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

        // $this->post belongs to $this->user
        $this->post = Post::factory()->has(PostStat::factory(), 'stats')->create(['user_id' => $this->user->id]);
    }

    public function test_can_reconcile_likes_count_successfully(): void
    {
        $likesCount = 1000;

        $likesCountCacheKey = str_replace('*', $this->post->id, config('custom.cache.post_stat.pattern.likes_count'));

        Cache::put($likesCountCacheKey, $likesCount, now()->addSeconds(10));

        $this->assertTrue(Cache::has($likesCountCacheKey));

        $this->assertDatabaseHas(PostStat::class, [
            'post_id' => $this->post->id,
            'likes_count' => 0
        ]);

        $this->artisan('post_stat:sync-likes-count-value')
            ->assertExitCode(0);

        // Ensures cache removed
        $this->assertFalse(Cache::has($likesCountCacheKey));

        // Ensures likes_count value updated
        $this->assertDatabaseHas(PostStat::class, [
            'post_id' => $this->post->id,
            'likes_count' => $likesCount
        ]);
    }
}
