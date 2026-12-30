<?php

namespace Tests\Feature\App\v1\Accounts\Main;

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

    protected User $user;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders(['Accept' => 'application/json', 'Origin' => config('app.url')]);

        $this->withoutMiddleware(ThrottleRequestsWithRedis::class);

        $this->user = User::factory()->has(UserStat::factory(), 'stats')->create();
    }

    public function test_can_fetch_account_profile_successfully(): void
    {
        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.accounts.profile'))
            ->assertOk();
    }

    public function test_account_profile_route_exists(): void
    {
        $this->getJson(route('api.v1.accounts.profile'))
            ->assertUnauthorized();
    }

    public function test_account_profile_throws_401_error_if_request_sent_by_guest(): void
    {
        $this->getJson(route('api.v1.accounts.profile'))
            ->assertUnauthorized();
    }

    public function test_account_profile_throws_429_error_if_request_being_sent_more_than_throttle_max_attempts(): void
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
                    $this->actingAs($this->user, 'web')
                        ->getJson(route('api.v1.accounts.profile'))
                        ->assertOk();
                } else {
                    $this->actingAs($this->user, 'web')
                        ->getJson(route('api.v1.accounts.profile'))
                        ->assertTooManyRequests();
                }
            }
        } finally {
            Redis::flushAll(); // Clear throttle
        }
    }

    public function test_account_profile_throws_500_error_if_user_stat_record_not_found(): void
    {
        // Delete the user stats, so we can simulate the scenario where user stats not found
        $this->user->stats()->delete();

        $this->assertDatabaseMissing(UserStat::class, ['user_id' => $this->user->id]);

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.accounts.profile'))
            ->assertServerError();
    }

    public function test_account_profile_will_return_response_contains_expected_fields(): void
    {
        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.accounts.profile'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('followers_count')->where('followers_count', 0)
                    ->has('following_count')->where('following_count', 0)
                    ->has('profile', function (AssertableJson $json) {
                        $json->has('id')
                            ->has('username')
                            ->has('name')
                            ->etc();
                    })
                    ->etc();
            });
    }

    public function test_account_profile_will_use_followers_count_cache_if_cache_exists(): void
    {
        $followersCount = 30;

        $userFollowersCountCacheKey = str_replace('*', $this->user->id, config('custom.cache.user_stat.pattern.followers_count'));

        Cache::put($userFollowersCountCacheKey, $followersCount, now()->addSeconds(10));

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.accounts.profile'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($followersCount) {
                $json->has('followers_count')->where('followers_count', $followersCount)
                    ->etc();
            });
    }

    public function test_account_profile_will_use_following_count_cache_if_cache_exists(): void
    {
        $followingCount = 30;

        $userFollowingCountCacheKey = str_replace('*', $this->user->id, config('custom.cache.user_stat.pattern.following_count'));

        Cache::put($userFollowingCountCacheKey, $followingCount, now()->addSeconds(10));

        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.accounts.profile'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($followingCount) {
                $json->has('following_count')->where('following_count', $followingCount)
                    ->etc();
            });
    }
}
