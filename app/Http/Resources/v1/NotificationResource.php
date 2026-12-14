<?php

namespace App\Http\Resources\v1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'type' =>  $this->type,
            'groups_count' => (int) $this->groups_count,
            'data' => $this->data,
            'last_activity_at' => $this->whenHas('last_activity_at', $this->last_activity_at->getTimestamp()),
            'is_read' => $this->whenHas('is_read', $this->is_read),
            'post' => $this->when(isset($this->post), PostResource::make($this->post)),
            'users' => $this->when(isset($this->users), UserResource::collection($this->users))
        ];
    }
}
