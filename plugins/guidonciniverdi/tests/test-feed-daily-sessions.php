<?php

class Guidoncini_Feed_Daily_Sessions_Test extends WP_UnitTestCase
{
	private $category_id;
	private $old_timezone;

	public function set_up()
	{
		parent::set_up();
		$this->old_timezone = get_option('timezone_string');
		update_option('timezone_string', 'Europe/Rome');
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
		update_option('timezone_string', $this->old_timezone);
		parent::tear_down();
	}

	private function paragraph($text)
	{
		return '<!-- wp:paragraph --><p>' . esc_html($text) . '</p><!-- /wp:paragraph -->';
	}

	private function image($number)
	{
		return '<!-- wp:image --><figure class="wp-block-image"><img src="https://example.test/foto-'
			. (int) $number . '.jpg"/></figure><!-- /wp:image -->';
	}

	private function source($content = '', $status = 'publish')
	{
		$post_id = self::factory()->post->create(array(
			'post_type' => 'post',
			'post_status' => $status,
			'post_category' => array($this->category_id),
			'post_content' => $content,
		));
		update_post_meta($post_id, 'anno', '2030');
		return $post_id;
	}

	private function at_time($timestamp, $callback)
	{
		$filter = function () use ($timestamp) {
			return $timestamp;
		};
		add_filter('guidoncini_feed_activity_now', $filter);
		try {
			return $callback();
		} finally {
			remove_filter('guidoncini_feed_activity_now', $filter);
		}
	}

	public function test_primo_e_secondo_salvataggio_condividono_before_e_aggiornano_after()
	{
		$initial = $this->paragraph('Contenuto iniziale');
		$post_id = $this->source($initial);
		$timestamp = strtotime('2030-05-10 12:00:00 UTC');

		$this->at_time($timestamp, function () use ($post_id) {
			wp_update_post(array('ID' => $post_id, 'post_content' => $this->paragraph('Prima modifica del giorno')));
			wp_update_post(array('ID' => $post_id, 'post_content' => $this->paragraph('Versione finale del giorno')));
		});

		$session_id = guidoncini_feed_activity_find_open_session($post_id . ':2030-05-10');
		$this->assertGreaterThan(0, $session_id);
		$this->assertSame($initial, get_post_meta($session_id, '_gv_feed_before_content', true));
		$this->assertSame(get_post($post_id)->post_content, get_post_meta($session_id, '_gv_feed_after_content', true));
	}

	public function test_mezzanotte_wordpress_crea_due_sessioni()
	{
		$post_id = $this->source($this->paragraph('Inizio'));
		$this->at_time(strtotime('2030-05-10 21:59:00 UTC'), function () use ($post_id) {
			wp_update_post(array('ID' => $post_id, 'post_content' => $this->paragraph('Prima di mezzanotte')));
		});
		$before_midnight = get_post($post_id)->post_content;
		$this->at_time(strtotime('2030-05-10 22:01:00 UTC'), function () use ($post_id) {
			wp_update_post(array('ID' => $post_id, 'post_content' => $this->paragraph('Dopo mezzanotte')));
		});

		$this->assertGreaterThan(0, guidoncini_feed_activity_find_open_session($post_id . ':2030-05-10'));
		$second = guidoncini_feed_activity_find_open_session($post_id . ':2030-05-11');
		$this->assertGreaterThan(0, $second);
		$this->assertSame($before_midnight, get_post_meta($second, '_gv_feed_before_content', true));
	}

	public function test_data_sessione_usa_timezone_wordpress()
	{
		$this->assertSame('2026-03-29', guidoncini_feed_activity_local_date(strtotime('2026-03-28 23:30:00 UTC')));
	}

	public function test_modifica_solo_titolo_non_crea_sessione()
	{
		$post_id = $this->source($this->paragraph('Contenuto'));
		wp_update_post(array('ID' => $post_id, 'post_title' => 'Titolo nuovo'));
		$this->assertSame(0, guidoncini_feed_activity_find_open_session($post_id . ':' . guidoncini_feed_activity_local_date()));
	}

	public function test_bozza_mai_pubblicata_non_crea_sessione()
	{
		$post_id = $this->source($this->paragraph('Contenuto iniziale'), 'draft');
		wp_update_post(array(
			'ID' => $post_id,
			'post_content' => $this->paragraph('Molto testo preparatorio') . $this->image(1),
		));

		$this->assertSame(0, guidoncini_feed_activity_find_open_session($post_id . ':' . guidoncini_feed_activity_local_date()));
	}

