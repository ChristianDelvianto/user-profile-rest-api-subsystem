<?php

namespace Tests\Feature\App\v1\Post\Main;

use App\Enums\NotificationType;
use App\Jobs\Notification\Post\CreatePostLikeTypeOrAttachNewUserJob;
use App\Jobs\Notification\Post\PostLikeTypeDetachUserJob;
use App\Jobs\Notification\UpdateGroupsCountCacheJob;
use App\Jobs\PostStat\UpdateLikesCountCacheJob;
use App\Models\Notification;
use App\Models\Post;
use App\Models\PostStat;
use App\Models\User;
use App\Models\UserStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Override;
use Tests\TestCase;

class UnlikeTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected int $loopCount = 5;
    protected Post $post;
    protected string $postCacheKey;
    protected User $otherUser;
    protected User $user;
    protected string $postLikesCountCacheKey;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Queue::fake();

        $this->withHeaders(['Accept' => 'application/json', 'Origin' => config('app.url')]);

        $this->withoutMiddleware(ThrottleRequestsWithRedis::class);

        $this->otherUser = User::factory()->has(UserStat::factory(), 'stats')->create();
        $this->user = User::factory()->has(UserStat::factory(), 'stats')->create();

        // $this->post belongs to $this->user
        $this->post = Post::factory()->has(PostStat::factory(), 'stats')->create(['user_id' => $this->user->id]);

        $this->postCacheKey = str_replace('*', $this->post->uuid, config('custom.cache.post.pattern'));
        $this->postLikesCountCacheKey = str_replace('*', $this->post->id, config('custom.cache.post_stat.pattern.likes_count'));
    }

    public function test_can_unlike_successfully(): void
    {
        // First, $this->otherUser will like $this->post
        $this->actingAs($this->otherUser, 'web')
            ->postJson(route('api.v1.post.like', ['post' => $this->post->uuid]))
            ->assertNoContent();

        // Process the job
        Queue::pushed(CreatePostLikeTypeOrAttachNewUserJob::class, fn (CreatePostLikeTypeOrAttachNewUserJob $job) => $job->handle());

        $this->assertDatabaseCount('post_like', 1)
            ->assertDatabaseHas('post_like', [
                'post_id' => $this->post->id,
                'user_id' => $this->otherUser->id,
            ]);

        // $this->otherUser decided to unlike, in real-life scenario user could be misclicked
        $this->travel(2)->seconds();

        $this->actingAs($this->otherUser, 'web')
            ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
            ->assertNoContent();

        Queue::pushed(PostLikeTypeDetachUserJob::class, fn (PostLikeTypeDetachUserJob $job) => $job->handle());

        $this->assertDatabaseCount('post_like', 0)
            ->assertDatabaseMissing('post_like', [
                'post_id' => $this->post->id,
                'user_id' => $this->otherUser->id,
            ])
            ->assertDatabaseHas(Notification::class, [
                'type' => NotificationType::PostLike->value,
                'groups_count' => 1, // Ensure notification not updated
                'user_id' => $this->user->id
            ]);
    }

    public function test_unlike_idempotency(): void
    {
        $this->post->likes()->attach($this->otherUser->id);

        for ($index = 0; $index < $this->loopCount; $index++) {
            $this->actingAs($this->otherUser, 'web')
                ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
                ->assertNoContent();
        }

        $this->assertDatabaseCount('post_like', 0)
            ->assertDatabaseMissing('post_like', [
                'post_id' => $this->post->id,
                'user_id' => $this->otherUser->id,
            ]);
    }

    public function test_unlike_route_exists(): void
    {
        $this->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
            ->assertUnauthorized();
    }

    public function test_unlike_returns_response_204_code_although_post_deleted(): void
    {
        // Soft delete the post
        $this->post->delete();

        $this->actingAs($this->otherUser, 'web')
            ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
            ->assertNoContent();
    }

    public function test_unlike_throws_401_error_if_request_sent_by_guest(): void
    {
        $this->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
            ->assertUnauthorized();
    }

    public function test_unlike_throws_404_error_if_post_not_found(): void
    {
        $nonExistsPostUuid = fake()->uuid();

        $this->actingAs($this->otherUser, 'web')
            ->deleteJson(route('api.v1.post.unlike', ['post' => $nonExistsPostUuid]))
            ->assertNotFound();
    }

    public function test_unlike_throws_429_error_if_request_being_sent_more_than_throttle_max_attempts(): void
    {
        // We will enable throttle middleware for this test
        $this->withMiddleware(ThrottleRequestsWithRedis::class);

        /**
         * To speed things up, we will modify the 'max_attempts' in config/custom/throttle.php
         * 
         * We will set the 'max_attempts' to 5
         */
        $maxAttempts = 5;
        $attempts = $maxAttempts * 2; // 10

        try {
            /**
             * The throttle is 'api.global' throttle
             */
            config(['custom.throttle.api.global.max_attempts' => $maxAttempts]);

            for ($index = 0; $index < $attempts; $index++) {
                if ($index < $maxAttempts) {
                    $this->actingAs($this->otherUser, 'web')
                        ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
                        ->assertNoContent(); // Idempotent
                } else {
                    $this->actingAs($this->otherUser, 'web')
                        ->postJson(route('api.v1.post.like', ['post' => $this->post->uuid]))
                        ->assertTooManyRequests();
                }
            }

            // Now, $this->otherUser will try to like different post
            $post = Post::factory()->has(PostStat::factory(), 'stats')->create(['user_id' => $this->user->id]);

            $this->actingAs($this->otherUser, 'web')
                ->postJson(route('api.v1.post.like', ['post' => $post->uuid]))
                ->assertNoContent(); // Idempotent

            /**
             * Let's try again unliking the first post where we got 429 error,
             * see if the throttle still locking the user out
             */
            $this->actingAs($this->otherUser, 'web')
                ->postJson(route('api.v1.post.like', ['post' => $this->post->uuid]))
                ->assertTooManyRequests();
        } finally {
            Redis::flushAll(); // Clear the throttles
        }
    }

    public function test_unlike_throws_500_error_if_post_cache_could_not_be_obtained(): void
    {
        /**
         * To speed things up, we will modify the 'retry_interval' in config/custom/cache.php
         * 
         * We will set the 'retry_interval' to 1 second
         */
        config(['custom.cache.lock.retry_interval' => 1]);

        /**
         * We put 120; pass beyond most common HTTP timeout (60 seconds)
         */
        $lock = Cache::lock(name: "lock:{$this->postCacheKey}", seconds: 120);

        try {
            $this->assertTrue($lock->get());

            $this->actingAs($this->otherUser, 'web')
                ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
                ->assertServerError();
        } finally {
            $lock->release();
        }
    }

    public function test_unlike_UpdateLikesCountCacheJob_queue_does_not_run_when_queue_middleware_lock_is_held(): void
    {
        $cacheValue = 10;

        // Put initial cache value ($this->post has 10 'likes_count' cache)
        Cache::put($this->postLikesCountCacheKey, $cacheValue, now()->addSeconds(5));

        $job = new UpdateLikesCountCacheJob($this->post, -1);

        // Get lock key used by the job's middleware.
        $middleware = $job->middleware()[0];

        // Lock the job's middleware lock (WithoutOverlapping) for 10 seconds
        $lock = Cache::lock($middleware->getLockKey($job), 10);

        $this->assertTrue($lock->get());

        try {
            // Run through Laravel's queue middleware pipeline.
            Bus::dispatchSync($job);

            // The job should not increment the count while locked.
            $this->assertSame($cacheValue, (int) Cache::get($this->postLikesCountCacheKey));
        } finally {
            $lock->release();

            // Remove the cache
            Cache::forget($this->postLikesCountCacheKey);
        }
    }

    public function test_unlike_will_dispatch_queues(): void
    {
        $this->post->likes()->attach($this->otherUser->id);

        $notification = $this->user->notifications()
                        ->create([
                            'uuid' => Str::uuid()->toString(),
                            'type' => NotificationType::PostLike->value,
                            'groups_count' => 1,
                            'post_id' => $this->post->id
                        ]);

        $notification->users()->attach($this->otherUser->id);

        $this->actingAs($this->otherUser, 'web')
            ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
            ->assertNoContent();

        Queue::assertPushed(UpdateLikesCountCacheJob::class, function ($job) {
            return $job->post->id === $this->post->id
                && $job->count === -1;
        });
            
        Queue::assertPushed(PostLikeTypeDetachUserJob::class, function ($job) {
            return $job->user->id === $this->otherUser->id
                && $job->post->id === $this->post->id;
        });

        // Job to detach user from $notification group
        Queue::pushed(PostLikeTypeDetachUserJob::class)->last()->handle();

        // Job to update $notification groups_count cache
        Queue::assertPushed(UpdateGroupsCountCacheJob::class, function ($job) use ($notification) {
            return $job->notification->uuid === $notification->uuid
                && $job->count === -1;
        });
    }

    public function test_unlike_will_fallback_notification_groups_count_cache_value_to_0_if_counter_drop_below_0(): void
    {
        $users = User::factory()
                ->has(UserStat::factory(), 'stats')
                ->count($this->loopCount)
                ->create();

        foreach ($users as $index => $user) {
            $this->actingAs($user, 'web')
                ->postJson(route('api.v1.post.like', ['post' => $this->post->uuid]))
                ->assertNoContent();

            Queue::pushed(CreatePostLikeTypeOrAttachNewUserJob::class)->last()->handle();

            if ($index > 0) {
                Queue::pushed(UpdateGroupsCountCacheJob::class)->last()->handle();
            }
        }

        $notification = $this->user->notifications()->first();

        $groupsCountCacheKey = str_replace('*', $notification->uuid, config('custom.cache.notification.pattern.groups_count'));

        // We will update $notification groups_count cache to 0
        Cache::put($groupsCountCacheKey, 0, now()->addSeconds(5));

        // Some users from $users decided to unlike
        $removeCount = rand(1, ($this->loopCount - 1));

        foreach ($users->random($removeCount)->all() as $user) {
            $this->actingAs($user, 'web')
                ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
                ->assertNoContent();

            Queue::pushed(PostLikeTypeDetachUserJob::class)->last()->handle();

            Queue::pushed(UpdateGroupsCountCacheJob::class)->last()->handle();
        }

        // Ensures $notification has groups_count cache
        $this->assertTrue(Cache::has($groupsCountCacheKey));

        /**
         * Ensures $notification groups_count cache has 0 value (not -1)
         * 
         * If cache does not exists, cache will return '1' (string) as default value
         */
        $this->assertSame(0, (int) Cache::get($groupsCountCacheKey, 1));
    }

    public function test_unlike_will_fallback_post_likes_count_cache_value_to_0_if_counter_drop_below_0(): void
    {
        // First we set $this->otherUser to like $this->post
        $this->post->likes()->attach($this->otherUser->id);

        $this->actingAs($this->otherUser, 'web')
            ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
            ->assertNoContent();

        Queue::pushed(UpdateLikesCountCacheJob::class, fn (UpdateLikesCountCacheJob $job) => $job->handle());

        /**
         * If cache does not exists, cache will return '1' (string) as default value
         */
        $this->assertSame(0, (int) Cache::get($this->postLikesCountCacheKey, 1));
    }

    public function test_unlike_will_not_dispatch_queues_if_post_not_liked(): void
    {
        $this->actingAs($this->otherUser, 'web')
            ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
            ->assertNoContent();

        Queue::assertNothingPushed();
    }

    /**
     * Note: Time travel will not work if CACHE_STORE has value 'redis'.
     */
    public function test_unlike_will_reinitiate_notification_groups_count_cache_after_pass_cache_ttl_duration(): void
    {
        config(['cache.default' => 'array']);

        // We will create a few users to like $this->post
        for ($index = 0; $index < $this->loopCount; $index++) {
            $newUser = User::factory()->has(UserStat::factory(), 'stats')->create();

            $this->actingAs($newUser, 'web')
                ->postJson(route('api.v1.post.like', ['post' => $this->post->uuid]))
                ->assertNoContent();

            Queue::pushed(CreatePostLikeTypeOrAttachNewUserJob::class)->last()->handle();

            if ($index > 0) {
                Queue::pushed(UpdateGroupsCountCacheJob::class)->last()->handle();
            }

            // The last $newUser will unlike $this->post
            if (($index + 1) === $this->loopCount) {
                // Get $this->user notification
                $notification = $this->user->notifications()->first();

                $groupsCountCacheKey = str_replace('*', $notification->uuid, config('custom.cache.notification.pattern.groups_count'));

                // Ensures $notification has groups_count cache
                $this->assertTrue(Cache::has($groupsCountCacheKey));

                // Travel X seconds
                $this->travel(config('custom.cache.user_stat.ttl_duration'))->seconds();

                // Ensures $notifications groups_count cache expired
                $this->assertFalse(Cache::has($groupsCountCacheKey));

                $this->actingAs($newUser, 'web')
                    ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
                    ->assertNoContent();

                Queue::pushed(PostLikeTypeDetachUserJob::class, fn (PostLikeTypeDetachUserJob $job) => $job->handle());

                Queue::pushed(UpdateGroupsCountCacheJob::class, fn (UpdateGroupsCountCacheJob $job) => $job->handle());

                // Ensures $notification groups_count cache reinitiated
                $this->assertTrue(Cache::has($groupsCountCacheKey));
            }
        }
    }

    /**
     * Note: Time travel will not work if CACHE_STORE has value 'redis'.
     */
    public function test_unlike_will_reinitiate_post_cache_after_pass_cache_ttl_duration(): void
    {
        config(['cache.default' => 'array']);

        $this->assertFalse(Cache::has($this->postCacheKey));

        $this->post->likes()->attach($this->otherUser->id);

        $this->actingAs($this->otherUser, 'web')
            ->postJson(route('api.v1.post.like', ['post' => $this->post->uuid]))
            ->assertNoContent();

        $this->assertTrue(Cache::has($this->postCacheKey));

        $this->travel(config('custom.cache.post.ttl_duration'))->seconds();

        $this->assertFalse(Cache::has($this->postCacheKey));

        // New user unlike the post
        $newUser = User::factory()->has(UserStat::factory(), 'stats')->create();

        // We will set the like record first
        $this->post->likes()->attach($newUser->id);

        $this->actingAs($newUser, 'web')
            ->postJson(route('api.v1.post.like', ['post' => $this->post->uuid]))
            ->assertNoContent();

        $this->assertTrue(Cache::has($this->postCacheKey));
    }

    /**
     * Note: Time travel will not work if CACHE_STORE has value 'redis'.
     */
    public function test_unlike_will_reinitiate_post_likes_count_cache_after_pass_cache_ttl_duration(): void
    {
        config(['cache.default' => 'array']);

        // First, $this->otherUser will like $this->post
        $this->actingAs($this->otherUser, 'web')
            ->postJson(route('api.v1.post.like', ['post' => $this->post->uuid]))
            ->assertNoContent();

        // Process the job ($this->post now should have likes_count cache)
        Queue::pushed(UpdateLikesCountCacheJob::class, fn (UpdateLikesCountCacheJob $job) => $job->handle());

        $this->assertTrue(Cache::has($this->postLikesCountCacheKey));

        // Travel X seconds
        $this->travel(config('custom.cache.user_stat.ttl_duration'))->seconds();

        // Ensures cache expired
        $this->assertFalse(Cache::has($this->postLikesCountCacheKey));

        // $this->otherUser decided to unlike
        $this->actingAs($this->otherUser, 'web')
            ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
            ->assertNoContent();

        // Process the job
        Queue::pushed(UpdateLikesCountCacheJob::class, fn (UpdateLikesCountCacheJob $job) => $job->handle());

        // Ensures cache reinitiated
        $this->assertTrue(Cache::has($this->postLikesCountCacheKey));
    }

    public function test_unlike_will_remove_user_from_notification_group(): void
    {
        $this->actingAs($this->otherUser, 'web')
            ->postJson(route('api.v1.post.like', ['post' => $this->post->uuid]))
            ->assertNoContent();

        Queue::pushed(CreatePostLikeTypeOrAttachNewUserJob::class, fn (CreatePostLikeTypeOrAttachNewUserJob $job) => $job->handle());

        $this->assertDatabaseHas('notification_user', [
            // No need to add 'notification_id' here
            'user_id' => $this->otherUser->id
        ]);

        $this->actingAs($this->otherUser, 'web')
            ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
            ->assertNoContent();

        Queue::pushed(PostLikeTypeDetachUserJob::class, fn (PostLikeTypeDetachUserJob $job) => $job->handle());

        $this->assertDatabaseMissing('notification_user', [
            // No need to add 'notification_id' here
            'user_id' => $this->otherUser->id
        ]);
    }

    public function test_unlike_will_update_notification_groups_count_cache_value(): void
    {
        $users = User::factory()
                ->has(UserStat::factory(), 'stats')
                ->count($this->loopCount)
                ->create();

        foreach ($users as $index => $user) {
            $this->actingAs($user, 'web')
                ->postJson(route('api.v1.post.like', ['post' => $this->post->uuid]))
                ->assertNoContent();

            // Process the job for notification
            Queue::pushed(CreatePostLikeTypeOrAttachNewUserJob::class)->last()->handle();

            if ($index > 0) {
                Queue::pushed(UpdateGroupsCountCacheJob::class)->last()->handle();
            }
        }

        $notification = $this->user->notifications()->first();

        $groupsCountCacheKey = str_replace('*', $notification->uuid, config('custom.cache.notification.pattern.groups_count'));

        // Ensures $notification has groups_count cache
        $this->assertTrue(Cache::has($groupsCountCacheKey));

        /**
         * If cache does not exists, cache will return '1' (string) as default value
         */
        $this->assertSame($this->loopCount, (int) Cache::get($groupsCountCacheKey, 1));

        // Some users from $users decided to unfollow
        $removeCount = rand(1, ($this->loopCount - 1));

        foreach ($users->random($removeCount)->all() as $user) {
            $this->actingAs($user, 'web')
                ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
                ->assertNoContent();

            Queue::pushed(PostLikeTypeDetachUserJob::class)->last()->handle();

            Queue::pushed(UpdateGroupsCountCacheJob::class)->last()->handle();
        }

        /**
         * If cache does not exists, cache will return '1' (string) as default value
         */
        $this->assertSame(($this->loopCount - $removeCount), (int) Cache::get($groupsCountCacheKey, 1));
    }

    public function test_unlike_will_update_post_likes_count_cache_value(): void
    {
        $users = User::factory()
                ->has(UserStat::factory(), 'stats')
                ->count($this->loopCount)
                ->create();

        foreach ($users as $user) {
            $this->actingAs($user, 'web')
                ->postJson(route('api.v1.post.like', ['post' => $this->post->uuid]))
                ->assertNoContent();

            // Process the job
            Queue::pushed(UpdateLikesCountCacheJob::class)->last()->handle();
        }

        /**
         * If cache does not exists, cache will return '1' (string) as default value
         */
        $this->assertSame($this->loopCount, (int) Cache::get($this->postLikesCountCacheKey, 1));

        // Some users from $users decided to unlike
        $removeCount = rand(1, ($this->loopCount - 1));

        foreach ($users->random($removeCount)->all() as $user) {
            $this->actingAs($user, 'web')
                ->deleteJson(route('api.v1.post.unlike', ['post' => $this->post->uuid]))
                ->assertNoContent();

            Queue::pushed(UpdateLikesCountCacheJob::class)->last()->handle();
        }

        /**
         * If cache does not exists, cache will return '1' (string) as default value
         */
        $this->assertSame(($this->loopCount - $removeCount), (int) Cache::get($this->postLikesCountCacheKey, 1));
    }
}
