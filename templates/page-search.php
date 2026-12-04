<?php

declare(strict_types=1);

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Rest\Directory_Rest;

defined( 'ABSPATH' ) || exit;

/**
 * @var array<string, mixed> $cad_context
 */
$q            = (array) ( $cad_context['query'] ?? array() );
$has_params   = ! empty( $cad_context['has_params'] );
$results      = (array) ( $cad_context['results'] ?? array() );
$depts        = (array) ( $cad_context['departments'] ?? array() );
$total_online = (int) ( $cad_context['total_online'] ?? 0 );

$cad_crumbs = array(
	array( 'label' => 'Accueil', 'url' => home_url( '/' ) ),
	array( 'label' => 'Rechercher une crèche', 'url' => home_url( '/creche/' ) ),
);

$markers_json = $results ? wp_json_encode( Directory_Rest::format_markers( $results ) ) : '[]';
$default_lat  = ! empty( $q['lat'] ) ? (float) $q['lat'] : 48.8566;
$default_lng  = ! empty( $q['lng'] ) ? (float) $q['lng'] : 2.3522;
$default_zoom = $has_params ? 12 : ( count( $depts ) > 10 ? 6 : 10 );
if ( count( $depts ) > 10 && empty( $q['lat'] ) ) {
	$default_lat = 46.7;
	$default_lng = 2.4;
}
?>
<section class="cad-hero cad-hero--search">
	<div class="cad-wrap">
		<?php include CAD_PLUGIN_DIR . 'templates/partials/breadcrumb.php'; ?>
		<div class="cad-hero__head">
			<div>
				<h1 class="cad-h1">Trouver une crèche en France</h1>
				<div class="cad-h1-rule"></div>
				<p class="cad-lead">Recherchez une crèche collective ou une micro-crèche par adresse, code postal ou ville, puis affinez par rayon géographique (5 à 30 km).</p>
			</div>
			<?php if ( $total_online > 0 ) : ?>
				<div class="cad-pills" style="margin-top:0;">
					<span class="cad-pill cad-pill--dist"><?php echo esc_html( Departments_Data::pluralize( $total_online, 'établissement en ligne', 'établissements en ligne' ) ); ?></span>
					<span class="cad-pill"><?php echo esc_html( Departments_Data::pluralize( count( $depts ), 'département actif', 'départements actifs' ) ); ?></span>
				</div>
			<?php endif; ?>
		</div>

		<form class="cad-search-form" method="get" action="<?php echo esc_url( home_url( '/creche/' ) ); ?>" autocomplete="off">
			<div class="cad-field">
				<label for="cad-q">Adresse, code postal ou ville</label>
				<input class="cad-input" type="search" id="cad-q" name="q" value="<?php echo esc_attr( (string) ( $q['q'] ?? '' ) ); ?>" placeholder="Ex : 75015 Paris, 125 rue Lecourbe, Boulogne-Billancourt..." />
				<input type="hidden" id="cad-lat" name="lat" value="<?php echo esc_attr( $q['lat'] !== null ? (string) $q['lat'] : '' ); ?>" />
				<input type="hidden" id="cad-lng" name="lng" value="<?php echo esc_attr( $q['lng'] !== null ? (string) $q['lng'] : '' ); ?>" />
				<ul id="cad-suggest" class="cad-suggest" role="listbox" hidden></ul>
			</div>

			<div class="cad-field">
				<label for="cad-type">Type d'accueil</label>
				<select class="cad-select" id="cad-type" name="type">
					<option value="">Tous les types</option>
					<option value="creche_collective" <?php selected( (string) ( $q['type'] ?? '' ), 'creche_collective' ); ?>>Crèche collective</option>
					<option value="micro_creche" <?php selected( (string) ( $q['type'] ?? '' ), 'micro_creche' ); ?>>Micro-crèche</option>
				</select>
			</div>

			<div class="cad-field">
				<label for="cad-rayon">Rayon</label>
				<select class="cad-select" id="cad-rayon" name="rayon">
					<?php foreach ( array( 5, 10, 20, 30 ) as $km ) : ?>
						<option value="<?php echo esc_attr( (string) $km ); ?>" <?php selected( (int) ( $q['rayon'] ?? 10 ), $km ); ?>>
							<?php echo esc_html( $km . ' km' ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>

			<button type="submit" class="cad-submit-btn">Rechercher</button>
		</form>
	</div>
	<?php include CAD_PLUGIN_DIR . 'templates/partials/hero-wave.php'; ?>
</section>

<section class="cad-section">
	<div class="cad-wrap">
		<?php if ( $has_params ) : ?>
			<h2 class="cad-h2">
				<?php echo esc_html( Departments_Data::pluralize( count( $results ), 'établissement trouvé', 'établissements trouvés' ) ); ?>
				<?php if ( ! empty( $q['q'] ) ) : ?>
					<?php echo esc_html( ' autour de « ' . $q['q'] . ' »' ); ?>
				<?php endif; ?>
			</h2>
			<div class="cad-h2-rule"></div>
		<?php else : ?>
			<h2 class="cad-h2">Carte interactive des crèches en ligne</h2>
			<div class="cad-h2-rule"></div>
		<?php endif; ?>

		<div class="cad-map-wrap">
			<div
				class="cad-map"
				data-mode="search"
				data-lat="<?php echo esc_attr( (string) $default_lat ); ?>"
				data-lng="<?php echo esc_attr( (string) $default_lng ); ?>"
				data-zoom="<?php echo esc_attr( (string) $default_zoom ); ?>"
				data-type-filter="<?php echo esc_attr( (string) ( $q['type'] ?? '' ) ); ?>"
				data-markers="<?php echo esc_attr( $markers_json ?: '[]' ); ?>"
			>
				<div class="cad-map__fallback">Chargement de la carte interactive IGN…</div>
			</div>
		</div>

		<?php if ( $has_params ) : ?>
			<?php if ( empty( $results ) ) : ?>
				<div class="cad-panel">
					<p>Aucun établissement en ligne ne correspond à cette recherche dans ce rayon. Essayez d'élargir le rayon ou sélectionnez un département ci-dessous.</p>
				</div>
			<?php else : ?>
				<div class="cad-grid">
					<?php
					foreach ( $results as $cad_item ) {
						include CAD_PLUGIN_DIR . 'templates/partials/creche-card.php';
					}
					?>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</section>

<?php if ( ! empty( $depts ) ) : ?>
	<section class="cad-section cad-section--tint">
		<div class="cad-wrap">
			<h2 class="cad-h2">Parcourir par département</h2>
			<div class="cad-h2-rule"></div>
			<div class="cad-grid">
				<?php foreach ( $depts as $dept ) : ?>
					<a class="cad-link-tile" href="<?php echo esc_url( home_url( '/creche/' . $dept['slug'] . '/' ) ); ?>">
						<span><?php echo esc_html( $dept['code'] . ' — ' . $dept['nom'] ); ?></span>
						<span class="cad-link-tile__count"><?php echo esc_html( Departments_Data::pluralize( (int) $dept['count'], 'crèche', 'crèches' ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
			<p style="margin:26px 0 0;font-size:0.95rem;color:var(--muted,#4B647E);">
				Votre établissement ne figure pas encore dans l'annuaire ?
				<a href="<?php echo esc_url( home_url( '/creche/proposer/' ) ); ?>" style="color:var(--primary,#235789);font-weight:600;">Proposer une nouvelle crèche</a>
			</p>
		</div>
	</section>
<?php endif; ?>
