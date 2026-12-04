<?php

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * @var array<int, array{label: string, url: string}> $cad_crumbs
 */
if ( empty( $cad_crumbs ) ) {
	return;
}
?>
<nav class="cad-breadcrumb" aria-label="Fil d'Ariane">
	<?php foreach ( $cad_crumbs as $idx => $crumb ) : ?>
		<?php if ( $idx > 0 ) : ?>
			<span class="cad-breadcrumb__sep" aria-hidden="true">/</span>
		<?php endif; ?>
		<?php if ( ! empty( $crumb['url'] ) && $idx < count( $cad_crumbs ) - 1 ) : ?>
			<a href="<?php echo esc_url( $crumb['url'] ); ?>"><?php echo esc_html( $crumb['label'] ); ?></a>
		<?php else : ?>
			<span aria-current="page"><?php echo esc_html( $crumb['label'] ); ?></span>
		<?php endif; ?>
	<?php endforeach; ?>
</nav>
