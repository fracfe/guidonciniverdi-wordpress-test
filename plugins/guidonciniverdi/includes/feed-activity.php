<?php

if (! defined('ABSPATH')) {
	exit('Restricted access');
}

/**
 * Return the tunable configuration used by the feed activity comparator.
 *
 * @return array
 */
function guidoncini_feed_activity_get_config()
{
	$defaults = array(
		'algorithm_version' => 1,
		'threshold' => 10.0,
		'max_score' => 100.0,
		'text' => array(
			'max_score' => 45.0,
			'added_weight' => 0.20,
			'removed_weight' => 0.10,
			'replaced_weight' => 0.15,
		),
		'images' => array(
			'max_score' => 60.0,
			'added_weight' => 22.0,
			'removed_weight' => 3.0,
		),
		'gallery_added_weight' => 10.0,
		'visual_added_weights' => array(
			'core/video' => 18.0,
			'core/cover' => 8.0,
			'core/media-text' => 8.0,
			'core/embed' => 8.0,
		),
		'heading_added_weight' => 3.0,
		'structure_added_weight' => 4.0,
		'layout_changed_weight' => 1.0,
		'structure_max_score' => 15.0,
		'significant_structure_blocks' => array(
			'core/columns',
			'core/table',
			'core/details',
			'core/quote',
			'core/buttons',
		),
		'editorial' => array(
			'min_words' => 12,
			'max_words' => 40,
			'min_added_words' => 8,
			'min_added_ratio' => 0.35,
			'narrative_words' => array(
				'abbiamo', 'siamo', 'oggi', 'ieri', 'partiti', 'arrivati',
				'costruito', 'realizzato', 'preparato', 'scoperto', 'visitato',
				'incontrato', 'provato', 'imparato', 'iniziato', 'concluso',
				'impresa', 'missione', 'uscita', 'campo',
			),
		),
	);

	/**
	 * Filter the coefficients and limits used to score a feed activity.
	 *
	 * @param array $config Comparator configuration.
	 */
	$filtered = apply_filters('guidoncini_feed_activity_config', $defaults);
	if (! is_array($filtered)) {
		return $defaults;
	}

	return array_replace_recursive($defaults, $filtered);
}

/**
 * Only administrators may edit the derived activity metadata.
 *
 * The plugin itself writes these values with the metadata API, which does not
 * perform a capability check. This callback protects REST and Custom Fields
 * writes made on behalf of a user.
 *
 * @return bool
 */
function guidoncini_feed_activity_can_edit_meta()
{
	return current_user_can('manage_options');
}

/**
 * Keep the legacy per-page activity metadata registered for compatibility.
 *
 * The daily editorial queue does not read or update these values.
 */
function guidoncini_feed_activity_register_meta()
{
	$common = array(
		'single' => true,
		'show_in_rest' => false,
		'auth_callback' => 'guidoncini_feed_activity_can_edit_meta',
	);

	register_post_meta('post', 'gv_feed_activity_at', array_merge($common, array(
		'type' => 'integer',
		'description' => 'Timestamp UTC dell\'ultima attività significativa.',
	)));
	register_post_meta('post', 'gv_feed_activity_score', array_merge($common, array(
		'type' => 'number',
		'description' => 'Punteggio grezzo dell\'ultima attività significativa.',
	)));
	register_post_meta('post', 'gv_feed_activity_revision_id', array_merge($common, array(
		'type' => 'integer',
		'description' => 'Revisione che rappresenta l\'ultima attività significativa.',
	)));
	register_post_meta('post', 'gv_feed_activity_algo_version', array_merge($common, array(
		'type' => 'integer',
		'description' => 'Versione dell\'algoritmo usato per calcolare lo score.',
	)));
	register_post_meta('post', 'gv_feed_activity_metrics', array_merge($common, array(
		'type' => 'object',
		'description' => 'Metriche componenti dell\'ultima attività significativa.',
	)));
}
add_action('init', 'guidoncini_feed_activity_register_meta');

/**
 * Determine whether a post can be used as a public feed source right now.
 *
 * @param int|WP_Post $post Post ID or object.
 * @return bool
 */
