<?php
namespace FL\Assistant\Tests\Unit\Controllers;

use FL\Assistant\Tests\Unit\BaseTestCase;
use FL\Assistant\Controllers\Cloud\Libraries\LibraryItemPostController;

/**
 * Stands in for the post transformer, which needs the DI container.
 */
class ImportExistsPostTransformer {

	public function transform( $post ) {
		return [ 'id' => $post->ID ];
	}
}

/**
 * Serves the library item from memory instead of the cloud.
 */
class ImportExistsLibraryItemPostController extends LibraryItemPostController {

	public $library_item;

	public function __construct() {
		$this->posts = new ImportExistsPostTransformer();
	}

	protected function get_library_item( $item_id ) {
		return $this->library_item;
	}
}

class LibraryItemPostImportExistsTest extends BaseTestCase {

	private function controller( $title ) {
		$controller               = new ImportExistsLibraryItemPostController();
		$controller->library_item = json_decode(
			wp_json_encode(
				[
					'id'   => 7,
					'data' => [
						'post'  => [
							'comment_status' => 'closed',
							'menu_order'     => 0,
							'ping_status'    => 'closed',
							'post_content'   => '',
							'post_excerpt'   => '',
							'post_mime_type' => '',
							'post_name'      => sanitize_title( $title ),
							'post_title'     => $title,
							'post_type'      => 'post',
						],
						'meta'  => [ '_portable_uuid' => [ 'abc-123' ] ],
						'terms' => [],
					],
				]
			)
		);

		return $controller;
	}

	private function request() {
		$request = new \WP_REST_Request( 'POST', '/fl-assistant/v1/posts/import_from_library' );
		$request->set_param( 'item', wp_json_encode( [ 'id' => 7 ] ) );

		return $request;
	}

	/**
	 * Reports a post as present when one already carries the item's UUID, as a plugin with a portable identity would.
	 */
	private function report_existing_by_uuid() {
		add_filter(
			'fl_assistant_library_companion_exists',
			function ( $exists, $item ) {
				$found = get_posts(
					[
						'post_type'  => $item->data->post->post_type,
						'meta_key'   => '_portable_uuid',
						'meta_value' => $item->data->meta->_portable_uuid[0],
					]
				);

				return count( $found ) > 0;
			},
			10,
			2
		);
	}

	private function count_by_uuid() {
		return count(
			get_posts(
				[
					// 'any' leaves out auto-draft, the status a preview copy ends in.
					'post_status' => [ 'publish', 'auto-draft' ],
					'meta_key'    => '_portable_uuid',
					'meta_value'  => 'abc-123',
				]
			)
		);
	}

	public function test_importing_the_same_item_twice_creates_it_once() {
		$this->report_existing_by_uuid();
		$controller = $this->controller( 'Brand system' );

		$first  = $controller->import_from_library( $this->request() )->get_data();
		$second = $controller->import_from_library( $this->request() )->get_data();

		$this->assertArrayHasKey( 'id', $first );
		$this->assertSame(
			[
				'already_exists' => true,
				'title'          => 'Brand system',
				'type'           => 'post',
			],
			$second
		);
		$this->assertSame( 1, $this->count_by_uuid() );
	}

	public function test_import_still_creates_a_post_each_time_when_no_plugin_reports_it_present() {
		$controller = $this->controller( 'Plain post' );

		$controller->import_from_library( $this->request() );
		$second = $controller->import_from_library( $this->request() )->get_data();

		$this->assertArrayNotHasKey( 'already_exists', $second );
		$this->assertSame( 2, $this->count_by_uuid() );
	}

	public function test_preview_still_builds_its_own_copy_of_an_item_that_is_already_present() {
		$this->report_existing_by_uuid();
		$controller = $this->controller( 'Brand system' );
		$controller->import_from_library( $this->request() );

		$preview = $controller->preview_library_post( $this->request() )->get_data();

		$this->assertArrayHasKey( 'url', $preview );
		$this->assertSame( 2, $this->count_by_uuid() );
	}
}
