<?php

namespace App\Http\Resources\v1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

class PostResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Process post's gallery
        $gallery = collect(value: $this->gallery)
                    ->map(callback: function (array $item): array {
                        $parameters = ['post' => $this->uuid, 'file_name' => $item['file_name']];

                        /**
                         * We are using 'local' disk
                         */
                        if ($item['type'] === 'image') {
                            $assetUrl = URL::route(name: 'assets.post.image', parameters: $parameters, absolute: true);
                        } else {
                            $assetUrl = URL::route(name: 'assets.post.video', parameters: $parameters, absolute: true);
                        }

                        return [
                            'type' => $item['type'],
                            'mime_type' => $item['mime_type'],
                            // You can put other metadata here

                            'asset_url' => $assetUrl
                        ];
                    })
                    ->all();

        $data = [
            'uuid' => $this->uuid,
            'body' => $this->body,
            'gallery' => $gallery,
            'created_at' => $this->whenHas('created_at', $this->created_at?->getTimestamp()),
            'comments_count' => $this->whenHas('comments_count', (int) $this->comments_count),
            'likes_count' => $this->whenHas('likes_count', (int) $this->likes_count),
            'views_count' => $this->whenHas('views_count', (int) $this->views_count),
            'is_liked' => $this->whenHas('is_liked', (bool) $this->is_liked)
        ];

        /**
         * Perhaps you might ask why I implement the `user` attribute this way. Let me explain.
         *
         * If we use the conventional Laravel approach, like the example below:
         * 'user' => $this->whenLoaded('user', ... ...)
         *
         * The relationship might be loaded elsewhere, resulting in an additional query.
         * Since we want to ensure that fetching a user's posts performs a maximum of 2 queries,
         * that is why I implement this approach.
         *
         * For more details, please see this test:
         * test_user_posts_will_only_perform_max_up_to_2_queries
         *
         * (The test is located in: Tests\Feature\App\v1\User\Main)
         */
        if (array_key_exists('user', $this->resource->toArray())) {
            $data['user'] = UserResource::make($this->getAttribute('user'));
        }

        return $data;
    }
}
