<?php
namespace FL\Assistant\Tests\Unit\Services;

use FL\Assistant\Tests\Unit\BaseTestCase;
use FL\Assistant\Controllers\Cloud\Libraries\LibraryItemPostController;
use FL\Assistant\Helpers\CompanionPostsHelper;
use FL\Assistant\Services\LibraryPostImporter;
use FL\Assistant\Services\LibraryPostMedia;

/**
 * Builds the controller without the DI container; get_save_data() never
 * touches the injected transformer.
 */
class MediaLibraryItemPostController extends LibraryItemPostController {

	public function __construct() {} // phpcs:ignore
}

class LibraryPostMediaTest extends BaseTestCase {

	private function upload_url( $file ) {
		return wp_get_upload_dir()['baseurl'] . '/' . $file;
	}

	private function upload_path( $file ) {
		return wp_get_upload_dir()['basedir'] . '/' . $file;
	}

	/**
	 * A companion whose content is JSON, the way a design system stores its CSS.
	 */
	private function create_json_companion( $file ) {
		$content = wp_json_encode( [ 'base' => '.hero{background:url(' . $this->upload_url( $file ) . ");}\n.a{color:red;}" ] );

		return self::factory()->post->create(
			[
				'post_title'   => 'Brand system',
				'post_content' => wp_slash( $content ),
			]
		);
	}

	private function imported( $file, $new_url ) {
		return [
			$file => [
				'url'   => $new_url,
				'sizes' => [],
			],
		];
	}

	public function test_save_data_attaches_images_only_a_companion_references() {
		$page_id      = self::factory()->post->create( [ 'post_type' => 'page' ] );
		$companion_id = $this->create_json_companion( 'pattern.png' );
		update_post_meta( $companion_id, '_logo', $this->upload_url( 'logo.png' ) );
		add_filter(
			'fl_assistant_library_companion_posts',
			function () use ( $companion_id ) {
				return [ get_post( $companion_id ) ];
			}
		);

		$request = new \WP_REST_Request( 'POST', '/fl-assistant/v1/posts/' . $page_id . '/library/1' );
		$data    = ( new MediaLibraryItemPostController() )->get_save_data( $request, get_post( $page_id ) );

		$this->assertSame(
			[ $this->upload_path( 'pattern.png' ), $this->upload_path( 'logo.png' ) ],
			$data['media']['attachments']
		);
	}

	public function test_image_paths_are_listed_once_across_posts() {
		$url   = $this->upload_url( 'shared.png' );
		$first = self::factory()->post->create( [ 'post_content' => '<img src="' . $url . '">' ] );
		$other = self::factory()->post->create( [ 'post_content' => '<img src="' . $url . '">' ] );

		$paths = ( new LibraryPostMedia() )->get_image_paths( [ get_post( $first ), get_post( $other ) ] );

		$this->assertSame( [ $this->upload_path( 'shared.png' ) ], $paths );
	}

	public function test_replace_rewrites_json_content_and_keeps_it_valid() {
		$post_id = $this->create_json_companion( 'pattern.png' );
		$new_url = 'http://destination.test/wp-content/uploads/pattern-1.png';

		( new LibraryPostMedia() )->replace_attachment_urls( $post_id, $this->imported( 'pattern.png', $new_url ) );

		$decoded = json_decode( get_post_field( 'post_content', $post_id ) );
		$this->assertSame( ".hero{background:url($new_url);}\n.a{color:red;}", $decoded->base );
	}

	public function test_replace_rewrites_meta() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, '_logo', $this->upload_url( 'logo.png' ) );
		$new_url = 'http://destination.test/wp-content/uploads/logo-1.png';

		( new LibraryPostMedia() )->replace_attachment_urls( $post_id, $this->imported( 'logo.png', $new_url ) );

		$this->assertSame( $new_url, get_post_meta( $post_id, '_logo', true ) );
	}

	public function test_replace_keeps_backslashes_in_plain_content() {
		$content = '<p>C:\\temp</p><img src="' . $this->upload_url( 'photo.png' ) . '">';
		$post_id = self::factory()->post->create( [ 'post_content' => wp_slash( $content ) ] );
		$new_url = 'http://destination.test/wp-content/uploads/photo-1.png';

		( new LibraryPostMedia() )->replace_attachment_urls_in_content( $post_id, $this->imported( 'photo.png', $new_url ) );

		$this->assertSame( '<p>C:\\temp</p><img src="' . $new_url . '">', get_post_field( 'post_content', $post_id ) );
	}

	public function test_companion_ids_keep_only_library_post_types() {
		register_post_type( 'fl-design-system' );
		$companion_id = self::factory()->post->create( [ 'post_type' => 'fl-design-system' ] );
		$page_id      = self::factory()->post->create( [ 'post_type' => 'page' ] );

		$ids = ( new LibraryPostMedia() )->get_companion_ids( [ (string) $companion_id, $page_id, 'nope', 0 ] );

		$this->assertSame( [ $companion_id ], $ids );
		$this->assertSame( [], ( new LibraryPostMedia() )->get_companion_ids( null ) );
	}

	public function test_import_reports_the_companions_it_created() {
		register_post_type( 'fl-design-system' );
		$entry = [
			'post'  => [
				'comment_status' => 'closed',
				'menu_order'     => 0,
				'ping_status'    => 'closed',
				'post_content'   => '',
				'post_excerpt'   => '',
				'post_mime_type' => '',
				'post_name'      => 'brand-system',
				'post_title'     => 'Brand system',
				'post_type'      => 'fl-design-system',
			],
			'meta'  => [],
			'terms' => [],
		];
		$item  = json_decode(
			wp_json_encode(
				[
					'data' => [
						'meta' => [ CompanionPostsHelper::META_KEY => [ CompanionPostsHelper::encode( [ $entry, $entry ] ) ] ],
					],
				]
			)
		);
		// Report the second companion as already on the site.
		$calls = 0;
		add_filter(
			'fl_assistant_library_companion_exists',
			function () use ( &$calls ) {
				return ++$calls > 1;
			}
		);

		$result = ( new LibraryPostImporter() )->import_companion_posts( $item );

		$this->assertCount( 1, $result['ids'] );
		$this->assertSame( 'fl-design-system', get_post_type( $result['ids'][0] ) );
		$this->assertSame( [], $result['errors'] );
	}
}
