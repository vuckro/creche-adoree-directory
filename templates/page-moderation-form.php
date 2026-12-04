<?php

declare(strict_types=1);

use CrecheAdoree\Directory\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Formulaires publics visiteurs (Proposer, Modifier prérempli, Signaler une fermeture).
 *
 * @var array<string, mixed> $cad_context
 */
$req_type    = (string) $cad_context['request_type'];
$creche      = $cad_context['creche'] ?? null;
$ville       = $cad_context['ville'] ?? null;
$dept        = $cad_context['dept'] ?? null;
$form_result = $cad_context['form_result'] ?? null;
$posted      = (array) ( $cad_context['post_values'] ?? array() );
$site_key    = trim( (string) Settings::get( 'turnstile_site_key', '' ) );

$val = static function ( string $key, string $fallback = '' ) use ( $posted, $creche ): string {
	if ( array_key_exists( $key, $posted ) ) {
		return (string) $posted[ $key ];
	}
	if ( $creche && isset( $creche->{$key} ) ) {
		return (string) $creche->{$key};
	}
	return $fallback;
};

$titles = array(
	'add'    => 'Proposer une nouvelle crèche',
	'edit'   => 'Proposer une modification de fiche',
	'delete' => 'Signaler une fermeture ou demander la suppression',
);

$fiche_url = ( $creche && $ville && $dept )
	? home_url( '/creche/' . $dept['slug'] . '/' . $ville->slug . '/' . $creche->slug . '/' )
	: home_url( '/creche/' );

$cad_crumbs = array(
	array( 'label' => 'Accueil', 'url' => home_url( '/' ) ),
	array( 'label' => 'Crèche', 'url' => home_url( '/creche/' ) ),
);
if ( $creche && $ville && $dept ) {
	$cad_crumbs[] = array( 'label' => (string) $creche->nom, 'url' => $fiche_url );
}
$cad_crumbs[] = array( 'label' => $titles[ $req_type ], 'url' => '' );
?>
<section class="cad-hero cad-hero--fiche">
	<div class="cad-wrap">
		<?php include CAD_PLUGIN_DIR . 'templates/partials/breadcrumb.php'; ?>
		<h1 class="cad-h1"><?php echo esc_html( $titles[ $req_type ] ); ?></h1>
		<div class="cad-h1-rule"></div>
		<p class="cad-lead">
			<?php if ( $req_type === 'add' ) : ?>
				Vous dirigez ou connaissez une crèche ou micro-crèche absente de notre annuaire ? Proposez son ajout : notre équipe vérifiera les informations avant mise en ligne.
			<?php elseif ( $req_type === 'edit' && $creche ) : ?>
				Modifiez uniquement les informations qui ont évolué pour <strong><?php echo esc_html( (string) $creche->nom ); ?></strong>. Aucune modification n'est publiée sans relecture.
			<?php elseif ( $creche ) : ?>
				Signalez la fermeture définitive ou demandez le retrait de la fiche <strong><?php echo esc_html( (string) $creche->nom ); ?></strong> (<?php echo esc_html( $creche->code_postal . ' ' . $creche->ville_nom ); ?>).
			<?php endif; ?>
		</p>
	</div>
</section>

