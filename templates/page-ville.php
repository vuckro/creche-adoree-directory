<?php

declare(strict_types=1);

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Rest\Directory_Rest;

defined( 'ABSPATH' ) || exit;

/**
 * @var array<string, mixed> $cad_context
 */
$dept          = (array) $cad_context['dept'];
$ville         = $cad_context['ville'];
$parent_ville  = $cad_context['parent_ville'] ?? null;
$is_plm_parent = ! empty( $cad_context['is_plm_parent'] );
$arronds       = (array) ( $cad_context['arrondissements'] ?? array() );
$creches       = (array) ( $cad_context['creches'] ?? array() );
$nearby_villes = (array) ( $cad_context['nearby_villes'] ?? array() );
$limitrophes   = (array) ( $cad_context['limitrophes'] ?? array() );

$cad_crumbs = array(
	array( 'label' => 'Accueil', 'url' => home_url( '/' ) ),
	array( 'label' => 'Crèche', 'url' => home_url( '/creche/' ) ),
	array( 'label' => $dept['nom'], 'url' => home_url( '/creche/' . $dept['slug'] . '/' ) ),
);
if ( $parent_ville && strcasecmp( (string) $parent_ville->nom, (string) $dept['nom'] ) !== 0 ) {
	$cad_crumbs[] = array(
		'label' => (string) $parent_ville->nom,
		'url'   => home_url( '/creche/' . $dept['slug'] . '/' . $parent_ville->slug . '/' ),
	);
}
$cad_crumbs[] = array( 'label' => (string) $ville->nom, 'url' => '' );

$cps = json_decode( (string) ( $ville->codes_postaux ?? '[]' ), true );
if ( ! is_array( $cps ) || empty( $cps ) ) {
	$cps = array( (string) $ville->code_postal_principal );
}
$is_arrondissement = ! empty( $ville->ville_mere_id );
$cp_display        = $is_arrondissement ? (string) $ville->code_postal_principal : implode( ', ', $cps );

$total_creches = count( $creches );
$count_coll    = 0;
$count_micro   = 0;
$count_partner = 0;
foreach ( $creches as $c_stat ) {
	if ( $c_stat->type_etablissement === 'micro_creche' ) {
		$count_micro++;
	} else {
		$count_coll++;
	}
	if ( ! empty( $c_stat->is_partenaire ) ) {
		$count_partner++;
	}
}

