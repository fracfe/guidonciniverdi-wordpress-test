<?php

if (! defined('ABSPATH')) {
	exit('Restricted access');
}

/**
 * Return the UTC timestamp used by feed operations.
 *
 * @return int
 */
function guidoncini_feed_activity_now()
{
	return (int) apply_filters(
		'guidoncini_feed_activity_now',
		current_time('timestamp', true)
	);
}

/**
 * Convert a UTC timestamp to a WordPress-local calendar date.
 *
 * @param int|null $timestamp UTC timestamp, or now.
 * @return string
 */
function guidoncini_feed_activity_local_date($timestamp = null)
{
	$timestamp = null === $timestamp ? guidoncini_feed_activity_now() : (int) $timestamp;
	return wp_date('Y-m-d', $timestamp, wp_timezone());
}

/**
 * Acquire a short-lived atomic option lock.
 *
 * @param string $scope Lock scope.
 * @param int    $ttl   Lock lifetime in seconds.
 * @return array|null Lock descriptor, or null when busy.
 */
function guidoncini_feed_activity_acquire_lock($scope, $ttl = 30)
{
	$key = '_gv_feed_lock_' . md5((string) $scope);
	$now = time();
	$token = wp_generate_uuid4();
	$value = array('token' => $token, 'expires' => $now + max(5, (int) $ttl));

	if (! add_option($key, $value, '', false)) {
		$current = get_option($key);
		if (! is_array($current) || (int) ($current['expires'] ?? 0) >= $now) {
			return null;
		}
		delete_option($key);
		if (! add_option($key, $value, '', false)) {
			return null;
		}
	}

	return array('key' => $key, 'token' => $token);
}

/**
 * Release a lock only when it is still owned by this process.
 *
 * @param array|null $lock Lock descriptor.
 */
function guidoncini_feed_activity_release_lock($lock)
{
	if (! is_array($lock) || empty($lock['key']) || empty($lock['token'])) {
		return;
	}
	$current = get_option($lock['key']);
	if (is_array($current) && hash_equals((string) $current['token'], (string) $lock['token'])) {
		delete_option($lock['key']);
	}
}

/**
 * Find the open daily session for a source post and local date.
 *
 * @param string $session_key Stable source/date key.
 * @return int
 */
function guidoncini_feed_activity_find_open_session($session_key)
{
	$ids = get_posts(array(
		'post_type' => 'gv_feed_activity',
		'post_status' => 'draft',
		'posts_per_page' => 1,
		'orderby' => 'ID',
		'order' => 'ASC',
		'fields' => 'ids',
		'no_found_rows' => true,
		'guidoncini_public_feed' => true,
		'meta_query' => array(
			array(
				'key' => '_gv_feed_session_key',
				'value' => $session_key,
			),
			array(
				'key' => '_gv_feed_queue_status',
				'value' => 'open',
			),
		),
	));
	return empty($ids) ? 0 : (int) $ids[0];
}

/**
 * Capture one content save into its WordPress-local daily session.
 *
 * @param int     $post_id       Source post ID.
 * @param WP_Post $post_before   State before this save.
 * @param int|null $saved_at     UTC save timestamp, or now.
 * @return int Session ID, or zero when it could not be captured.
 */
function guidoncini_feed_activity_capture_session($post_id, $post_before, $saved_at = null)
{
	$saved_at = null === $saved_at ? guidoncini_feed_activity_now() : (int) $saved_at;
	$session_date = guidoncini_feed_activity_local_date($saved_at);
	$session_key = (int) $post_id . ':' . $session_date;
	$lock = guidoncini_feed_activity_acquire_lock('session:' . $session_key);
	if (! $lock) {
		return 0;
	}

	try {
		clean_post_cache($post_id);
		$current = get_post($post_id);
		if (! guidoncini_feed_activity_is_eligible_source($current)) {
			return 0;
		}

		$session_id = guidoncini_feed_activity_find_open_session($session_key);
		if (! $session_id) {
			$session_id = wp_insert_post(array(
				'post_type' => 'gv_feed_activity',
				'post_status' => 'draft',
				'post_title' => sprintf('Sessione %d %s', $post_id, $session_date),
			), true);
			if (is_wp_error($session_id)) {
				return 0;
			}

			update_post_meta($session_id, '_gv_feed_source_post_id', (int) $post_id);
			update_post_meta($session_id, '_gv_feed_session_date', $session_date);
			update_post_meta($session_id, '_gv_feed_session_key', $session_key);
			update_post_meta($session_id, '_gv_feed_edition_year', (string) get_post_meta($post_id, 'anno', true));
			update_post_meta($session_id, '_gv_feed_before_content', wp_slash($post_before->post_content));
			update_post_meta($session_id, '_gv_feed_before_hash', hash('sha256', $post_before->post_content));
			update_post_meta($session_id, '_gv_feed_first_saved_at', $saved_at);
			update_post_meta($session_id, '_gv_feed_queue_status', 'open');
		}

		$last_saved_at = (int) get_post_meta($session_id, '_gv_feed_last_saved_at', true);
		if ($last_saved_at <= $saved_at) {
			update_post_meta($session_id, '_gv_feed_after_content', wp_slash($current->post_content));
			update_post_meta($session_id, '_gv_feed_after_hash', hash('sha256', $current->post_content));
			update_post_meta($session_id, '_gv_feed_last_saved_at', $saved_at);
		}

		return (int) $session_id;
	} finally {
		guidoncini_feed_activity_release_lock($lock);
	}
}

