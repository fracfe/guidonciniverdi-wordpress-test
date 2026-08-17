<?php

class Guidoncini_Provisioning_REST_Test extends WP_UnitTestCase
{
	private $administrator_id;

	public function set_up()
	{
		parent::set_up();
		$this->administrator_id = self::factory()->user->create(array(
			'role' => 'administrator'
		));
		do_action('rest_api_init');
	}

	private function lookup($iscrizione_id)
	{
		$request = new WP_REST_Request(
			'GET',
			'/guidonciniverdi/v1/provisioning/' . $iscrizione_id
		);
		return rest_get_server()->dispatch($request);
	}

	public function test_endpoint_richiede_autenticazione_autorizzata()
	{
		wp_set_current_user(0);
		$this->assertSame(401, $this->lookup(101)->get_status());

		wp_set_current_user($this->administrator_id);
		$this->assertSame(200, $this->lookup(101)->get_status());
	}

	public function test_meta_stabile_non_e_scrivibile_da_una_squadriglia()
	{
		$author_id = self::factory()->user->create(array('role' => 'author'));
		wp_set_current_user($author_id);
		$this->assertFalse(guidoncini_can_manage_provisioning());

		wp_set_current_user($this->administrator_id);
		$this->assertTrue(guidoncini_can_manage_provisioning());
	}

	public function test_lookup_assente_e_singolo_restituisce_solo_il_contratto()
	{
		wp_set_current_user($this->administrator_id);
		$this->assertSame(
			array('user' => null, 'post' => null),
			$this->lookup(102)->get_data()
		);

		$user_id = self::factory()->user->create(array('user_login' => 'sq-102'));
		update_user_meta($user_id, 'gv_iscrizione_id', 102);
		$post_id = self::factory()->post->create(array('post_author' => $user_id));
		update_post_meta($post_id, 'gv_iscrizione_id', 102);

		$data = $this->lookup(102)->get_data();
		$this->assertSame(
			array('id' => $user_id, 'username' => 'sq-102'),
			$data['user']
		);
		$this->assertSame($post_id, $data['post']['id']);
		$this->assertSame($user_id, $data['post']['author']);
		$this->assertSame(get_permalink($post_id), $data['post']['link']);
		$this->assertSame(array('user', 'post'), array_keys($data));
	}

	public function test_utenti_duplicati_producono_conflitto()
	{
		wp_set_current_user($this->administrator_id);
		foreach (array('sq-103-a', 'sq-103-b') as $username) {
			$user_id = self::factory()->user->create(array('user_login' => $username));
			update_user_meta($user_id, 'gv_iscrizione_id', 103);
		}

		$response = $this->lookup(103);
		$this->assertSame(409, $response->get_status());
		$this->assertSame(
			'guidonciniverdi_provisioning_user_conflict',
			$response->get_data()['code']
		);
	}

	public function test_post_duplicati_producono_conflitto()
	{
		wp_set_current_user($this->administrator_id);
		$user_id = self::factory()->user->create(array('user_login' => 'sq-104'));
		update_user_meta($user_id, 'gv_iscrizione_id', 104);
		for ($i = 0; $i < 2; $i++) {
			$post_id = self::factory()->post->create(array('post_author' => $user_id));
			update_post_meta($post_id, 'gv_iscrizione_id', 104);
		}

		$response = $this->lookup(104);
		$this->assertSame(409, $response->get_status());
		$this->assertSame(
			'guidonciniverdi_provisioning_post_conflict',
			$response->get_data()['code']
		);
	}
}
