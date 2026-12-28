<?php

namespace App\Attachments;

use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemManager;

/**
 * Where Attachments are stored, as the Settings describe it (ADR 0003). Two
 * disks exist: `attachments` (the local volume) and `attachments_s3`, whose
 * configuration comes from the S3 Settings at runtime. New uploads go to the
 * disk the storage Setting selects; each Attachment remembers its own disk, so
 * switching storage doesn't strand the files already uploaded.
 */
class AttachmentStorage
{
    public const LOCAL = 'attachments';

    public const S3 = 'attachments_s3';

    /** The S3 configuration last applied in this process, to rebuild the disk only on a change. */
    private ?string $applied = null;

    public function __construct(
        private readonly Settings $settings,
        private readonly Config $config,
    ) {}

    /**
     * The disk new uploads go to.
     */
    public function uploadDisk(): string
    {
        return $this->settings->string(Setting::AttachmentStorage) === 's3' ? self::S3 : self::LOCAL;
    }

    public function disk(string $name): Filesystem
    {
        return app(FilesystemManager::class)->disk($name);
    }

    /**
     * Point the S3 disk at the Settings, and drop a disk built from an older
     * configuration. Safe to call often: it only rebuilds on a change.
     */
    public function apply(FilesystemManager $manager): void
    {
        try {
            $s3 = [
                'driver' => 's3',
                'key' => $this->settings->nullableString(Setting::S3Key),
                'secret' => $this->settings->nullableString(Setting::S3Secret),
                'region' => $this->settings->string(Setting::S3Region),
                'bucket' => $this->settings->nullableString(Setting::S3Bucket),
                'endpoint' => $this->settings->nullableString(Setting::S3Endpoint),
                'use_path_style_endpoint' => $this->settings->bool(Setting::S3PathStyle),
                'throw' => true,
                'report' => false,
            ];
        } catch (QueryException) {
            // No database yet (e.g. before migrations): leave the disk as it is.
            return;
        }

        $signature = hash_hmac('sha256', json_encode($s3, JSON_THROW_ON_ERROR), (string) $this->config->get('app.key'));

        if ($signature === $this->applied) {
            return;
        }

        $this->config->set('filesystems.disks.'.self::S3, $s3);
        $manager->forgetDisk(self::S3);
        $this->applied = $signature;
    }
}
