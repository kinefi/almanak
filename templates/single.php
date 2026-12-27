<?php
declare(strict_types=1);

use Almanak\Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

the_post();
$almanak_post     = get_post();
$almanak_locked   = post_password_required( $almanak_post );
$almanak_nav      = $almanak_locked ? array() : Page::contents( $almanak_post->post_content );
$almanak_siblings = Page::siblings( $almanak_post->ID );
$almanak_meta     = static fn( string $key ): string => (string) get_post_meta( get_the_ID(), 'almanak_' . $key, true );

require __DIR__ . '/header.php';
?>
<section class="hero" id="top">
	<div class="hero-inner">
		<?php if ( '' !== $almanak_meta( 'kicker' ) ) : ?>
			<div class="hero-kicker-row"><span class="kicker-pill"><?php echo esc_html( $almanak_meta( 'kicker' ) ); ?></span></div>
		<?php endif; ?>
		<h1><?php the_title(); ?></h1>
		<?php if ( has_excerpt() && ! $almanak_locked ) : ?>
			<p class="hero-subtitle"><?php echo esc_html( $almanak_post->post_excerpt ); ?></p>
		<?php endif; ?>
		<?php if ( ! $almanak_locked ) : ?>
			<div class="hero-meta-bar">
				<?php if ( '' !== $almanak_meta( 'period' ) ) : ?>
					<span><strong><?php esc_html_e( 'İnceleme Dönemi:', 'almanak' ); ?></strong> <?php echo esc_html( $almanak_meta( 'period' ) ); ?></span>
				<?php endif; ?>
				<span><strong><?php esc_html_e( 'Yayın:', 'almanak' ); ?></strong> <?php echo esc_html( $almanak_meta( 'publisher' ) ?: get_the_author() ); ?></span>
				<?php if ( Page::footnote_count( $almanak_post->ID ) ) : ?>
					<span><strong><?php esc_html_e( 'Dipnot:', 'almanak' ); ?></strong> <?php echo esc_html( (string) Page::footnote_count( $almanak_post->ID ) ); ?></span>
				<?php endif; ?>
				<span><strong><?php esc_html_e( 'Okuma Süresi:', 'almanak' ); ?></strong>
					<?php /* translators: %d: minutes */ echo esc_html( sprintf( __( '~%d dk', 'almanak' ), Page::reading_minutes( $almanak_post->post_content, $almanak_post->ID ) ) ); ?></span>
			</div>
		<?php endif; ?>
	</div>
</section>

<div class="layout-grid">
	<aside class="toc-rail" aria-label="<?php esc_attr_e( 'İçindekiler', 'almanak' ); ?>">
		<?php if ( $almanak_nav ) : ?>
			<p class="toc-title"><?php esc_html_e( 'İçindekiler', 'almanak' ); ?></p>
			<ul class="toc-list" id="tocList">
				<?php foreach ( $almanak_nav as $almanak_item ) : ?>
					<li><a href="#<?php echo esc_attr( $almanak_item['id'] ); ?>"><?php echo esc_html( $almanak_item['title'] ); ?></a></li>
					<?php foreach ( $almanak_item['children'] as $almanak_child ) : ?>
						<li><a class="toc-sub" href="#<?php echo esc_attr( $almanak_child['id'] ); ?>"><?php echo esc_html( $almanak_child['label'] ); ?></a></li>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ( $almanak_siblings ) : ?>
			<div class="toc-archive-box">
				<strong><?php echo esc_html( Page::siblings_heading( $almanak_post->ID ) ); ?></strong>
				<?php foreach ( $almanak_siblings as $almanak_sibling ) : ?>
					<a class="toc-sibling-link" href="<?php echo esc_url( get_permalink( $almanak_sibling ) ); ?>">→ <?php echo esc_html( Page::listed_title( $almanak_sibling ) ); ?></a><br>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</aside>

	<main class="article-content" id="articleContent">
		<?php if ( $almanak_nav ) : ?>
			<details class="mobile-toc">
				<summary><?php esc_html_e( 'İçindekiler', 'almanak' ); ?></summary>
				<ul>
					<?php foreach ( $almanak_nav as $almanak_item ) : ?>
						<li><a href="#<?php echo esc_attr( $almanak_item['id'] ); ?>"><?php echo esc_html( $almanak_item['title'] ); ?></a></li>
					<?php endforeach; ?>
					<?php foreach ( $almanak_siblings as $almanak_sibling ) : ?>
						<li><a href="<?php echo esc_url( get_permalink( $almanak_sibling ) ); ?>">→ <?php echo esc_html( Page::listed_title( $almanak_sibling ) ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endif; ?>
		<?php the_content(); ?>
		<?php echo Page::adjacent( $almanak_post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>
		<?php
		if ( ! $almanak_locked && ( comments_open() || get_comments_number() ) ) {
			comments_template();
		}
		?>
	</main>
</div>
<?php
require __DIR__ . '/footer.php';