<section class="cad-section">
	<div class="cad-wrap" style="max-width:860px;">
		<?php if ( is_array( $form_result ) && ! empty( $form_result['ok'] ) ) : ?>
			<div class="cad-alert cad-alert--success" role="status">
				<strong>Merci pour votre contribution !</strong><br>
				Votre demande (#<?php echo esc_html( (string) $form_result['request_id'] ); ?>) a bien été transmise à notre équipe de modération pour vérification avant toute mise à jour publique.
			</div>
			<p>
				<a class="cad-btn-secondary" href="<?php echo esc_url( $fiche_url ); ?>">&larr; Retour à la page précédente</a>
			</p>
		<?php else : ?>
			<?php if ( is_array( $form_result ) && ! empty( $form_result['error'] ) ) : ?>
				<div class="cad-alert cad-alert--error" role="alert">
					<?php echo esc_html( (string) $form_result['error'] ); ?>
				</div>
			<?php endif; ?>

			<form class="cad-panel cad-form" method="post" action="">
				<?php wp_nonce_field( 'cad_mod_form_' . $req_type, 'cad_mod_nonce' ); ?>

				<div class="cad-hp" aria-hidden="true">
					<label for="cad_website_hp">Site web (ne pas remplir)</label>
					<input type="text" id="cad_website_hp" name="cad_website_hp" tabindex="-1" autocomplete="off" value="" />
				</div>

				<?php if ( $req_type === 'delete' ) : ?>
					<div class="cad-form-grid">
						<div class="cad-field cad-field--full">
							<label for="reason_type">Motif principal *</label>
							<select class="cad-select" id="reason_type" name="reason_type" required>
								<option value="">Sélectionnez un motif...</option>
								<option value="Établissement fermé définitivement" <?php selected( (string) ( $posted['reason_type'] ?? '' ), 'Établissement fermé définitivement' ); ?>>Établissement fermé définitivement</option>
								<option value="Doublon avec une autre fiche" <?php selected( (string) ( $posted['reason_type'] ?? '' ), 'Doublon avec une autre fiche' ); ?>>Doublon avec une autre fiche</option>
								<option value="Demande du gestionnaire (RGPD / retrait)" <?php selected( (string) ( $posted['reason_type'] ?? '' ), 'Demande du gestionnaire (RGPD / retrait)' ); ?>>Demande du gestionnaire (retrait)</option>
								<option value="Autre motif" <?php selected( (string) ( $posted['reason_type'] ?? '' ), 'Autre motif' ); ?>>Autre motif</option>
							</select>
						</div>
						<div class="cad-field cad-field--full">
							<label for="reason">Précisions complémentaires *</label>
							<textarea class="cad-textarea" id="reason" name="reason" rows="4" required placeholder="Indiquez tout élément utile pour vérifier la demande (sans lien URL externe)..."><?php echo esc_textarea( (string) ( $posted['reason'] ?? '' ) ); ?></textarea>
						</div>
					</div>
				<?php else : ?>
					<h2 class="cad-h2" style="font-size:1.3rem;">Informations de l'établissement</h2>
					<div class="cad-h2-rule"></div>
					<div class="cad-form-grid">
						<div class="cad-field">
							<label for="nom">Nom de la crèche *</label>
							<input class="cad-input" type="text" id="nom" name="nom" required value="<?php echo esc_attr( $val( 'nom' ) ); ?>" />
						</div>
						<div class="cad-field">
							<label for="gestionnaire">Gestionnaire / Réseau</label>
							<input class="cad-input" type="text" id="gestionnaire" name="gestionnaire" value="<?php echo esc_attr( $val( 'gestionnaire' ) ); ?>" />
						</div>
						<div class="cad-field cad-field--full">
							<label for="adresse">Adresse complète *</label>
							<input class="cad-input" type="text" id="adresse" name="adresse" required value="<?php echo esc_attr( $val( 'adresse' ) ); ?>" />
						</div>
						<div class="cad-field">
							<label for="code_postal">Code postal (5 chiffres) *</label>
							<input class="cad-input" type="text" id="code_postal" name="code_postal" maxlength="5" pattern="[0-9]{5}" required value="<?php echo esc_attr( $val( 'code_postal' ) ); ?>" />
						</div>
						<div class="cad-field">
							<label for="ville_nom">Ville *</label>
							<input class="cad-input" type="text" id="ville_nom" name="ville_nom" required value="<?php echo esc_attr( $val( 'ville_nom' ) ); ?>" />
						</div>
						<div class="cad-field">
							<label for="type_libelle">Type d'établissement *</label>
							<?php $cur_type = $val( 'type_libelle', 'Crèche collective' ); ?>
							<select class="cad-select" id="type_libelle" name="type_libelle">
								<option value="Crèche collective" <?php selected( stripos( $cur_type, 'micro' ) === false ); ?>>Crèche collective</option>
								<option value="Micro-crèche" <?php selected( stripos( $cur_type, 'micro' ) !== false ); ?>>Micro-crèche</option>
							</select>
						</div>
						<div class="cad-field">
							<label for="statut_juridique">Statut juridique</label>
							<?php $cur_jur = $val( 'statut_juridique', 'Privée' ); ?>
							<select class="cad-select" id="statut_juridique" name="statut_juridique">
								<option value="Privée" <?php selected( $cur_jur, 'Privée' ); ?>>Privée</option>
								<option value="Associatif" <?php selected( $cur_jur, 'Associatif' ); ?>>Associatif</option>
								<option value="Public" <?php selected( $cur_jur, 'Public' ); ?>>Public</option>
							</select>
						</div>
						<div class="cad-field">
							<label for="capacite">Capacité (places / berceaux)</label>
							<input class="cad-input" type="number" id="capacite" name="capacite" min="1" max="500" value="<?php echo esc_attr( $val( 'capacite' ) ); ?>" />
						</div>
						<div class="cad-field">
							<label for="horaires">Horaires d'ouverture</label>
							<input class="cad-input" type="text" id="horaires" name="horaires" placeholder="ex : 7h30 - 19h00" value="<?php echo esc_attr( $val( 'horaires' ) ); ?>" />
						</div>
						<div class="cad-field">
							<label for="surface">Surface (m²)</label>
							<input class="cad-input" type="text" id="surface" name="surface" value="<?php echo esc_attr( $val( 'surface' ) ); ?>" />
						</div>
						<div class="cad-field">
							<label for="date_ouverture">Date d'ouverture</label>
							<input class="cad-input" type="text" id="date_ouverture" name="date_ouverture" value="<?php echo esc_attr( $val( 'date_ouverture' ) ); ?>" />
						</div>
						<div class="cad-field cad-field--full">
							<label for="avantages">Les + de la crèche (un point par ligne)</label>
							<textarea class="cad-textarea" id="avantages" name="avantages" rows="3"><?php echo esc_textarea( $val( 'avantages' ) ); ?></textarea>
						</div>
						<div class="cad-field cad-field--full">
							<label for="description">Présentation de l'établissement (sans URL ni lien externe)</label>
							<textarea class="cad-textarea" id="description" name="description" rows="5"><?php echo esc_textarea( $val( 'description' ) ); ?></textarea>
						</div>
					</div>
				<?php endif; ?>

				<hr style="border:0;border-top:1px solid var(--line,#D4E1EE);margin:24px 0;" />

				<h2 class="cad-h2" style="font-size:1.3rem;">Vos coordonnées (non publiées)</h2>
				<div class="cad-h2-rule"></div>
				<div class="cad-form-grid">
					<div class="cad-field">
						<label for="reporter_name">Nom &amp; Prénom *</label>
						<input class="cad-input" type="text" id="reporter_name" name="reporter_name" required value="<?php echo esc_attr( (string) ( $posted['reporter_name'] ?? '' ) ); ?>" />
					</div>
					<div class="cad-field">
						<label for="reporter_email">Adresse e-mail *</label>
						<input class="cad-input" type="email" id="reporter_email" name="reporter_email" required value="<?php echo esc_attr( (string) ( $posted['reporter_email'] ?? '' ) ); ?>" />
					</div>
					<div class="cad-field cad-field--full">
						<label for="reporter_phone">Téléphone (optionnel)</label>
						<input class="cad-input" type="tel" id="reporter_phone" name="reporter_phone" value="<?php echo esc_attr( (string) ( $posted['reporter_phone'] ?? '' ) ); ?>" />
					</div>
					<?php if ( $req_type !== 'delete' ) : ?>
						<div class="cad-field cad-field--full">
							<label for="reason">Commentaire pour l'équipe de modération</label>
							<input class="cad-input" type="text" id="reason" name="reason" value="<?php echo esc_attr( (string) ( $posted['reason'] ?? '' ) ); ?>" />
						</div>
					<?php endif; ?>
				</div>

				<label class="cad-consent">
					<input type="checkbox" name="rgpd_consent" value="1" required <?php checked( ! empty( $posted['rgpd_consent'] ) ); ?> />
					<span>J'accepte que ces informations soient traitées par Crèche Adorée exclusivement pour vérifier et mettre à jour l'annuaire, conformément à la <a href="<?php echo esc_url( home_url( '/politique-de-confidentialite/' ) ); ?>" target="_blank" rel="noopener">politique de confidentialité</a>. Ces coordonnées sont conservées de façon limitée et ne sont jamais publiées.</span>
				</label>

				<?php if ( $site_key !== '' ) : ?>
					<div class="cf-turnstile" style="margin:16px 0;" data-sitekey="<?php echo esc_attr( $site_key ); ?>"></div>
				<?php endif; ?>

				<div class="cad-actions-inline">
					<button type="submit" class="cad-submit-btn">Envoyer ma demande</button>
					<a class="cad-btn-secondary" href="<?php echo esc_url( $fiche_url ); ?>">Annuler</a>
				</div>
			</form>
		<?php endif; ?>
	</div>
</section>
