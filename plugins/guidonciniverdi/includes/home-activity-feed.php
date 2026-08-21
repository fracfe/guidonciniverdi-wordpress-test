<?php

if (! defined('ABSPATH')) {
	exit('Restricted access');
}

function guidoncini_home_activity_feed_get_config()
{
	$defaults = array(
		'algorithm_version' => 2,
		'half_life_days' => 14.0,
		'cutoff_days' => 90.0,
		'exposure_exponent' => 2.0,
		'score_threshold' => 10.0,
		'fairness_selection_gap' => 2,
		'max_results' => 6,
	);
	$config = apply_filters('guidoncini_home_activity_feed_config', $defaults);
	$config = is_array($config) ? wp_parse_args($config, $defaults) : $defaults;

	return array(
		'algorithm_version' => max(1, (int) $config['algorithm_version']),
		'half_life_days' => max(0.01, (float) $config['half_life_days']),
		'cutoff_days' => max(0.0, (float) $config['cutoff_days']),
		'exposure_exponent' => max(0.0, (float) $config['exposure_exponent']),
		'score_threshold' => max(0.0, (float) $config['score_threshold']),
		'fairness_selection_gap' => max(1, (int) $config['fairness_selection_gap']),
		'max_results' => max(1, min($defaults['max_results'], (int) $config['max_results'])),
	);
}

function guidoncini_home_activity_feed_get_current_year()
{
	return (string) apply_filters('guidoncini_home_activity_feed_current_year', wp_date('Y'));
}

function guidoncini_home_activity_feed_calculate_rank($activity_score, $activity_at, $exposure_count = 0, $now = null, $config = null)
{
	$config = is_array($config) ? wp_parse_args($config, guidoncini_home_activity_feed_get_config()) : guidoncini_home_activity_feed_get_config();
	$score = (float) $activity_score;
	$timestamp = (int) $activity_at;
	$now = null === $now ? guidoncini_feed_activity_now() : (int) $now;
	if ($score <= 0 || $timestamp <= 0) {
		return null;
	}

	$age_days = max(0.0, ($now - $timestamp) / DAY_IN_SECONDS);
	if ($age_days > (float) $config['cutoff_days']) {
		return null;
	}

	$time_decay = pow(2, -$age_days / max(0.01, (float) $config['half_life_days']));
	$exposure_decay = 1 / pow(1 + max(0, (int) $exposure_count), (float) $config['exposure_exponent']);
	return $score * $time_decay * $exposure_decay;
}

function guidoncini_home_activity_feed_get_image($activity_id)
{
	$image_id = (int) get_post_thumbnail_id($activity_id);
	if ($image_id && wp_attachment_is_image($image_id) && wp_get_attachment_image_src($image_id, 'large')) {
		return array('id' => $image_id, 'url' => '');
	}
	$url = esc_url_raw((string) get_post_meta($activity_id, '_gv_feed_image_url', true));
	return '' === $url ? null : array('id' => 0, 'url' => $url);
}

function guidoncini_home_activity_feed_build_candidate($activity_id, $year, $now, $config)
{
	$activity = get_post($activity_id);
	if (! $activity instanceof WP_Post || 'gv_feed_activity' !== $activity->post_type || 'private' !== $activity->post_status) {
		return null;
	}
	if ('queued' !== get_post_meta($activity_id, '_gv_feed_queue_status', true)) {
		return null;
	}

	$source_id = (int) get_post_meta($activity_id, '_gv_feed_source_post_id', true);
	$source = get_post($source_id);
	if (
		! guidoncini_feed_activity_is_eligible_source($source)
		|| (string) get_post_meta($source_id, 'anno', true) !== (string) $year
	) {
		return null;
	}

	$image = guidoncini_home_activity_feed_get_image($activity_id);
	if (null === $image) {
		return null;
	}

	$activity_at = (int) get_post_meta($activity_id, '_gv_feed_activity_at', true);
	$score = (float) get_post_meta($activity_id, '_gv_feed_activity_score', true);
	$exposures = (int) get_post_meta($activity_id, '_gv_feed_exposure_count', true);
	$rank = guidoncini_home_activity_feed_calculate_rank($score, $activity_at, $exposures, $now, $config);
	if (null === $rank || $score < (float) $config['score_threshold']) {
		return null;
	}

	return array(
		'activity' => $activity,
		'source' => $source,
		'image' => $image,
		'activity_at' => $activity_at,
		'activity_score' => $score,
		'exposure_count' => $exposures,
		'last_exposed_on' => (string) get_post_meta($activity_id, '_gv_feed_last_exposed_on', true),
		'last_exposed_generation' => (int) get_post_meta($activity_id, '_gv_feed_last_exposed_generation', true),
		'queued_generation' => (int) get_post_meta($activity_id, '_gv_feed_queued_generation', true),
		'rank' => $rank,
	);
}

