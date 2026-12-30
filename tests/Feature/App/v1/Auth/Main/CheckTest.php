<?php

namespace Tests\Feature\App\v1\Auth\Main;

use App\Models\User;
use App\Models\UserStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Testing\Fluent\AssertableJson;
use Override;
use Tests\TestCase;

class CheckTest extends TestCase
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

    public function test_auth_check_route_exists(): void
    {
        $this->getJson(route('api.v1.auth.check'))
            ->assertUnauthorized();
    }

    public function test_auth_check_throws_401_error_if_request_sent_by_guest(): void
    {
        $this->getJson(route('api.v1.auth.check'))
            ->assertUnauthorized();
    }

    public function test_auth_check_profile_throws_429_error_if_request_being_sent_more_than_throttle_max_attempts(): void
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

        /**
         * The throttle is 'api.global' throttle
         */
        config(['custom.throttle.api.global.max_attempts' => $maxAttempts]);

        for ($index = 0; $index < $attempts; $index++) {
            if ($index < $maxAttempts) {
                $this->actingAs($this->user, 'web')
                    ->getJson(route('api.v1.auth.check'))
                    ->assertOk();
            } else {
                $this->actingAs($this->user, 'web')
                    ->getJson(route('api.v1.auth.check'))
                    ->assertTooManyRequests();
            }
        }
    }

    public function test_auth_check_will_return_response_contains_expected_fields(): void
    {
        $this->actingAs($this->user, 'web')
            ->getJson(route('api.v1.auth.check'))
            ->assertOk()
            ->assertJson(function (AssertableJson $json) {
                $json->has('is_verified')
                    ->has('profile')
                    ->etc();
            });
    }
}
