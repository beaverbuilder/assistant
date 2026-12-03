<?php
namespace FL\Assistant\Tests\Unit\Services;

use FL\Assistant\Tests\Unit\BaseTestCase;
use FL\Assistant\Services\LibraryPostImporter;

class LibraryPostImporterTest extends BaseTestCase {

	/**
	 * PHPUnit turns the undefined property warning into an exception, so
	 * reaching the assertions is the proof that none was raised.
	 */
	public function test_import_meta_without_layout_settings_writes_no_draft_settings() {
		$post_id = self::factory()->post->create( [ 'post_type' => 'page' ] );
		$meta    = (object) [
			'_fl_builder_data' => [ 'layout' ],
		];

		( new LibraryPostImporter() )->import_meta( $post_id, $meta );

		$this->assertSame( 'layout', get_post_meta( $post_id, '_fl_builder_draft', true ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_fl_builder_draft_settings' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_fl_builder_data_settings' ) );
	}

	public function test_import_meta_copies_layout_settings_to_the_draft() {
		$post_id = self::factory()->post->create( [ 'post_type' => 'page' ] );
		$meta    = (object) [
			'_fl_builder_data'          => [ 'layout' ],
			'_fl_builder_data_settings' => [ 'settings' ],
		];

		( new LibraryPostImporter() )->import_meta( $post_id, $meta );

		$this->assertSame( 'layout', get_post_meta( $post_id, '_fl_builder_draft', true ) );
		$this->assertSame( 'settings', get_post_meta( $post_id, '_fl_builder_data_settings', true ) );
		$this->assertSame( 'settings', get_post_meta( $post_id, '_fl_builder_draft_settings', true ) );
	}
}