function guidoncini_home_activity_feed_get_candidates($now = null, $year = null)
{
	$now = null === $now ? guidoncini_feed_activity_now() : (int) $now;
	$year = null === $year ? guidoncini_home_activity_feed_get_current_year() : (string) $year;
	$config = guidoncini_home_activity_feed_get_config();
	$cutoff = (int) floor($now - ((float) $config['cutoff_days'] * DAY_IN_SECONDS));
	$ids = get_posts(array(
		'post_type' => 'gv_feed_activity',
		'post_status' => 'private',
		'posts_per_page' => -1,
		'orderby' => 'ID',
		'order' => 'ASC',
		'fields' => 'ids',
		'no_found_rows' => true,
		'guidoncini_public_feed' => true,
		'meta_query' => array(
			'relation' => 'AND',
			array('key' => '_gv_feed_queue_status', 'value' => 'queued'),
			array('key' => '_gv_feed_edition_year', 'value' => $year),
			array('key' => '_gv_feed_activity_score', 'value' => $config['score_threshold'], 'compare' => '>=', 'type' => 'NUMERIC'),
			array('key' => '_gv_feed_activity_at', 'value' => $cutoff, 'compare' => '>=', 'type' => 'NUMERIC'),
		),
	));

	$candidates = array();
	foreach ($ids as $id) {
		$candidate = guidoncini_home_activity_feed_build_candidate($id, $year, $now, $config);
		if ($candidate) {
			$candidates[] = $candidate;
		}
	}

	usort($candidates, function ($left, $right) {
		if ($left['rank'] !== $right['rank']) {
			return $left['rank'] > $right['rank'] ? -1 : 1;
		}
		if ($left['exposure_count'] !== $right['exposure_count']) {
			return $left['exposure_count'] <=> $right['exposure_count'];
		}
		if ($left['activity_at'] !== $right['activity_at']) {
			return $left['activity_at'] > $right['activity_at'] ? -1 : 1;
		}
		return $left['activity']->ID <=> $right['activity']->ID;
	});

	return $candidates;
}

function guidoncini_home_activity_feed_store_selection($selection)
{
	if (false === get_option('gv_feed_home_selection', false)) {
		if (add_option('gv_feed_home_selection', $selection, '', false)) {
			return;
		}
	}
	update_option('gv_feed_home_selection', $selection, false);
}

function guidoncini_home_activity_feed_expire_activities($now = null, $year = null)
{
	$now = null === $now ? guidoncini_feed_activity_now() : (int) $now;
	$year = null === $year ? guidoncini_home_activity_feed_get_current_year() : (string) $year;
	$config = guidoncini_home_activity_feed_get_config();
	$cutoff = (int) floor($now - ((float) $config['cutoff_days'] * DAY_IN_SECONDS));
	$ids = get_posts(array(
		'post_type' => 'gv_feed_activity',
		'post_status' => 'private',
		'posts_per_page' => -1,
		'fields' => 'ids',
		'no_found_rows' => true,
		'guidoncini_public_feed' => true,
		'meta_key' => '_gv_feed_queue_status',
		'meta_value' => 'queued',
	));
	$expired = 0;
	foreach ($ids as $id) {
		$activity_year = (string) get_post_meta($id, '_gv_feed_edition_year', true);
		$activity_at = (int) get_post_meta($id, '_gv_feed_activity_at', true);
		if ($activity_year === $year && $activity_at >= $cutoff) {
			continue;
		}
		update_post_meta($id, '_gv_feed_queue_status', 'expired');
		++$expired;
	}
	return $expired;
}

