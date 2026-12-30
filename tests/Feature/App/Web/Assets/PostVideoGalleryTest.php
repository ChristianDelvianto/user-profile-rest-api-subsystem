<?php

namespace Tests\Feature\App\Web\Assets;

use App\Enums\PostDisk;
use App\Models\Post;
use App\Models\User;
use App\Models\UserStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Override;
use Tests\TestCase;

/**
 * Note:
 * 
 * This test use real video file
 */
class PostVideoGalleryTest extends TestCase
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

        $this->user = User::factory()->has(UserStat::factory(), 'stats')->create();
        $this->post = Post::factory()->onlyHasVideoGallery(count: 1, extensions: ['mp4'])->create(['user_id' => $this->user->id]);

        $this->postCacheKey = str_replace('*', $this->post->uuid, config('custom.cache.post.pattern'));

        // Create directory
        Storage::disk(PostDisk::Local->value)->makeDirectory("posts/{$this->post->uuid}");

        // Copy test video fixture to post directory
        File::copy(
            path: 'tests/Fixtures/test_video.mp4',
            target: "storage/app/private/posts/{$this->post->uuid}/{$this->post->gallery[0]['file_name']}"
        );
    }

    /**
     * A simple test to make sure that the test video file exists.
     */
    public function test_video_fixtures_exists(): void
    {
        $this->assertTrue(File::exists('tests/Fixtures/test_video.mp4'));

        // Ensures test video copied
        $this->assertTrue(File::exists("storage/app/private/posts/{$this->post->uuid}/{$this->post->gallery[0]['file_name']}"));
    }

    public function test_can_fetch_video_gallery_successfully(): void
    {
        $this->get(route('assets.post.video', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertOk()
            ->assertHeaderContains('Content-Disposition', "inline; filename=\"{$this->post->gallery[0]['file_name']}\"") // Verify that the browser should display the video inline
            ->assertHeaderContains('Content-Type', $this->post->gallery[0]['mime_type']);
    }

    public function test_can_fetch_video_gallery_successfully_although_the_post_is_deleted(): void
    {
        // Soft delete the post
        $this->post->delete();

        $this->get(route('assets.post.video', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertOk();
    }

    public function test_video_gallery_has_header_accept_ranges(): void
    {
        $this->get(route('assets.post.video', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertOk()
            ->assertHeaderContains('Accept-Ranges', 'bytes');
    }

    public function test_video_gallery_route_exists(): void
    {
        $this->get(route('assets.post.video', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertOk();
    }

    public function test_video_gallery_throws_404_error_if_file_does_not_exists(): void
    {
        // Delete the file
        Storage::disk(PostDisk::Local->value)->delete("posts/{$this->post->uuid}/{$this->post->gallery[0]['file_name']}");

        $this->get(route('assets.post.video', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();
    }

    public function test_video_gallery_throws_404_error_if_filename_is_not_valid(): void
    {
        $filenames = [
            /**
             * Unsupported video extensions and extension spoofing
             *
             * The risk: Attackers may bypass the video extension allowlist by using
             * multiple extensions, executable extensions, or unsupported video formats.
             */
            'video.avi.php',
            'video.mp4.php',
            'video.webm.php',
            'video.mp4.exe',
            'video.avi.phtml',
            'video.webm.phar',
            'video.mp4.php5',
            'video.mp4.php7',
            'video.mp4.cgi',
            'video.mp4.asp',
            'video.mp4.aspx',
            'video.mp4.jsp',
            'video.php.mp4',
            'video.exe.avi',
            'video.php.webm',
            'video.MP4',
            'video.AVI',
            'video.WebM',
            'video.Mp4.PHP',
            'video..mp4',
            'video...mp4',
            'video.mp4..',
            'video.mp4...',
            '.mp4',
            '.avi',
            '.webm',
            '.php',
            'video.',
            'video',
            'video.mkv',
            'video.mov',
            'video.m4v',
            'video.flv',
            'video.wmv',
            'video.mpeg',
            'video.mpg',
            'video.3gp',
            'video.ts',
            'video.m3u8',
            'video.m3u',
            'video.mpd',
            'video.ogv',
            'video.vob',
            'video.asf',
            'video.rm',
            'video.rmvb',
            'video.divx',
            'video.f4v',
            'video.mp4%00.php',

            /**
            * Mixed and nested path traversal
            *
            * The risk: Attackers may bypass basic traversal filters and gain access
            * to files outside the intended storage directory, potentially exposing
            * sensitive application data or other users' uploaded files.
            */
            '../secret.mp4',
            '..%5c..%5csecret.mp4',
            '..%2f..%5csecret.mp4',
            '..%5c..%2fsecret.mp4',
            '.%2e/secret.mp4',
            '.%2e%2fsecret.mp4',
            '%2e.%2fsecret.mp4',
            '%2e%2e%252fsecret.mp4',
            '%252e%252e%255csecret.mp4',
            '%25252e%25252e%25252fsecret.mp4',
            '..%252f..%252fsecret.mp4',
            '.../secret.mp4',
            '....//secret.mp4',
            '...../secret.mp4',
            'videos/../../../secret.mp4',
            'videos\\..\\..\\secret.mp4',
            'videos/%2e%2e/%2e%2e/secret.mp4',
            'videos%2f..%2f..%2fsecret.mp4',
            'videos%5c..%5c..%5csecret.mp4',
            '../../secret.avi',
            '../../../etc/passwd',
            '..\\secret.webm',
            '..\\..\\secret.webm',
            '..\\..\\..\\Windows\\win.ini',

            /**
            * Windows drive-relative paths and special filesystem paths
            *
            * The risk: Attackers may exploit Windows-specific path resolution,
            * device paths, or NTFS alternate data streams to access unintended
            * filesystem resources.
            */
            'C:secret.mp4',
            'C:\\secret.mp4',
            'D:\\secret.avi',
            'C:\\Users\\Public\\secret.webm',
            '\\\\server\\share\\secret.mp4',
            '\\\\?\\C:\\Windows\\win.ini',
            '\\\\.\\PhysicalDrive0',
            'video.mp4:secret',
            'video.mp4::$DATA',
            'video.mp4::$INDEX_ALLOCATION',
            'video.mp4::$DATA.php',
            'video.mp4 ',
            'video.mp4. ',
            'video.mp4...',
            'CON.mp4',
            'PRN.mp4',
            'AUX.mp4',
            'CLOCK$.mp4',
            'COM1.mp4',
            'COM2.mp4',
            'COM9.mp4',
            'LPT1.mp4',
            'LPT2.mp4',
            'LPT9.mp4',
            'NUL.mp4',

            /**
            * Additional absolute paths and filesystem wrappers
            *
            * The risk: Attackers may attempt to access arbitrary local files or trigger
            * unintended filesystem operations if user-controlled filenames are passed
            * directly to PHP filesystem functions or supported stream wrappers.
            */
            '/etc/passwd',
            '/var/www/.env',
            '/var/www/html/storage/app/private/secret.mp4',
            'file://localhost/etc/passwd',
            'file:///var/www/html/.env',
            'php://input',
            'php://memory',
            'php://temp',
            'php://filter/resource=/etc/passwd',
            'php://filter/read=convert.base64-encode/resource=/etc/passwd',
            'phar://uploads/archive.phar/secret.mp4',
            'zip://uploads/archive.zip#secret.mp4',
            'data://text/plain,secret',
            'ftp://127.0.0.1/secret.mp4',
            'glob:///etc/*',
            'expect://id',

            /**
            * Malformed and repeatedly encoded URL characters
            *
            * The risk: Different decoding stages may interpret the same input
            * differently, allowing attackers to bypass validation filters and
            * introduce traversal sequences after the initial security checks.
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
            '%2e%2e%5c%2e%2e%5csecret.mp4',
            '%252e%252e%252f%252e%252e%252fsecret.mp4',
            'video%2Emp4',
            'video%00.mp4',
            'video%2500.mp4',
            'video%252e%252e%252fsecret.mp4',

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
            '.env',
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
            "video.mp4\v.php",
            "video.mp4\f.php",
            "video.mp4\x00.php",
            "video.mp4\x08.php",
            "video.mp4\x7F.php",
            "video.mp4\u{200B}.php", // Zero-width space
            "video.mp4\u{200C}.php", // Zero-width non-joiner
            "video.mp4\u{200D}.php", // Zero-width joiner
            "video.mp4\u{FEFF}.php", // Byte order mark
            "video.mp4\u{202E}php", // Right-to-left override
            "video.mp4\u{202D}php", // Left-to-right override
            "video.mp4\u{2066}php", // Left-to-right isolate
            "video.mp4\u{2067}php", // Right-to-left isolate

            /**
            * Additional Unicode separator and normalization attempts
            *
            * The risk: Visually similar Unicode characters may be interpreted differently
            * by validation, normalization, or filesystem components, potentially bypassing
            * restrictions that only check standard ASCII separators and extensions.
            */
            'video∕secret.mp4', // Division slash
            'video⁄secret.mp4', // Fraction slash
            'video⧸secret.mp4', // Big solidus
            'video／secret.mp4', // Full-width solidus
            'video＼secret.mp4', // Full-width reverse solidus
            'video․mp4', // One dot leader
            'video｡mp4', // Half-width ideographic full stop
            'video。mp4', // Ideographic full stop
            'video．mp4', // Full-width full stop
            'video%EF%BC%8Emp4', // URL-encoded full-width dot
            'video%EF%BC%8Fsecret.mp4', // URL-encoded full-width slash

            /**
            * Special characters and command-style injection attempts
            *
            * The risk: Improper handling may cause filename parsing issues, parameter manipulation,
            * or injection vulnerabilities when filenames are passed into SQL queries, shell commands,
            * or other interpreters without proper validation and escaping.
            */
            'video;name.mp4',
            'video&name.mp4',
            'video$name.mp4',
            'video!name.mp4',
            'video#name.mp4',
            'video?name.mp4',
            'video=name.mp4',
            'video+name.mp4',
            'video`name.mp4',
            'video(name).mp4',
            'video[name].mp4',
            rawurlencode('video{name}.mp4'), // Curly braces may be interpreted as Laravel route parameter placeholders during URL generation.
            '$(whoami).mp4',
            '`whoami`.mp4',
            ';cat /etc/passwd',
            '|cat /etc/passwd',
            'video.mp4;php',
            'video.mp4?file=../../.env',
        ];

        foreach ($filenames as $invalidFilename) {
            $this->get(route('assets.post.video', ['post' => $this->post->uuid, 'file_name' => $invalidFilename]))
                ->assertNotFound();
        }
    }

    /**
     * Note: Time travel will not work if CACHE_STORE has value 'redis'.
     */
    public function test_video_gallery_throws_404_error_if_post_deleted_and_request_time_pass_beyond_60_minutes(): void
    {
        config(['cache.default' => 'array']);

        $postGalleryAccessDurationAfterSoftDeleted = config('custom.post.gallery.access_duration_after_soft_deleted');

        $this->assertTrue($postGalleryAccessDurationAfterSoftDeleted > 0);

        // Soft delete the post
        $this->post->delete();

        // Travel X minutes
        $this->travel($postGalleryAccessDurationAfterSoftDeleted)->minutes();

        $this->get(route('assets.post.video', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();
    }

    public function test_video_gallery_throws_404_error_if_post_directory_does_not_exists(): void
    {
        // Delete the post directory
        Storage::disk(PostDisk::Local->value)->deleteDirectory("posts/{$this->post->uuid}");

        $this->get(route('assets.post.video', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();
    }

    public function test_video_gallery_throws_404_error_if_post_disk_value_is_not_local(): void
    {
        $this->post->update(['disk' => PostDisk::Supabase->value]);

        $this->get(route('assets.post.video', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();
    }

    public function test_video_gallery_throws_404_error_if_post_uuid_is_not_valid_uuid(): void
    {
        $invalidPostUuid = 'abcd';

        $this->get(route('assets.post.video', ['post' => $invalidPostUuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();
    }

    public function test_video_gallery_throws_500_error_if_post_cache_could_not_be_obtained(): void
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

    public function test_video_gallery_will_not_store_post_to_cache_if_post_uuid_is_not_valid_uuid(): void
    {
        $invalidPostUuid = 'abcd';

        $this->get(route('assets.post.video', ['post' => $invalidPostUuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();

        $postCacheKey = str_replace('*', $invalidPostUuid, config('custom.cache.post.pattern'));

        $this->assertFalse(Cache::has($postCacheKey));
    }

    /**
     * Note: Time travel will not work if CACHE_STORE has value 'redis'.
     */
    public function test_video_gallery_will_reinitiate_post_cache_after_pass_cache_ttl_duration(): void
    {
        config(['cache.default' => 'array']);

        $this->get(route('assets.post.video', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertOk();

        // Ensures $this->post cache created
        $this->assertTrue(Cache::has($this->postCacheKey));

        $this->travel(config('custom.cache.post.ttl_duration'))->seconds();

        // Ensures $this->post cache removed
        $this->assertFalse(Cache::has($this->postCacheKey));

        $this->get(route('assets.post.video', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertOk();

        // Ensures $this->post cache re-created
        $this->assertTrue(Cache::has($this->postCacheKey));
    }

    public function test_video_gallery_will_store_non_exists_post_to_cache_with_value_as_false(): void
    {
        $invalidPostUuid = Str::uuid()->toString();

        $this->assertNotSame($this->post->uuid, $invalidPostUuid);

        $this->get(route('assets.post.video', ['post' => $invalidPostUuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertNotFound();

        $postCacheKey = str_replace('*', $invalidPostUuid, config('custom.cache.post.pattern'));

        $this->assertTrue(Cache::has($postCacheKey));

        // The cache value is false
        $this->assertTrue(false === Cache::get($postCacheKey, null));
    }

    public function test_video_gallery_will_store_post_to_cache(): void
    {
        $this->assertFalse(Cache::has($this->postCacheKey));

        $this->get(route('assets.post.video', ['post' => $this->post->uuid, 'file_name' => $this->post->gallery[0]['file_name']]))
            ->assertOk();

        $this->assertTrue(Cache::has($this->postCacheKey));
    }

    /**
     * Mandatory to put in last orders.
     */
    public function test_clean_up_storage_directory(): void
    {
        $storage = Storage::disk(PostDisk::Local->value);

        $allPostsDirectories = $storage->allDirectories('posts');

        // Delete all previous posts directories
        if (isset($allPostsDirectories)) {
            foreach ($allPostsDirectories as $path) {
                $storage->deleteDirectory($path);
            }
        }

        $this->assertEquals(0, count($storage->allDirectories('posts')));
    }
}
