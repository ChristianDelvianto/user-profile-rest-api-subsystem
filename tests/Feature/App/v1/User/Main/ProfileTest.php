<?php

namespace Tests\Feature\App\v1\User\Main;

use App\Models\User;
use App\Models\UserStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\Fluent\AssertableJson;
use Override;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected User $otherUser;
    protected User $user;
    protected string $userCacheKey;
    protected string $userUsernameCacheKey;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders(['Accept' => 'application/json', 'Origin' => config('app.url')]);

        $this->withoutMiddleware(ThrottleRequestsWithRedis::class);

        $this->otherUser = User::factory()->has(UserStat::factory(), 'stats')->create();
        $this->user = User::factory()->has(UserStat::factory(), 'stats')->create();

        $this->userCacheKey = str_replace('*', $this->user->id, config('custom.cache.user.pattern.id'));
        $this->userUsernameCacheKey = str_replace('*', $this->user->username, config('custom.cache.user.pattern.username'));
    }

    public function test_user_profile_can_be_fetch_successfully(): void
    {
        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();

        /**
         * Requesting as Authenticate userd user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();
    }

    public function test_user_profile_can_be_fetch_successfully_using_case_insensitive_username(): void
    {
        $differentUsername = strtoupper($this->user->username);

        $this->assertFalse($this->user->username === $differentUsername);

        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.profile', ['user' => $differentUsername]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('profile', function (AssertableJson $json) {
                        // Ensures same user
                        $json->where('id', $this->user->id)
                            ->etc();
                    })
                    ->etc();
            });

        /**
         * Requesting as Authenticate userd user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $differentUsername]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('profile', function (AssertableJson $json) {
                        // Ensures same user
                        $json->where('id', $this->user->id)
                            ->etc();
                    })
                    ->etc();
            });
    }

    public function test_user_profile_route_exists(): void
    {
        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();

        /**
         * Requesting as Authenticate userd user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();
    }

    public function test_user_profile_throws_404_error_if_user_not_found(): void
    {
        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.profile', ['user' => 'no_user']))
            ->assertNotFound();

        /**
         * Requesting as Authenticate userd user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => 'no_user']))
            ->assertNotFound();
    }

    public function test_user_profile_throws_429_error_if_request_being_sent_more_than_throttle_max_attempts(): void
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
                        ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
                        ->assertOk();
                } else {
                    $this->withServerVariables(['REMOTE_ADDR' => $guestIp])
                        ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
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
                        ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
                        ->assertOk();
                } else {
                    $this->withServerVariables(['REMOTE_ADDR' => $authenticatedUserIp])
                        ->actingAs($this->otherUser, 'web')
                        ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
                        ->assertTooManyRequests();
                }
            }

            // Now, let's try with different user, we will create different new user first
            $user = User::factory()->has(UserStat::factory(), 'stats')->create();

            /**
             * Requesting as Guest
             */
            $this->withServerVariables(['REMOTE_ADDR' => $guestIp])
                ->getJson(route('api.v1.user.profile', ['user' => $user->username]))
                ->assertOk();

            /**
             * Requesting as Authenticate userd user (Different user)
             */
            $this->withServerVariables(['REMOTE_ADDR' => $authenticatedUserIp])
                ->actingAs($this->otherUser, 'web')
                ->getJson(route('api.v1.user.profile', ['user' => $user->username]))
                ->assertOk();

            /**
             * Let's try again visiting the first user where we got 429 error,
             * see if the throttle still locking the user out
             */

            /**
             * Requesting as Guest
             */
            $this->withServerVariables(['REMOTE_ADDR' => $guestIp])
                ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
                ->assertTooManyRequests();

            /**
             * Requesting as Authenticate userd user (Different user)
             */
            $this->withServerVariables(['REMOTE_ADDR' => $authenticatedUserIp])
                ->actingAs($this->otherUser, 'web')
                ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
                ->assertTooManyRequests();
        } finally {
            Redis::flushAll(); // Clear the throttles
        }
    }

    /**
     * The goal is to test getUserById() function in \App\Cache\UserCache.php
     */
    public function test_user_profile_throws_500_error_if_user_cache_could_not_be_obtained(): void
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
            $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
                ->assertServerError();
        } finally {
            $lock->release();
        }

        try {
            $this->assertTrue($lock->get());

            /**
             * Requesting as Authenticate userd user (Different user)
             */
            $this->actingAs($this->otherUser, 'web')
                ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
                ->assertServerError();
        } finally {
            $lock->release();
        }
    }

    public function test_user_profile_throws_500_error_if_user_stat_not_found(): void
    {
        // Delete the user stats, so we can simulate the scenario where user stat not found
        $this->user->stats()->delete();

        $this->assertDatabaseMissing(UserStat::class, ['user_id' => $this->user->id]);

        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertServerError();

        /**
         * Requesting as Authenticate userd user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertServerError();
    }

    /**
     * The goal is to test getUserIdByUsername() function in \App\Cache\UserCache.php
     */
    public function test_user_profile_throws_500_error_if_username_cache_could_not_be_obtained(): void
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
        $lock = Cache::lock(name: "lock:{$this->userUsernameCacheKey}", seconds: 120);

        try {
            $this->assertTrue($lock->get());

            /**
             * Requesting as Guest
             */
            $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
                ->assertServerError();
        } finally {
            $lock->release();
        }

        try {
            $this->assertTrue($lock->get());

            /**
             * Requesting as Authenticate userd user (Different user)
             */
            $this->actingAs($this->otherUser, 'web')
                ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
                ->assertServerError();
        } finally {
            $lock->release();
        }
    }

    /**
     * Note: Time travel will not work if CACHE_STORE has value 'redis'.
     */
    public function test_user_profile_will_reinitiate_user_cache_after_pass_cache_ttl_duration(): void
    {
        config(['cache.default' => 'array']);

        $this->assertFalse(Cache::has($this->userCacheKey));

        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->userCacheKey));

        $this->travel(config('custom.cache.user.ttl_duration'))->seconds();

        $this->assertFalse(Cache::has($this->userCacheKey));

        // Guest (Or different guest) access the user's profile again
        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->userCacheKey));

        // We will remote the cache (To test with authenticated user below)
        Cache::forget($this->userCacheKey);

        $this->assertFalse(Cache::has($this->userCacheKey));

        /**
         * Requesting as Authenticate userd user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->userCacheKey));

        $this->travel(config('custom.cache.user.ttl_duration'))->seconds();

        $this->assertFalse(Cache::has($this->userCacheKey));

        // User revisit user's profile again
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->userCacheKey));
    }

    /**
     * Note: Time travel will not work if CACHE_STORE has value 'redis'.
     */
    public function test_user_profile_will_reinitiate_username_cache_after_pass_cache_ttl_duration(): void
    {
        config(['cache.default' => 'array']);

        $this->assertFalse(Cache::has($this->userUsernameCacheKey));

        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->userUsernameCacheKey));

        $this->travel(config('custom.cache.user.ttl_duration'))->seconds();

        $this->assertFalse(Cache::has($this->userUsernameCacheKey));

        // Guest (Different guest) access the user's profile again
        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->userUsernameCacheKey));

        // We will remote the cache (To test with authenticated user below)
        Cache::forget($this->userUsernameCacheKey);

        $this->assertFalse(Cache::has($this->userUsernameCacheKey));

        /**
         * Requesting as Authenticate userd user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->userUsernameCacheKey));

        $this->travel(config('custom.cache.user.ttl_duration'))->seconds();

        $this->assertFalse(Cache::has($this->userUsernameCacheKey));

        // User revisit user's profile again
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->userUsernameCacheKey));
    }

    public function test_user_profile_will_return_response_contains_expected_fields(): void
    {
        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('followers_count')->where('followers_count', 0)
                    ->has('following_count')->where('following_count', 0)
                    ->has('is_followed')->where('is_followed', false)
                    ->has('profile', function (AssertableJson $json) {
                        $json->has('id')
                            ->has('username')
                            ->has('name')
                            ->has('about')
                            ->etc();
                    })
                    ->etc();
            });

        /**
         * Requesting as Authenticate userd user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('followers_count')->where('followers_count', 0)
                    ->has('following_count')->where('following_count', 0)
                    ->has('is_followed')->where('is_followed', false)
                    ->has('profile', function (AssertableJson $json) {
                        $json->has('id')
                            ->has('username')
                            ->has('name')
                            ->has('about')
                            ->etc();
                    })
                    ->etc();
            });
    }

    public function test_user_profile_will_return_response_with_followers_count_set_to_1_as_fallback_if_user_followed(): void
    {
        $this->user->followers()->attach($this->otherUser->id);

        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertJson(function (AssertableJson $json) {
                $json->has('followers_count')->where('followers_count', 1)
                    ->etc();
            });
    }

    public function test_user_profile_will_return_response_with_is_followed_set_to_true_if_user_followed(): void
    {
        $this->user->followers()->attach($this->otherUser->id);

        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('is_followed')->where('is_followed', true)
                    ->etc();
            });
    }

    public function test_user_profile_will_return_response_with_is_followed_set_to_false_for_guest(): void
    {
        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('is_followed')->where('is_followed', false)
                    ->etc();
            });
    }

    public function test_user_profile_will_use_followers_count_cache_if_cache_exists(): void
    {
        $followersCount = 30;

        $userFollowersCountCacheKey = str_replace('*', $this->user->id, config('custom.cache.user_stat.pattern.followers_count'));

        Cache::put($userFollowersCountCacheKey, $followersCount, now()->addSeconds(10));

        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($followersCount) {
                $json->has('followers_count')->where('followers_count', $followersCount)
                    ->etc();
            });

        /**
         * Requesting as Authenticate userd user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($followersCount) {
                $json->has('followers_count')->where('followers_count', $followersCount)
                    ->etc();
            });
    }

    public function test_user_profile_will_use_following_count_cache_if_cache_exists(): void
    {
        $followingCount = 50;

        $userFollowingCountCacheKey = str_replace('*', $this->user->id, config('custom.cache.user_stat.pattern.following_count'));

        Cache::put($userFollowingCountCacheKey, $followingCount, now()->addSeconds(10));

        /**
         * Requesting as Guest
         */
        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($followingCount) {
                $json->has('following_count')->where('following_count', $followingCount)
                    ->etc();
            });

        /**
         * Requesting as Authenticate userd user (Different user)
         */
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($followingCount) {
                $json->has('following_count')->where('following_count', $followingCount)
                    ->etc();
            });
    }
}
