<?php

if (! function_exists('guidoncini_home_activity_feed_get_items')) {
	return;
}

$items = array_values(array_filter(
	guidoncini_home_activity_feed_get_items(),
	function ($item) {
		return isset($item['source'])
			&& function_exists('guidoncini_feed_activity_is_eligible_source')
			&& guidoncini_feed_activity_is_eligible_source($item['source']);
	}
));
?>
<section <?php echo get_block_wrapper_attributes(); ?>>
	<h2 class="gv-activity-feed__title"><?php esc_html_e('Avventure in corso', 'guidonciniverdi-blocks'); ?></h2>
	<?php if (empty($items)) : ?>
		<p class="gv-activity-feed__empty">
			<?php esc_html_e('Non ci sono ancora nuove attività da mostrare.', 'guidonciniverdi-blocks'); ?>
		</p>
	<?php else : ?>
		<div class="gv-activity-feed__grid">
			<?php foreach ($items as $item) :
				$activity = $item['activity'];
				$source = $item['source'];
				$source_id = $source->ID;
				$squadriglia = get_post_meta($source_id, 'squadriglia', true);
				$gruppo = get_post_meta($source_id, 'gruppo', true);
				$specialita = get_post_meta($source_id, 'specialita', true);
				$title = $squadriglia ?: get_the_title($source);
				$excerpt = trim((string) $activity->post_excerpt);
				$activity_ago = human_time_diff($item['activity_at'], current_time('timestamp', true));
				?>
				<article class="gv-activity-feed__card">
					<a class="gv-activity-feed__link" href="<?php echo esc_url(get_permalink($source)); ?>">
						<div class="gv-activity-feed__image">
							<?php if ($item['image']['id']) : ?>
								<?php echo wp_get_attachment_image($item['image']['id'], 'large', false, array('loading' => 'lazy')); ?>
							<?php else : ?>
								<img src="<?php echo esc_url($item['image']['url']); ?>" alt="<?php echo esc_attr(sprintf(__('Attività della squadriglia %s', 'guidonciniverdi-blocks'), $title)); ?>" loading="lazy">
							<?php endif; ?>
						</div>
						<div class="gv-activity-feed__content">
							<h3 class="gv-activity-feed__squadriglia"><?php echo esc_html($title); ?></h3>
							<?php if ($gruppo || $specialita) : ?>
								<p class="gv-activity-feed__details">
									<?php echo esc_html(implode(' · ', array_filter(array($gruppo, $specialita)))); ?>
								</p>
							<?php endif; ?>
							<?php if ($excerpt) : ?>
								<p class="gv-activity-feed__excerpt"><?php echo esc_html($excerpt); ?></p>
							<?php endif; ?>
							<p class="gv-activity-feed__time">
								<?php
								printf(
									/* translators: %s: human-readable time difference. */
									esc_html__('Aggiornata %s fa', 'guidonciniverdi-blocks'),
									esc_html($activity_ago)
								);
								?>
							</p>
						</div>
					</a>
				</article>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</section>
