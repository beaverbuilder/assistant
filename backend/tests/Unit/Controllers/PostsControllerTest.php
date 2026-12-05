<?php


namespace FL\Assistant\Tests\Unit\Controllers;

use FL\Assistant\Tests\Unit\ControllerTestCase;

class PostsControllerTest extends ControllerTestCase {
	public function test_can_get_posts() {
		wp_set_current_user( 1 );
		$request = new \WP_REST_Request( 'GET', '/fl-assistant/v1/posts' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 200, $response->get_status() );
		$data = $response->get_data();

		$this->assertIsPager( $data );
	}

	private function update_post_date( $post_id, $post_date, $data = [] ) {
		wp_set_current_user( 1 );
		$request = new \WP_REST_Request( 'POST', '/fl-assistant/v1/posts/' . $post_id );
		$request->set_param( 'action', 'data' );
		$request->set_param( 'data', array_merge( $data, [ 'post_date' => $post_date ] ) );

		return $this->server->dispatch( $request )->get_data();
	}

	public function test_update_post_saves_date_in_site_timezone() {
		update_option( 'timezone_string', 'America/Chicago' );
		$post_id = self::factory()->post->create( [ 'post_date' => '2020-06-01 12:00:00' ] );

		$data = $this->update_post_date( $post_id, '2020-01-02T03:04:05' );
		$post = get_post( $post_id );

		$this->assertSame( '2020-01-02 03:04:05', $post->post_date );
		$this->assertSame( '2020-01-02 09:04:05', $post->post_date_gmt );
		$this->assertSame( '2020-01-02T03:04:05', $data['post']['postDate'] );
	}

	public function test_update_post_schedules_a_future_date() {
		$post_id = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		$future = gmdate( 'Y-m-d\TH:i:s', strtotime( '+1 week' ) );

		$data = $this->update_post_date( $post_id, $future );

		$this->assertSame( 'future', get_post_status( $post_id ) );
		$this->assertSame( 'future', $data['post']['status'] );
	}

	public function test_update_post_keeps_a_date_set_on_a_draft() {
		$post_id = self::factory()->post->create(
			[
				'post_status'   => 'draft',
				'post_date_gmt' => '0000-00-00 00:00:00',
			]
		);

		$this->update_post_date( $post_id, '2020-01-02T03:04:05' );
		$post = get_post( $post_id );

		$this->assertSame( '2020-01-02 03:04:05', $post->post_date );
		$this->assertSame( '2020-01-02 03:04:05', $post->post_date_gmt );
		$this->assertSame( 'draft', $post->post_status );
	}

	public function test_update_post_rejects_an_invalid_date() {
		$post_id = self::factory()->post->create( [ 'post_date' => '2020-06-01 12:00:00' ] );

		$data = $this->update_post_date( $post_id, 'September 25, 2025', [ 'meta' => [ 'fl_asst_test' => 'saved' ] ] );

		$this->assertTrue( $data['error'] );
		$this->assertSame( '2020-06-01 12:00:00', get_post( $post_id )->post_date );
		$this->assertSame( '', get_post_meta( $post_id, 'fl_asst_test', true ) );
	}
}