function guidoncini_feed_activity_is_eligible_source($post)
{
	$post = $post instanceof WP_Post ? $post : get_post($post);

	return $post instanceof WP_Post
		&& 'post' === $post->post_type
		&& 'publish' === $post->post_status
		&& has_category('pagina_unica', $post->ID);
}

/**
 * Increment a value in a multiset.
 *
 * @param array  $multiset Multiset to update.
 * @param string $key      Item identity.
 */
function guidoncini_feed_activity_increment(&$multiset, $key)
{
	if ('' === $key) {
		return;
	}

	if (! isset($multiset[$key])) {
		$multiset[$key] = 0;
	}
	++$multiset[$key];
}

/**
 * Normalize an image URL so size/query changes do not look like new media.
 *
 * @param string $url Image URL.
 * @return string
 */
function guidoncini_feed_activity_normalize_image_url($url)
{
	$url = trim(html_entity_decode((string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	if ('' === $url) {
		return '';
	}

	$parts = wp_parse_url($url);
	if (false === $parts || ! isset($parts['path'])) {
		return '';
	}

	$path = preg_replace('/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $parts['path']);
	$host = isset($parts['host']) ? strtolower($parts['host']) : '';

	return 'url:' . $host . $path;
}

/**
 * Add an image to both the comparison multiset and document-order list.
 *
 * @param array  $images      Image multiset.
 * @param array  $image_items Images in document order.
 * @param int    $id          Attachment ID, when available.
 * @param string $url         Source URL, when available.
 */
function guidoncini_feed_activity_add_image(&$images, &$image_items, $id, $url)
{
	$id = (int) $id;
	$url = trim((string) $url);
	$identity = $id
		? 'id:' . $id
		: guidoncini_feed_activity_normalize_image_url($url);
	if ('' === $identity) {
		return;
	}

	guidoncini_feed_activity_increment($images, $identity);
	$image_items[] = array(
		'identity' => $identity,
		'id' => $id,
		'url' => $url,
	);
}

/**
 * Return the first image URL found in an HTML fragment.
 *
 * @param string $html HTML fragment.
 * @return string
 */
function guidoncini_feed_activity_first_html_image_url($html)
{
	$processor = new WP_HTML_Tag_Processor((string) $html);
	if ($processor->next_tag('IMG')) {
		return (string) $processor->get_attribute('src');
	}
	return '';
}

/**
 * Collect images found in arbitrary HTML, including Custom HTML blocks.
 *
 * @param string $html        HTML fragment.
 * @param array  $images      Image multiset.
 * @param array  $image_items Images in document order.
 */
function guidoncini_feed_activity_collect_html_images($html, &$images, &$image_items)
{
	if ('' === trim((string) $html)) {
		return;
	}

	$processor = new WP_HTML_Tag_Processor($html);
	while ($processor->next_tag('IMG')) {
		$class = (string) $processor->get_attribute('class');
		$url = (string) $processor->get_attribute('src');
		if (preg_match('/(?:^|\s)wp-image-(\d+)(?:\s|$)/', $class, $matches)) {
			guidoncini_feed_activity_add_image($images, $image_items, (int) $matches[1], $url);
			continue;
		}

		guidoncini_feed_activity_add_image($images, $image_items, 0, $url);
	}
}

/**
 * Normalize text and split it into Unicode word tokens.
 *
 * @param string $text Raw text.
 * @return string[]
 */
function guidoncini_feed_activity_tokenize($text)
{
	$text = html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	$text = wp_strip_all_tags($text, true);
	$text = preg_replace('/\s+/u', ' ', $text);
	$text = function_exists('mb_strtolower')
		? mb_strtolower($text, 'UTF-8')
		: strtolower($text);

	if (! preg_match_all('/[\p{L}\p{N}]+/u', $text, $matches)) {
		return array();
	}

	return $matches[0];
}

/**
 * Return the layout-relevant subset of block attributes.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function guidoncini_feed_activity_layout_signature($attributes)
{
	$layout = array();
	foreach (array('align', 'layout', 'verticalAlignment', 'width', 'sizeSlug') as $key) {
		if (array_key_exists($key, $attributes)) {
			$layout[$key] = $attributes[$key];
		}
	}

	return wp_json_encode($layout);
}

/**
 * Recursively collect text, image, block and layout features.
 *
 * @param array  $blocks Parsed Gutenberg blocks.
 * @param array  $data   Feature accumulator.
 * @param string $parent Current tree path.
 */
function guidoncini_feed_activity_walk_blocks($blocks, &$data, $parent = '')
{
	foreach ($blocks as $index => $block) {
		$name = isset($block['blockName']) ? $block['blockName'] : null;
		$attrs = isset($block['attrs']) && is_array($block['attrs']) ? $block['attrs'] : array();
		$inner_blocks = isset($block['innerBlocks']) && is_array($block['innerBlocks'])
			? $block['innerBlocks']
			: array();
		$inner_html = isset($block['innerHTML']) ? (string) $block['innerHTML'] : '';
		$path = $parent . '/' . $index;

		if ($name) {
			guidoncini_feed_activity_increment($data['blocks'], $name);
			$data['layouts'][$path . '|' . $name] = guidoncini_feed_activity_layout_signature($attrs);
		}

		$media_handled = false;
		if ('core/image' === $name && ! empty($attrs['id'])) {
			$url = isset($attrs['url']) ? $attrs['url'] : guidoncini_feed_activity_first_html_image_url($inner_html);
			guidoncini_feed_activity_add_image($data['images'], $data['image_items'], $attrs['id'], $url);
			$media_handled = true;
		} elseif (in_array($name, array('core/cover', 'core/media-text'), true)) {
			$media_id = isset($attrs['id']) ? $attrs['id'] : ($attrs['mediaId'] ?? 0);
			$media_url = isset($attrs['url']) ? $attrs['url'] : ($attrs['mediaUrl'] ?? '');
			if ($media_id) {
				if (! $media_url) {
					$media_url = guidoncini_feed_activity_first_html_image_url($inner_html);
				}
				guidoncini_feed_activity_add_image($data['images'], $data['image_items'], $media_id, $media_url);
				$media_handled = true;
			} elseif ($media_url) {
				guidoncini_feed_activity_add_image($data['images'], $data['image_items'], 0, $media_url);
				$media_handled = true;
			}
		} elseif ('core/gallery' === $name && empty($inner_blocks) && ! empty($attrs['ids'])) {
			foreach ((array) $attrs['ids'] as $media_id) {
				guidoncini_feed_activity_add_image($data['images'], $data['image_items'], $media_id, '');
			}
			$media_handled = true;
		}

		if (! $media_handled) {
			guidoncini_feed_activity_collect_html_images($inner_html, $data['images'], $data['image_items']);
		}

		if ('core/paragraph' === $name) {
			$paragraph = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($inner_html, true)));
			if ('' !== $paragraph) {
				$data['paragraphs'][] = $paragraph;
			}
		}

		if (empty($inner_blocks)) {
			$data['text'][] = $inner_html;
		} else {
			guidoncini_feed_activity_walk_blocks($inner_blocks, $data, $path);
		}
	}
}

/**
 * Extract comparable features from Gutenberg content.
 *
 * @param string $content Post content.
 * @return array
 */
function guidoncini_feed_activity_extract_features($content)
{
	$data = array(
		'text' => array(),
		'images' => array(),
		'image_items' => array(),
		'blocks' => array(),
		'layouts' => array(),
		'paragraphs' => array(),
	);

	guidoncini_feed_activity_walk_blocks(parse_blocks((string) $content), $data);

	$tokens = guidoncini_feed_activity_tokenize(implode("\n", $data['text']));
	$data['tokens'] = array_count_values($tokens);
	unset($data['text']);

	return $data;
}

/**
 * Select the last valid image newly present in the final content.
 *
 * @param string $before_content Initial daily content.
 * @param string $after_content  Final daily content.
 * @return array{id:int,url:string}|null
 */
function guidoncini_feed_activity_select_editorial_image($before_content, $after_content)
{
	$before = guidoncini_feed_activity_extract_features($before_content);
	$after = guidoncini_feed_activity_extract_features($after_content);
	$remaining_before = $before['images'];
	$selected = null;

	foreach ($after['image_items'] as $image) {
		$identity = $image['identity'];
		if (! empty($remaining_before[$identity])) {
			--$remaining_before[$identity];
			continue;
		}

		$id = (int) $image['id'];
		$url = esc_url_raw($image['url']);
		if ($id && wp_attachment_is_image($id)) {
			$selected = array('id' => $id, 'url' => '');
		} elseif ('' !== $url) {
			$selected = array('id' => 0, 'url' => $url);
		}
	}

	return $selected;
}

/**
 * Count token overlap between two paragraphs.
 *
 * @param string[] $left  First token list.
 * @param string[] $right Second token list.
 * @return int
 */
function guidoncini_feed_activity_token_overlap($left, $right)
{
	$left_counts = array_count_values($left);
	$right_counts = array_count_values($right);
	$overlap = 0;
	foreach ($left_counts as $token => $count) {
		$overlap += min($count, $right_counts[$token] ?? 0);
	}
	return $overlap;
}

/**
 * Select a conservative excerpt from new or significantly expanded paragraphs.
 *
 * @param string     $before_content Initial daily content.
 * @param string     $after_content  Final daily content.
 * @param array|null $config         Optional comparator configuration.
 * @return string
 */
function guidoncini_feed_activity_select_editorial_text($before_content, $after_content, $config = null)
{
	$config = is_array($config) ? $config : guidoncini_feed_activity_get_config();
	$editorial = $config['editorial'];
	$before = guidoncini_feed_activity_extract_features($before_content);
	$after = guidoncini_feed_activity_extract_features($after_content);
	$exact_before = array();
	$before_tokens = array();

	foreach ($before['paragraphs'] as $paragraph) {
		$tokens = guidoncini_feed_activity_tokenize($paragraph);
		$key = implode(' ', $tokens);
		guidoncini_feed_activity_increment($exact_before, $key);
		$before_tokens[] = $tokens;
	}

	$candidates = array();
	foreach ($after['paragraphs'] as $index => $paragraph) {
		$tokens = guidoncini_feed_activity_tokenize($paragraph);
		$count = count($tokens);
		if ($count < (int) $editorial['min_words']) {
			continue;
		}

		$key = implode(' ', $tokens);
		if (! empty($exact_before[$key])) {
			--$exact_before[$key];
			continue;
		}

		$best_overlap = 0;
		foreach ($before_tokens as $old_tokens) {
			$best_overlap = max(
				$best_overlap,
				guidoncini_feed_activity_token_overlap($old_tokens, $tokens)
			);
		}
		$added = max(0, $count - $best_overlap);
		if (
			$added < (int) $editorial['min_added_words']
			|| ($added / max(1, $count)) < (float) $editorial['min_added_ratio']
		) {
			continue;
		}

		$narrative = count(array_intersect($tokens, $editorial['narrative_words']));
		$candidates[] = array(
			'text' => $paragraph,
			'narrative' => $narrative,
			'added' => $added,
			'index' => $index,
		);
	}

	if (empty($candidates)) {
		return '';
	}

	usort($candidates, function ($left, $right) {
		foreach (array('narrative', 'added', 'index') as $key) {
			if ($left[$key] !== $right[$key]) {
				return $left[$key] > $right[$key] ? -1 : 1;
			}
		}
		return 0;
	});

	return wp_trim_words($candidates[0]['text'], (int) $editorial['max_words'], '…');
}

/**
 * Count additions and removals between two multisets.
 *
 * @param array $before Previous multiset.
 * @param array $after  Current multiset.
 * @return array{added:int,removed:int}
 */
function guidoncini_feed_activity_diff_multisets($before, $after)
{
	$added = 0;
	$removed = 0;
	foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
		$old_count = isset($before[$key]) ? (int) $before[$key] : 0;
		$new_count = isset($after[$key]) ? (int) $after[$key] : 0;
		if ($new_count > $old_count) {
			$added += $new_count - $old_count;
		} elseif ($old_count > $new_count) {
			$removed += $old_count - $new_count;
		}
	}

	return array('added' => $added, 'removed' => $removed);
}

/**
 * Count newly added instances for a list of block types.
 *
 * @param array $before Block multiset before the update.
 * @param array $after  Block multiset after the update.
 * @param array $types  Block types to include.
 * @return int
 */
function guidoncini_feed_activity_count_added_blocks($before, $after, $types)
{
	$count = 0;
	foreach ($types as $type) {
		$count += max(0, ($after[$type] ?? 0) - ($before[$type] ?? 0));
	}

	return $count;
}

/**
 * Compare two post_content values and return score plus component metrics.
 *
 * This function has no persistence side effects and can be reused by a future
 * explicit backfill routine.
 *
 * @param string     $before_content Previous post content.
 * @param string     $after_content  Current post content.
 * @param array|null $config         Optional comparator configuration.
 * @return array
 */
function guidoncini_feed_activity_compare($before_content, $after_content, $config = null)
{
	$config = is_array($config) ? $config : guidoncini_feed_activity_get_config();
	$before = guidoncini_feed_activity_extract_features($before_content);
	$after = guidoncini_feed_activity_extract_features($after_content);

	$text_diff = guidoncini_feed_activity_diff_multisets($before['tokens'], $after['tokens']);
	$replaced = min($text_diff['added'], $text_diff['removed']);
	$added_pure = $text_diff['added'] - $replaced;
	$removed_pure = $text_diff['removed'] - $replaced;

	$text_score = min(
		$config['text']['max_score'],
		($added_pure * $config['text']['added_weight'])
		+ ($removed_pure * $config['text']['removed_weight'])
		+ ($replaced * $config['text']['replaced_weight'])
	);

	$image_diff = guidoncini_feed_activity_diff_multisets($before['images'], $after['images']);
	$image_score = min(
		$config['images']['max_score'],
		($image_diff['added'] * $config['images']['added_weight'])
		+ ($image_diff['removed'] * $config['images']['removed_weight'])
	);

	$galleries_added = guidoncini_feed_activity_count_added_blocks(
		$before['blocks'],
		$after['blocks'],
		array('core/gallery')
	);
	$gallery_score = $galleries_added * $config['gallery_added_weight'];

	$visual_score = 0.0;
	$visual_blocks_added = 0;
	foreach ($config['visual_added_weights'] as $type => $weight) {
		$added = guidoncini_feed_activity_count_added_blocks(
			$before['blocks'],
			$after['blocks'],
			array($type)
		);
		$visual_blocks_added += $added;
		$visual_score += $added * $weight;
	}

	$headings_added = guidoncini_feed_activity_count_added_blocks(
		$before['blocks'],
		$after['blocks'],
		array('core/heading')
	);
	$structures_added = guidoncini_feed_activity_count_added_blocks(
		$before['blocks'],
		$after['blocks'],
		$config['significant_structure_blocks']
	);

	$layout_changes = 0;
	foreach (array_intersect(array_keys($before['layouts']), array_keys($after['layouts'])) as $path) {
		if ($before['layouts'][$path] !== $after['layouts'][$path]) {
			++$layout_changes;
		}
	}

	$structure_score = min(
		$config['structure_max_score'],
		($headings_added * $config['heading_added_weight'])
		+ ($structures_added * $config['structure_added_weight'])
		+ ($layout_changes * $config['layout_changed_weight'])
	);

	$activity_score = min(
		$config['max_score'],
		$text_score + $image_score + $gallery_score + $visual_score + $structure_score
	);

	return array(
		'text_added_pure' => $added_pure,
		'text_removed_pure' => $removed_pure,
		'text_replaced' => $replaced,
		'images_added' => $image_diff['added'],
		'images_removed' => $image_diff['removed'],
		'galleries_added' => $galleries_added,
		'visual_blocks_added' => $visual_blocks_added,
		'headings_added' => $headings_added,
		'structures_added' => $structures_added,
		'layout_changes' => $layout_changes,
		'text_score' => round($text_score, 2),
		'image_score' => round($image_score, 2),
		'gallery_score' => round($gallery_score, 2),
		'visual_score' => round($visual_score, 2),
		'structure_score' => round($structure_score, 2),
		'activity_score' => round($activity_score, 2),
	);
}
