<?php

class Guidoncini_Feed_Activity_Test extends WP_UnitTestCase
{
	private function paragraph($text)
	{
		return '<!-- wp:paragraph --><p>' . esc_html($text) . '</p><!-- /wp:paragraph -->';
	}

	private function words($count, $prefix = 'parola')
	{
		$words = array();
		for ($i = 1; $i <= $count; ++$i) {
			$words[] = $prefix . $i;
		}
		return implode(' ', $words);
	}

	private function image($id, $url = null)
	{
		$url = $url ?: 'https://example.test/uploads/foto-' . $id . '.jpg';
		return '<!-- wp:image {"id":' . (int) $id . '} -->'
			. '<figure class="wp-block-image"><img src="' . esc_url($url) . '" class="wp-image-'
			. (int) $id . '"/></figure><!-- /wp:image -->';
	}

	public function test_contenuto_identico_ha_score_zero()
	{
		$content = $this->paragraph('Testo invariato');
		$result = guidoncini_feed_activity_compare($content, $content);

		$this->assertSame(0.0, $result['activity_score']);
	}

	public function test_whitespace_non_produce_attivita()
	{
		$before = '<!-- wp:paragraph --><p>Testo con spazi</p><!-- /wp:paragraph -->';
		$after = "<!-- wp:paragraph -->\n<p>  Testo   con\nspazi </p>\n<!-- /wp:paragraph -->";

		$this->assertSame(0.0, guidoncini_feed_activity_compare($before, $after)['activity_score']);
	}

	public function test_refuso_rimane_sotto_soglia()
	{
		$result = guidoncini_feed_activity_compare(
			$this->paragraph('Il gatto corre veloce'),
			$this->paragraph('Il gatot corre veloce')
		);

		$this->assertSame(1, $result['text_replaced']);
		$this->assertLessThan(10, $result['activity_score']);
	}

	public function test_breve_frase_rimane_sotto_soglia()
	{
		$result = guidoncini_feed_activity_compare('', $this->paragraph($this->words(10)));

		$this->assertSame(10, $result['text_added_pure']);
		$this->assertSame(2.0, $result['activity_score']);
	}

	public function test_cinquanta_parole_raggiungono_la_soglia()
	{
		$result = guidoncini_feed_activity_compare('', $this->paragraph($this->words(50)));

		$this->assertSame(50, $result['text_added_pure']);
		$this->assertSame(10.0, $result['activity_score']);
	}

	public function test_trecento_parole_raggiungono_il_cap_testuale()
	{
		$result = guidoncini_feed_activity_compare('', $this->paragraph($this->words(300)));

		$this->assertSame(300, $result['text_added_pure']);
		$this->assertSame(45.0, $result['text_score']);
	}

	public function test_testo_rimosso_viene_misurato()
	{
		$result = guidoncini_feed_activity_compare($this->paragraph($this->words(100)), '');

		$this->assertSame(100, $result['text_removed_pure']);
		$this->assertSame(10.0, $result['text_score']);
	}

	public function test_immagine_aggiunta_e_significativa()
	{
		$result = guidoncini_feed_activity_compare('', $this->image(10));

		$this->assertSame(1, $result['images_added']);
		$this->assertSame(22.0, $result['image_score']);
		$this->assertGreaterThanOrEqual(10, $result['activity_score']);
	}

	public function test_immagine_spostata_non_e_una_nuova_foto()
	{
		$paragraph = $this->paragraph('Testo invariato');
		$image = $this->image(10);
		$result = guidoncini_feed_activity_compare($paragraph . $image, $image . $paragraph);

		$this->assertSame(0, $result['images_added']);
		$this->assertSame(0, $result['images_removed']);
		$this->assertSame(0.0, $result['activity_score']);
	}

	public function test_immagine_sostituita_conta_aggiunta_e_rimozione()
	{
		$result = guidoncini_feed_activity_compare($this->image(10), $this->image(20));

		$this->assertSame(1, $result['images_added']);
		$this->assertSame(1, $result['images_removed']);
		$this->assertSame(25.0, $result['image_score']);
	}

	public function test_gallery_aggiunge_bonus_e_conta_le_immagini_annidate()
	{
		$gallery = '<!-- wp:gallery --><figure class="wp-block-gallery has-nested-images">'
			. $this->image(10) . $this->image(20)
			. '</figure><!-- /wp:gallery -->';
		$result = guidoncini_feed_activity_compare('', $gallery);

		$this->assertSame(2, $result['images_added']);
		$this->assertSame(1, $result['galleries_added']);
		$this->assertSame(10.0, $result['gallery_score']);
		$this->assertSame(54.0, $result['activity_score']);
	}

	public function test_blocchi_annidati_vengono_attraversati()
	{
		$content = '<!-- wp:group --><div class="wp-block-group">'
			. '<!-- wp:heading --><h2>Nuova sezione</h2><!-- /wp:heading -->'
			. $this->image(30)
			. '</div><!-- /wp:group -->';
		$result = guidoncini_feed_activity_compare('', $content);

		$this->assertSame(2, $result['text_added_pure']);
		$this->assertSame(1, $result['headings_added']);
		$this->assertSame(1, $result['images_added']);
	}

	public function test_custom_html_con_img_usa_url_come_fallback()
	{
		$content = '<!-- wp:html --><div><img src="https://example.test/uploads/foto-800x600.jpg?cache=1"></div><!-- /wp:html -->';
		$result = guidoncini_feed_activity_compare('', $content);

		$this->assertSame(1, $result['images_added']);
		$this->assertSame(22.0, $result['image_score']);
	}

	public function test_score_totale_non_supera_cento()
	{
		$content = '<!-- wp:gallery --><figure class="wp-block-gallery has-nested-images">';
		for ($i = 1; $i <= 10; ++$i) {
			$content .= $this->image($i);
		}
		$content .= '</figure><!-- /wp:gallery -->';
		$content .= '<!-- wp:video --><figure class="wp-block-video"><video src="video.mp4"></video></figure><!-- /wp:video -->';
		$content .= '<!-- wp:heading --><h2>Titolo</h2><!-- /wp:heading -->';
		$content .= $this->paragraph($this->words(300, 'racconto'));

		$this->assertSame(100.0, guidoncini_feed_activity_compare('', $content)['activity_score']);
	}

	public function test_meta_feed_non_sono_modificabili_da_una_squadriglia()
	{
		$author_id = self::factory()->user->create(array('role' => 'author'));
		wp_set_current_user($author_id);

		$this->assertFalse(guidoncini_feed_activity_can_edit_meta());
	}
}
