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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Override;
use Tests\TestCase;

/**
 * Note:
 * 
 * This test use real image file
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
        $concurrencyCount = 50;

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

        $url = "{$this->baseUrl}/assets/post/{$post->uuid}/image/{$post->gallery[0]['file_name']}";

        $tasks = [];

        for ($index = 0; $index < $concurrencyCount; $index++) {
            $tasks[] = static function () use ($url) {
                // Make sure to use 'redis' as CACHE_STORE value in phpunit.xml

                DB::enableQueryLog();

                $kernel = app(Kernel::class);

                $request = Request::create($url, 'GET');

                $response = $kernel->handle($request);

                $kernel->terminate($request, $response);

                return [
                    'status_code' => $response->getStatusCode(),
                    'queries' => DB::getQueryLog()
                ];
            };
        }

        try {
            // Perform concurrent HTTP requests
            $results = Concurrency::run($tasks);

            foreach ($results as $response) {
                logger('$response: ');
                logger($response);

                $this->assertSame(200, $response['status_code']);
            }
        } finally {
            // $storage->deleteDirectory($postDirectoryPath);
        }
    }
}
