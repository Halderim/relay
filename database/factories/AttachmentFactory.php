<?php

namespace Database\Factories;

use App\Attachments\AttachmentStorage;
use App\Models\Attachment;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Attachment>
 */
class AttachmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'message_id' => Message::factory(),
            'disk' => AttachmentStorage::LOCAL,
            'path' => Str::ulid()->toBase32().'.pdf',
            'name' => 'report.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1234,
        ];
    }
}
