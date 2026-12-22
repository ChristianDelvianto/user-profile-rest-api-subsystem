<?php

namespace Tests\Feature\HttpTest\v1\User;

use App\Models\User;
use App\Models\UserStat;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Client\Batch;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Override;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * (Note for local test)
 * 
 * Before test, make sure:
 * 1. Run php artisan migrate:fresh
 * 2. Run php artisan optimize:clear & php artisan optimize
 * 3. Clear all keys in Redis
 * 4. Value for QUEUE_CONNECTION in phpunit.xml must use "redis"
 * 5. Value for CACHE_STORE in phpunit.xml must use "redis"
 * 6. Run the test
 */
class FollowTest extends TestCase
{
    use WithFaker;

    protected string $baseUrl;
    protected array $requestHeaders;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequestsWithRedis::class);

        $this->baseUrl = config('app.url');
        $this->requestHeaders = [
            'Accept' => 'application/json',
            'Origin' => $this->baseUrl,
            'Referer' => "{$this->baseUrl}/"
        ];
    }

    /**
     * A user tries to follow another user concurrently
     */
    public function test_follow_must_ensure_follower_uniqueness(): void
    {
        $concurrencyCount = 5;

        $user = User::factory()->has(UserStat::factory(), 'stats')->create();

        $follower = User::factory()->has(UserStat::factory(), 'stats')->create();

        $cookieJar = new CookieJar();

        // Initialize Sanctum CSRF protection
        Http::withOptions(['cookies' => $cookieJar])
            ->withHeaders($this->requestHeaders)
            ->get("{$this->baseUrl}/sanctum/csrf-cookie")
            ->throw();

        $csrfCookie = $cookieJar->getCookieByName('XSRF-TOKEN');

        $this->assertNotNull($csrfCookie);

        // Log in as $follower
        $response = Http::withOptions(['cookies' => $cookieJar])
                    ->withHeaders([
                        ...$this->requestHeaders,
                        'X-XSRF-TOKEN' => urldecode($csrfCookie->getValue())
                    ])
                    ->post("{$this->baseUrl}/api/v1/auth/login", [
                        'email' => $follower->email,
                        'password' => 'password'
                    ])
                    ->throw();

        $this->assertEquals(200, $response->status(), "Login failed as user ID: {$follower->id}");

        // This line is mandatory, otherwise the test will throw 419 error
        $csrfCookie = $cookieJar->getCookieByName('XSRF-TOKEN');

        $this->assertNotNull($csrfCookie);

        // Perform http requests
        Http::batch(function (Batch $batch) use ($concurrencyCount, $cookieJar, $csrfCookie, $user) {
            for ($index = 0; $index < $concurrencyCount; $index++) {
                $batch->as(($index + 1))
                    ->withOptions(['cookies' => $cookieJar])
                    ->withHeaders([
                        ...$this->requestHeaders,
                        'X-XSRF-TOKEN' => urldecode($csrfCookie->getValue())
                    ])
                    ->post("{$this->baseUrl}/api/v1/user/{$user->id}/follow");
            }
        })
        ->concurrency($concurrencyCount)
        ->send();

        $worker = new Process([
                    PHP_BINARY,
                    base_path('artisan'),
                    'queue:work',
                    '--queue=high,default',
                    '--stop-when-empty',
                    '--sleep=0',
                    '--memory=1024',
                    '--quiet',
                    '-v'
                ], base_path());

        $worker->setTimeout(null);
        $worker->run();

        // Ensures $worker end successfully
        $this->assertSame(0, $worker->getExitCode(), $worker->getErrorOutput());

        // Ensures only 1 follower, no duplicate records
        $this->assertSame(1, $user->followers()->count());

        // Ensure $user only have one notification
        $this->assertSame(1, $user->notifications()->count());
    }

    /**
     * Example real-life scenario: multiple users follow the same user concurrently.
     */
    public function test_follow_from_10000_users_concurrently(): void
    {
        $usersCount = 10000; // Adjust this if we want to test more / less concurency
        $usersSessions = []; // Store sessions of authenticated users

        $user = User::factory()->has(UserStat::factory(), 'stats')->create();

        $followers = collect([]);

        for ($index = 0; $index < $usersCount; $index++ ) {
            $username = 'test_' . ($index + 1);

            $follower = User::factory()
                        ->has(UserStat::factory(), 'stats')
                        ->create([ // To prevent unique constraint exception
                            'username' => $username,
                            'email' => $username . '@example.com'
                        ]);

            $followers->push($follower);

            $cookieJar = new CookieJar();

            // Initialize Sanctum CSRF protection
            Http::withOptions(['cookies' => $cookieJar])
                ->withHeaders($this->requestHeaders)
                ->get("{$this->baseUrl}/sanctum/csrf-cookie")
                ->throw();

            $csrfCookie = $cookieJar->getCookieByName('XSRF-TOKEN');

            $this->assertNotNull($csrfCookie);

            // Log in using each follower's own session.
            $response = Http::withOptions(['cookies' => $cookieJar])
                        ->withHeaders([
                            ...$this->requestHeaders,
                            'X-XSRF-TOKEN' => urldecode($csrfCookie->getValue())
                        ])
                        ->post("{$this->baseUrl}/api/v1/auth/login", [
                            'email' => $follower->email,
                            'password' => 'password'
                        ])
                        ->throw();

            $this->assertEquals(200, $response->status(), 'Login failed for user ID: ' . $follower->id);

            $csrfCookie = $cookieJar->getCookieByName('XSRF-TOKEN');

            $this->assertNotNull($csrfCookie);

            // Stores each $follower cookie and csrf_token for later use
            $usersSessions[$follower->id] = [
                'cookies' => $cookieJar,
                'csrf_token' => urldecode($csrfCookie->getValue()),
            ];
        }

        // Ensures all users are authenticated
        $this->assertEquals($usersCount, count($usersSessions), 'Failed to authenticate all users');

        // Perform http requests
        Http::batch(function (Batch $batch) use ($followers, $user, $usersSessions) {
            $followers->map(function (User $follower) use ($batch, $user, $usersSessions) {
                $batch->as($follower->id)
                    ->withOptions([
                        'cookies' => $usersSessions[$follower->id]['cookies']
                    ])
                    ->withHeaders([
                        ...$this->requestHeaders,
                        'X-XSRF-TOKEN' => $usersSessions[$follower->id]['csrf_token']
                    ])
                    ->post("{$this->baseUrl}/api/v1/user/{$user->id}/follow");
            })->all();
        })
        ->concurrency($usersCount)
        ->send(); // Fire !!!

        // Run queue worker
        $worker = new Process([
                    PHP_BINARY,
                    base_path('artisan'),
                    'queue:work',
                    '--queue=high,default',
                    '--stop-when-empty',
                    '--sleep=0',
                    '--memory=1024',
                    '--quiet',
                    '-v'
                ], base_path());

        $worker->setTimeout(null);
        $worker->run();

        // Ensures $worker end successfully
        $this->assertSame(0, $worker->getExitCode(), $worker->getErrorOutput());

        // Ensures $user followers count equal with $usersCount
        $this->assertSame($usersCount, $user->followers()->count());

        // Ensures $user followers_count cache value equal with $usersCount
        $this->assertSame(
            $usersCount,
            (int) Cache::get(str_replace('*', $user->id, config('custom.cache.user_stat.pattern.followers_count')), 0)
        );

        // Ensures $user notifications_count cache value equal with $usersCount
        $this->assertSame(
            $usersCount,
            (int) Cache::get(str_replace('*', $user->id, config('custom.cache.user_stat.pattern.notifications_count')), 0)
        );

        // Ensure $user only have one notification
        $this->assertSame(1, $user->notifications()->count());

        // Run the cron
        $this->artisan('user_stat:sync-notifications-count-value')
            ->assertExitCode(0);

        $this->artisan('user_stat:sync-followers-count-value')
            ->assertExitCode(0);

        // Ensures $user followers_count cache removed
        $this->assertFalse(Cache::has(str_replace('*', $user->id, config('custom.cache.user_stat.pattern.followers_count'))));

        // Ensures $user notifications_count cache removed
        $this->assertFalse(Cache::has(str_replace('*', $user->id, config('custom.cache.user_stat.pattern.notifications_count'))));

        $this->assertDatabaseHas(UserStat::class, [
            'user_id' => $user->id,
            'followers_count' => $usersCount,
            'notifications_count' => $usersCount
        ]);
    }
}
