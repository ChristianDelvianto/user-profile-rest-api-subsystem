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

                        if ($item['type'] === 'image') {
                            $assetUrl = URL::route(name: 'assets.post.image', parameters: $parameters, absolute: true);
                        } else {
                            $assetUrl = URL::route(name: 'assets.post.video', parameters: $parameters, absolute: true);
                        }

                        return [
                            'type' => $item['type'],
                            'mime_type' => $item['mime_type'],
                            // You can put other metadata here

                            'asset_url ' => $assetUrl
                        ];
                    })
                    ->all();

        return [
            'uuid' => $this->uuid,
            'body' => $this->body,
            'gallery' => $gallery,
            'created_at' => $this->whenHas('created_at', $this->created_at?->getTimestamp()),
            'comments_count' => $this->whenHas('comments_count', (int) $this->comments_count),
            'likes_count' => $this->whenHas('likes_count', (int) $this->likes_count),
            'views_count' => $this->whenHas('views_count', (int) $this->views_count),
            'is_liked' => $this->whenHas('is_liked', (bool) $this->is_liked),
            'user' => $this->when(isset($this->user), UserResource::make($this->user))
        ];
    }
}
