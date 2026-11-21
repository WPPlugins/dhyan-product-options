<?php
/**
 * Streams private add-on uploads to authorized admins.
 *
 * @package SmartAddOns\Core\Upload
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Upload;

defined('ABSPATH') || exit;

class OrderUploadDownloader {

    public function __construct(private UploadStorage $storage) {}

    /**
     * Mime types a browser can safely render on its own without running
     * anything - raster images and PDFs (rendered in the browser's built-in
     * viewer). Nothing else gets "inline": office documents have no native
     * browser viewer anyway (would just prompt to download regardless), and
     * anything odd stays forced-download rather than risk the browser
     * trying to interpret it in a way we didn't intend.
     *
     * SVG is an image type that can carry script, so it always downloads
     * (D-14A S6.1 F4): shown inline it would run on the site's origin when an
     * admin clicks "View". WordPress blocks SVG uploads by default; this
     * covers a merchant allowing the extension while another plugin allows
     * the type.
     *
     * Static (not just private) so OrderUploadDisplay can decide whether to
     * render a "View" link at all without duplicating this list.
     *
     * @param string $mime
     * @return bool
     */
    public static function isInlineSafe(string $mime): bool {
        // Compare the bare type: case-insensitive, without parameters such as "; charset=utf-8".
        $type = strtolower(trim(explode(';', $mime, 2)[0]));

        if (str_starts_with($type, 'image/svg')) {
            return false;
        }

        return str_starts_with($type, 'image/') || $type === 'application/pdf';
    }

    /**
     * Content-Disposition for a download: inline only when asked for and the
     * type is inline-safe, so `inline=1` in the URL cannot override it.
     */
    public static function disposition(string $mime, bool $inline): string {
        return $inline && self::isInlineSafe($mime) ? 'inline' : 'attachment';
    }

    /**
     * @param array{
     *     original_name: string,
     *     mime: string,
     *     path: string
     * } $upload
     * @param bool $inline Render in-browser (Content-Disposition: inline)
     *                     instead of forcing a download - only honored for
     *                     mime types isInlineSafe() allows.
     */
    public function stream(array $upload, bool $inline = false): void {
        $path = (string) ($upload['path'] ?? '');

        if ($path === '' || ! $this->storage->isPrivatePath($path) || ! is_readable($path)) {
            wp_die(
                esc_html__('The requested file could not be found.', 'dhyan-product-options'),
                esc_html__('File not found', 'dhyan-product-options'),
                ['response' => 404]
            );
        }

        $filename = sanitize_file_name((string) ($upload['original_name'] ?? basename($path)));

        if ($filename === '') {
            $filename = basename($path);
        }

        $mime = (string) ($upload['mime'] ?? '');

        if ($mime === '' && function_exists('mime_content_type')) {
            $mime = (string) mime_content_type($path);
        }

        if ($mime === '') {
            $mime = 'application/octet-stream';
        }

        $disposition = self::disposition($mime, $inline);

        nocache_headers();
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Content-Description: File Transfer');
        header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
        header('Content-Transfer-Encoding: binary');
        header('Content-Length: ' . (string) filesize($path));

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        readfile($path);
        exit;
    }
}
