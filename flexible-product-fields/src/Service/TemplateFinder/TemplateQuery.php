<?php

namespace WPDesk\FPF\Free\Service\TemplateFinder;

use WP_Query;
use WP_Post;

/**
 * Query Service class is a wrapper around WP_Query to use with TemplateFinder.
 */
class TemplateQuery {

	private string $section_hook = '';

	private WP_Query $query;

	private const TEMPLATE_POST_TYPE = 'fpf_fields';
	private const META_KEY_ASSIGN_TO = '_assign_to';
	private const META_KEY_SECTION   = '_section';
	private const CACHE_GROUP        = 'fpf_template_query';

	public function __construct() {
		$this->query = new WP_Query();
	}

	public function invalidate_cache(): void {
		\wp_cache_delete( 'last_changed', self::CACHE_GROUP );
	}

	public function set_section_hook( string $section_hook ): void {
		$this->section_hook = $section_hook;
	}

	/**
	 * @param string $assign_to
	 * @param array<string, mixed> $meta_query_args
	 * @return \WP_Post[]
	 */
	public function get_templates( string $assign_to, array $meta_query_args = [] ): array {
		$args = [
			'post_type'      => self::TEMPLATE_POST_TYPE,
			'post_status'    => $this->get_visible_post_statuses(),
			'posts_per_page' => -1,
			'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery
				[
					'key'     => self::META_KEY_ASSIGN_TO,
					'value'   => $assign_to,
					'compare' => '=',
				],
				$meta_query_args,
				$this->get_section_meta_query(),
			],
		];

		// Include the generation in WP_Query's cache key as well.
		$args['fpf_template_cache_generation'] = \wp_cache_get_last_changed( self::CACHE_GROUP );

		$cache_key     = md5( (string) \wp_json_encode( [ $args, \is_admin(), \determine_locale() ] ) );
		$cached_result = \wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( $cached_result !== false ) {
			return $cached_result;
		}

		$this->query->query( $args );

		$result = array_reduce(
			$this->query->posts,
			function ( array $carry, WP_Post $post ) {
				$post->fields_meta  = $this->prepare_fields_meta( $post->ID ); /** @phpstan-ignore property.notFound */
				$carry[ $post->ID ] = $post;
				return $carry;
			},
			[]
		);

		// Expire old generations without flushing the cache backend.
		\wp_cache_set( $cache_key, $result, self::CACHE_GROUP, DAY_IN_SECONDS );
		return $result;
	}

	public function get_template_by_id( int $template_id ): ?WP_Post {
		$post = \get_post( $template_id );
		if ( ! $post || $post->post_type !== self::TEMPLATE_POST_TYPE ) {
			return null;
		}

		$post->fields_meta = $this->prepare_fields_meta( $template_id ); /** @phpstan-ignore property.notFound */

		return $post;
	}

	/**
	 * @return string[]
	 */
	private function get_visible_post_statuses(): array {
		$statuses  = [ 'publish' ];
		$post_type = \get_post_type_object( self::TEMPLATE_POST_TYPE );

		if ( ! $post_type instanceof \WP_Post_Type || ! \is_user_logged_in() ) {
			return $statuses;
		}

		if ( \current_user_can( $post_type->cap->read_private_posts ) ) {
			$statuses[] = 'private';
		}

		// Storefront AJAX also runs in an admin context.
		if ( \is_admin() && ! \wp_doing_ajax() && \current_user_can( $post_type->cap->edit_others_posts ) ) {
			return array_merge( $statuses, [ 'draft', 'pending', 'future' ] );
		}

		return $statuses;
	}

	/**
	 * @return array<string, string>
	 */
	private function get_section_meta_query(): array {
		if ( $this->section_hook === '' ) {
			return [];
		}

		return [
			'key'     => self::META_KEY_SECTION,
			'value'   => $this->section_hook,
			'compare' => '=',
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function prepare_fields_meta( int $template_id ): array {
		$raw_fields_meta  = \get_post_meta( $template_id, '_fields', true );
		$enable_multistep = \get_post_meta( $template_id, '_enable_multistep', true );

		return array_map(
			fn ( array $field ) => array_merge(
				$field,
				[
					'_group_id'         => $template_id,
					'_enable_multistep' => $enable_multistep,
				]
			),
			$raw_fields_meta
		);
	}
}
