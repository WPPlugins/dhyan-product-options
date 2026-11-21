<?php
/**
 * Validates uploaded files against field settings and security rules.
 *
 * @package SmartAddOns\Core\Upload
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Upload;

defined('ABSPATH') || exit;

class UploadValidator {

    /**
     * Every extension listed here gets the extra finfo/wp_check_filetype_and_ext
     * mime cross-check in mimeAllowed() below. An extension NOT in this map
     * skips that cross-check entirely (mimeAllowed() treats an empty allow-list
     * as "pass") - so any new extension added to a preset or accepted as a
     * custom extension belongs here too, not just in PRESET_EXTENSIONS,
     * or it silently loses that extra layer of verification.
     *
     * @var array<string, list<string>>
     */
    private const EXTENSION_MIMES = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'gif'  => ['image/gif'],
        'webp' => ['image/webp'],
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xls'  => ['application/vnd.ms-excel'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        // WordPress core's own file-type check reports "text/plain" for CSV on
        // some servers instead of "text/csv" (mime-magic/fileinfo differences
        // between hosts) - both are the real, correct content of a CSV file.
        'csv'  => ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'],
        'zip'  => ['application/zip', 'application/x-zip-compressed'],
        'txt'  => ['text/plain'],
        'rtf'  => ['application/rtf', 'text/rtf'],
    ];

    private const PRESET_EXTENSIONS = [
        'images'             => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
        'documents'          => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'rtf', 'zip'],
        'images_documents'   => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'rtf', 'zip'],
    ];

    private const DEFAULT_MAX_MB = 5;

    private const ABSOLUTE_MAX_MB = 50;

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $file
     */
    public function validate(array $file, array $field): ?string {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($error !== UPLOAD_ERR_OK) {
            return $this->uploadErrorMessage($error);
        }

        $tmp_name = (string) ($file['tmp_name'] ?? '');

        if ($tmp_name === '' || ! is_uploaded_file($tmp_name)) {
            return __('Invalid upload.', 'dhyan-product-options');
        }

        $size = (int) ($file['size'] ?? 0);

        if ($size <= 0) {
            return __('The uploaded file is empty.', 'dhyan-product-options');
        }

        $max_bytes = $this->maxBytesForField($field);
        $wp_max    = wp_max_upload_size();

        if ($wp_max > 0) {
            $max_bytes = min($max_bytes, $wp_max);
        }

        if ($size > $max_bytes) {
            return sprintf(
                /* translators: %s: maximum file size */
                __('File exceeds the maximum allowed size of %s.', 'dhyan-product-options'),
                size_format($max_bytes)
            );
        }

        $original_name = (string) ($file['name'] ?? '');
        $extension     = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));

        if ($extension === '') {
            return __('File must have a valid extension.', 'dhyan-product-options');
        }

        $allowed = $this->allowedExtensions($field);

        if (! in_array($extension, $allowed, true)) {
            return sprintf(
                /* translators: %s: comma-separated list of allowed extensions */
                __('File type not allowed. Allowed types: %s.', 'dhyan-product-options'),
                implode(', ', $allowed)
            );
        }

        $checked = wp_check_filetype_and_ext($tmp_name, $original_name, null);

        if (! empty($checked['ext']) && $checked['ext'] !== $extension) {
            return __('File extension does not match file contents.', 'dhyan-product-options');
        }

        if (! empty($checked['type']) && ! $this->mimeAllowed($extension, $checked['type'])) {
            return __('File MIME type is not allowed.', 'dhyan-product-options');
        }

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            if ($finfo !== false) {
                $detected = finfo_file($finfo, $tmp_name);
                finfo_close($finfo);

                if (is_string($detected) && $detected !== '' && ! $this->mimeAllowed($extension, $detected)) {
                    return __('File contents do not match the allowed type.', 'dhyan-product-options');
                }
            }
        }

        if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            $image_info = @getimagesize($tmp_name);

            if ($image_info === false) {
                return __('The uploaded image file is invalid.', 'dhyan-product-options');
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $field
     * @return list<string>
     */
    public function allowedExtensions(array $field): array {
        $settings = is_array($field['settings']['upload'] ?? null) ? $field['settings']['upload'] : [];
        $preset   = sanitize_key((string) ($settings['allowed_preset'] ?? 'images_documents'));

        if ($preset === 'custom') {
            $extensions = $settings['extensions'] ?? [];

            if (! is_array($extensions)) {
                return self::PRESET_EXTENSIONS['images_documents'];
            }

            $clean = [];

            foreach ($extensions as $extension) {
                $normalized = strtolower(ltrim(sanitize_key((string) $extension), '.'));

                if ($normalized !== '' && preg_match('/^[a-z0-9]{1,8}$/', $normalized) === 1) {
                    $clean[] = $normalized;
                }
            }

            return $clean !== [] ? array_values(array_unique($clean)) : self::PRESET_EXTENSIONS['images_documents'];
        }

        return self::PRESET_EXTENSIONS[ $preset ] ?? self::PRESET_EXTENSIONS['images_documents'];
    }

    /**
     * @param array<string, mixed> $field
     */
    public function maxBytesForField(array $field): int {
        $settings = is_array($field['settings']['upload'] ?? null) ? $field['settings']['upload'] : [];
        $max_mb   = isset($settings['max_size_mb']) ? absint($settings['max_size_mb']) : self::DEFAULT_MAX_MB;
        $max_mb   = max(1, min(self::ABSOLUTE_MAX_MB, $max_mb));

        return $max_mb * 1024 * 1024;
    }

    private function mimeAllowed(string $extension, string $mime): bool {
        $mime = strtolower(trim($mime));

        // A generic/undetectable MIME type (application/octet-stream) must fail
        // validation rather than pass — it means the server could not confirm
        // the file's real contents match its extension.
        $allowed = self::EXTENSION_MIMES[ $extension ] ?? [];

        return $allowed === [] || in_array($mime, $allowed, true);
    }

    private function uploadErrorMessage(int $error): string {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => __('File exceeds the maximum allowed size.', 'dhyan-product-options'),
            UPLOAD_ERR_PARTIAL                        => __('The file was only partially uploaded.', 'dhyan-product-options'),
            UPLOAD_ERR_NO_FILE                        => __('No file was uploaded.', 'dhyan-product-options'),
            default                                   => __('Upload failed.', 'dhyan-product-options'),
        };
    }
}
