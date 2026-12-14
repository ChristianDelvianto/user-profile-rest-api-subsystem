<?php

namespace Database\Factories;

use App\Enums\PostDisk;
use App\Models\Post;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => Str::uuid()->toString(),
            'body' => fake()->paragraphs(rand(1, 2), true),
            'gallery' => $this->populateGallery(),
            'disk' => PostDisk::Local->value,
        ];
    }

    /**
     * Indicate that the model only has 'gallery' column.
     */
    public function onlyHasGallery(int $count = 1): static
    {
        return $this->state(fn (array $attributes) => [
            'body' => null,
            'gallery' => $this->populateGallery($count),
        ]);
    }

    /**
     * Indicate that the model 'gallery' column only contain images.
     */
    public function onlyHasImageGallery(int $count = 1): static
    {
        return $this->state(fn (array $attributes) => [
            'body' => null,
            'gallery' => $this->populateImageGallery($count),
        ]);
    }

    /**
     * Indicate that the model 'gallery' column only contain videos.
     */
    public function onlyHasVideoGallery(int $count = 1, array $extensions = []): static
    {
        return $this->state(fn (array $attributes) => [
            'body' => null,
            'gallery' => $this->populateVideoGallery($count, $extensions),
        ]);
    }

    /**
     * Indicate that the model is soft deleted.
     */
    public function deleted(): static
    {
        return $this->state(fn (array $attributes) => [
            'deleted_at' => now()
        ]);
    }

    /**
     * Populate post's 'gallery' column with images only and return as array.
     */
    protected function populateGallery(int $count = 1): array
    {
        $maxGalleryLength = config('custom.post.gallery.max_length');
        $imageExtensions = config('custom.post.gallery.image.extensions');
        $videoExtensions = config('custom.post.gallery.video.extensions');

        $gallery = [];

        if ($count > $maxGalleryLength) {
            $count = $maxGalleryLength;
        }

        for ($index = 0; $index < $count; $index++) {
            $isImage = rand(0, 1);

            $extension = fake()->randomElement($isImage ? $imageExtensions : $videoExtensions);

            array_push($gallery, [
                'extension' => $extension,
                'type' => $isImage === 1 ? 'image' : 'video',
                'mime_type' => $isImage === 1 ? "image/{$extension}" : "video/{$extension}",
                'duration' => $isImage === 1 ? null : rand(5, 60), // Max 60 seconds
                'height_dimension' => rand(400, 1280),
                'width_dimension' => rand(400, 1280),
                'thumbnail_name' => $isImage === 1 ? null : 'thumbnail_' . time() . ".{$extension}",
                'file_name' => 'test_file_' . time() . '_' . Str::random(8) . ".{$extension}"
            ]);
        }

        return $gallery;
    }

    /**
     * Populate post's 'gallery' column with images only and return as array.
     */
    protected function populateImageGallery(int $count = 1): array
    {
        $imageExtensions = config('custom.post.gallery.image.extensions');

        $gallery = [];

        for ($index = 0; $index < $count; $index++) {
            $extension = fake()->randomElement($imageExtensions);

            array_push($gallery, [
                'extension' => $extension,
                'type' => 'image',
                'mime_type' => "image/{$extension}",
                'duration' => null, // For video only
                'height_dimension' => rand(400, 1280),
                'width_dimension' => rand(400, 1280),
                'thumbnail_name' => null, // For video only
                'file_name' => 'test_file_' . time() . '_' . Str::random(8) . ".{$extension}"
            ]);
        }

        return $gallery;
    }

    /**
     * Populate post's 'gallery' column with videos only and return as array.
     */
    protected function populateVideoGallery(int $count = 1, array $extensions = []): array
    {
        $videoExtensions = config('custom.post.gallery.video.extensions');

        $gallery = [];

        for ($index = 0; $index < $count; $index++) {
            $extension = fake()->randomElement(isset($extensions) ? $extensions : $videoExtensions);

            array_push($gallery, [
                'extension' => $extension,
                'type' => 'video',
                'mime_type' => "video/{$extension}",
                'duration' => rand(5, 60), // Min 5 seconds and max 60 seconds
                'height_dimension' => rand(400, 1280),
                'width_dimension' => rand(400, 1280),
                'thumbnail_name' => 'thumbnail_' . time() . ".{$extension}",
                'file_name' => 'test_file_' . time() . '_' . Str::random(8) . ".{$extension}"
            ]);
        }

        return $gallery;
    }
}