/**
 * Route eligible content updates into daily sessions.
 *
 * @param int          $post_id     Saved post ID.
 * @param WP_Post      $post        Saved post.
 * @param bool         $update      Whether this was an update.
 * @param WP_Post|null $post_before State before the update.
 */
function guidoncini_feed_activity_capture_after_insert($post_id, $post, $update, $post_before)
{
	if (! $update || ! $post_before instanceof WP_Post) {
		return;
	}
	if (! guidoncini_feed_activity_is_eligible_source($post)) {
		return;
	}
	if ('publish' !== $post_before->post_status) {
		return;
	}
	if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
		return;
	}
	if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
		return;
	}
	if ($post_before->post_content === $post->post_content) {
		return;
	}

	guidoncini_feed_activity_capture_session($post_id, $post_before);
}
add_action('wp_after_insert_post', 'guidoncini_feed_activity_capture_after_insert', 20, 4);

/**
 * Consolidate all open sessions older than the supplied local date.
 *
 * @param string|null $today Local date, or today.
 * @return array{queued:int,discarded:int}
 */
function guidoncini_feed_activity_consolidate_sessions($today = null)
{
	$today = $today ?: guidoncini_feed_activity_local_date();
	$session_ids = get_posts(array(
		'post_type' => 'gv_feed_activity',
		'post_status' => 'draft',
		'posts_per_page' => -1,
		'orderby' => 'meta_value ID',
		'order' => 'ASC',
		'meta_key' => '_gv_feed_session_date',
		'fields' => 'ids',
		'no_found_rows' => true,
		'guidoncini_public_feed' => true,
		'meta_query' => array(
			array(
				'key' => '_gv_feed_session_date',
				'value' => $today,
				'compare' => '<',
				'type' => 'DATE',
			),
			array(
				'key' => '_gv_feed_queue_status',
				'value' => 'open',
			),
		),
	));
	$result = array('queued' => 0, 'discarded' => 0);
	$score_config = guidoncini_feed_activity_get_config();
	$feed_config = function_exists('guidoncini_home_activity_feed_get_config')
		? guidoncini_home_activity_feed_get_config()
		: array('score_threshold' => $score_config['threshold']);
	$selection = get_option('gv_feed_home_selection', array());
	$queued_generation = (int) ($selection['generation'] ?? 0);

	foreach ($session_ids as $session_id) {
		$session_key = (string) get_post_meta($session_id, '_gv_feed_session_key', true);
		$lock = guidoncini_feed_activity_acquire_lock('consolidate:' . $session_key);
		if (! $lock) {
			continue;
		}

		try {
			if ('open' !== get_post_meta($session_id, '_gv_feed_queue_status', true)) {
				continue;
			}
			$source_id = (int) get_post_meta($session_id, '_gv_feed_source_post_id', true);
			$source = get_post($source_id);
			$before = (string) get_post_meta($session_id, '_gv_feed_before_content', true);
			$after = (string) get_post_meta($session_id, '_gv_feed_after_content', true);
			$metrics = guidoncini_feed_activity_compare($before, $after, $score_config);
			$image = guidoncini_feed_activity_select_editorial_image($before, $after);

			if (
				! guidoncini_feed_activity_is_eligible_source($source)
				|| $metrics['activity_score'] < (float) $feed_config['score_threshold']
				|| $metrics['images_added'] < 1
				|| null === $image
			) {
				wp_delete_post($session_id, true);
				++$result['discarded'];
				continue;
			}

			$excerpt = guidoncini_feed_activity_select_editorial_text($before, $after, $score_config);
			update_post_meta($session_id, '_gv_feed_activity_at', (int) get_post_meta($session_id, '_gv_feed_last_saved_at', true));
			update_post_meta($session_id, '_gv_feed_activity_score', $metrics['activity_score']);
			update_post_meta($session_id, '_gv_feed_activity_metrics', $metrics);
			update_post_meta($session_id, '_gv_feed_activity_algo_version', (int) $score_config['algorithm_version']);
			update_post_meta($session_id, '_gv_feed_exposure_count', 0);
			update_post_meta($session_id, '_gv_feed_queued_generation', $queued_generation);

			if ($image['id']) {
				set_post_thumbnail($session_id, $image['id']);
				delete_post_meta($session_id, '_gv_feed_image_url');
			} else {
				delete_post_thumbnail($session_id);
				update_post_meta($session_id, '_gv_feed_image_url', $image['url']);
			}

			$updated = wp_update_post(array(
				'ID' => $session_id,
				'post_status' => 'private',
				'post_excerpt' => wp_slash($excerpt),
			), true);
			if (is_wp_error($updated)) {
				continue;
			}

			update_post_meta($session_id, '_gv_feed_queue_status', 'queued');
			delete_post_meta($session_id, '_gv_feed_before_content');
			delete_post_meta($session_id, '_gv_feed_after_content');
			++$result['queued'];
		} finally {
			guidoncini_feed_activity_release_lock($lock);
		}
	}

	return $result;
}
