<?php

namespace Tests\Feature\HttpTest\v1\Post;

use App\Models\Post;
use App\Models\PostStat;
use App\Models\User;
use App\Models\UserStat;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Client\Batch;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Override;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class LikeTest extends TestCase
{
    use DatabaseMigrations, WithFaker;

    protected string $baseUrl;
    protected array $requestHeaders;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'redis']);

        Cache::flush();

        $this->withoutMiddleware(ThrottleRequestsWithRedis::class);

        $this->baseUrl = config('app.url');
        $this->requestHeaders = [
            'Accept' => 'application/json',
            'Origin' => $this->baseUrl,
            'Referer' => "{$this->baseUrl}/"
        ];
    }

    /**
     * A user tries to like a post concurrently
     */
    public function test_like_must_ensure_user_uniqueness(): void
    {
        $concurrencyCount = 5;

        $postOwner = User::factory()->has(UserStat::factory(), 'stats')->create();
        $post = Post::factory()->has(PostStat::factory(), 'stats')->onlyHasImageGallery(count: 1)->create(['user_id' => $postOwner->id]);

        $user = User::factory()->has(UserStat::factory(), 'stats')->create();

        $cookieJar = new CookieJar();

        // Initialize Sanctum CSRF protection
        Http::withOptions(['cookies' => $cookieJar])
            ->withHeaders($this->requestHeaders)
            ->get("{$this->baseUrl}/sanctum/csrf-cookie")
            ->throw();

        $csrfCookie = $cookieJar->getCookieByName('XSRF-TOKEN');

        $this->assertNotNull($csrfCookie);

        // Log in as $user
        $response = Http::withOptions(['cookies' => $cookieJar])
                    ->withHeaders([
                        ...$this->requestHeaders,
                        'X-XSRF-TOKEN' => urldecode($csrfCookie->getValue())
                    ])
                    ->post("{$this->baseUrl}/api/v1/auth/login", [
                        'email' => $user->email,
                        'password' => 'password'
                    ])
                    ->throw();

        $this->assertEquals(200, $response->status(), "Login failed as \$user");

        // This line is mandatory, otherwise the test will throw 419 error
        $csrfCookie = $cookieJar->getCookieByName('XSRF-TOKEN');

        $this->assertNotNull($csrfCookie);

        // Perform http requests
        Http::batch(function (Batch $batch) use ($concurrencyCount, $cookieJar, $csrfCookie, $post, $user) {
            for ($index = 0; $index < $concurrencyCount; $index++) {
                $batch->as(($index + 1))
                    ->withOptions(['cookies' => $cookieJar])
                    ->withHeaders([
                        ...$this->requestHeaders,
                        'X-XSRF-TOKEN' => urldecode($csrfCookie->getValue())
                    ])
                    ->post("{$this->baseUrl}/api/v1/post/{$post->uuid}/like");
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

        // Ensures only 1 like, no duplicate records
        $this->assertSame(1, $post->likes()->count());

        // Ensures $postOwner only have one notification
        $this->assertSame(1, $postOwner->notifications()->count());
    }

    /**
     * Example real-life scenario: multiple users like the same post concurrently.
     */
    public function test_like_from_10000_users_concurrently(): void
    {
        $usersCount = 10000; // Adjust this if we want to test more / less concurency
        $usersSessions = []; // Store sessions of authenticated users

        $postOwner = User::factory()->has(UserStat::factory(), 'stats')->create();
        $postOwnerNotificationsCountCacheKey = str_replace('*', $postOwner->id, config('custom.cache.user_stat.pattern.notifications_count'));

        $post = Post::factory()->has(PostStat::factory(), 'stats')->onlyHasImageGallery(count: 1)->create(['user_id' => $postOwner->id]);
        $postLikesCountCacheKey = str_replace('*', $post->id, config('custom.cache.post_stat.pattern.likes_count'));

        $users = collect([]);

        for ($index = 0; $index < $usersCount; $index++ ) {
            $username = 'test_' . ($index + 1);

            $user = User::factory()
                        ->has(UserStat::factory(), 'stats')
                        ->create([ // To prevent unique constraint exception
                            'username' => $username,
                            'email' => $username . '@example.com'
                        ]);

            $users->push($user);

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
                            'email' => $user->email,
                            'password' => 'password'
                        ])
                        ->throw();

            $this->assertEquals(200, $response->status(), 'Login failed for user ID: ' . $user->id);

            $csrfCookie = $cookieJar->getCookieByName('XSRF-TOKEN');

            $this->assertNotNull($csrfCookie);

            // Stores each $user cookie and csrf_token for later use
            $usersSessions[$user->id] = [
                'cookies' => $cookieJar,
                'csrf_token' => urldecode($csrfCookie->getValue()),
            ];
        }

        // Ensures all users are authenticated
        $this->assertEquals($usersCount, count($usersSessions), 'Failed to authenticate all users');

        Http::batch(function (Batch $batch) use ($post, $users, $usersSessions) {
            $users->map(function (User $user) use ($batch, $post, $usersSessions) {
                $batch->as($user->id)
                    ->withOptions([
                        'cookies' => $usersSessions[$user->id]['cookies']
                    ])
                    ->withHeaders([
                        ...$this->requestHeaders,
                        'X-XSRF-TOKEN' => $usersSessions[$user->id]['csrf_token']
                    ])
                    ->post("{$this->baseUrl}/api/v1/post/{$post->uuid}/like");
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

        // Ensures $post likes count equal with $usersCount
        $this->assertSame($usersCount, $post->likes()->count());

        // Ensures $post likes_count cache value equal with $usersCount
        $this->assertSame($usersCount, (int) Cache::get($postLikesCountCacheKey, 0));

        // Ensures $postOwner notifications_count cache value equal with $usersCount
        $this->assertSame($usersCount, (int) Cache::get($postOwnerNotificationsCountCacheKey, 0));

        // Ensure $postOwner only have one notification
        $this->assertSame(1, $postOwner->notifications()->count());

        // Run cron to reconcile post_stat likes_count value
        $this->artisan('post_stat:sync-likes-count-value')
            ->assertExitCode(0);

        // Ensures $post likes_count cache removed
        $this->assertFalse(Cache::has($postLikesCountCacheKey));

        $this->assertDatabaseHas(PostStat::class, [
            'post_id' => $post->id,
            'likes_count' => $usersCount
        ]);

        // Run cron to reconcile user_stat notifications_count value
        $this->artisan('user_stat:sync-notifications-count-value')
            ->assertExitCode(0);

        // Ensures $postOwner notifications_count cache removed
        $this->assertFalse(Cache::has($postOwnerNotificationsCountCacheKey));

        $this->assertDatabaseHas(UserStat::class, [
            'user_id' => $postOwner->id,
            'notifications_count' => $usersCount
        ]);
    }
}
