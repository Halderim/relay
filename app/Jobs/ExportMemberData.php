<?php

namespace App\Jobs;

use App\Chat\LiveUpdates;
use App\Events\DataExportReady;
use App\Members\DataExportStatus;
use App\Models\Attachment;
use App\Models\DataExport;
use App\Models\Member;
use App\Models\Message;
use App\Models\Reaction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Builds the JSON file of a Member's profile and own Messages. The Messages are
 * written in chunks, so a long history doesn't have to fit in memory at once.
 * Running it again replaces the file, so a retry can't leave two behind.
 */
class ExportMemberData implements ShouldQueue
{
    use Queueable;

    private const CHUNK = 500;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    /** Below DB_QUEUE_RETRY_AFTER (90 s by default), so no second worker picks the job up while it runs. */
    public int $timeout = 80;

    public function __construct(public readonly int $exportId)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $export = DataExport::query()->with('member.roles')->find($this->exportId);

        // The export or the account was deleted meanwhile: nothing to build.
        if ($export === null) {
            return;
        }

        $member = $export->member;
        $path = 'exports/'.$member->id.'/'.Str::uuid().'.json';
        $temp = tmpfile();

        fwrite($temp, "{\n\"exported_at\": ".json_encode(now()->toIso8601String()).",\n");
        fwrite($temp, '"profile": '.$this->encode($this->profile($member)).",\n");
        fwrite($temp, '"reactions": '.$this->encode($this->reactions($member)).",\n");
        fwrite($temp, "\"messages\": [\n");

        $first = true;
        Message::query()
            ->where('member_id', $member->id)
            ->with(['channel', 'attachments'])
            ->orderBy('id')
            ->chunkById(self::CHUNK, function ($messages) use ($temp, &$first): void {
                foreach ($messages as $message) {
                    fwrite($temp, ($first ? '' : ",\n").$this->encode($this->message($message)));
                    $first = false;
                }
            });

        fwrite($temp, "\n]\n}\n");
        rewind($temp);

        Storage::disk(DataExport::DISK)->put($path, $temp);
        fclose($temp);

        // The export or the account may have been deleted while the file was written.
        // Check again under the row lock, which deleting an export takes too
        // (DataExport::booted), so the file is either recorded or erased here.
        $old = DB::transaction(function () use ($path): string|false|null {
            $export = DataExport::query()->lockForUpdate()->find($this->exportId);

            if ($export === null) {
                return false;
            }

            $old = $export->path;
            $export->forceFill(['status' => DataExportStatus::Ready, 'path' => $path, 'completed_at' => now()])->save();

            return $old;
        });

        if ($old === false) {
            Storage::disk(DataExport::DISK)->delete($path);

            return;
        }

        if ($old !== null && $old !== $path) {
            Storage::disk(DataExport::DISK)->delete($old);
        }

        LiveUpdates::send(new DataExportReady($member->id));
    }

    public function failed(?Throwable $exception): void
    {
        DataExport::query()->whereKey($this->exportId)->update(['status' => DataExportStatus::Failed]);
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(Member $member): array
    {
        return [
            'id' => $member->id,
            'username' => $member->username,
            'display_name' => $member->display_name,
            'email' => $member->email,
            'email_verified_at' => $member->email_verified_at?->toIso8601String(),
            'joined_at' => $member->created_at?->toIso8601String(),
            'is_owner' => $member->isOwner(),
            'roles' => $member->roles->pluck('name')->values()->all(),
            'has_avatar' => $member->avatar_path !== null,
            'two_factor_enabled' => $member->two_factor_confirmed_at !== null,
            'blocked_usernames' => $member->blocking()->pluck('username')->values()->all(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function reactions(Member $member): array
    {
        return Reaction::query()
            ->where('member_id', $member->id)
            ->orderBy('id')
            ->get(['message_id', 'emoji', 'created_at'])
            ->map(fn (Reaction $reaction): array => [
                'message_id' => $reaction->message_id,
                'emoji' => $reaction->emoji,
                'created_at' => $reaction->created_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * Where it was written is named for Channels; a Direct Conversation is given
     * by id only, since its name is made of other Members.
     *
     * @return array<string, mixed>
     */
    private function message(Message $message): array
    {
        return [
            'id' => $message->id,
            'conversation' => [
                ...$message->conversation()->reference(),
                ...($message->channel !== null ? ['name' => $message->channel->name] : []),
            ],
            'body' => $message->body,
            'reply_to_id' => $message->reply_to_id,
            'created_at' => $message->created_at?->toIso8601String(),
            'edited_at' => $message->edited_at?->toIso8601String(),
            'attachments' => $message->attachments
                ->map(fn (Attachment $attachment): array => [
                    'name' => $attachment->name,
                    'size' => $attachment->size,
                    'mime_type' => $attachment->mime_type,
                ])
                ->values()
                ->all(),
        ];
    }

    private function encode(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
