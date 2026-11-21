<?php
/**
 * Admin order item upload list.
 *
 * Data comes from TemplateLoader::render() in $saue_args:
 *   $saue_args['uploads'] list of upload rows with pre-built URLs (OrderUploadDisplay).
 *
 * @var array<string, mixed> $saue_args
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

$saue_uploads = is_array($saue_args['uploads'] ?? null) ? $saue_args['uploads'] : [];

?>
<div class="saue-order-uploads">
	<p class="saue-order-uploads__title"><strong><?php esc_html_e('Add-on uploads', 'dhyan-product-options'); ?></strong></p>
	<ul class="saue-order-uploads__list">
		<?php foreach ($saue_uploads as $saue_upload) : ?>
			<?php
			$saue_label = (string) ($saue_upload['label'] ?? '');

			if ($saue_label === '') {
				$saue_label = sprintf(
					/* translators: %d: field ID */
					__('Upload #%d', 'dhyan-product-options'),
					(int) ($saue_upload['field_id'] ?? 0)
				);
			}

			$saue_available     = ! empty($saue_upload['available']);
			$saue_original_name = (string) ($saue_upload['original_name'] ?? '');
			$saue_extension     = strtolower((string) pathinfo($saue_original_name, PATHINFO_EXTENSION));
			?>
		<li class="saue-order-uploads__item<?php echo esc_attr($saue_available ? '' : ' saue-order-uploads__item--missing'); ?>">
			<span class="saue-order-uploads__icon" data-ext="<?php echo esc_attr($saue_extension); ?>" aria-hidden="true"></span>
			<span class="saue-order-uploads__body">
				<span class="saue-order-uploads__label"><?php echo esc_html($saue_label); ?>:</span>
				<span class="saue-order-uploads__filename">
					<?php echo esc_html($saue_original_name !== '' ? $saue_original_name : __('Unknown file', 'dhyan-product-options')); ?>
				</span>
				<?php if ($saue_available) : ?>
				<span class="saue-order-uploads__size">(<?php echo esc_html((string) ($saue_upload['size_label'] ?? '')); ?>)</span>
				<?php else : ?>
				<span class="saue-order-uploads__missing-note"><?php esc_html_e('File no longer available on the server.', 'dhyan-product-options'); ?></span>
				<?php endif; ?>
			</span>
			<?php if ($saue_available) : ?>
				<?php if (! empty($saue_upload['view_url'])) : ?>
				<a class="button button-small saue-order-uploads__view" href="<?php echo esc_url((string) $saue_upload['view_url']); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e('View', 'dhyan-product-options'); ?>
				</a>
				<?php endif; ?>
				<a class="button button-small saue-order-uploads__download" href="<?php echo esc_url((string) ($saue_upload['download_url'] ?? '')); ?>">
					<?php esc_html_e('Download', 'dhyan-product-options'); ?>
				</a>
			<?php endif; ?>
		</li>
		<?php endforeach; ?>
	</ul>
</div>