	public function test_prima_pubblicazione_stabilisce_il_baseline()
	{
		$post_id = $this->source($this->paragraph('Prima bozza'), 'draft');
		$draft = $this->paragraph('Contenuto preparato in bozza') . $this->image(1);
		wp_update_post(array('ID' => $post_id, 'post_content' => $draft));

		$published_baseline = $draft . $this->paragraph('Ultima modifica prima della pubblicazione');
		wp_update_post(array(
			'ID' => $post_id,
			'post_status' => 'publish',
			'post_content' => $published_baseline,
		));
		$published_baseline = get_post($post_id)->post_content;
		$this->assertSame(0, guidoncini_feed_activity_find_open_session($post_id . ':' . guidoncini_feed_activity_local_date()));

		wp_update_post(array(
			'ID' => $post_id,
			'post_content' => $published_baseline . $this->image(2),
		));
		$session_id = guidoncini_feed_activity_find_open_session($post_id . ':' . guidoncini_feed_activity_local_date());
		$this->assertGreaterThan(0, $session_id);
		$this->assertSame($published_baseline, get_post_meta($session_id, '_gv_feed_before_content', true));
	}

	public function test_consolidamento_scartata_sessione_se_sorgente_non_e_piu_pubblicata()
	{
		foreach (array('draft', 'pending', 'private', 'trash') as $index => $status) {
			$post_id = $this->source('');
			$this->at_time(strtotime('2030-05-10 12:00:00 UTC'), function () use ($post_id, $index) {
				wp_update_post(array('ID' => $post_id, 'post_content' => $this->image($index + 1)));
			});
			if ('trash' === $status) {
				wp_trash_post($post_id);
			} else {
				wp_update_post(array('ID' => $post_id, 'post_status' => $status));
			}
		}

		$result = guidoncini_feed_activity_consolidate_sessions('2030-05-11');
		$this->assertSame(4, $result['discarded']);
		$this->assertSame(0, $result['queued']);
	}

	public function test_lock_impedisce_doppio_accesso_e_si_rilascia()
	{
		$first = guidoncini_feed_activity_acquire_lock('test-lock');
		$this->assertIsArray($first);
		$this->assertNull(guidoncini_feed_activity_acquire_lock('test-lock'));
		guidoncini_feed_activity_release_lock($first);
		$second = guidoncini_feed_activity_acquire_lock('test-lock');
		$this->assertIsArray($second);
		guidoncini_feed_activity_release_lock($second);
	}

	public function test_consolidamento_richiede_score_e_foto_e_non_duplica()
	{
		$post_id = $this->source('');
		$timestamp = strtotime('2030-05-10 12:00:00 UTC');
		$this->at_time($timestamp, function () use ($post_id) {
			wp_update_post(array('ID' => $post_id, 'post_content' => $this->image(1)));
		});

		$first = guidoncini_feed_activity_consolidate_sessions('2030-05-11');
		$second = guidoncini_feed_activity_consolidate_sessions('2030-05-11');
		$this->assertSame(1, $first['queued']);
		$this->assertSame(0, $second['queued']);
	}

	public function test_molto_testo_senza_foto_viene_scartato()
	{
		$post_id = $this->source('');
		$text = implode(' ', array_fill(0, 300, 'racconto'));
		$this->at_time(strtotime('2030-05-10 12:00:00 UTC'), function () use ($post_id, $text) {
			wp_update_post(array('ID' => $post_id, 'post_content' => $this->paragraph($text)));
		});
		$result = guidoncini_feed_activity_consolidate_sessions('2030-05-11');
		$this->assertSame(1, $result['discarded']);
	}

	public function test_nuova_foto_sotto_la_soglia_configurata_viene_scartata()
	{
		$post_id = $this->source('');
		$this->at_time(strtotime('2030-05-10 12:00:00 UTC'), function () use ($post_id) {
			wp_update_post(array('ID' => $post_id, 'post_content' => $this->image(1)));
		});
		$filter = function ($config) {
			$config['score_threshold'] = 30;
			return $config;
		};
		add_filter('guidoncini_home_activity_feed_config', $filter);
		$result = guidoncini_feed_activity_consolidate_sessions('2030-05-11');
		remove_filter('guidoncini_home_activity_feed_config', $filter);
		$this->assertSame(1, $result['discarded']);
	}

	public function test_foto_aggiunta_e_rimossa_viene_scartata()
	{
		$post_id = $this->source('');
		$this->at_time(strtotime('2030-05-10 12:00:00 UTC'), function () use ($post_id) {
			wp_update_post(array('ID' => $post_id, 'post_content' => $this->image(1)));
			wp_update_post(array('ID' => $post_id, 'post_content' => ''));
		});
		$result = guidoncini_feed_activity_consolidate_sessions('2030-05-11');
		$this->assertSame(1, $result['discarded']);
	}

	public function test_ultima_nuova_immagine_nell_ordine_viene_scelta()
	{
		$image = guidoncini_feed_activity_select_editorial_image('', $this->image(1) . $this->image(2));
		$this->assertSame('https://example.test/foto-2.jpg', $image['url']);
	}

	public function test_testo_narrativo_valido_e_testo_breve()
	{
		$valid = $this->paragraph('Oggi siamo partiti presto e abbiamo costruito insieme un ponte molto resistente durante la nostra impresa al campo.');
		$this->assertNotSame('', guidoncini_feed_activity_select_editorial_text('', $valid));
		$this->assertSame('', guidoncini_feed_activity_select_editorial_text('', $this->paragraph('Testo troppo breve.')));
	}
}
