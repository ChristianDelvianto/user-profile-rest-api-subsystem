<?php

namespace Tests\Feature\App\Web\Assets;

use App\Enums\PostDisk;
use App\Models\Post;
use App\Models\User;
use App\Models\UserStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Override;
use Tests\TestCase;

class PostImageGalleryTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected Post $post;
    protected string $postCacheKey;
    protected User $user;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        Storage::fake(PostDisk::Local->value);

        $this->user = User::factory()->has(UserStat::factory(), 'stats')->create();
        $this->post = Post::factory()->onlyHasImageGallery(count: 1)->create(['user_id' => $this->user->id]);

        $this->postCacheKey = str_replace('*', $this->post->uuid, config('custom.cache.post.pattern'));

        $fakeImage = UploadedFile::fake()
                    ->image(
                        name: $this->post->gallery[0]['file_name'],
                        width: $this->post->gallery[0]['width_dimension'],
                        height: $this->post->gallery[0]['height_dimension']
                    );

        // Create directory
        Storage::disk(PostDisk::Local->value)->makeDirectory("posts/{$this->post->uuid}");

        // Save $fakeImage
        Storage::disk(PostDisk::Local->value)
                ->putFileAs(
                    path: "posts/{$this->post->uuid}",
                    file: $fakeImage,
                    name: $this->post->gallery[0]['file_name']
                );
    }

    public function test_can_fetch_image_gallery_successfully(): void
    {
        $this->get(route('assets.post.image', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertOk()
            ->assertHeaderContains('Content-Disposition', "inline; filename=\"{$this->post->gallery[0]['file_name']}\"") // Verify that the browser should display the image inline
            ->assertHeaderContains('Content-Type', $this->post->gallery[0]['mime_type']);
    }

    public function test_can_fetch_image_gallery_successfully_although_the_post_is_deleted(): void
    {
        // Soft delete the post
        $this->post->delete();

        $this->get(route('assets.post.image', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertOk();
    }

    public function test_image_gallery_route_exists(): void
    {
        $this->get(route('assets.post.image', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertOk();
    }

    public function test_image_gallery_throws_404_error_if_file_does_not_exists(): void
    {
        // Delete the file
        Storage::disk(PostDisk::Local->value)->delete("posts/{$this->post->uuid}/{$this->post->gallery[0]['file_name']}");

        $this->get(route('assets.post.image', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();
    }

    public function test_image_gallery_throws_404_error_if_filename_is_not_valid(): void
    {
        $filenames = [
            /**
             * Additional extension spoofing and executable file extensions
             * 
             * The risk: Attackers may bypass extension validation and potentially upload or access
             * executable files if the server or storage handler incorrectly interprets their extensions.
             */
            'photo.jpg.php5',
            'photo.jpg.php7',
            'photo.jpg.phtml',
            'photo.jpg.phar',
            'photo.jpg.shtml',
            'photo.jpg.inc',
            'photo.jpg.cgi',
            'photo.jpg.pl',
            'photo.jpg.asp',
            'photo.jpg.aspx',
            'photo.jpg.jsp',
            'photo.jpg.PHP',
            'photo.PHp',
            'photo.JpG.PHP',
            'photo..jpg',
            'photo...jpg',
            'photo.jpg..',
            'photo.jpg...',
            '.jpg',
            '.php',
            '.jpeg.php',
            'photo.jpg%00.php',

            /**
             * Mixed and nested path traversal
             * 
             * The risk: Attackers may bypass basic traversal filters and gain access to files
             * outside the intended storage directory, potentially exposing sensitive application data.
             */
            '..%5c..%5csecret.jpg',
            '..%2f..%5csecret.jpg',
            '..%5c..%2fsecret.jpg',
            '.%2e/secret.jpg',
            '.%2e%2fsecret.jpg',
            '%2e.%2fsecret.jpg',
            '%2e%2e%252fsecret.jpg',
            '%252e%252e%255csecret.jpg',
            '%25252e%25252e%25252fsecret.jpg',
            '..%252f..%252fsecret.jpg',
            '.../secret.jpg',
            '....//secret.jpg',
            '...../secret.jpg',
            'images/../../../secret.jpg',
            'images\\..\\..\\secret.jpg',
            'images/%2e%2e/%2e%2e/secret.jpg',
            'images%2f..%2f..%2fsecret.jpg',
            'images%5c..%5c..%5csecret.jpg',

            /**
             * Windows drive-relative paths and special filesystem paths
             * 
             * The risk: Attackers may exploit Windows-specific path resolution, device paths,
             * or NTFS alternate data streams to access unintended filesystem resources.
             */
            'C:secret.jpg',
            'C:\\secret.jpg',
            'D:\\secret.jpg',
            'C:\\Users\\Public\\secret.jpg',
            '\\\\server\\share\\secret.jpg',
            '\\\\?\\C:\\Windows\\win.ini',
            '\\\\.\\PhysicalDrive0',
            'photo.jpg:secret',
            'photo.jpg::$DATA',
            'photo.jpg::$INDEX_ALLOCATION',
            'photo.jpg::$DATA.php',
            'photo.jpg ',
            'photo.jpg. ',
            'photo.jpg...',
            'CON',
            'PRN',
            'AUX',
            'CLOCK$',
            'COM1.jpg',
            'COM2.jpg',
            'COM9.jpg',
            'LPT1.jpg',
            'LPT2.jpg',
            'LPT9.jpg',

            /**
             * Additional absolute paths and filesystem wrappers
             * 
             * The risk: Attackers may attempt to access arbitrary local files or trigger unintended
             * filesystem operations if user-controlled filenames are passed directly to PHP filesystem functions or supported stream wrappers.
             */
            'file://localhost/etc/passwd',
            'file:///var/www/html/.env',
            'php://input',
            'php://memory',
            'php://temp',
            'php://filter/resource=/etc/passwd',
            'php://filter/read=convert.base64-encode/resource=/etc/passwd',
            'phar://uploads/archive.phar/secret.jpg',
            'zip://uploads/archive.zip#secret.jpg',
            'data://text/plain,secret',
            'ftp://127.0.0.1/secret.jpg',
            'glob:///etc/*',
            'expect://id',

            /**
             * Malformed and repeatedly encoded URL characters
             * 
             * The risk: Different decoding stages may interpret the same input differently,
             * allowing attackers to bypass validation filters and introduce traversal sequences
             * after the initial security checks have already passed.
             */
            '%',
            '%2',
            '%GG',
            '%2e',
            '%2f',
            '%5c',
            '%00',
            '%2500',
            '%252500',
            '%252e',
            '%252f',
            '%255c',
            '%252e%252e',
            '%252e%252e%252f',
            '%252e%252e%255c',
            '%25252e%25252e%25252f',
            '%2e%2e%2f%2e%2e%2fetc%2fpasswd',
            '%2e%2e%5c%2e%2e%5csecret.jpg',
            '%252e%252e%252f%252e%252e%252fsecret.jpg',

            /**
             * Additional hidden files and sensitive configuration files
             * 
             * The risk: Improper access restrictions may expose environment variables,
             * application credentials, source code, deployment configuration, and server logs.
             */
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
            '.env.local',
            '.env.production',
            '.env.backup',
            '.env.testing',
            '.env.example',
            'storage/logs/laravel.log',
            'bootstrap/cache/config.php',

            /**
             * Additional control characters and invisible characters
             * 
             * The risk: Control characters may cause inconsistent filename interpretation,
             * validation bypasses, or misleading log entries that make security monitoring harder.
             */
            "photo.jpg\v.php",
            "photo.jpg\f.php",
            "photo.jpg\x00.php",
            "photo.jpg\x08.php",
            "photo.jpg\x7F.php",
            "photo.jpg\u{200B}.php", // Zero-width space
            "photo.jpg\u{200C}.php", // Zero-width non-joiner
            "photo.jpg\u{200D}.php", // Zero-width joiner
            "photo.jpg\u{FEFF}.php", // Byte order mark
            "photo.jpg\u{202E}php", // Right-to-left override
            "photo.jpg\u{202D}php", // Left-to-right override
            "photo.jpg\u{2066}php", // Left-to-right isolate
            "photo.jpg\u{2067}php", // Right-to-left isolate

            /**
             * Additional Unicode separator and normalization attempts
             * 
             * The risk: Visually similar Unicode characters may be interpreted differently
             * by validation, normalization, or filesystem components, potentially bypassing
             * restrictions that only check standard ASCII separators and extensions.
             */
            'photo∕secret.jpg', // Division slash
            'photo⁄secret.jpg', // Fraction slash
            'photo⧸secret.jpg', // Big solidus
            'photo／secret.jpg', // Full-width solidus
            'photo＼secret.jpg', // Full-width reverse solidus
            'photo․jpg', // One dot leader
            'photo｡jpg', // Half-width ideographic full stop
            'photo。jpg', // Ideographic full stop
            'photo．jpg', // Full-width full stop
            'photo%EF%BC%8Ejpg', // URL-encoded full-width dot
            'photo%EF%BC%8Fsecret.jpg', // URL-encoded full-width slash

            /**
             * Special characters and command-style injection attempts
             * 
             * The risk: Improper handling may cause filename parsing issues, parameter manipulation,
             * or injection vulnerabilities when filenames are passed into SQL queries, shell commands,
             * or other interpreters without proper validation and escaping.
             */
            'photo;name.jpg',
            'photo&name.jpg',
            'photo$name.jpg',
            'photo!name.jpg',
            'photo#name.jpg',
            'photo?name.jpg',
            'photo=name.jpg',
            'photo+name.jpg',
            'photo`name.jpg',
            'photo(name).jpg',
            'photo[name].jpg',
            rawurlencode('photo{name}.jpg'), // Curly braces may be interpreted as Laravel route parameter placeholders during URL generation.
            '$(whoami).jpg',
            '`whoami`.jpg',
            ';cat /etc/passwd',
            '|cat /etc/passwd',
            'photo.jpg;php',
            'photo.jpg?file=../../.env',
        ];

        foreach ($filenames as $invalidFilename) {
            $this->get(route('assets.post.image', ['post' => $this->post->uuid, 'file_name' => $invalidFilename]))
                ->assertNotFound();
        }
    }

    /**
     * Note: Time travel will not work if CACHE_STORE has value 'redis'.
     */
    public function test_image_gallery_throws_404_error_if_post_deleted_and_request_time_pass_beyond_60_minutes(): void
    {
        config(['cache.default' => 'array']);

        $postGalleryAccessDurationAfterSoftDeleted = config('custom.post.gallery.access_duration_after_soft_deleted');

        $this->assertTrue($postGalleryAccessDurationAfterSoftDeleted > 0);

        // Soft delete the post
        $this->post->delete();

        // Travel X minutes
        $this->travel($postGalleryAccessDurationAfterSoftDeleted)->minutes();

        $this->get(route('assets.post.image', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();
    }

    public function test_image_gallery_throws_404_error_if_post_directory_does_not_exists(): void
    {
        // Delete the post directory
        Storage::disk(PostDisk::Local->value)->deleteDirectory("posts/{$this->post->uuid}");

        $this->get(route('assets.post.image', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();
    }

    public function test_image_gallery_throws_404_error_if_post_disk_value_is_not_local(): void
    {
        $this->post->update(['disk' => PostDisk::Supabase->value]);

        $this->get(route('assets.post.image', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();
    }

    public function test_image_gallery_throws_404_error_if_post_uuid_is_not_valid_uuid(): void
    {
        $invalidPostUuid = 'abcd';

        $this->get(route('assets.post.image', ['post' => $invalidPostUuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();
    }

    public function test_image_gallery_throws_500_error_if_post_cache_could_not_be_obtained(): void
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
        $lock = Cache::lock(name: "lock:{$this->postCacheKey}", seconds: 120);

        try {
            $this->assertTrue($lock->get());

            $this->get(route('assets.post.image', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
                ->assertServerError();
        } finally {
            $lock->release();
        }
    }

    public function test_image_gallery_will_not_store_post_to_cache_if_post_uuid_is_not_valid_uuid(): void
    {
        $invalidPostUuid = 'abcd';

        $this->get(route('assets.post.image', ['post' => $invalidPostUuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();

        $postCacheKey = str_replace('*', $invalidPostUuid, config('custom.cache.post.pattern'));

        $this->assertFalse(Cache::has($postCacheKey));
    }

    /**
     * Note: Time travel will not work if CACHE_STORE has value 'redis'.
     */
    public function test_image_gallery_will_reinitiate_post_cache_after_pass_cache_ttl_duration(): void
    {
        config(['cache.default' => 'array']);

        $this->get(route('assets.post.image', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertOk();

        // Ensures $this->post cache created
        $this->assertTrue(Cache::has($this->postCacheKey));

        $this->travel(config('custom.cache.post.ttl_duration'))->seconds();

        // Ensures $this->post cache removed
        $this->assertFalse(Cache::has($this->postCacheKey));

        $this->get(route('assets.post.image', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertOk();

        // Ensures $this->post cache re-created
        $this->assertTrue(Cache::has($this->postCacheKey));
    }

    public function test_image_gallery_will_store_non_exists_post_to_cache_with_value_as_false(): void
    {
        $invalidPostUuid = Str::uuid()->toString();

        $this->assertNotSame($this->post->uuid, $invalidPostUuid);

        $this->get(route('assets.post.image', ['post' => $invalidPostUuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();

        $postCacheKey = str_replace('*', $invalidPostUuid, config('custom.cache.post.pattern'));

        $this->assertTrue(Cache::has($postCacheKey));

        // The cache value is false
        $this->assertTrue(false === Cache::get($postCacheKey, null));
    }

    public function test_image_gallery_will_store_post_to_cache(): void
    {
        $this->assertFalse(Cache::has($this->postCacheKey));

        $this->get(route('assets.post.image', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->postCacheKey));
    }
}
