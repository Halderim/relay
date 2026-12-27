<?php

namespace App\Http\Resources;

use App\Attachments\Attachments;
use App\Models\Attachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Attachment
 */
class AttachmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'size' => $this->size,
            'is_image' => $this->isImage(),
            'width' => $this->width,
            'height' => $this->height,
            'url' => Attachments::url($this->resource),
            'thumbnail_url' => $this->thumbnail_path === null ? null : Attachments::url($this->resource, thumbnail: true),
            // When the URLs stop working; the client asks for fresh ones after that.
            'expires_at' => now()->addMinutes(Attachments::URL_LIFETIME_MINUTES)->toIso8601String(),
        ];
    }
}