$markers_payload = array();
if ( ! $is_plm_parent ) {
	foreach ( $creches as $c ) {
		$c->ville_slug = $ville->slug;
		if ( $c->latitude !== null && $c->longitude !== null ) {
			$markers_payload[] = $c;
		}
	}
}
$markers_json = $markers_payload ? wp_json_encode( Directory_Rest::format_markers( $markers_payload ) ) : '[]';
$map_lat      = $ville->latitude !== null ? (float) $ville->latitude : ( ! empty( $markers_payload ) ? (float) $markers_payload[0]->latitude : 48.8566 );
$map_lng      = $ville->longitude !== null ? (float) $ville->longitude : ( ! empty( $markers_payload ) ? (float) $markers_payload[0]->longitude : 2.3522 );
?>
<section class="cad-hero">
	<div class="cad-wrap">
		<?php include CAD_PLUGIN_DIR . 'templates/partials/breadcrumb.php'; ?>
		<div class="cad-hero__grid">
			<div>
				<h1 class="cad-h1"><?php echo esc_html( 'Crèche ' . $ville->nom ); ?></h1>
				<div class="cad-h1-rule"></div>
				<p class="cad-lead">
					<?php if ( $is_plm_parent ) : ?>
						<?php echo esc_html( sprintf( 'Retrouvez les %s actifs à %s pour consulter la carte et les fiches détaillées par secteur.', Departments_Data::pluralize( count( $arronds ), 'arrondissement', 'arrondissements' ), $ville->nom ) ); ?>
					<?php else : ?>
						<?php echo esc_html( sprintf( 'Consultez %s à %s (%s) : carte IGN interactive, capacités d\'accueil et accompagnement à l\'inscription.', $total_creches === 1 ? 'l\'établissement référencé' : sprintf( 'les %d établissements référencés', $total_creches ), $ville->nom, $cp_display ) ); ?>
					<?php endif; ?>
				</p>
				<div class="cad-pills">
					<span class="cad-pill"><?php echo esc_html( ( count( $cps ) > 1 && ! $is_arrondissement ? 'Codes postaux : ' : 'Code postal : ' ) . $cp_display ); ?></span>
					<?php if ( ! $is_plm_parent ) : ?>
						<span class="cad-pill cad-pill--dist"><?php echo esc_html( Departments_Data::pluralize( $total_creches, 'établissement en ligne', 'établissements en ligne' ) ); ?></span>
					<?php else : ?>
						<span class="cad-pill cad-pill--dist"><?php echo esc_html( Departments_Data::pluralize( count( $arronds ), 'arrondissement actif', 'arrondissements actifs' ) ); ?></span>
					<?php endif; ?>
				</div>
			</div>

			<aside class="cad-hero-card">
				<h2 class="cad-hero-card__title"><?php echo $is_plm_parent ? esc_html( 'Secteurs à ' . $ville->nom ) : esc_html( 'En un coup d\'œil' ); ?></h2>
				<dl class="cad-hero-stats">
					<?php if ( $is_plm_parent ) : ?>
						<div class="cad-hero-stat">
							<dt>Arrondissements actifs</dt>
							<dd><?php echo esc_html( (string) count( $arronds ) ); ?></dd>
						</div>
					<?php else : ?>
						<?php if ( $count_coll > 0 ) : ?>
							<div class="cad-hero-stat">
								<dt>Crèches collectives</dt>
								<dd><?php echo esc_html( (string) $count_coll ); ?></dd>
							</div>
						<?php endif; ?>
						<?php if ( $count_micro > 0 ) : ?>
							<div class="cad-hero-stat">
								<dt>Micro-crèches</dt>
								<dd><?php echo esc_html( (string) $count_micro ); ?></dd>
							</div>
						<?php endif; ?>
						<div class="cad-hero-stat">
							<dt>Partenaires Crèche Adorée</dt>
							<dd><?php echo esc_html( (string) $count_partner ); ?></dd>
						</div>
					<?php endif; ?>
				</dl>
				<div class="cad-hero-card__actions">
					<a class="cad-btn-primary" href="<?php echo esc_url( home_url( '/inscription/' ) ); ?>">Demander une place</a>
					<a class="cad-btn-secondary" href="<?php echo esc_url( home_url( '/creche/' . $dept['slug'] . '/' ) ); ?>"><?php echo esc_html( 'Tout le ' . $dept['code'] ); ?></a>
				</div>
			</aside>
		</div>
	</div>
	<?php include CAD_PLUGIN_DIR . 'templates/partials/hero-wave.php'; ?>
</section>

