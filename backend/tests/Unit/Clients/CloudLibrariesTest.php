<?php
namespace FL\Assistant\Tests\Unit\Clients;

use FL\Assistant\Tests\Unit\BaseTestCase;

class CloudLibrariesTest extends BaseTestCase {

	private function client( $response ) {
		$client = new StubCloudClient();
		$client->response = $response;
		return $client;
	}

	public function test_create_item_returns_an_error_when_the_cloud_returns_nothing() {
		// A rejected upload (e.g. over post_max_size) has an empty body, which decodes to null.
		$client = $this->client( null );
		$result = $client->libraries->create_item( 1, [ 'name' => 'Page' ] );

		$this->assertFalse( $result->success );
		$this->assertNotEmpty( $result->message );
	}

	public function test_create_item_keeps_the_cloud_message_when_there_is_no_item() {
		$client = $this->client( (object) [ 'message' => 'The given data was invalid.' ] );
		$result = $client->libraries->create_item( 1, [ 'name' => 'Page' ] );

		$this->assertFalse( $result->success );
		$this->assertSame( 'The given data was invalid.', $result->message );
	}

	public function test_create_item_passes_a_cloud_error_through() {
		$error = (object) [
			'success' => false,
			'message' => 'Library is full.',
		];
		$result = $this->client( $error )->libraries->create_item( 1, [ 'name' => 'Page' ] );

		$this->assertSame( $error, $result );
	}

	public function test_create_item_does_not_upload_media_chunks_for_a_failed_item() {
		$client = $this->client( null );
		$client->libraries->create_item( 1, [ 'name' => 'Page' ] );

		$this->assertSame( [ '/libraries/1/library-items' ], $client->routes );
	}

	public function test_create_item_returns_the_created_item() {
		$item = (object) [
			'id'   => 42,
			'name' => 'Page',
		];
		$result = $this->client( $item )->libraries->create_item( 1, [ 'name' => 'Page' ] );

		$this->assertSame( $item, $result );
	}

	public function test_update_item_returns_an_error_when_the_cloud_returns_nothing() {
		$client = $this->client( null );
		$result = $client->libraries->update_item( 42, [ 'name' => 'Page' ] );

		$this->assertFalse( $result->success );
		$this->assertNotEmpty( $result->message );
	}

	public function test_update_item_returns_the_updated_item() {
		$item = (object) [
			'id'   => 42,
			'name' => 'Page',
		];
		$client = $this->client( $item );
		$result = $client->libraries->update_item( 42, [ 'name' => 'Page' ] );

		$this->assertSame( $item, $result );
		$this->assertSame( [ '/library-items/42' ], $client->routes );
	}
}
