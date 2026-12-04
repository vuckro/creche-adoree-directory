<?php

declare(strict_types=1);

use CrecheAdoree\Directory\Data\Departments_Data;

defined( 'ABSPATH' ) || exit;

/**
 * @var object $cad_item
 */
if ( empty( $cad_item ) ) {
	return;
}

$dept_info  = Departments_Data::get_by_code( (string) $cad_item->departement_code );
$ville_slug = (string) ( $cad_item->ville_slug ?? '' );
$item_url   = ( $dept_info && $ville_slug !== '' )
	? home_url( '/creche/' . $dept_info['slug'] . '/' . $ville_slug . '/' . $cad_item->slug . '/' )
	: '';

$type_label = ! empty( $cad_item->type_libelle )
	? (string) $cad_item->type_libelle
	: ( $cad_item->type_etablissement === 'micro_creche' ? 'Micro-crèche' : 'Crèche collective' );
?>
<article class="cad-card" data-type="<?php echo esc_attr( (string) $cad_item->type_etablissement ); ?>" data-partenaire="<?php echo ! empty( $cad_item->is_partenaire ) ? '1' : '0'; ?>">
	<div>
		<div class="cad-card__top">
			<span class="cad-card__meta-line">
				<span><?php echo esc_html( $type_label ); ?></span>
				<span class="cad-card__sep" aria-hidden="true">·</span>
				<?php if ( ! empty( $cad_item->is_partenaire ) ) : ?>
					<span class="cad-card__status--partner">Partenaire</span>
				<?php else : ?>
					<span class="cad-card__status--nonpartner">Non partenaire</span>
				<?php endif; ?>
			</span>
			<?php if ( isset( $cad_item->distance_km ) ) : ?>
				<span class="cad-card__dist"><?php echo esc_html( number_format( (float) $cad_item->distance_km, 1, ',', ' ' ) ); ?> km</span>
			<?php endif; ?>
		</div>

		<h3 class="cad-card__title">
			<?php if ( $item_url !== '' ) : ?>
				<a href="<?php echo esc_url( $item_url ); ?>"><?php echo esc_html( (string) $cad_item->nom ); ?></a>
			<?php else : ?>
				<?php echo esc_html( (string) $cad_item->nom ); ?>
			<?php endif; ?>
		</h3>

		<p class="cad-card__meta">
			<?php if ( ! empty( $cad_item->adresse ) ) : ?>
				<?php echo esc_html( (string) $cad_item->adresse ); ?><br>
			<?php endif; ?>
			<?php echo esc_html( trim( $cad_item->code_postal . ' ' . $cad_item->ville_nom ) ); ?>
			<?php if ( $cad_item->capacite !== null ) : ?>
				<br><?php echo esc_html( sprintf( 'Capacité : %d places', (int) $cad_item->capacite ) ); ?>
			<?php endif; ?>
		</p>
	</div>

	<?php if ( $item_url !== '' ) : ?>
		<div>
			<a class="cad-card__link" href="<?php echo esc_url( $item_url ); ?>">Voir la fiche complète &rarr;</a>
		</div>
	<?php endif; ?>
</article>
