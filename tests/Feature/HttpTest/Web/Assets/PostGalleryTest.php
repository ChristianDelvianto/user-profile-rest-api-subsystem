<?php

namespace Tests\Feature\HttpTest\Web\Assets;

use App\Enums\PostDisk;
use App\Models\Post;
use App\Models\PostStat;
use App\Models\User;
use App\Models\UserStat;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Client\Batch;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Override;
use Tests\TestCase;

/**
 * Note:
 * 
 * - This test use real image/video file
 * - For local test, set APP_ENV value to "testing" (Without double quote)
 */
class PostGalleryTest extends TestCase
{
    use DatabaseMigrations, WithFaker;

    protected string $baseUrl;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->withoutMiddleware(ThrottleRequestsWithRedis::class);

        $this->baseUrl = config('app.url');
    }

    public function test_image_access_from_10000_concurrent_requests_will_only_query_post_model_once(): void
    {
        $concurrencyCount = 10000;

        $postOwner = User::factory()->has(UserStat::factory(), 'stats')->create();
        $post = Post::factory()->has(PostStat::factory(), 'stats')->onlyHasImageGallery(count: 1)->create(['user_id' => $postOwner->id]);
        $storage = Storage::disk(PostDisk::Local->value);

        $postDirectoryPath = "posts/{$post->uuid}";

        $storage->makeDirectory($postDirectoryPath);

        // Copy test image fixture to post's directory
        File::copy(
            path: 'tests/Fixtures/test_image.jpg',
            target: "storage/app/private/posts/{$post->uuid}/{$post->gallery[0]['file_name']}"
        );

        $postQueryCountCacheKey = "post:{$post->uuid}:query_count";

        $assetUrl = "{$this->baseUrl}/assets/post/{$post->uuid}/image/{$post->gallery[0]['file_name']}";

        try {
            // Initialize the cache (We set the duration for 1 hour; 60 * 60)
            Redis::setex($postQueryCountCacheKey, 60 * 60, 0);

            $this->assertEquals(1, Redis::exists($postQueryCountCacheKey));

            Http::batch(function (Batch $batch) use ($assetUrl, $concurrencyCount, $post, $postQueryCountCacheKey) {
                for ($index = 0; $index < $concurrencyCount; $index++) {
                    $batch->as(($index + 1))
                        ->withHeaders([
                            'X-Test-Run' => $post->uuid,
                            'X-Cache-Key' => $postQueryCountCacheKey
                        ])
                        ->get($assetUrl);
                }
            })
            ->concurrency($concurrencyCount)
            ->send();

            /**
             * See AppServiceProvider for more detail
             */
            $this->assertSame(1, (int) Redis::get($postQueryCountCacheKey));
        } finally {
            $storage->deleteDirectory($postDirectoryPath);

            Redis::del($postQueryCountCacheKey);
        }
    }

    public function test_video_access_from_10000_concurrent_requests_will_only_query_post_model_once(): void
    {
        $concurrencyCount = 10000;

        $postOwner = User::factory()->has(UserStat::factory(), 'stats')->create();
        $post = Post::factory()->has(PostStat::factory(), 'stats')->onlyHasVideoGallery(count: 1, extensions: ['mp4'])->create(['user_id' => $postOwner->id]);
        $storage = Storage::disk(PostDisk::Local->value);

        $postDirectoryPath = "posts/{$post->uuid}";

        $storage->makeDirectory($postDirectoryPath);

        // Copy test video fixture to post's directory
        File::copy(
            path: 'tests/Fixtures/test_video.mp4',
            target: "storage/app/private/posts/{$post->uuid}/{$post->gallery[0]['file_name']}"
        );

        $postQueryCountCacheKey = "post:{$post->uuid}:query_count";

        $assetUrl = "{$this->baseUrl}/assets/post/{$post->uuid}/video/{$post->gallery[0]['file_name']}";

        try {
            // Initialize the cache (We set the duration for 1 hour; 60 * 60)
            Redis::setex($postQueryCountCacheKey, 60 * 60, 0);

            $this->assertEquals(1, Redis::exists($postQueryCountCacheKey));

            Http::batch(function (Batch $batch) use ($assetUrl, $concurrencyCount, $post, $postQueryCountCacheKey) {
                for ($index = 0; $index < $concurrencyCount; $index++) {
                    $batch->as(($index + 1))
                        ->withHeaders([
                            'X-Test-Run' => $post->uuid,
                            'X-Cache-Key' => $postQueryCountCacheKey
                        ])
                        ->get($assetUrl);
                }
            })
            ->concurrency($concurrencyCount)
            ->send();

            /**
             * See AppServiceProvider for more detail
             */
            $this->assertSame(1, (int) Redis::get($postQueryCountCacheKey));
        } finally {
            $storage->deleteDirectory($postDirectoryPath);

            Redis::del($postQueryCountCacheKey);
        }
    }
}
