<?php
/**
 * Private filesystem storage for uploaded add-on files.
 *
 * @package SmartAddOns\Core\Upload
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Upload;

use SmartAddOns\Core\Utilities\Logger;

defined('ABSPATH') || exit;

class UploadStorage {

    public function getPrivateDirectory(): string {
        $upload_dir = wp_upload_dir();

        return trailingslashit($upload_dir['basedir']) . 'saue-private';
    }

    public function ensurePrivateDirectory(): string {
        $directory = $this->getPrivateDirectory();

        if (! wp_mkdir_p($directory)) {
            return '';
        }

        $htaccess = $directory . '/.htaccess';

        if (! file_exists($htaccess)) {
            // Covers both Apache 2.4+ (mod_authz_core) and Apache 2.2 and earlier.
            // Has no effect on Nginx, which never reads .htaccess — filename
            // unpredictability in store() is the load-bearing protection there.
            $rules = "<IfModule mod_authz_core.c>\n"
                . "    Require all denied\n"
                . "</IfModule>\n"
                . "<IfModule !mod_authz_core.c>\n"
                . "    Order deny,allow\n"
                . "    Deny from all\n"
                . "</IfModule>\n";

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
            file_put_contents($htaccess, $rules);
        }

        $index = $directory . '/index.php';

        if (! file_exists($index)) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
            file_put_contents($index, "<?php\n// Silence is golden.\n");
        }

        return $directory;
    }

    /**
     * @param array<string, mixed> $file Uploaded file array from $_FILES.
     * @return array<string, mixed>
     */
    public function store(array $file): array {
        $directory = $this->ensurePrivateDirectory();

        if ($directory === '') {
            throw new \RuntimeException(esc_html__('Upload storage is unavailable.', 'dhyan-product-options'));
        }

        $original_name = sanitize_file_name((string) ($file['name'] ?? ''));

        // The on-disk filename must not be guessable — it is the only barrier
        // to direct download on servers (e.g. Nginx) that ignore .htaccess.
        // original_name is preserved separately for display/download purposes.
        $extension     = pathinfo($original_name, PATHINFO_EXTENSION);
        $random_name   = bin2hex(random_bytes(16)) . ($extension !== '' ? '.' . $extension : '');
        $stored_name   = wp_unique_filename($directory, $random_name);
        $path          = trailingslashit($directory) . $stored_name;

        if (! is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            throw new \RuntimeException(esc_html__('Invalid upload.', 'dhyan-product-options'));
        }

        $result = $this->handleUpload($file, $directory, $stored_name);
        $saved  = (string) ($result['file'] ?? '');

        if (! empty($result['error']) || $saved === '' || wp_normalize_path($saved) !== wp_normalize_path($path)) {
            $this->removeLeftovers([$path, $saved]);
            Logger::error(
                'wp_handle_upload() did not store the file in the private directory: '
                . (is_string($result['error'] ?? null) ? $result['error'] : 'unexpected result')
            );

            // WordPress's own messages can name server paths, so the shopper
            // only gets this one.
            throw new \RuntimeException(esc_html__('Could not save the uploaded file.', 'dhyan-product-options'));
        }

        $mime = '';

        if (function_exists('mime_content_type')) {
            $mime = (string) mime_content_type($path);
        }

        return [
            'path'          => $path,
            'stored_name'   => $stored_name,
            'original_name' => $original_name,
            'mime'          => $mime,
            'size'          => (int) filesize($path),
        ];
    }

    /**
     * Moves the file with WordPress's own upload handler (D-14A S5.4), into
     * the private directory and under the random name chosen by store().
     * upload_dir points at the private directory only for this one call and
     * is restored even when the handler throws.
     *
     * The type check stays on: UploadValidator has already checked the field's
     * allowed extensions and the file contents, and every extension the admin
     * screen offers is one WordPress allows.
     *
     * @param array<string, mixed> $file
     * @return array<string, mixed>
     */
    private function handleUpload(array $file, string $directory, string $stored_name): array {
        if (! function_exists('wp_handle_upload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $private_upload_dir = static function (array $uploads) use ($directory): array {
            $uploads['path']   = $directory;
            $uploads['url']    = trailingslashit((string) ($uploads['baseurl'] ?? '')) . 'saue-private';
            $uploads['subdir'] = '/saue-private';
            $uploads['error']  = false;

            return $uploads;
        };

        // wp_handle_upload() takes the file array by reference.
        $upload         = $file;
        $upload['name'] = $stored_name;

        add_filter('upload_dir', $private_upload_dir, PHP_INT_MAX);

        try {
            $result = wp_handle_upload(
                $upload,
                [
                    'test_form'                => false,
                    'unique_filename_callback' => static fn (): string => $stored_name,
                ]
            );
        } finally {
            remove_filter('upload_dir', $private_upload_dir, PHP_INT_MAX);
        }

        return is_array($result) ? $result : ['error' => 'wp_handle_upload() returned no array'];
    }

    /**
     * Deletes what a failed store() may have written: inside the private
     * directory, or anywhere under uploads if a filter moved the file there.
     *
     * @param list<string> $paths
     */
    private function removeLeftovers(array $paths): void {
        $uploads = (string) (wp_upload_dir()['basedir'] ?? '');

        foreach (array_unique(array_filter($paths)) as $leftover) {
            if ($this->isPrivatePath($leftover) || self::realFileUnder($leftover, $uploads) !== '') {
                wp_delete_file($leftover);
            }
        }
    }

    public function deleteFile(string $path): bool {
        if (! $this->isPrivatePath($path) || ! is_readable($path)) {
            return false;
        }

        return wp_delete_file($path) !== false;
    }

    public function resolveStoredPath(string $stored_name): string {
        $stored_name = sanitize_file_name($stored_name);

        if ($stored_name === '') {
            return '';
        }

        return trailingslashit($this->getPrivateDirectory()) . $stored_name;
    }

    /**
     * True only for an existing stored file in the private folder, checked by
     * real path (D-14A S6.1 F5): `..` segments and symlinks are resolved
     * before the comparison, the folder is compared with a trailing separator
     * (so `saue-private-other/` does not match), and a symlink itself, the
     * folder and its guard files (.htaccess, index.php) never count.
     */
    public function isPrivatePath(string $path): bool {
        if ($path === '' || is_link($path)) {
            return false;
        }

        $real = self::realFileUnder($path, $this->getPrivateDirectory());

        return $real !== '' && ! in_array(basename($real), ['.htaccess', 'index.php'], true);
    }

    /**
     * Real path of `$path` when it is an existing regular file somewhere under
     * the real `$directory`, '' otherwise.
     */
    private static function realFileUnder(string $path, string $directory): string {
        if ($path === '' || $directory === '') {
            return '';
        }

        $real_dir  = realpath($directory);
        $real_file = realpath($path);

        if ($real_dir === false || $real_file === false || ! is_file($real_file)) {
            return '';
        }

        $real_dir  = rtrim(wp_normalize_path($real_dir), '/') . '/';
        $real_file = wp_normalize_path($real_file);

        return str_starts_with($real_file, $real_dir) ? $real_file : '';
    }
}