function guidoncini_home_activity_feed_apply_exposures($selection)
{
	$date = (string) ($selection['date'] ?? '');
	$generation = (int) ($selection['generation'] ?? 0);
	foreach ((array) ($selection['activity_ids'] ?? array()) as $activity_id) {
		$activity_id = (int) $activity_id;
		if ((string) get_post_meta($activity_id, '_gv_feed_last_exposed_on', true) === $date) {
			continue;
		}
		update_post_meta($activity_id, '_gv_feed_exposure_count', (int) get_post_meta($activity_id, '_gv_feed_exposure_count', true) + 1);
		update_post_meta($activity_id, '_gv_feed_last_exposed_on', $date);
		update_post_meta($activity_id, '_gv_feed_last_exposed_generation', $generation);
	}
	$selection['exposures_applied'] = true;
	guidoncini_home_activity_feed_store_selection($selection);
	return $selection;
}

function guidoncini_home_activity_feed_generate_selection($force = false, $now = null, $year = null)
{
	$now = null === $now ? guidoncini_feed_activity_now() : (int) $now;
	$date = guidoncini_feed_activity_local_date($now);
	$year = null === $year ? guidoncini_home_activity_feed_get_current_year() : (string) $year;
	$config = guidoncini_home_activity_feed_get_config();
	$existing = get_option('gv_feed_home_selection', array());
	$is_current = is_array($existing) && ($existing['date'] ?? '') === $date;

	if ($is_current && ! $force) {
		return empty($existing['exposures_applied'])
			? guidoncini_home_activity_feed_apply_exposures($existing)
			: $existing;
	}

	$generation = $is_current ? max(1, (int) ($existing['generation'] ?? 1)) : (int) ($existing['generation'] ?? 0) + 1;
	$candidates = guidoncini_home_activity_feed_get_candidates($now, $year);
	$selected = array();
	$selected_sources = array();
	$normal_slots = min(5, (int) $config['max_results']);

	foreach ($candidates as $candidate) {
		$source_id = $candidate['source']->ID;
		if (isset($selected_sources[$source_id])) {
			continue;
		}
		$selected[] = $candidate;
		$selected_sources[$source_id] = true;
		if (count($selected) >= $normal_slots) {
			break;
		}
	}

	if ((int) $config['max_results'] >= 6 && count($selected) >= 5) {
		$fairness = array();
		foreach ($candidates as $candidate) {
			$source_id = $candidate['source']->ID;
			if (isset($selected_sources[$source_id])) {
				continue;
			}
			$reference = max($candidate['last_exposed_generation'], $candidate['queued_generation']);
			$wait = max(0, $generation - $reference);
			if ($wait < (int) $config['fairness_selection_gap']) {
				continue;
			}
			$candidate['fairness_wait'] = $wait;
			$fairness[] = $candidate;
		}

		usort($fairness, function ($left, $right) {
			if ($left['fairness_wait'] !== $right['fairness_wait']) {
				return $left['fairness_wait'] > $right['fairness_wait'] ? -1 : 1;
			}
			if ($left['exposure_count'] !== $right['exposure_count']) {
				return $left['exposure_count'] <=> $right['exposure_count'];
			}
			if ($left['activity_score'] !== $right['activity_score']) {
				return $left['activity_score'] > $right['activity_score'] ? -1 : 1;
			}
			return $left['activity']->ID <=> $right['activity']->ID;
		});

		if (! empty($fairness)) {
			$selected[] = $fairness[0];
			$selected_sources[$fairness[0]['source']->ID] = true;
		}
	}

	foreach ($candidates as $candidate) {
		if (count($selected) >= (int) $config['max_results']) {
			break;
		}
		$source_id = $candidate['source']->ID;
		if (isset($selected_sources[$source_id])) {
			continue;
		}
		$selected[] = $candidate;
		$selected_sources[$source_id] = true;
	}

	$selection = array(
		'date' => $date,
		'activity_ids' => array_map(function ($candidate) {
			return (int) $candidate['activity']->ID;
		}, $selected),
		'generated_at' => $now,
		'generation' => $generation,
		'algo_version' => (int) $config['algorithm_version'],
		'exposures_applied' => false,
	);
	guidoncini_home_activity_feed_store_selection($selection);
	return guidoncini_home_activity_feed_apply_exposures($selection);
}

