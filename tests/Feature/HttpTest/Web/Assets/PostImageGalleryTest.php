<?php

namespace Tests\Feature\HttpTest\Web\Assets;

use App\Enums\PostDisk;
use App\Models\Post;
use App\Models\PostStat;
use App\Models\User;
use App\Models\UserStat;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Client\Batch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Override;
use Tests\TestCase;

/**
 * Note:
 * 
 * - This test use real image file
 * - For local test, set APP_ENV value to "testing" (Without double quote)
 */
class PostImageGalleryTest extends TestCase
{
    use DatabaseMigrations, WithFaker;

    protected string $baseUrl;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->baseUrl = config('app.url');
    }

    public function test_image_access_only_query_post_model_one_time(): void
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
        $url = "{$this->baseUrl}/assets/post/{$post->uuid}/image/{$post->gallery[0]['file_name']}";

        /**
         * Approach #1
         */
        // $tasks = [];

        // for ($index = 0; $index < $concurrencyCount; $index++) {
        //     $tasks[] = static function () use ($post, $postQueryCountCacheKey, $url) {
        //         // Make sure to use 'redis' as CACHE_STORE value in phpunit.xml

        //         DB::enableQueryLog();

        //         $kernel = app(Kernel::class);

        //         $request = Request::create($url, 'GET');

        //         $response = $kernel->handle($request);

        //         $kernel->terminate($request, $response);

        //         return [
        //             'status_code' => $response->getStatusCode(),
        //             'queries' => DB::getQueryLog()
        //         ];
        //     };
        // }

        // $postQueryCount = 0;

        // try {
        //     // Perform concurrent HTTP requests
        //     $results = Concurrency::run($tasks);

        //     foreach ($results as $array) {
        //         $this->assertSame(200, $array['status_code']);

        //         if (count($array['queries']) > 0) {
        //             $postQueryCount += count($array['queries']);
        //         }
        //     }

        //     $this->assertSame(1, $postQueryCount);
        // } finally {
        //     $storage->deleteDirectory($postDirectoryPath);
        // }

        /**
         * Approach #2
         */
        try {
            // Initialize the cache
            Redis::set($postQueryCountCacheKey, 0);

            $this->assertEquals(1, Redis::exists($postQueryCountCacheKey));

            $responses = Http::batch(function (Batch $batch) use ($concurrencyCount, $post, $postQueryCountCacheKey, $url) {
                            for ($index = 0; $index < $concurrencyCount; $index++) {
                                $batch->as(($index + 1))
                                    ->withHeaders([
                                        'X-Test-Run' => $post->uuid,
                                        'X-Cache-Key' => $postQueryCountCacheKey
                                    ])
                                    ->get($url);
                            }
                        })
                        ->concurrency($concurrencyCount)
                        ->send();

            // Ensure that all expected requests produced a result.
            $this->assertCount($concurrencyCount, $responses);

            foreach ($responses as $response) {
                $this->assertSame(200, $response->status());
            }

            $this->assertSame(1, (int) Redis::get($postQueryCountCacheKey));
        } finally {
            $storage->deleteDirectory($postDirectoryPath);

            Redis::del($postQueryCountCacheKey);
        }
    }
}
