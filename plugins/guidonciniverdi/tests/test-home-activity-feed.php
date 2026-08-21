<?php

class Guidoncini_Home_Activity_Feed_Test extends WP_UnitTestCase
{
	private $category_id;
	private $old_timezone;

	public function set_up()
	{
		parent::set_up();
		$this->old_timezone = get_option('timezone_string');
		update_option('timezone_string', 'Europe/Rome');
		delete_option('gv_feed_home_selection');
		$category = get_category_by_slug('pagina_unica');
		if (! $category) {
			$term = wp_insert_term('Pagina unica', 'category', array('slug' => 'pagina_unica'));
			$this->category_id = $term['term_id'];
		} else {
			$this->category_id = $category->term_id;
		}
	}

	public function tear_down()
	{
		delete_option('gv_feed_home_selection');
		update_option('timezone_string', $this->old_timezone);
		parent::tear_down();
	}

	private function source($year = '2030', $status = 'publish')
	{
		$post_id = self::factory()->post->create(array(
			'post_type' => 'post',
			'post_status' => $status,
			'post_category' => array($this->category_id),
		));
		update_post_meta($post_id, 'anno', $year);
		return $post_id;
	}

	private function activity($source_id, $score, $activity_at, $image = true, $queued_generation = 0)
	{
		$activity_id = self::factory()->post->create(array(
			'post_type' => 'gv_feed_activity',
			'post_status' => 'private',
		));
		update_post_meta($activity_id, '_gv_feed_source_post_id', $source_id);
		update_post_meta($activity_id, '_gv_feed_edition_year', get_post_meta($source_id, 'anno', true));
		update_post_meta($activity_id, '_gv_feed_activity_score', $score);
		update_post_meta($activity_id, '_gv_feed_activity_at', $activity_at);
		update_post_meta($activity_id, '_gv_feed_queue_status', 'queued');
		update_post_meta($activity_id, '_gv_feed_exposure_count', 0);
		update_post_meta($activity_id, '_gv_feed_queued_generation', $queued_generation);
		if ($image) {
			update_post_meta($activity_id, '_gv_feed_image_url', 'https://example.test/activity-' . $activity_id . '.jpg');
		}
		return $activity_id;
	}

	public function test_time_ed_exposure_decay()
	{
		$now = 2000000000;
		$this->assertEqualsWithDelta(40, guidoncini_home_activity_feed_calculate_rank(80, $now - 14 * DAY_IN_SECONDS, 0, $now), 0.00001);
		$this->assertEqualsWithDelta(80, guidoncini_home_activity_feed_calculate_rank(80, $now, 0, $now), 0.00001);
		$this->assertEqualsWithDelta(20, guidoncini_home_activity_feed_calculate_rank(80, $now, 1, $now), 0.00001);
		$this->assertEqualsWithDelta(80 / 9, guidoncini_home_activity_feed_calculate_rank(80, $now, 2, $now), 0.00001);
		$this->assertEqualsWithDelta(5, guidoncini_home_activity_feed_calculate_rank(80, $now, 3, $now), 0.00001);
		$this->assertNull(guidoncini_home_activity_feed_calculate_rank(80, $now - 91 * DAY_IN_SECONDS, 0, $now));
	}

	public function test_configurazione_filtrabile_e_massimo_sei()
	{
		$filter = function ($config) {
			$config['exposure_exponent'] = 1.5;
			$config['fairness_selection_gap'] = 3;
			$config['max_results'] = 99;
			return $config;
		};
		add_filter('guidoncini_home_activity_feed_config', $filter);
		$config = guidoncini_home_activity_feed_get_config();
		$this->assertSame(1.5, $config['exposure_exponent']);
		$this->assertSame(3, $config['fairness_selection_gap']);
		$this->assertSame(6, $config['max_results']);
		remove_filter('guidoncini_home_activity_feed_config', $filter);
	}

	public function test_selezione_massimo_sei_e_una_per_squadriglia()
	{
		$now = strtotime('2030-05-10 10:00:00 UTC');
		$sources = array();
		for ($score = 20; $score <= 27; ++$score) {
			$source = $this->source();
			$sources[] = $source;
			$this->activity($source, $score, $now);
		}
		$this->activity($sources[7], 100, $now);

		$selection = guidoncini_home_activity_feed_generate_selection(false, $now, '2030');
		$this->assertCount(6, $selection['activity_ids']);
		$selected_sources = array_map(function ($id) {
			return (int) get_post_meta($id, '_gv_feed_source_post_id', true);
		}, $selection['activity_ids']);
		$this->assertCount(6, array_unique($selected_sources));
	}

	public function test_fairness_occupa_il_sesto_slot()
	{
		$now = strtotime('2030-05-10 10:00:00 UTC');
		update_option('gv_feed_home_selection', array(
			'date' => '2030-05-09',
			'generation' => 2,
			'activity_ids' => array(),
			'exposures_applied' => true,
		), false);
		for ($score = 100; $score >= 60; $score -= 10) {
			$this->activity($this->source(), $score, $now, true, 2);
		}
		$normal = $this->activity($this->source(), 50, $now, true, 2);
		$fair = $this->activity($this->source(), 10, $now, true, 0);

		$selection = guidoncini_home_activity_feed_generate_selection(false, $now, '2030');
		$this->assertContains($fair, $selection['activity_ids']);
		$this->assertNotContains($normal, $selection['activity_ids']);
	}

