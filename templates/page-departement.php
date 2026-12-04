<?php

declare(strict_types=1);

use CrecheAdoree\Directory\Data\Departments_Data;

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

$total_villes  = count( $arronds ) + count( $standard );
$total_creches = 0;
foreach ( $arronds as $v ) {
	$total_creches += (int) $v->creche_count;
}
foreach ( $standard as $v ) {
	$total_creches += (int) $v->creche_count;
}

$in_dept    = Departments_Data::in_label( (string) $dept['code'] );
$is_paris   = (string) $dept['code'] === '75';
$zone_label = $is_paris && empty( $standard )
	? Departments_Data::pluralize( count( $arronds ), 'arrondissement', 'arrondissements' )
	: Departments_Data::pluralize( $total_villes, 'ville ou arrondissement', 'villes et arrondissements' );
?>
<section class="cad-hero">
	<div class="cad-wrap">
		<?php include CAD_PLUGIN_DIR . 'templates/partials/breadcrumb.php'; ?>
		<div class="cad-hero__grid">
			<div>
				<h1 class="cad-h1"><?php echo esc_html( 'Crèches ' . $in_dept ); ?></h1>
				<div class="cad-h1-rule"></div>
				<p class="cad-lead">
					<?php
					echo esc_html(
						sprintf(
							'Retrouvez les %s disposant de crèches collectives et micro-crèches référencées %s (%s).',
							$zone_label,
							$in_dept,
							$dept['code']
						)
					);
					?>
				</p>
			</div>

			<aside class="cad-hero-card">
				<h2 class="cad-hero-card__title"><?php echo esc_html( $dept['nom'] . ' (' . $dept['code'] . ')' ); ?></h2>
				<dl class="cad-hero-stats">
					<div class="cad-hero-stat">
						<dt>Établissements en ligne</dt>
						<dd><?php echo esc_html( (string) $total_creches ); ?></dd>
					</div>
					<div class="cad-hero-stat">
						<dt><?php echo $is_paris && empty( $standard ) ? 'Arrondissements couverts' : 'Villes couvertes'; ?></dt>
						<dd><?php echo esc_html( (string) $total_villes ); ?></dd>
					</div>
				</dl>
				<div class="cad-hero-card__actions">
					<a class="cad-btn-primary" href="<?php echo esc_url( home_url( '/inscription/' ) ); ?>">Demander une place</a>
					<a class="cad-btn-secondary" href="<?php echo esc_url( home_url( '/creche/' ) ); ?>">Voir sur la carte</a>
				</div>
			</aside>
		</div>
	</div>
	<?php include CAD_PLUGIN_DIR . 'templates/partials/hero-wave.php'; ?>
</section>

<section class="cad-section">
	<div class="cad-wrap">
		<?php if ( $plm_parent && ! empty( $arronds ) ) : ?>
			<h2 class="cad-h2"><?php echo esc_html( $plm_parent->nom . ' par arrondissement' ); ?></h2>
			<div class="cad-h2-rule"></div>
			<?php if ( ! $is_paris ) : ?>
				<p style="margin-bottom:20px;">
					<a class="cad-btn-secondary" href="<?php echo esc_url( home_url( '/creche/' . $dept['slug'] . '/' . $plm_parent->slug . '/' ) ); ?>">
						<?php echo esc_html( 'Voir la page globale ' . $plm_parent->nom ); ?>
					</a>
				</p>
			<?php endif; ?>
			<div class="cad-grid" style="<?php echo ! empty( $standard ) ? 'margin-bottom:44px;' : ''; ?>">
				<?php foreach ( $arronds as $v ) : ?>
					<a class="cad-link-tile" href="<?php echo esc_url( home_url( '/creche/' . $dept['slug'] . '/' . $v->slug . '/' ) ); ?>">
						<span><?php echo esc_html( $v->nom . ' (' . $v->code_postal_principal . ')' ); ?></span>
						<span class="cad-link-tile__count"><?php echo esc_html( Departments_Data::pluralize( (int) $v->creche_count, 'crèche', 'crèches' ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $standard ) ) : ?>
			<h2 class="cad-h2"><?php echo esc_html( 'Villes ' . $in_dept ); ?></h2>
			<div class="cad-h2-rule"></div>
			<div class="cad-grid" data-cad-paginate="18" data-cad-item-label="villes">
				<?php foreach ( $standard as $v ) : ?>
					<a class="cad-link-tile" href="<?php echo esc_url( home_url( '/creche/' . $dept['slug'] . '/' . $v->slug . '/' ) ); ?>">
						<span><?php echo esc_html( $v->nom . ' (' . $v->code_postal_principal . ')' ); ?></span>
						<span class="cad-link-tile__count"><?php echo esc_html( Departments_Data::pluralize( (int) $v->creche_count, 'crèche', 'crèches' ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</section>
