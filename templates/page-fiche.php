<?php

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * @var array<string, mixed> $cad_context
 */
$dept         = (array) $cad_context['dept'];
$ville        = $cad_context['ville'];
$parent_ville = $cad_context['parent_ville'] ?? null;
$creche       = $cad_context['creche'];
$short_type   = (string) $cad_context['short_type'];
$nearby       = (array) ( $cad_context['nearby'] ?? array() );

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
$cad_crumbs[] = array(
	'label' => (string) $ville->nom,
	'url'   => home_url( '/creche/' . $dept['slug'] . '/' . $ville->slug . '/' ),
);
$cad_crumbs[] = array( 'label' => (string) $creche->nom, 'url' => '' );

$type_label = ! empty( $creche->type_libelle ) ? (string) $creche->type_libelle : $short_type;
$h1_text    = sprintf( '%s %s %s', $short_type, $creche->ville_nom, $creche->nom );
$has_gps    = $creche->latitude !== null && $creche->longitude !== null;

$advantages = array();
if ( ! empty( $creche->avantages ) ) {
	$lines = preg_split( '/\r\n|\r|\n/', trim( (string) $creche->avantages ) ) ?: array();
	foreach ( $lines as $line ) {
		$line = trim( ltrim( trim( $line ), '-•*' ) );
		if ( $line !== '' ) {
			$advantages[] = $line;
		}
	}
}
?>
<section class="cad-hero cad-hero--fiche">
	<div class="cad-wrap">
		<?php include CAD_PLUGIN_DIR . 'templates/partials/breadcrumb.php'; ?>
		<div class="cad-hero__grid">
			<div>
				<h1 class="cad-h1"><?php echo esc_html( $h1_text ); ?></h1>
				<div class="cad-h1-rule"></div>

				<p class="cad-lead">
					<?php echo esc_html( trim( $creche->adresse . ' — ' . $creche->code_postal . ' ' . $creche->ville_nom ) ); ?>
				</p>

				<div class="cad-pills">
					<span class="cad-pill"><?php echo esc_html( $type_label ); ?></span>
					<?php if ( ! empty( $creche->statut_juridique ) ) : ?>
						<span class="cad-pill"><?php echo esc_html( (string) $creche->statut_juridique ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $creche->is_partenaire ) ) : ?>
						<span class="cad-pill cad-pill--partner">Crèche partenaire Crèche Adorée</span>
					<?php else : ?>
						<span class="cad-pill cad-pill--nonpartner">Établissement non partenaire</span>
					<?php endif; ?>
				</div>
			</div>

			<aside class="cad-hero-card">
				<h2 class="cad-hero-card__title">Infos clés &amp; inscription</h2>
				<dl class="cad-hero-stats">
					<?php if ( $creche->capacite !== null ) : ?>
						<div class="cad-hero-stat">
							<dt>Capacité</dt>
							<dd><?php echo esc_html( sprintf( '%d berceaux', (int) $creche->capacite ) ); ?></dd>
						</div>
					<?php endif; ?>
					<?php if ( ! empty( $creche->horaires ) ) : ?>
						<div class="cad-hero-stat">
							<dt>Horaires</dt>
							<dd><?php echo esc_html( (string) $creche->horaires ); ?></dd>
						</div>
					<?php elseif ( ! empty( $creche->gestionnaire ) ) : ?>
						<div class="cad-hero-stat">
							<dt>Gestionnaire</dt>
							<dd><?php echo esc_html( (string) $creche->gestionnaire ); ?></dd>
						</div>
					<?php endif; ?>
					<div class="cad-hero-stat">
						<dt>Tarification</dt>
						<dd><?php echo $creche->type_etablissement === 'creche_collective' ? 'Barème CAF (PSU)' : 'Sur devis (CMG)'; ?></dd>
					</div>
				</dl>
				<div class="cad-hero-card__actions">
					<?php if ( ! empty( $creche->is_partenaire ) ) : ?>
						<a class="cad-btn-primary" href="<?php echo esc_url( home_url( '/inscription/' ) ); ?>">Demander une place</a>
					<?php else : ?>
						<a class="cad-btn-primary" href="<?php echo esc_url( home_url( '/inscription/' ) ); ?>">Trouver une partenaire</a>
					<?php endif; ?>
					<a class="cad-btn-secondary" href="<?php echo esc_url( home_url( '/creche/' . $dept['slug'] . '/' . $ville->slug . '/' ) ); ?>">
						<?php echo esc_html( 'Crèches à ' . $ville->nom ); ?>
					</a>
				</div>
			</aside>
		</div>
	</div>
	<?php include CAD_PLUGIN_DIR . 'templates/partials/hero-wave.php'; ?>
</section>

