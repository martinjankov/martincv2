<?php
/**
 * LLMs.txt
 *
 * @package MartinCV
 */

namespace MartinCV;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LLMS_Txt Class
 *
 * Small add-on for the llms.txt file that Yoast SEO writes:
 *
 * - Every link gets a one-sentence description. Yoast only uses the excerpt,
 *   which services, projects and pages do not have, so the SEO description
 *   is used instead.
 * - The "Pages" list holds the pages worth reading (home and process), not
 *   whichever five pages were edited last (cookie policy, terms, donation).
 */
class LLMS_Txt {
	use \MartinCV\Traits\Singleton;

	/**
	 * Slugs of the pages listed next to the home page.
	 */
	const PAGE_SLUGS = array( 'process' );

	/**
	 * Initialize.
	 *
	 * @return void
	 */
	public function initialize(): void {
		add_filter( 'wpseo_llmstxt_link_description', array( $this, 'describe_link' ), 10, 2 );
		add_filter( 'option_wpseo_llmstxt', array( $this, 'choose_pages' ) );
	}

	/**
	 * Use the SEO description for a link that has no excerpt.
	 *
	 * @param string     $description The description Yoast found.
	 * @param int|string $post_id     ID of the linked post.
	 * @return string
	 */
	public function describe_link( $description, $post_id ): string {
		$description = trim( (string) $description );

		if ( '' !== $description ) {
			return $description;
		}

		$description = (string) get_post_meta( (int) $post_id, '_yoast_wpseo_metadesc', true );

		// Yoast variables such as %%sitename%% mean nothing in a plain text file.
		if ( false !== strpos( $description, '%%' ) ) {
			return '';
		}

		return trim( wp_strip_all_tags( $description ) );
	}

	/**
	 * List the chosen pages unless pages were picked by hand in Yoast's settings.
	 *
	 * @param mixed $options The stored llms.txt options.
	 * @return mixed
	 */
	public function choose_pages( $options ) {
		if ( ! is_array( $options ) || 'manual' === ( $options['llms_txt_selection_mode'] ?? '' ) ) {
			return $options;
		}

		// Yoast's own settings screen keeps showing what is really stored.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of the current admin screen.
		if ( is_admin() && isset( $_GET['page'] ) && 'wpseo_page_settings' === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return $options;
		}

		$pages = $this->get_page_ids();

		if ( empty( $pages ) ) {
			return $options;
		}

		$options['llms_txt_selection_mode'] = 'manual';
		$options['other_included_pages']    = $pages;

		return $options;
	}

	/**
	 * IDs of the published pages to list, home page first.
	 *
	 * @return int[]
	 */
	private function get_page_ids(): array {
		$ids = array( (int) get_option( 'page_on_front' ) );

		foreach ( self::PAGE_SLUGS as $slug ) {
			$page = get_page_by_path( $slug );

			if ( $page instanceof \WP_Post ) {
				$ids[] = (int) $page->ID;
			}
		}

		/**
		 * Filters the pages listed in llms.txt.
		 *
		 * @param int[] $ids Page IDs, in the order they are listed.
		 */
		$ids = (array) apply_filters( 'martincv_llms_txt_pages', $ids );

		return array_values(
			array_filter(
				array_map( 'intval', $ids ),
				static function ( int $id ): bool {
					return $id > 0 && 'publish' === get_post_status( $id );
				}
			)
		);
	}
}
