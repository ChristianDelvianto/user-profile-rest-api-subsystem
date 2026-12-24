<?php

namespace Tests\Feature\App\v1\User\Main;

use App\Models\User;
use App\Models\UserStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\Cache;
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

    public function test_user_profile_can_be_fetch_successfully(): void
    {
        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();
    }

    public function test_user_profile_can_be_fetch_successfully_using_case_insensitive_username(): void
    {
        $differentUsername = strtoupper($this->user->username);

        $this->assertFalse($this->user->username === $differentUsername);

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
    }

    public function test_user_profile_route_exists(): void
    {
        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk();
    }

    public function test_user_profile_throws_404_error_if_user_not_found(): void
    {
        $this->getJson(route('api.v1.user.profile', ['user' => 'no_user']))
            ->assertNotFound();
    }

    public function test_user_profile_throws_500_error_if_user_stats_not_found(): void
    {
        // Delete the user stats, so we can simulate the scenario where user stats not found
        $this->user->stats()->delete();

        $this->assertDatabaseMissing(UserStat::class, ['user_id' => $this->user->id]);

        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertServerError();
    }

    public function test_user_profile_will_return_response_contains_expected_fields(): void
    {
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
                            ->etc();
                    })
                    ->etc();
            });
    }

    public function test_user_profile_will_return_response_with_followers_count_set_to_1_as_fallback_if_user_followed(): void
    {
        $follower = User::factory()->has(UserStat::factory(), 'stats')->create();

        $this->user->followers()->attach($follower->id);

        $this->actingAs($follower, 'web')
            ->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertJson(function (AssertableJson $json) {
                $json->has('followers_count')->where('followers_count', 1)
                    ->etc();
            });
    }

    public function test_user_profile_will_return_response_with_is_followed_set_to_true_if_user_followed(): void
    {
        $follower = User::factory()->has(UserStat::factory(), 'stats')->create();

        $this->user->followers()->attach($follower->id);

        $this->actingAs($follower, 'web')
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

        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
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

        $this->getJson(route('api.v1.user.profile', ['user' => $this->user->username]))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) use ($followingCount) {
                $json->has('following_count')->where('following_count', $followingCount)
                    ->etc();
            });
    }
}
