<?php
namespace FL\Assistant\Tests\Unit\Controllers;

use FL\Assistant\Tests\Unit\BaseTestCase;
use FL\Assistant\Controllers\Cloud\Libraries\LibraryItemPostController;

/**
 * Stands in for the post transformer, which needs the DI container.
 */
class ReplacePostTransformer {

	public function transform( $post ) {
		return [ 'id' => $post->ID ];
	}
}

/**
 * Serves the library item from memory instead of the cloud.
 */
class ReplaceLibraryItemPostController extends LibraryItemPostController {

	public $library_item;

	public function __construct() {
		$this->posts = new ReplacePostTransformer();
	}

	protected function get_library_item( $item_id ) {
		return $this->library_item;
	}
}

class LibraryItemPostReplaceTest extends BaseTestCase {

	private function controller( $post_type ) {
		$controller               = new ReplaceLibraryItemPostController();
		$controller->library_item = json_decode(
			wp_json_encode(
				[
					'id'   => 7,
					'data' => [
						'post'  => [
							'comment_status' => 'closed',
							'menu_order'     => 0,
							'ping_status'    => 'closed',
							'post_content'   => 'Library content',
							'post_excerpt'   => '',
							'post_mime_type' => '',
							'post_name'      => 'library-item',
							'post_title'     => 'Library item',
							'post_type'      => $post_type,
						],
						'meta'  => [ '_library_meta' => [ 'from-library' ] ],
						'terms' => [],
					],
				]
			)
		);

		return $controller;
	}

	private function request( $post_id ) {
		$request = new \WP_REST_Request( 'POST', "/fl-assistant/v1/posts/$post_id/sync_from_library" );
		$request->set_param( 'id', $post_id );
		$request->set_param( 'item', wp_json_encode( [ 'id' => 7 ] ) );

		return $request;
	}

	public function test_replace_is_refused_when_the_item_is_another_post_type() {
		$page_id = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_content' => 'Page content',
			]
		);

		$response = $this->controller( 'post' )->sync_from_library( $this->request( $page_id ) )->get_data();

		$this->assertSame(
			[
				'error'      => true,
				'error_code' => 'post_type_mismatch',
				'post_type'  => 'post',
			],
			$response
		);
		$this->assertSame( 'Page content', get_post( $page_id )->post_content );
		$this->assertSame( '', get_post_meta( $page_id, '_library_meta', true ) );
	}

	public function test_replace_writes_the_item_onto_a_post_of_the_same_type() {
		$page_id = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_content' => 'Page content',
			]
		);

		$response = $this->controller( 'page' )->sync_from_library( $this->request( $page_id ) )->get_data();

		$this->assertSame( [ 'id' => $page_id ], $response );
		$this->assertSame( 'Library content', get_post( $page_id )->post_content );
		$this->assertSame( 'from-library', get_post_meta( $page_id, '_library_meta', true ) );
	}

	public function test_preview_builds_a_new_copy_after_the_item_changes_post_type() {
		$controller = $this->controller( 'post' );
		$request    = $this->request( 0 );
		$controller->preview_library_post( $request );
		$stale_copy = get_posts(
			[
				'post_status' => 'auto-draft',
				'meta_key'    => '_fl_asst_preview_library_item_id',
				'meta_value'  => 7,
			]
		)[0];

		$controller->library_item->data->post->post_type = 'page';
		$preview = $controller->preview_library_post( $this->request( 0 ) )->get_data();

		$copies = get_posts(
			[
				'post_type'   => [ 'post', 'page' ],
				'post_status' => 'auto-draft',
				'meta_key'    => '_fl_asst_preview_library_item_id',
				'meta_value'  => 7,
			]
		);

		$this->assertArrayHasKey( 'url', $preview );
		$this->assertCount( 1, $copies );
		$this->assertSame( 'page', $copies[0]->post_type );
		$this->assertNull( get_post( $stale_copy->ID ) );
	}
}
