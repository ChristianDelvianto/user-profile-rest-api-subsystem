<?php

namespace Tests\Feature\App\v1\User\Main;

use App\Models\Post;
use App\Models\PostStat;
use App\Models\User;
use App\Models\UserStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\Fluent\AssertableJson;
use Override;
use Tests\TestCase;

class PostsTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected User $otherUser;
    protected User $user;
    protected string $userCacheKey;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->withHeaders(['Accept' => 'application/json', 'Origin' => config('app.url')]);

        $this->withoutMiddleware(ThrottleRequestsWithRedis::class);

        $this->otherUser = User::factory()->has(UserStat::factory(), 'stats')->create();
        $this->user = User::factory()->has(UserStat::factory(), 'stats')->create();

        $this->userCacheKey = str_replace('*', $this->user->id, config('custom.cache.user.pattern.id'));
    }

    public function test_can_fetch_user_posts_successfully(): void
    {
        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk();

        /**
         * Requesting as Authenticate user user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk();
    }

    public function test_can_fetch_user_posts_next_pagination(): void
    {
        // 4 Paginations (20, 20, 20, 4)
        $postsCount = 64;

        for ($index = 0; $index < $postsCount; $index++) {
            $this->travel(rand(10, 3600))->seconds();

            Post::factory()
            ->has(PostStat::factory(), 'stats')
            ->create(['user_id' => $this->user->id]);
        }

        $totalPagination = intval(ceil($postsCount / 20)); // 20 = Pagination items length

        /**
         * Requesting as Guest
         */
        $nextCursor = null;
        $postUuids = [];

        for ($index = 0; $index < $totalPagination; $index++) {
            if ($index === 0) { // First pagination
                $response = $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
                            ->assertOk();

                $this->assertTrue($response->json('has_more'));
                $this->assertTrue(is_string($response->json('cursor')));
                $this->assertCount(20, $response->json('items'));

                // Set $nextCursor value
                $nextCursor = $response->json('cursor');
            } else if (($index + 1) === $totalPagination) { // Last pagination
                $this->assertNotNull($nextCursor);

                $response = $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id, 'cursor' => $nextCursor]))
                            ->assertOk();

                $this->assertFalse($response->json('has_more'));
                $this->assertTrue(is_null($response->json('cursor')));
                $this->assertCount(4, $response->json('items')); // Last items
            } else { // Middle pagination
                $this->assertNotNull($nextCursor);

                $response = $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id, 'cursor' => $nextCursor]))
                            ->assertOk();

                $this->assertTrue($response->json('has_more'));
                $this->assertTrue(is_string($response->json('cursor')));
                $this->assertCount(20, $response->json('items'));

                // Set $nextCursor value
                $nextCursor = $response->json('cursor');
            }

            array_push($postUuids, ...collect($response->json('items'))->pluck('uuid')->all());
        }

        $this->assertCount($postsCount, array_unique($postUuids));


        /**
         * Requesting as Authenticate user user (Different user)
         * 
         * (Rewrite the variables)
         */
        $nextCursor = null;
        $postUuids = [];

        for ($index = 0; $index < $totalPagination; $index++) {
            if ($index === 0) { // First pagination
                $response = $this->actingAs($this->otherUser, 'web')
                            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
                            ->assertOk();

                $this->assertTrue($response->json('has_more'));
                $this->assertTrue(is_string($response->json('cursor')));
                $this->assertCount(20, $response->json('items'));

                // Set $nextCursor value
                $nextCursor = $response->json('cursor');
            } else if (($index + 1) === $totalPagination) { // Last pagination
                $this->assertNotNull($nextCursor);

                $response = $this->actingAs($this->otherUser, 'web')
                            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id, 'cursor' => $nextCursor]))
                            ->assertOk();

                $this->assertFalse($response->json('has_more'));
                $this->assertTrue(is_null($response->json('cursor')));
                $this->assertCount(4, $response->json('items')); // Last items
            } else { // Middle pagination
                $this->assertNotNull($nextCursor);

                $response = $this->actingAs($this->otherUser, 'web')
                            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id, 'cursor' => $nextCursor]))
                            ->assertOk();

                $this->assertTrue($response->json('has_more'));
                $this->assertTrue(is_string($response->json('cursor')));
                $this->assertCount(20, $response->json('items'));

                // Update $nextCursor value
                $nextCursor = $response->json('cursor');
            }

            array_push($postUuids, ...collect($response->json('items'))->pluck('uuid')->all());
        }

        $this->assertCount($postsCount, array_unique($postUuids));
    }

    public function test_user_posts_route_exists(): void
    {
        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk();

        /**
         * Requesting as Authenticate user user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk();
    }

    public function test_user_posts_throws_404_error_if_user_id_is_not_valid_id(): void
    {
        $invalidIds = [
            '0',
            '00',
            '\'0',
            '1a',
            'a1',
            '1;php',
            '1?file=../../.env',
            '\';1=1;DELETE * FROM users',
            '$(whoami)',
            '`whoami`',
            ';cat /etc/passwd',
            '|cat /etc/passwd',
            '../../../etc/passwd',
            '.gitignore',
            '.gitmodules',
            '.gitattributes',
            '.DS_Store',
            '.npmrc',
            '.yarnrc',
            '.bashrc',
            '.bash_history',
            '.ssh/id_rsa',
            '.ssh/authorized_keys',
            '.htpasswd',
            'web.config',
            'composer.json',
            'composer.lock',
            'package.json',
            'phpunit.xml',
            '.env',
            '.env.local',
            '.env.production',
            '.env.backup',
            '.env.testing',
            '.env.example',
        ];

        foreach ($invalidIds as $invalidId) {
            /**
             * Requesting as Guest
             */
            $this->getJson(route('api.v1.user.posts', ['user' => $invalidId]))
                ->assertNotFound();

            /**
             * Requesting as Authenticate userd user
             */
            $this->actingAs($this->otherUser, 'web')
                ->getJson(route('api.v1.user.posts', ['user' => $invalidId]))
                ->assertNotFound();
        }
    }

    public function test_user_posts_throws_404_error_if_user_not_found(): void
    {
        $nonExistsUserId = 9999999999;

        $this->getJson(route('api.v1.user.posts', ['user' => $nonExistsUserId]))
            ->assertNotFound();
    }

    public function test_user_posts_throws_429_error_if_request_being_sent_more_than_throttle_max_attempts(): void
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

        $guestIp = fake()->ipv4();
        $authenticatedUserIp = fake()->ipv4();

        $this->assertNotSame($guestIp, $authenticatedUserIp);

        try {
            /**
             * The throttle is 'api.global' throttle
             */
            config(['custom.throttle.api.global.max_attempts' => $maxAttempts]);

            /**
             * Requesting as Guest
             */
            for ($index = 0; $index < $attempts; $index++) {
                if ($index < $maxAttempts) {
                    $this->withServerVariables(['REMOTE_ADDR' => $guestIp])
                        ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
                        ->assertOk();
                } else {
                    
                    $this->withServerVariables(['REMOTE_ADDR' => $guestIp])
                        ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
                        ->assertTooManyRequests();
                }
            }

            /**
             * Requesting as Authenticate userd user (Different user)
             */
            for ($index = 0; $index < $attempts; $index++) {
                if ($index < $maxAttempts) {
                    $this->withServerVariables(['REMOTE_ADDR' => $authenticatedUserIp])
                        ->actingAs($this->otherUser, 'web')
                        ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
                        ->assertOk();
                } else {
                    $this->withServerVariables(['REMOTE_ADDR' => $authenticatedUserIp])
                        ->actingAs($this->otherUser, 'web')
                        ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
                        ->assertTooManyRequests();
                }
            }

            // Now, let's try with different user, we will create different new user first
            $user = User::factory()->has(UserStat::factory(), 'stats')->create();

            /**
             * Requesting as Guest
             */
            $this->withServerVariables(['REMOTE_ADDR' => $guestIp])
                ->getJson(route('api.v1.user.posts', ['user' => $user->id]))
                ->assertOk();

            /**
             * Requesting as Authenticate userd user (Different user)
             */
            $this->withServerVariables(['REMOTE_ADDR' => $authenticatedUserIp])
                ->actingAs($this->otherUser, 'web')
                ->getJson(route('api.v1.user.posts', ['user' => $user->id]))
                ->assertOk();

            /**
             * Let's try again visiting the first user where we got 429 error,
             * see if the throttle still locking the user out
             */

            /**
             * Requesting as Guest
             */
            $this->withServerVariables(['REMOTE_ADDR' => $guestIp])
                ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
                ->assertTooManyRequests();

            /**
             * Requesting as Authenticate userd user (Different user)
             */
            $this->withServerVariables(['REMOTE_ADDR' => $authenticatedUserIp])
                ->actingAs($this->otherUser, 'web')
                ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
                ->assertTooManyRequests();
        } finally {
            Redis::flushAll(); // Clear the throttles
        }
    }

    /**
     * The goal is to test getUserById() function in \App\Cache\UserCache.php
     */
    public function test_user_posts_throws_500_error_if_user_cache_could_not_be_obtained(): void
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
        $lock = Cache::lock(name: "lock:{$this->userCacheKey}", seconds: 120);

        try {
            $this->assertTrue($lock->get());

            /**
             * Requesting as Guest
             */
            $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
                ->assertServerError();

            /**
             * Requesting as Authenticate user user (Different user)
             */
            $this->actingAs($this->otherUser, 'web')
                ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
                ->assertServerError();
        } finally {
            $lock->release();
        }
    }

    public function test_user_posts_will_hide_deleted_posts(): void
    {
        $postsCount = rand(100, 200);
        $maxThreshold = intval(ceil($postsCount / 4)); // 25% are deleted posts
        $deletedPostsCount = 0;

        for ($index = 0; $index < $postsCount; $index++) {
            $this->travel(rand(1, 60))->minutes();

            $isDeleted = rand(0, 1);

            $post = Post::factory()->has(PostStat::factory(), 'stats');

            if ($isDeleted === 1 && ($deletedPostsCount + 1) < $maxThreshold) {
                $post->deleted();

                $deletedPostsCount++;
            }

            $post->create(['user_id' => $this->user->id]);
        }

        $totalActivePostsCount = Post::query()->where('user_id', '=', $this->user->id)->count();
        $totalPagination = intval(ceil($totalActivePostsCount / 20)); // 20 per page
        $totalLastItems = $totalActivePostsCount - (($totalPagination - 1) * 20);
        $nextCursor = null;
        $postUuids = [];

        /**
         * Request as Guest
         */
        for ($index = 0; $index < $totalPagination; $index++) {
            if ($index === 0) { // First pagination
                $response = $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
                                ->assertOk();

                $this->assertTrue($response->json('has_more'));
                $this->assertTrue(is_string($response->json('cursor')));
                $this->assertCount(20, $response->json('items'));

                // Set $nextCursor value
                $nextCursor = $response->json('cursor');
            } else if (($index + 1) === $totalPagination) { // Last pagination
                $this->assertNotNull($nextCursor);

                $response = $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id, 'cursor' => $nextCursor]))
                                ->assertOk();

                $this->assertFalse($response->json('has_more'));
                $this->assertTrue(is_null($response->json('cursor')));
                $this->assertCount($totalLastItems, $response->json('items')); // Last items
            } else { // Middle pagination
                $this->assertNotNull($nextCursor);

                $response = $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id, 'cursor' => $nextCursor]))
                                ->assertOk();

                $this->assertTrue($response->json('has_more'));
                $this->assertTrue(is_string($response->json('cursor')));
                $this->assertCount(20, $response->json('items'));

                // Update $nextCursor value
                $nextCursor = $response->json('cursor');
            }

            array_push($postUuids, ...collect($response->json('items'))->pluck('uuid')->all());
        }

        $this->assertCount($totalActivePostsCount, array_unique($postUuids));

        $nextCursor = null;
        $postUuids = [];

        /**
         * Request as Authenticated user (Different user)
         */
        for ($index = 0; $index < $totalPagination; $index++) {
            if ($index === 0) { // First pagination
                $response = $this->actingAs($this->otherUser, 'web')
                                ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
                                ->assertOk();

                $this->assertTrue($response->json('has_more'));
                $this->assertTrue(is_string($response->json('cursor')));
                $this->assertCount(20, $response->json('items'));

                // Set $nextCursor value
                $nextCursor = $response->json('cursor');
            } else if (($index + 1) === $totalPagination) { // Last pagination
                $this->assertNotNull($nextCursor);

                $response = $this->actingAs($this->otherUser, 'web')
                                ->getJson(route('api.v1.user.posts', ['user' => $this->user->id, 'cursor' => $nextCursor]))
                                ->assertOk();

                $this->assertFalse($response->json('has_more'));
                $this->assertTrue(is_null($response->json('cursor')));
                $this->assertCount($totalLastItems, $response->json('items')); // Last items
            } else { // Middle pagination
                $this->assertNotNull($nextCursor);

                $response = $this->actingAs($this->otherUser, 'web')
                                ->getJson(route('api.v1.user.posts', ['user' => $this->user->id, 'cursor' => $nextCursor]))
                                ->assertOk();

                $this->assertTrue($response->json('has_more'));
                $this->assertTrue(is_string($response->json('cursor')));
                $this->assertCount(20, $response->json('items'));

                // Update $nextCursor value
                $nextCursor = $response->json('cursor');
            }

            array_push($postUuids, ...collect($response->json('items'))->pluck('uuid')->all());
        }

        $this->assertCount($totalActivePostsCount, array_unique($postUuids));
    }

    public function test_user_posts_will_only_perform_max_up_to_2_queries(): void
    {
        // $post belong to $this->user
        Post::factory()->has(PostStat::factory(), 'stats')->create(['user_id' => $this->user->id]);

        $this->assertFalse(Cache::has($this->userCacheKey));

        /**
         * Requesting as Guest
         */
        DB::enableQueryLog();

        $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->userCacheKey));

        /**
         * The queries:
         * 
         * 1. User
         * 2. Posts
         */
        $this->assertTrue(count(DB::getQueryLog()) === 2);

        // Flush previous query log
        DB::flushQueryLog();

        // Re-check the cache before sending request as authenticated user
        $this->assertTrue(Cache::has($this->userCacheKey));

        /**
         * Requesting as Authenticate user user (Different user)
         */
        DB::enableQueryLog();

        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk();

        /**
         * Why 1?
         * Because the request from Guest above already cache the user,
         * so database only need to query the posts table
         */
        $this->assertTrue(count(DB::getQueryLog()) === 1);
    }

    public function test_user_posts_will_not_store_user_to_cache_if_user_id_is_not_valid_id(): void
    {
        $invalidIds = [
            '0',
            '00',
            '\'0',
            '1a',
            'a1',
            '1;php',
            '1?file=../../.env',
            '\';1=1;DELETE * FROM users',
            '$(whoami)',
            '`whoami`',
            ';cat /etc/passwd',
            '|cat /etc/passwd',
            '../../../etc/passwd',
            '.gitignore',
            '.gitmodules',
            '.gitattributes',
            '.DS_Store',
            '.npmrc',
            '.yarnrc',
            '.bashrc',
            '.bash_history',
            '.ssh/id_rsa',
            '.ssh/authorized_keys',
            '.htpasswd',
            'web.config',
            'composer.json',
            'composer.lock',
            'package.json',
            'phpunit.xml',
            '.env',
            '.env.local',
            '.env.production',
            '.env.backup',
            '.env.testing',
            '.env.example',
        ];

        foreach ($invalidIds as $invalidId) {
            $cacheKey = str_replace('*', $invalidId, config('custom.cache.user.pattern.id'));

            /**
             * Requesting as Guest
             */
            $this->getJson(route('api.v1.user.posts', ['user' => $invalidId]))
                ->assertNotFound();

            $this->assertFalse(Cache::has($cacheKey));

            /**
             * Requesting as Authenticate userd user
             */
            $this->actingAs($this->otherUser, 'web')
                ->getJson(route('api.v1.user.posts', ['user' => $invalidId]))
                ->assertNotFound();

            $this->assertFalse(Cache::has($cacheKey));
        }
    }

    /**
     * Note: Time travel will not work if CACHE_STORE has value 'redis'.
     */
    public function test_user_posts_will_reinitiate_user_cache_after_pass_cache_ttl_duration(): void
    {
        config(['cache.default' => 'array']);

        $this->assertFalse(Cache::has($this->userCacheKey));

        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->userCacheKey));

        $this->travel(config('custom.cache.user.ttl_duration'))->seconds();

        $this->assertFalse(Cache::has($this->userCacheKey));

        // Guest (Or different guest) access the user's profile again
        $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->userCacheKey));

        // We will remote the cache (To test with authenticated user below)
        Cache::forget($this->userCacheKey);

        $this->assertFalse(Cache::has($this->userCacheKey));

        /**
         * Requesting as Authenticate userd user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->userCacheKey));

        $this->travel(config('custom.cache.user.ttl_duration'))->seconds();

        $this->assertFalse(Cache::has($this->userCacheKey));

        // User revisit user's profile again
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->userCacheKey));
    }

    public function test_user_posts_will_return_response_contains_expected_fields(): void
    {
        // $post belong to $this->user
        Post::factory()->has(PostStat::factory(), 'stats')->create(['user_id' => $this->user->id]);

        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('has_more')
                    ->has('cursor')
                    ->has('items', 1)
                        ->has('items.0', function (AssertableJson $json) {
                            $json->has('uuid')
                                ->has('body')
                                ->has('gallery') // See \App\Http\Resources\v1\PostResource.php
                                    ->whereType('gallery', 'array')
                                    ->has('gallery.0.type')
                                    ->has('gallery.0.mime_type')
                                    ->has('gallery.0.asset_url')
                                ->has('created_at')->whereType('created_at', 'integer') // Unix timestamp (integer-based)
                                ->has('comments_count')
                                ->has('likes_count')
                                ->has('views_count')
                                ->etc();
                        })
                    ->etc();
            });

        /**
         * Requesting as Authenticate user user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('has_more')
                    ->has('cursor')
                    ->has('items', 1)
                        ->has('items.0', function (AssertableJson $json) {
                            $json->has('uuid')
                                ->has('body')
                                ->has('gallery') // See \App\Http\Resources\v1\PostResource.php
                                    ->whereType('gallery', 'array')
                                    ->has('gallery.0.type')
                                    ->has('gallery.0.mime_type')
                                    ->has('gallery.0.asset_url')
                                ->has('created_at')->whereType('created_at', 'integer') // Unix timestamp (integer-based)
                                ->has('comments_count')
                                ->has('likes_count')
                                ->has('views_count')
                                ->has('is_liked')
                                ->etc();
                        })
                    ->etc();
            });
    }

    public function test_user_posts_will_return_response_with_is_liked_set_to_false_if_post_not_liked(): void
    {
        // $post belong to $this->user
        Post::factory()->has(PostStat::factory(), 'stats')->create(['user_id' => $this->user->id]);

        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('items', 1)
                        ->has('items.0.is_liked')->where('items.0.is_liked', false)
                    ->etc();
            });
    }

    public function test_user_posts_will_return_response_with_is_liked_set_to_true_if_post_liked(): void
    {
        // $post belong to $this->user
        $post = Post::factory()->has(PostStat::factory(), 'stats')->create(['user_id' => $this->user->id]);

        $post->likes()->attach($this->otherUser->id);

        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('items', 1)
                        ->has('items.0.is_liked')->where('items.0.is_liked', true)
                    ->etc();
            });
    }

    public function test_user_posts_will_return_response_with_likes_count_set_to_1_as_fallback_if_post_liked(): void
    {
        // $post belong to $this->user
        $post = Post::factory()->has(PostStat::factory(), 'stats')->create(['user_id' => $this->user->id]);

        $post->likes()->attach($this->otherUser->id);

        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('items', 1)
                        ->has('items.0.likes_count')->where('items.0.likes_count', 1)
                    ->etc();
            });
    }

    public function test_user_posts_will_return_response_with_no_is_liked_if_request_sent_by_guest(): void
    {
        // $post belong to $this->user
        Post::factory()->has(PostStat::factory(), 'stats')->create(['user_id' => $this->user->id]);

        $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('items', 1)
                        ->missing('items.0.is_liked')
                    ->etc();
            });
    }

    public function test_user_posts_will_store_non_exists_user_id_to_cache_with_value_as_false(): void
    {
        $nonExistsUserId = 9999999999;

        $cacheKey = str_replace('*', $nonExistsUserId, config('custom.cache.user.pattern.id'));

        $this->assertFalse(Cache::has($cacheKey));

        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.posts', ['user' => $nonExistsUserId]))
            ->assertNotFound();

        $this->assertTrue(Cache::has($cacheKey));

        $this->assertSame(false, Cache::get($cacheKey, null));

        /**
         * Remove the cache
         */
        Cache::forget($cacheKey);

        $this->assertFalse(Cache::has($cacheKey));

        /**
         * Requesting as Authenticate user user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.posts', ['user' => $nonExistsUserId]))
            ->assertNotFound();

        $this->assertTrue(Cache::has($cacheKey));

        $this->assertSame(false, Cache::get($cacheKey, null));
    }

    public function test_user_posts_will_use_comments_count_cache_if_cache_exists(): void
    {
        $commentsCount = 50;

        // $post belong to $this->user
        $post = Post::factory()->has(PostStat::factory(), 'stats')->create(['user_id' => $this->user->id]);

        $postCommentsCountCacheKey = str_replace('*', $post->id, config('custom.cache.post_stat.pattern.comments_count'));

        Cache::put($postCommentsCountCacheKey, $commentsCount, now()->addSeconds(10));

        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($commentsCount) {
                $json->has('items', 1)
                        ->where('items.0.comments_count', $commentsCount)
                    ->etc();
            });

        /**
         * Requesting as Authenticate user user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($commentsCount) {
                $json->has('items', 1)
                        ->where('items.0.comments_count', $commentsCount)
                    ->etc();
            });
    }

    public function test_user_posts_will_use_likes_count_cache_if_cache_exists(): void
    {
        $likesCount = 1000;

        // $post belong to $this->user
        $post = Post::factory()->has(PostStat::factory(), 'stats')->create(['user_id' => $this->user->id]);

        $postLikesCountCacheKey = str_replace('*', $post->id, config('custom.cache.post_stat.pattern.likes_count'));

        Cache::put($postLikesCountCacheKey, $likesCount, now()->addSeconds(10));

        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($likesCount) {
                $json->has('items', 1)
                        ->where('items.0.likes_count', $likesCount)
                    ->etc();
            });

        /**
         * Requesting as Authenticate user user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($likesCount) {
                $json->has('items', 1)
                        ->where('items.0.likes_count', $likesCount)
                    ->etc();
            });
    }

    public function test_user_posts_will_use_views_count_cache_if_cache_exists(): void
    {
        $viewsCount = 10000;

        // $post belong to $this->user
        $post = Post::factory()->has(PostStat::factory(), 'stats')->create(['user_id' => $this->user->id]);

        $postViewsCountCacheKey = str_replace('*', $post->id, config('custom.cache.post_stat.pattern.views_count'));

        Cache::put($postViewsCountCacheKey, $viewsCount, now()->addSeconds(10));

        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($viewsCount) {
                $json->has('items', 1)
                        ->where('items.0.views_count', $viewsCount)
                    ->etc();
            });

        /**
         * Requesting as Authenticate user user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.posts', ['user' => $this->user->id]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($viewsCount) {
                $json->has('items', 1)
                        ->where('items.0.views_count', $viewsCount)
                    ->etc();
            });
    }
}
