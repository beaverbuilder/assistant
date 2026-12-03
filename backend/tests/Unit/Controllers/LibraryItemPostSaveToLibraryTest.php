<?php
namespace FL\Assistant\Tests\Unit\Controllers;

use FL\Assistant\Tests\Unit\BaseTestCase;
use FL\Assistant\Tests\Unit\Clients\StubCloudClient;
use FL\Assistant\Controllers\Cloud\Libraries\LibraryItemPostController;

/**
 * Builds the controller without the DI container and hands it a cloud
 * client that answers with a canned response.
 */
class SaveToLibraryItemPostController extends LibraryItemPostController {

	public $client;

	public function __construct() {} // phpcs:ignore

	protected function get_cloud_client() {
		return $this->client;
	}
}

class LibraryItemPostSaveToLibraryTest extends BaseTestCase {

	private function controller( $response ) {
		$controller = new SaveToLibraryItemPostController();
		$controller->client = new StubCloudClient();
		$controller->client->response = $response;
		return $controller;
	}

	private function request( $route ) {
		$post_id = self::factory()->post->create( [ 'post_title' => 'Save to library test' ] );
		$request = new \WP_REST_Request( 'POST', $route );
		$request->set_param( 'id', $post_id );
		$request->set_param( 'library_id', 1 );
		$request->set_param( 'item_id', 42 );
		return $request;
	}

	public function test_save_to_library_returns_an_error_when_the_cloud_rejects_the_upload() {
		$response = $this->controller( null )->save_to_library( $this->request( '/fl-assistant/v1/posts/1/library/1' ) );

		$this->assertWPError( $response );
		$this->assertSame( 400, $response->get_error_data()['status'] );
		$this->assertNotEmpty( $response->get_error_message() );
	}

	public function test_save_to_library_returns_the_created_item() {
		$item = (object) [
			'id'   => 42,
			'name' => 'Save to library test',
		];
		$response = $this->controller( $item )->save_to_library( $this->request( '/fl-assistant/v1/posts/1/library/1' ) );

		$this->assertSame( $item, $response );
	}

	public function test_sync_to_library_returns_an_error_when_the_cloud_rejects_the_upload() {
		$response = $this->controller( null )->sync_to_library( $this->request( '/fl-assistant/v1/posts/1/sync_to_library/42' ) );

		$this->assertWPError( $response );
		$this->assertSame( 400, $response->get_error_data()['status'] );
	}
}
