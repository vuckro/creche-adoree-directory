<?php

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * @var array<string, mixed> $cad_context
 */
$dept       = (array) $cad_context['dept'];
$grouped    = (array) $cad_context['grouped'];
$plm_parent = $grouped['plm_parent'] ?? null;
$arronds    = (array) ( $grouped['arrondissements'] ?? array() );
$standard   = (array) ( $grouped['standard'] ?? array() );

$cad_crumbs = array(
	array( 'label' => 'Accueil', 'url' => home_url( '/' ) ),
	array( 'label' => 'Crèche', 'url' => home_url( '/creche/' ) ),
	array( 'label' => $dept['nom'], 'url' => '' ),
);

$total_villes = count( $arronds ) + count( $standard );
?>
<section class="cad-hero">
	<div class="cad-wrap">
		<?php include CAD_PLUGIN_DIR . 'templates/partials/breadcrumb.php'; ?>
		<h1 class="cad-h1"><?php echo esc_html( 'Crèches en ' . $dept['nom'] ); ?></h1>
		<div class="cad-h1-rule"></div>
		<p class="cad-lead">
			<?php echo esc_html( sprintf( 'Retrouvez les %d villes et arrondissements disposant de crèches et micro-crèches référencées en %s (%s).', $total_villes, $dept['nom'], $dept['code'] ) ); ?>
		</p>
	</div>
</section>

<section class="cad-section">
	<div class="cad-wrap">
		<?php if ( $plm_parent && ! empty( $arronds ) ) : ?>
			<h2 class="cad-h2"><?php echo esc_html( $plm_parent->nom . ' par arrondissement' ); ?></h2>
			<div class="cad-h2-rule"></div>
			<p style="margin-bottom:20px;">
				<a class="cad-btn-secondary" href="<?php echo esc_url( home_url( '/creche/' . $dept['slug'] . '/' . $plm_parent->slug . '/' ) ); ?>">
					<?php echo esc_html( 'Voir la page globale ' . $plm_parent->nom ); ?>
				</a>
			</p>
			<div class="cad-grid" style="margin-bottom:40px;">
				<?php foreach ( $arronds as $v ) : ?>
					<a class="cad-link-tile" href="<?php echo esc_url( home_url( '/creche/' . $dept['slug'] . '/' . $v->slug . '/' ) ); ?>">
						<span><?php echo esc_html( $v->nom . ' (' . $v->code_postal_principal . ')' ); ?></span>
						<span class="cad-link-tile__count"><?php echo esc_html( sprintf( '%d crèche(s)', (int) $v->creche_count ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $standard ) ) : ?>
			<h2 class="cad-h2"><?php echo esc_html( 'Villes en ' . $dept['nom'] ); ?></h2>
			<div class="cad-h2-rule"></div>
			<div class="cad-grid">
				<?php foreach ( $standard as $v ) : ?>
					<a class="cad-link-tile" href="<?php echo esc_url( home_url( '/creche/' . $dept['slug'] . '/' . $v->slug . '/' ) ); ?>">
						<span><?php echo esc_html( $v->nom . ' (' . $v->code_postal_principal . ')' ); ?></span>
						<span class="cad-link-tile__count"><?php echo esc_html( sprintf( '%d crèche(s)', (int) $v->creche_count ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
