<?php
/**
 * Projects archive mid-list call to action
 *
 * Rendered halfway through the project grid in archive-project.php.
 *
 * @package MartinCV
 */

use MartinCV\Utility;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<aside class="card-elegant projects-archive__mid-cta" aria-labelledby="projects-mid-cta-title">
	<h2 id="projects-mid-cta-title" class="projects-archive__cta-title"><?php esc_html_e( 'Need something similar?', 'martincv' ); ?></h2>
	<p class="projects-archive__cta-text"><?php esc_html_e( 'Explore how I can help with your next project.', 'martincv' ); ?></p>
	<div class="projects-archive__mid-cta-actions">
		<a href="<?php echo esc_url( home_url( '/service/custom-web-development/' ) ); ?>" class="btn-secondary projects-archive__mid-cta-btn">
			<?php esc_html_e( 'Custom web development', 'martincv' ); ?>
		</a>
		<a href="<?php echo esc_url( home_url( '/#contact' ) ); ?>" class="btn-hero projects-archive__mid-cta-btn">
			<?php esc_html_e( 'Request a quote', 'martincv' ); ?>
			<span class="projects-archive__cta-icon"><?php Utility::icon( 'arrow-right', 18 ); ?></span>
		</a>
	</div>
</aside>
