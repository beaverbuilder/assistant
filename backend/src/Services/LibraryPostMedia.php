<?php

namespace FL\Assistant\Services;

use FL\Assistant\Data\Repository\PostsRepository;
use FL\Assistant\Helpers\JsonHelper;
use FL\Assistant\Helpers\MediaPathHelper;

class LibraryPostMedia {

	/**
	 * Returns the server paths to the images a set of posts reference, each once.
	 *
	 * @param \WP_Post[] $posts
	 * @return string[]
	 */
	public function get_image_paths( array $posts ): array {
		$paths = [];

		foreach ( $posts as $post ) {
			$paths = array_merge( $paths, $this->get_post_image_paths( $post ) );
		}

		return array_values( array_unique( $paths ) );
	}

	/**
	 * Returns the server paths to the images in a post's content and meta.
	 *
	 * @param \WP_Post $post
	 * @return string[]
	 */
	public function get_post_image_paths( $post ): array {
		$content = $post->post_content;
		$meta    = get_post_meta( $post->ID );

		// JSON content escapes its slashes, which hides the URLs from the string matcher. Content is
		// author-controlled, so it never goes through the data walker, which unserializes strings.
		if ( JsonHelper::is_string_json( $content ) ) {
			$content = wp_json_encode( json_decode( $content ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}

		$content_paths = MediaPathHelper::get_image_paths_from_string( $content );
		$meta_paths    = $meta ? MediaPathHelper::get_image_paths_from_data( $meta ) : [];

		return array_unique( array_merge( $content_paths, $meta_paths ) );
	}

	/**
	 * Narrows client-sent post ids to companion-type posts the current user may edit.
	 *
	 * @param mixed $ids
	 * @return int[]
	 */
	public function get_companion_ids( $ids ): array {
		$ids   = array_filter( array_map( 'absint', (array) $ids ) );
		$types = PostsRepository::get_library_post_types();

		return array_values(
			array_filter(
				$ids,
				function ( $id ) use ( $types ) {
					return in_array( get_post_type( $id ), $types, true ) && current_user_can( 'edit_post', $id );
				}
			)
		);
	}

	/**
	 * Points a post's content and meta at the imported copies of its attachments.
	 *
	 * @param int   $post_id
	 * @param array $imported Attachment data keyed by file name.
	 * @return void
	 */
	public function replace_attachment_urls( $post_id, $imported ) {
		$this->replace_attachment_urls_in_content( $post_id, $imported );
		$this->replace_attachment_urls_in_meta( $post_id, $imported );
	}

	/**
	 * Replaces the imported attachment urls in post content.
	 *
	 * @param int   $post_id
	 * @param array $imported
	 * @return void
	 */
	public function replace_attachment_urls_in_content( $post_id, $imported ) {
		$content = get_post_field( 'post_content', $post_id );
		$updated = JsonHelper::is_string_json( $content )
			? $this->replace_in_json( $content, $imported )
			: MediaPathHelper::replace_imported_attachment_urls_in_string( $content, $imported );

		if ( $updated === $content ) {
			return;
		}

		// wp_update_post() unslashes its input, which would strip the backslashes from JSON content.
		wp_update_post(
			wp_slash(
				[
					'ID'           => $post_id,
					'post_content' => $updated,
				]
			)
		);
	}

	/**
	 * Replaces the imported attachment urls in post meta.
	 *
	 * @param int   $post_id
	 * @param array $imported
	 * @return void
	 */
	public function replace_attachment_urls_in_meta( $post_id, $imported ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d", $post_id )
		);

		foreach ( $rows as $row ) {
			$updated = $this->replace_in_meta_value( $row->meta_value, $imported );

			if ( $updated === $row->meta_value ) {
				continue;
			}

			// update_post_meta() unslashes, which strips the escapes inside nested JSON such as ds_block_data,
			// and it writes one value to every row of a key, so each row is updated by its own id.
			$wpdb->update( $wpdb->postmeta, [ 'meta_value' => $updated ], [ 'meta_id' => $row->meta_id ] );
		}

		clean_post_cache( $post_id );
	}

	/**
	 * Replaces the imported attachment urls in one stored meta value.
	 *
	 * @param string $raw The value as stored, serialized when it is not a string.
	 * @param array  $imported
	 * @return string
	 */
	protected function replace_in_meta_value( $raw, $imported ) {
		$val = maybe_unserialize( $raw );

		if ( is_object( $val ) || is_array( $val ) ) {
			return maybe_serialize( MediaPathHelper::replace_imported_attachment_urls_in_data( $val, $imported ) );
		}
		// A serialized scalar holds no URL, and writing it back unserialized would change the stored value.
		if ( ! is_string( $val ) ) {
			return $raw;
		}
		$updated = JsonHelper::is_string_json( $val )
			? $this->replace_in_json( $val, $imported )
			: MediaPathHelper::replace_imported_attachment_urls_in_string( $val, $imported );

		// A string that is itself serialized data was stored double-serialized; this restores that wrapping.
		return maybe_serialize( $updated );
	}

	/**
	 * Replaces the imported attachment urls in a JSON string, returning it untouched when none match.
	 *
	 * @param string $json
	 * @param array  $imported
	 * @return string
	 */
	protected function replace_in_json( $json, $imported ) {
		$before = wp_json_encode( json_decode( $json ) );
		$after  = wp_json_encode( MediaPathHelper::replace_imported_attachment_urls_in_data( json_decode( $json ), $imported ) );

		// Re-encoding can reformat JSON this code did not write, so only a real replacement is stored.
		return $after === $before ? $json : $after;
	}
}
