<?php

if (! defined('ABSPATH')) {
	exit('Restricted access');
}

/**
 * Register the private records used for daily sessions and editorial activities.
 */
function guidoncini_feed_activity_register_post_type()
{
	register_post_type('gv_feed_activity', array(
		'labels' => array(
			'name' => __('Attività feed', 'guidonciniverdi'),
			'singular_name' => __('Attività feed', 'guidonciniverdi'),
		),
		'public' => false,
		'publicly_queryable' => false,
		'exclude_from_search' => true,
		'show_ui' => false,
		'show_in_menu' => false,
		'show_in_rest' => false,
		'query_var' => false,
		'rewrite' => false,
		'has_archive' => false,
		'supports' => array('title', 'excerpt', 'thumbnail'),
		'capabilities' => array(
			'create_posts' => 'do_not_allow',
			'edit_posts' => 'manage_options',
			'delete_posts' => 'manage_options',
			'publish_posts' => 'manage_options',
			'read_private_posts' => 'manage_options',
		),
		'map_meta_cap' => false,
	));
}
add_action('init', 'guidoncini_feed_activity_register_post_type');

/**
 * Register protected, single-value metadata for activity records.
 */
function guidoncini_feed_activity_register_record_meta()
{
	$definitions = array(
		'_gv_feed_source_post_id' => 'integer',
		'_gv_feed_session_date' => 'string',
		'_gv_feed_session_key' => 'string',
		'_gv_feed_edition_year' => 'string',
		'_gv_feed_before_content' => 'string',
		'_gv_feed_after_content' => 'string',
		'_gv_feed_before_hash' => 'string',
		'_gv_feed_after_hash' => 'string',
		'_gv_feed_first_saved_at' => 'integer',
		'_gv_feed_last_saved_at' => 'integer',
		'_gv_feed_activity_at' => 'integer',
		'_gv_feed_activity_score' => 'number',
		'_gv_feed_activity_metrics' => 'object',
		'_gv_feed_activity_algo_version' => 'integer',
		'_gv_feed_queue_status' => 'string',
		'_gv_feed_exposure_count' => 'integer',
		'_gv_feed_last_exposed_on' => 'string',
		'_gv_feed_last_exposed_generation' => 'integer',
		'_gv_feed_queued_generation' => 'integer',
		'_gv_feed_image_url' => 'string',
	);

	foreach ($definitions as $key => $type) {
		register_post_meta('gv_feed_activity', $key, array(
			'type' => $type,
			'single' => true,
			'show_in_rest' => false,
			'auth_callback' => 'guidoncini_feed_activity_can_edit_meta',
		));
	}
}
add_action('init', 'guidoncini_feed_activity_register_record_meta');
