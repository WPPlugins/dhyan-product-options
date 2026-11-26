<?php
/**
 * What earlier runs of the Product Add-Ons importer created, so a re-run
 * skips it (importer plan §4.5, owner decision 4), and the last run's report
 * (§4.6). Two options, autoload off; no table or column.
 *
 * Map: `global:<source group id>` or `product:<product id>` →
 * `{group_id, hash}`; the hash of the source data tells a re-run that the
 * source changed after it was imported.
 *
 * @package SmartAddOns\Core\Importers\ProductAddons
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Importers\ProductAddons;

defined('ABSPATH') || exit;

final class ProductAddonsImportMap {

    public const MAP_OPTION = 'saue_pao_import_map';

    public const REPORT_OPTION = 'saue_pao_import_report';

    /** Report lines kept, so the option stays small on a large store. */
    private const MAX_REPORT_LINES = 2000;

    /**
     * @return array{group_id: int, hash: string}|null
     */
    public function get(string $source): ?array {
        $entry = $this->all()[ $source ] ?? null;

        if (! is_array($entry) || absint($entry['group_id'] ?? 0) <= 0) {
            return null;
        }

        return ['group_id' => absint($entry['group_id']), 'hash' => (string) ($entry['hash'] ?? '')];
    }

    public function set(string $source, int $group_id, string $hash): void {
        $map            = $this->all();
        $map[ $source ] = ['group_id' => $group_id, 'hash' => $hash];

        update_option(self::MAP_OPTION, $map, false);
    }

    /**
     * @return array<string, mixed>
     */
    private function all(): array {
        $map = get_option(self::MAP_OPTION, []);

        return is_array($map) ? $map : [];
    }

    public static function hash(mixed $source_data): string {
        return md5((string) wp_json_encode($source_data));
    }

    /**
     * The last run's report, or null before the first run.
     *
     * @return array<string, mixed>|null
     */
    public function report(): ?array {
        $report = get_option(self::REPORT_OPTION, null);

        return is_array($report) ? $report : null;
    }

    /**
     * Adds one run step's counts and lines; the first step of a run starts a
     * new report.
     *
     * @param array{counts: array<string, int>, lines: list<array<string, mixed>>} $step
     */
    public function addToReport(array $step, bool $new_run): void {
        $report = $new_run ? null : $this->report();
        $report = $report ?? ['finished_at' => '', 'counts' => [], 'lines' => [], 'truncated' => false];

        foreach ($step['counts'] as $key => $count) {
            $report['counts'][ $key ] = (int) ($report['counts'][ $key ] ?? 0) + (int) $count;
        }

        foreach ($step['lines'] as $line) {
            if (count($report['lines']) >= self::MAX_REPORT_LINES) {
                $report['truncated'] = true;
                break;
            }

            $report['lines'][] = $line;
        }

        $report['finished_at'] = gmdate('c');

        update_option(self::REPORT_OPTION, $report, false);
    }
}