	public function test_esposizione_viene_incrementata_una_sola_volta_al_giorno()
	{
		$now = strtotime('2030-05-10 10:00:00 UTC');
		$activity_id = $this->activity($this->source(), 50, $now);
		$selection = guidoncini_home_activity_feed_generate_selection(false, $now, '2030');
		$this->assertSame(1, (int) get_post_meta($activity_id, '_gv_feed_exposure_count', true));

		$selection['exposures_applied'] = false;
		guidoncini_home_activity_feed_store_selection($selection);
		guidoncini_home_activity_feed_generate_selection(false, $now, '2030');
		$this->assertSame(1, (int) get_post_meta($activity_id, '_gv_feed_exposure_count', true));
	}

	public function test_selezione_resta_stabile_nella_stessa_data()
	{
		$now = strtotime('2030-05-10 10:00:00 UTC');
		$first = $this->activity($this->source(), 20, $now);
		$selection = guidoncini_home_activity_feed_generate_selection(false, $now, '2030');
		$this->activity($this->source(), 100, $now);
		$again = guidoncini_home_activity_feed_generate_selection(false, $now, '2030');
		$this->assertSame(array($first), $selection['activity_ids']);
		$this->assertSame($selection['activity_ids'], $again['activity_ids']);
	}

	public function test_candidati_escludono_anno_stato_immagine_e_cutoff_non_validi()
	{
		$now = strtotime('2030-05-10 10:00:00 UTC');
		$valid = $this->activity($this->source(), 50, $now);
		$this->activity($this->source('2029'), 100, $now);
		$this->activity($this->source(), 100, $now - 91 * DAY_IN_SECONDS);
		$this->activity($this->source(), 100, $now, false);
		$this->activity($this->source('2030', 'draft'), 100, $now);

		$candidates = guidoncini_home_activity_feed_get_candidates($now, '2030');
		$this->assertSame(array($valid), wp_list_pluck(wp_list_pluck($candidates, 'activity'), 'ID'));
	}

	public function test_sorgenti_non_pubblicate_sono_escluse_da_candidati_e_selezione_salvata()
	{
		$now = strtotime('2030-05-10 10:00:00 UTC');
		foreach (array('draft', 'pending', 'private', 'trash') as $status) {
			$source = $this->source('2030', 'publish');
			$activity_id = $this->activity($source, 100, $now);
			wp_update_post(array('ID' => $source, 'post_status' => $status));

			$this->assertNull(guidoncini_home_activity_feed_build_candidate(
				$activity_id,
				'2030',
				$now,
				guidoncini_home_activity_feed_get_config()
			));
			update_option('gv_feed_home_selection', array(
				'date' => guidoncini_feed_activity_local_date($now),
				'activity_ids' => array($activity_id),
				'exposures_applied' => true,
			), false);
			$this->assertSame(array(), guidoncini_home_activity_feed_get_items(false));
		}
	}

	public function test_render_non_mostra_card_se_la_sorgente_selezionata_diventa_draft()
	{
		$now = guidoncini_feed_activity_now();
		$year = guidoncini_home_activity_feed_get_current_year();
		$source = $this->source($year);
		$activity_id = $this->activity($source, 100, $now);
		update_option('gv_feed_home_selection', array(
			'date' => guidoncini_feed_activity_local_date($now),
			'activity_ids' => array($activity_id),
			'exposures_applied' => true,
		), false);
		wp_update_post(array('ID' => $source, 'post_status' => 'draft'));

		$block_name = 'guidonciniverdi-blocks/activity-feed';
		if (! WP_Block_Type_Registry::get_instance()->is_registered($block_name)) {
			register_block_type(dirname(__DIR__, 2) . '/guidonciniverdi-blocks/build/activity-feed');
		}
		$html = do_blocks('<!-- wp:' . $block_name . ' /-->');

		$this->assertStringNotContainsString('gv-activity-feed__card', $html);
		$this->assertStringContainsString('gv-activity-feed__empty', $html);
	}

	public function test_vecchi_meta_sulla_pagina_non_entrano_nella_coda()
	{
		$now = strtotime('2030-05-10 10:00:00 UTC');
		$source = $this->source();
		update_post_meta($source, 'gv_feed_activity_at', $now);
		update_post_meta($source, 'gv_feed_activity_score', 100);
		$this->assertSame(array(), guidoncini_home_activity_feed_get_candidates($now, '2030'));
	}

	public function test_attivita_oltre_cutoff_viene_conservata_come_expired()
	{
		$now = strtotime('2030-05-10 10:00:00 UTC');
		$activity_id = $this->activity($this->source(), 100, $now - 91 * DAY_IN_SECONDS);

		$this->assertSame(1, guidoncini_home_activity_feed_expire_activities($now, '2030'));
		$this->assertSame('expired', get_post_meta($activity_id, '_gv_feed_queue_status', true));
		$this->assertNotNull(get_post($activity_id));
	}

	public function test_prossimo_cron_rispetta_orario_locale_e_dst()
	{
		$now = strtotime('2026-03-28 23:30:00 UTC');
		$next = guidoncini_home_activity_feed_next_cron_timestamp($now);
		$this->assertSame('2026-03-30 00:15', wp_date('Y-m-d H:i', $next, wp_timezone()));
	}
}