<section class="cad-section">
	<div class="cad-wrap">
		<?php if ( $is_plm_parent ) : ?>
			<h2 class="cad-h2"><?php echo esc_html( 'Les arrondissements de ' . $ville->nom ); ?></h2>
			<div class="cad-h2-rule"></div>
			<div class="cad-grid">
				<?php foreach ( $arronds as $arr ) : ?>
					<a class="cad-link-tile" href="<?php echo esc_url( home_url( '/creche/' . $dept['slug'] . '/' . $arr->slug . '/' ) ); ?>">
						<span><?php echo esc_html( $arr->nom . ' (' . $arr->code_postal_principal . ')' ); ?></span>
						<span class="cad-link-tile__count"><?php echo esc_html( Departments_Data::pluralize( (int) $arr->creche_count, 'crèche', 'crèches' ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		<?php else : ?>
			<?php if ( ! empty( $markers_payload ) ) : ?>
				<div class="cad-map-wrap" style="margin-top:0;">
					<div
						class="cad-map"
						data-mode="ville"
						data-lat="<?php echo esc_attr( (string) $map_lat ); ?>"
						data-lng="<?php echo esc_attr( (string) $map_lng ); ?>"
						data-zoom="13"
						data-markers="<?php echo esc_attr( $markers_json ?: '[]' ); ?>"
					>
						<div class="cad-map__fallback">Chargement de la carte interactive IGN…</div>
					</div>
				</div>
			<?php endif; ?>

			<div class="cad-section-bar">
				<div>
					<h2 class="cad-h2"><?php echo esc_html( sprintf( 'Liste des crèches et micro-crèches à %s', $ville->nom ) ); ?></h2>
					<div class="cad-h2-rule"></div>
				</div>

				<?php if ( $total_creches > 3 ) : ?>
					<div class="cad-filter-bar" role="group" aria-label="Filtrer la liste" data-cad-filter-target="#cad-ville-creches">
						<button type="button" class="cad-filter-btn is-active" data-filter="all" aria-pressed="true">Toutes (<?php echo esc_html( (string) $total_creches ); ?>)</button>
						<?php if ( $count_coll > 0 && $count_micro > 0 ) : ?>
							<button type="button" class="cad-filter-btn" data-filter="creche_collective" aria-pressed="false">Crèches collectives (<?php echo esc_html( (string) $count_coll ); ?>)</button>
							<button type="button" class="cad-filter-btn" data-filter="micro_creche" aria-pressed="false">Micro-crèches (<?php echo esc_html( (string) $count_micro ); ?>)</button>
						<?php endif; ?>
						<?php if ( $count_partner > 0 && $count_partner < $total_creches ) : ?>
							<button type="button" class="cad-filter-btn" data-filter="partenaire" aria-pressed="false">Partenaires (<?php echo esc_html( (string) $count_partner ); ?>)</button>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>

			<div id="cad-ville-creches" class="cad-grid" data-cad-paginate="9" data-cad-item-label="crèches">
				<?php
				foreach ( $creches as $cad_item ) {
					$cad_item->ville_slug = $ville->slug;
					include CAD_PLUGIN_DIR . 'templates/partials/creche-card.php';
				}
				?>
			</div>
		<?php endif; ?>
	</div>
</section>

<?php if ( ! empty( $limitrophes ) ) : ?>
	<section class="cad-section cad-section--tint">
		<div class="cad-wrap">
			<h2 class="cad-h2"><?php echo esc_html( 'Crèches dans les communes voisines de ' . $ville->nom ); ?></h2>
			<div class="cad-h2-rule"></div>
			<div class="cad-grid">
				<?php
				foreach ( $limitrophes as $cad_item ) {
					include CAD_PLUGIN_DIR . 'templates/partials/creche-card.php';
				}
				?>
			</div>
		</div>
	</section>
<?php endif; ?>

<?php if ( ! empty( $ville->texte_seo ) ) : ?>
	<section class="cad-section <?php echo empty( $limitrophes ) ? 'cad-section--tint' : ''; ?>">
		<div class="cad-wrap">
			<div class="cad-seo-prose">
				<?php echo wp_kses_post( (string) $ville->texte_seo ); ?>
			</div>
		</div>
	</section>
<?php endif; ?>

<?php if ( ! empty( $nearby_villes ) ) : ?>
	<section class="cad-section">
		<div class="cad-wrap">
			<h2 class="cad-h2">Villes proches</h2>
			<div class="cad-h2-rule"></div>
			<div class="cad-grid" data-cad-paginate="6" data-cad-item-label="villes proches">
				<?php foreach ( $nearby_villes as $nv ) : ?>
					<?php $nv_dept = Departments_Data::get_by_code( (string) $nv->departement_code ); ?>
					<?php if ( $nv_dept ) : ?>
						<a class="cad-link-tile" href="<?php echo esc_url( home_url( '/creche/' . $nv_dept['slug'] . '/' . $nv->slug . '/' ) ); ?>">
							<span><?php echo esc_html( $nv->nom . ' (' . $nv->code_postal_principal . ')' ); ?></span>
							<span class="cad-link-tile__count"><?php echo esc_html( Departments_Data::pluralize( (int) $nv->creche_count, 'crèche', 'crèches' ) ); ?></span>
						</a>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
<?php endif; ?>