<section class="cad-section">
	<div class="cad-wrap">
		<div class="cad-fiche-layout">
			<div>
				<div class="cad-panel">
					<h2 class="cad-h2" style="font-size:1.35rem;">Informations pratiques</h2>
					<div class="cad-h2-rule"></div>
					<dl class="cad-specs">
						<div class="cad-spec">
							<dt>Nom de l'établissement</dt>
							<dd><?php echo esc_html( (string) $creche->nom ); ?></dd>
						</div>
						<div class="cad-spec">
							<dt>Adresse</dt>
							<dd><?php echo esc_html( trim( $creche->adresse . ', ' . $creche->code_postal . ' ' . $creche->ville_nom ) ); ?></dd>
						</div>
						<div class="cad-spec">
							<dt>Type</dt>
							<dd><?php echo esc_html( $type_label ); ?></dd>
						</div>
						<?php if ( ! empty( $creche->statut_juridique ) ) : ?>
							<div class="cad-spec">
								<dt>Statut</dt>
								<dd><?php echo esc_html( (string) $creche->statut_juridique ); ?></dd>
							</div>
						<?php endif; ?>
						<?php if ( $creche->capacite !== null ) : ?>
							<div class="cad-spec">
								<dt>Capacité d'accueil</dt>
								<dd><?php echo esc_html( sprintf( '%d berceaux / places', (int) $creche->capacite ) ); ?></dd>
							</div>
						<?php endif; ?>
						<?php if ( ! empty( $creche->horaires ) ) : ?>
							<div class="cad-spec">
								<dt>Horaires</dt>
								<dd><?php echo esc_html( (string) $creche->horaires ); ?></dd>
							</div>
						<?php endif; ?>
						<?php if ( ! empty( $creche->surface ) ) : ?>
							<?php $surface_display = is_numeric( str_replace( array( ' ', ',' ), array( '', '.' ), (string) $creche->surface ) ) ? trim( (string) $creche->surface ) . ' m²' : (string) $creche->surface; ?>
							<div class="cad-spec">
								<dt>Surface</dt>
								<dd><?php echo esc_html( $surface_display ); ?></dd>
							</div>
						<?php endif; ?>
						<?php if ( ! empty( $creche->date_ouverture ) ) : ?>
							<div class="cad-spec">
								<dt>Date d'ouverture</dt>
								<dd><?php echo esc_html( (string) $creche->date_ouverture ); ?></dd>
							</div>
						<?php endif; ?>
						<?php if ( ! empty( $creche->gestionnaire ) ) : ?>
							<div class="cad-spec">
								<dt>Gestionnaire</dt>
								<dd><?php echo esc_html( (string) $creche->gestionnaire ); ?></dd>
							</div>
						<?php endif; ?>
					</dl>
				</div>

				<?php if ( ! empty( $advantages ) ) : ?>
					<div class="cad-panel">
						<h2 class="cad-h2" style="font-size:1.35rem;">Les + de la crèche</h2>
						<div class="cad-h2-rule"></div>
						<ul class="cad-advantages">
							<?php foreach ( $advantages as $adv ) : ?>
								<li><?php echo esc_html( $adv ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $creche->description ) ) : ?>
					<div class="cad-panel">
						<h2 class="cad-h2" style="font-size:1.35rem;">Présentation de l'établissement</h2>
						<div class="cad-h2-rule"></div>
						<div style="line-height:1.72;color:var(--slate,#28415B);">
							<?php echo wp_kses_post( wpautop( (string) $creche->description ) ); ?>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( $has_gps ) : ?>
					<div class="cad-panel">
						<h2 class="cad-h2" style="font-size:1.35rem;">Localisation</h2>
						<div class="cad-h2-rule"></div>
						<div
							class="cad-map cad-map--fiche"
							data-mode="fiche"
							data-lat="<?php echo esc_attr( (string) $creche->latitude ); ?>"
							data-lng="<?php echo esc_attr( (string) $creche->longitude ); ?>"
							data-zoom="15"
							data-nom="<?php echo esc_attr( (string) $creche->nom ); ?>"
							data-type-label="<?php echo esc_attr( $type_label ); ?>"
							data-adresse="<?php echo esc_attr( (string) $creche->adresse ); ?>"
							data-cp="<?php echo esc_attr( (string) $creche->code_postal ); ?>"
							data-ville="<?php echo esc_attr( (string) $creche->ville_nom ); ?>"
						>
							<div class="cad-map__fallback">Chargement de la carte interactive IGN…</div>
						</div>
					</div>
				<?php endif; ?>

				<div class="cad-fiche-report-links">
					<span>Une information a changé ?</span>
					<a href="<?php echo esc_url( home_url( '/creche/modifier/' . $creche->slug . '/' ) ); ?>">Proposer une modification</a>
					<a href="<?php echo esc_url( home_url( '/creche/supprimer/' . $creche->slug . '/' ) ); ?>">Signaler une fermeture</a>
				</div>
			</div>

			<aside>
				<?php if ( $creche->type_etablissement === 'creche_collective' ) : ?>
					<div class="cad-panel cad-fiche-sim">
						<h2 class="cad-h2" style="font-size:1.3rem;">Estimer votre tarif en crèche</h2>
						<div class="cad-h2-rule"></div>
						<p style="font-size:0.94rem;color:var(--muted,#4B647E);margin-bottom:16px;">
							Tarification encadrée par la CAF (barème PSU). Simulez votre reste à charge mensuel :
						</p>
						<div class="ca-sim-card">
							<form id="form-calcul-creche" novalidate>
								<div class="ca-sim-grid">
									<div class="ca-sim-field">
										<label class="ca-sim-label" for="revenu">Vos revenus mensuels net :</label>
										<div class="ca-sim-input-wrap">
											<input class="ca-sim-input" type="text" inputmode="decimal" name="revenu" id="revenu" placeholder="ex : 3500" />
											<span class="ca-sim-unit">€</span>
										</div>
									</div>
									<fieldset class="ca-sim-field">
										<legend class="ca-sim-label">Nombre d'enfant(s) à charge :</legend>
										<div class="ca-sim-radios">
											<label class="ca-sim-radio-lbl"><input type="radio" id="nb-enfant-1" name="nb-enfant" value="1" /><span>1</span></label>
											<label class="ca-sim-radio-lbl"><input type="radio" id="nb-enfant-2" name="nb-enfant" value="2" /><span>2</span></label>
											<label class="ca-sim-radio-lbl"><input type="radio" id="nb-enfant-3" name="nb-enfant" value="3" /><span>3</span></label>
											<label class="ca-sim-radio-lbl"><input type="radio" id="nb-enfant-4" name="nb-enfant" value="4" /><span>4 et +</span></label>
										</div>
									</fieldset>
									<div class="ca-sim-field">
										<label class="ca-sim-label" for="nb-heure">Nombre d'heures de garde / semaine :</label>
										<div class="ca-sim-input-wrap">
											<input class="ca-sim-input" type="text" inputmode="decimal" name="nb-heure" id="nb-heure" placeholder="ex : 40" />
											<span class="ca-sim-unit">h</span>
										</div>
									</div>
								</div>
								<div class="ca-sim-foot">
									<label class="ca-sim-check" for="handicap">
										<input type="checkbox" name="handicap" id="handicap" />
										<span>Mon enfant est porteur d'un handicap</span>
									</label>
									<button type="button" id="calculer" class="ca-btn ca-btn--lg">Calculer</button>
								</div>
								<div id="ca-sim-err" class="ca-sim-err" role="alert" hidden></div>
								<div id="ca-sim-result" class="ca-sim-res" aria-live="polite" hidden>
									<div><span class="ca-sim-res__lbl">Estimation du coût horaire</span><span class="ca-sim-res__val" id="cout-horaire">—</span></div>
									<div><span class="ca-sim-res__lbl">Estimation du coût mensuel</span><span class="ca-sim-res__val" id="cout-mensuel">—</span></div>
								</div>
							</form>
						</div>
					</div>
				<?php else : ?>
					<div class="cad-panel cad-panel--highlight">
						<h2 class="cad-h2" style="font-size:1.3rem;">Tarif de la micro-crèche</h2>
						<div class="cad-h2-rule"></div>
						<p style="font-weight:700;color:var(--ink,#162E47);font-size:1.05rem;margin:0 0 12px;">
							Un devis vous sera communiqué avant la visite.
						</p>
						<p style="font-size:0.94rem;color:var(--slate,#28415B);line-height:1.6;margin:0 0 16px;">
							Les micro-crèches appliquent une tarification libre et ouvrent droit au Complément de libre choix du Mode de Garde (CMG) versé par la CAF ainsi qu'au crédit d'impôt famille.
						</p>
						<a class="cad-btn-secondary" href="<?php echo esc_url( home_url( '/aides-financieres-creche/' ) ); ?>">Découvrir les aides financières</a>
					</div>
				<?php endif; ?>

				<div class="cad-panel">
					<h3 style="margin:0 0 10px;font-family:'Bricolage Grotesque',Poppins,sans-serif;color:var(--ink,#162E47);">Besoin d'aide pour votre inscription ?</h3>
					<p style="font-size:0.94rem;color:var(--slate,#28415B);line-height:1.6;margin:0 0 16px;">
						Nos conseillers Crèche Adorée vous accompagnent gratuitement pour trouver la place la plus adaptée à vos contraintes.
					</p>
					<a class="cad-btn-primary" style="width:100%;box-sizing:border-box;" href="<?php echo esc_url( home_url( '/inscription/' ) ); ?>">Déposer ma demande</a>
				</div>
			</aside>
		</div>
	</div>
</section>

<?php if ( ! empty( $nearby ) ) : ?>
	<section class="cad-section cad-section--tint">
		<div class="cad-wrap">
			<h2 class="cad-h2">Crèches à proximité</h2>
			<div class="cad-h2-rule"></div>
			<div class="cad-grid">
				<?php
				foreach ( $nearby as $cad_item ) {
					include CAD_PLUGIN_DIR . 'templates/partials/creche-card.php';
				}
				?>
			</div>
		</div>
	</section>
<?php endif; ?>