function guidoncini_home_activity_feed_next_cron_timestamp($now = null)
{
	$now = null === $now ? guidoncini_feed_activity_now() : (int) $now;
	$local_now = (new DateTimeImmutable('@' . $now))->setTimezone(wp_timezone());
	$next = $local_now->setTime(0, 15, 0);
	if ($next->getTimestamp() <= $now) {
		$next = $next->modify('+1 day');
	}
	return $next->getTimestamp();
}

function guidoncini_home_activity_feed_schedule_next_event()
{
	if (! wp_next_scheduled('guidoncini_feed_daily_event')) {
		wp_schedule_single_event(guidoncini_home_activity_feed_next_cron_timestamp(), 'guidoncini_feed_daily_event');
	}
}
add_action('init', 'guidoncini_home_activity_feed_schedule_next_event', 30);

function guidoncini_home_activity_feed_run_daily_cycle($force_selection = false)
{
	$today = guidoncini_feed_activity_local_date();
	$lock = guidoncini_feed_activity_acquire_lock('daily-cycle:' . $today, 120);
	if (! $lock) {
		return false;
	}

	try {
		guidoncini_feed_activity_consolidate_sessions($today);
		guidoncini_home_activity_feed_expire_activities();
		guidoncini_home_activity_feed_generate_selection($force_selection);
		return true;
	} finally {
		guidoncini_feed_activity_release_lock($lock);
		guidoncini_home_activity_feed_schedule_next_event();
	}
}

function guidoncini_home_activity_feed_cron_callback()
{
	guidoncini_home_activity_feed_run_daily_cycle(false);
}
add_action('guidoncini_feed_daily_event', 'guidoncini_home_activity_feed_cron_callback');

function guidoncini_home_activity_feed_lazy_recovery($force = false)
{
	$selection = get_option('gv_feed_home_selection', array());
	$today = guidoncini_feed_activity_local_date();
	if (! $force && is_array($selection) && ($selection['date'] ?? '') === $today && ! empty($selection['exposures_applied'])) {
		return;
	}
	guidoncini_home_activity_feed_run_daily_cycle($force);
}

function guidoncini_home_activity_feed_get_items($allow_recovery = true)
{
	if ($allow_recovery) {
		guidoncini_home_activity_feed_lazy_recovery(false);
	}

	$selection = get_option('gv_feed_home_selection', array());
	$ids = is_array($selection) ? array_map('intval', (array) ($selection['activity_ids'] ?? array())) : array();
	$year = guidoncini_home_activity_feed_get_current_year();
	$now = guidoncini_feed_activity_now();
	$config = guidoncini_home_activity_feed_get_config();
	$items = array();

	foreach ($ids as $id) {
		$candidate = guidoncini_home_activity_feed_build_candidate($id, $year, $now, $config);
		if ($candidate) {
			$items[] = $candidate;
		}
	}

	if ($allow_recovery && count($items) !== count($ids)) {
		guidoncini_home_activity_feed_lazy_recovery(true);
		return guidoncini_home_activity_feed_get_items(false);
	}

	return array_slice($items, 0, (int) $config['max_results']);
}

function guidoncini_home_activity_feed_unschedule_events()
{
	while ($timestamp = wp_next_scheduled('guidoncini_feed_daily_event')) {
		wp_unschedule_event($timestamp, 'guidoncini_feed_daily_event');
	}
}
