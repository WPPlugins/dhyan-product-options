<?php
/**
 * Daily removal of shopper uploads no order uses.
 *
 * @package SmartAddOns\Core\Upload
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Upload;

use SmartAddOns\Core\Utilities\Logger;

defined('ABSPATH') || exit;

/**
 * Owner decision (D-14A S6.1 F2, 2026-10-20): an upload no order references
 * is kept 48 hours, then deleted by this daily sweep. A file an order
 * references - in any status, including trash - is kept until that order is
 * permanently deleted; the next sweep (up to a day later) then removes it,
 * unless another order still references it. Carts need no check: an upload
 * token expires after 24 hours (UploadTokenStore), after which no cart can
 * check out with the file, so a cart never uses a file this old - unless a
 * placed order claimed the token, and a cart can use a claimed token only
 * while that order exists unpaid (D-14A S6.6 fix), so the order's
 * reference keeps the file.
 *
 * Only files store() created are touched: a 32-character random hex name
 * (optional extension) directly in the private folder, checked by real
 * path (UploadStorage::isPrivatePath()). Anything else there is left alone.
 */
class UploadCleanup {

    public const HOOK = 'saue_cleanup_uploads';

    public const RETENTION_SECONDS = 2 * DAY_IN_SECONDS;

    /** Deletions per run; the rest wait for the next day. */
    public const MAX_DELETIONS = 500;

    public function __construct(private UploadStorage $storage, private OrderUploadReferences $references) {}

    public static function schedule(): void {
        if (wp_get_schedule(self::HOOK) === false) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::HOOK);
        }
    }

    public static function unschedule(): void {
        wp_clear_scheduled_hook(self::HOOK);
    }

    /**
     * The random stem of a name store() gave a file, '' for anything else.
     */
    public static function stem(string $name): string {
        return preg_match('/^([0-9a-f]{32})(?:-\d+)?(?:\.[A-Za-z0-9]{1,10})?$/', $name, $match) === 1 ? $match[1] : '';
    }

    /**
     * @return array{deleted: int, recent: int, referenced: int, aborted: bool}
     */
    public function run(?int $now = null): array {
        $now    = $now ?? time();
        $result = ['deleted' => 0, 'recent' => 0, 'referenced' => 0, 'aborted' => false];
        $dir    = $this->storage->getPrivateDirectory();
        $names  = is_dir($dir) ? scandir($dir) : false;

        if (! is_array($names)) {
            return $result;
        }

        $candidates = [];

        foreach ($names as $name) {
            $path = $dir . '/' . $name;

            if (self::stem($name) === '' || ! $this->storage->isPrivatePath($path)) {
                continue;
            }

            $modified = filemtime($path);

            if ($modified === false || $now - $modified < self::RETENTION_SECONDS) {
                ++$result['recent'];
                continue;
            }

            $candidates[ $name ] = $path;
        }

        if ($candidates === []) {
            return $result;
        }

        $referenced = $this->references->storedNameStems();

        if ($referenced === null) {
            Logger::warning('Upload cleanup skipped: could not read which files orders use. Nothing was deleted.');
            $result['aborted'] = true;

            return $result;
        }

        foreach ($candidates as $name => $path) {
            if (isset($referenced[ self::stem($name) ])) {
                ++$result['referenced'];
                continue;
            }

            if ($result['deleted'] >= self::MAX_DELETIONS) {
                break;
            }

            if ($this->storage->deleteFile($path)) {
                ++$result['deleted'];
            }
        }

        return $result;
    }
}
