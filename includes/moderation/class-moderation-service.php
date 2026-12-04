<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Moderation;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Data\Slugger;
use CrecheAdoree\Directory\Directory_Cache;
use CrecheAdoree\Directory\Db\Creche_Repository;
use CrecheAdoree\Directory\Db\Moderation_Repository;
use CrecheAdoree\Directory\Db\Redirect_Repository;
use CrecheAdoree\Directory\Db\Schema;
use CrecheAdoree\Directory\Db\Ville_Repository;
use CrecheAdoree\Directory\Geo\Geocoder;
use CrecheAdoree\Directory\Import\Validator;
use CrecheAdoree\Directory\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Orchestration des demandes visiteurs (Ajout, Modification, Suppression) et validation admin.
 */
final class Moderation_Service {

	public const HOOK_RGPD_PURGE = 'cad_rgpd_purge';

	private static ?self $instance = null;

	private Moderation_Repository $moderation;
	private Creche_Repository $creches;
	private Ville_Repository $villes;
	private Redirect_Repository $redirects;

	private function __construct() {
		$this->moderation = new Moderation_Repository();
		$this->creches    = new Creche_Repository();
		$this->villes     = new Ville_Repository();
		$this->redirects  = new Redirect_Repository();
	}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		add_action( self::HOOK_RGPD_PURGE, array( $this, 'run_rgpd_purge' ) );
		if ( ! wp_next_scheduled( self::HOOK_RGPD_PURGE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK_RGPD_PURGE );
		}
	}

	public function run_rgpd_purge(): void {
		$days = max( 7, (int) Settings::get( 'rgpd_retention_days', 90 ) );
		$this->moderation->purge_expired_personal_data( $days );
	}

	/**
	 * Enregistre une demande visiteur après contrôles anti-spam et validation.
	 *
	 * @return array{ok: bool, error: string, request_id: int}
	 */
	public function submit_request( string $request_type, ?object $creche, array $raw_post ): array {
		if ( ! in_array( $request_type, array( 'add', 'edit', 'delete' ), true ) ) {
			return array( 'ok' => false, 'error' => 'Type de demande invalide.', 'request_id' => 0 );
		}

		if ( Spam_Guard::is_honeypot_triggered( $raw_post ) ) {
			return array( 'ok' => false, 'error' => 'Requête rejetée par la protection anti-spam.', 'request_id' => 0 );
		}

		$ip      = Spam_Guard::client_ip();
		$ip_hash = Spam_Guard::hash_ip( $ip );
		if ( ! Spam_Guard::check_rate_limit( $ip_hash ) ) {
			return array( 'ok' => false, 'error' => 'Trop de demandes rapprochées. Merci de réessayer dans quelques minutes.', 'request_id' => 0 );
		}

		$turnstile_token = (string) ( $raw_post['cf-turnstile-response'] ?? '' );
		if ( ! Spam_Guard::verify_turnstile( $turnstile_token, $ip ) ) {
			return array( 'ok' => false, 'error' => 'La vérification anti-robot (Turnstile) a échoué.', 'request_id' => 0 );
		}

		if ( empty( $raw_post['rgpd_consent'] ) ) {
			return array( 'ok' => false, 'error' => 'Vous devez accepter le traitement de vos données pour que votre demande soit étudiée.', 'request_id' => 0 );
		}

		$reporter_name  = sanitize_text_field( (string) ( $raw_post['reporter_name'] ?? '' ) );
		$reporter_email = sanitize_email( (string) ( $raw_post['reporter_email'] ?? '' ) );
		$reporter_phone = sanitize_text_field( (string) ( $raw_post['reporter_phone'] ?? '' ) );

		if ( $reporter_name === '' || ! is_email( $reporter_email ) ) {
			return array( 'ok' => false, 'error' => 'Merci d\'indiquer votre nom et une adresse e-mail valide.', 'request_id' => 0 );
		}

		$reason  = sanitize_textarea_field( (string) ( $raw_post['reason'] ?? '' ) );
		$payload = array();

		if ( $request_type === 'delete' ) {
			if ( ! $creche ) {
				return array( 'ok' => false, 'error' => 'Établissement introuvable.', 'request_id' => 0 );
			}
			$reason_type   = sanitize_text_field( (string) ( $raw_post['reason_type'] ?? '' ) );
			$full_reason   = trim( ( $reason_type !== '' ? '[' . $reason_type . '] ' : '' ) . $reason );
			if ( $full_reason === '' ) {
				return array( 'ok' => false, 'error' => 'Merci de préciser le motif de fermeture ou suppression.', 'request_id' => 0 );
			}
			$reason  = $full_reason;
			$payload = array(
				'code_c'    => (string) $creche->code_c,
				'nom'       => (string) $creche->nom,
				'ville_nom' => (string) $creche->ville_nom,
			);
		} else {
			$nom              = sanitize_text_field( (string) ( $raw_post['nom'] ?? '' ) );
			$adresse          = sanitize_text_field( (string) ( $raw_post['adresse'] ?? '' ) );
			$cp               = Slugger::normalize_cp( sanitize_text_field( (string) ( $raw_post['code_postal'] ?? '' ) ) );
			$ville_nom        = sanitize_text_field( (string) ( $raw_post['ville_nom'] ?? '' ) );
			$gestionnaire     = sanitize_text_field( (string) ( $raw_post['gestionnaire'] ?? '' ) );
			$type_libelle     = sanitize_text_field( (string) ( $raw_post['type_libelle'] ?? 'Crèche collective' ) );
			$statut_juridique = sanitize_text_field( (string) ( $raw_post['statut_juridique'] ?? '' ) );
			$capacite_raw     = preg_replace( '/\s+/', '', sanitize_text_field( (string) ( $raw_post['capacite'] ?? '' ) ) ) ?? '';
			$horaires         = sanitize_text_field( (string) ( $raw_post['horaires'] ?? '' ) );
			$surface          = sanitize_text_field( (string) ( $raw_post['surface'] ?? '' ) );
			$date_ouverture   = sanitize_text_field( (string) ( $raw_post['date_ouverture'] ?? '' ) );
			$avantages        = sanitize_textarea_field( (string) ( $raw_post['avantages'] ?? '' ) );
			$description      = sanitize_textarea_field( (string) ( $raw_post['description'] ?? '' ) );

			if ( $nom === '' || $adresse === '' || ! Slugger::is_valid_cp( $cp ) || $ville_nom === '' ) {
				return array( 'ok' => false, 'error' => 'Nom, adresse, code postal (5 chiffres) et ville sont obligatoires.', 'request_id' => 0 );
			}
			if ( Departments_Data::departement_code_from_cp( $cp ) === null ) {
				return array( 'ok' => false, 'error' => sprintf( 'Code postal non reconnu en France (%s).', $cp ), 'request_id' => 0 );
			}
			if ( $capacite_raw !== '' && ! ctype_digit( $capacite_raw ) ) {
				return array( 'ok' => false, 'error' => 'La capacité doit être un nombre entier.', 'request_id' => 0 );
			}

			$payload = array(
				'nom'              => $nom,
				'adresse'          => $adresse,
				'code_postal'      => $cp,
				'ville_nom'        => $ville_nom,
				'gestionnaire'     => $gestionnaire,
				'type_libelle'     => $type_libelle,
				'statut_juridique' => Validator::normalize_legal_status( $statut_juridique ),
				'capacite'         => $capacite_raw !== '' ? (int) $capacite_raw : null,
				'horaires'         => $horaires,
				'surface'          => $surface,
				'date_ouverture'   => $date_ouverture,
				'avantages'        => $avantages,
				'description'      => $description,
			);
		}

		// Anti-backlinks sauvages & URLs dans tous les champs texte soumis.
		$text_to_scan = array_merge(
			array( $reason, $reporter_name ),
			array_filter( $payload, 'is_string' )
		);
		if ( Spam_Guard::has_suspicious_links( $text_to_scan ) ) {
			return array(
				'ok'         => false,
				'error'      => 'Les URLs et liens externes ne sont pas autorisés dans les champs texte.',
				'request_id' => 0,
			);
		}

		$request_id = $this->moderation->insert(
			array(
				'request_type'         => $request_type,
				'status'               => 'pending',
				'creche_id'            => $creche ? (int) $creche->id : null,
				'payload_json'         => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE ) ?: '{}',
				'reason'               => $reason,
				'reporter_name'        => $reporter_name,
				'reporter_email'       => $reporter_email,
				'reporter_phone'       => $reporter_phone,
				'reporter_ip_hash'     => $ip_hash,
				'has_suspicious_links' => 0,
			)
		);

		if ( $request_id <= 0 ) {
			return array( 'ok' => false, 'error' => 'Erreur technique lors de l\'enregistrement. Merci de réessayer.', 'request_id' => 0 );
		}

		$this->send_admin_notification( $request_id, $request_type, $creche, $payload, $reporter_name, $reporter_email );

		return array(
			'ok'         => true,
			'error'      => '',
			'request_id' => $request_id,
		);
	}

	private function send_admin_notification(
		int $request_id,
		string $request_type,
		?object $creche,
		array $payload,
		string $reporter_name,
		string $reporter_email
	): void {
		$to = sanitize_email( (string) Settings::get( 'moderation_email', '' ) );
		if ( ! is_email( $to ) ) {
			return;
		}

		$labels = array(
			'add'    => 'Nouvelle crèche proposée',
			'edit'   => 'Modification de fiche proposée',
			'delete' => 'Signalement de fermeture / suppression',
		);

		$nom     = (string) ( $payload['nom'] ?? ( $creche ? $creche->nom : '' ) );
		$subject = sprintf( '[Crèche Adorée — Modération #%d] %s : %s', $request_id, $labels[ $request_type ] ?? $request_type, $nom );
		$link    = admin_url( 'admin.php?page=cad-moderation&action=review&id=' . $request_id );

		$body = sprintf(
			"Une nouvelle demande visiteur attend votre validation :\n\nType : %s\nÉtablissement : %s\nDéclarant : %s (%s)\n\nExaminer et valider en 1 clic :\n%s\n",
			$labels[ $request_type ] ?? $request_type,
			$nom,
			$reporter_name,
			$reporter_email,
			$link
		);

		wp_mail( $to, $subject, $body );
	}

	/**
	 * Génère un Code C unique pour une nouvelle crèche issue d'une demande d'ajout.
	 */
	public function generate_next_code_c(): string {
		global $wpdb;
		$table   = Schema::creches_table();
		$max_num = (int) $wpdb->get_var(
			"SELECT MAX(CAST(SUBSTRING(code_c, 2) AS UNSIGNED)) FROM {$table} WHERE code_c REGEXP '^C[0-9]+$'"
		);
		$next = max( 9001, $max_num + 1 );
		while ( $this->creches->find_by_code_c( 'C' . $next ) !== null ) {
			++$next;
		}
		return 'C' . $next;
	}

	/**
	 * Accepte une demande et applique les effets (création/modification/suppression + géocodage + 301).
	 *
	 * @return array{ok: bool, message: string}
	 */
	public function approve_request( int $id, int $admin_id, array $options = array() ): array {
		$req = $this->moderation->find_by_id( $id );
		if ( ! $req || $req->status !== 'pending' ) {
			return array( 'ok' => false, 'message' => 'Demande introuvable ou déjà traitée.' );
		}

		$payload = json_decode( (string) $req->payload_json, true );
		if ( ! is_array( $payload ) ) {
			$payload = array();
		}
		$note = sanitize_textarea_field( (string) ( $options['review_note'] ?? '' ) );

		if ( $req->request_type === 'add' ) {
			$code_c = Slugger::normalize_code_c( (string) ( ( $options['code_c'] ?? '' ) ?: $this->generate_next_code_c() ) );
			if ( $code_c === '' || $this->creches->find_by_code_c( $code_c ) !== null ) {
				return array( 'ok' => false, 'message' => sprintf( 'Code C invalide ou déjà utilisé (%s).', $code_c ) );
			}

			$cp        = Slugger::normalize_cp( (string) ( $payload['code_postal'] ?? '' ) );
			$ville_nom = (string) ( $payload['ville_nom'] ?? '' );
			$ville     = $this->villes->find_or_create_from_cp_and_name( $cp, $ville_nom );
			if ( ! $ville ) {
				return array( 'ok' => false, 'message' => 'Impossible de résoudre la ville pour ce code postal.' );
			}

			$type_lib  = (string) ( $payload['type_libelle'] ?? 'Crèche collective' );
			$type_norm = Validator::normalize_type( $type_lib ) ?? 'creche_collective';
			$statut    = ( (string) ( $options['statut'] ?? 'en_ligne' ) ) === 'hors_ligne' ? 'hors_ligne' : 'en_ligne';
			$desc      = (string) ( $payload['description'] ?? '' );

			$new_id = $this->creches->insert(
				array(
					'code_c'             => $code_c,
					'slug'               => Slugger::code_c_slug( $code_c ),
					'statut'             => $statut,
					'etat_contractuel'   => (string) ( $options['etat_contractuel'] ?? 'non partenaire' ),
					'is_partenaire'      => ! empty( $options['is_partenaire'] ) ? 1 : 0,
					'nom'                => (string) ( $payload['nom'] ?? '' ),
					'gestionnaire'       => (string) ( $payload['gestionnaire'] ?? '' ),
					'adresse'            => (string) ( $payload['adresse'] ?? '' ),
					'code_postal'        => $cp,
					'ville_nom'          => $ville_nom,
					'ville_id'           => (int) $ville->id,
					'departement_code'   => (string) $ville->departement_code,
					'type_etablissement' => $type_norm,
					'type_libelle'       => $type_lib,
					'statut_juridique'   => (string) ( $payload['statut_juridique'] ?? '' ),
					'capacite'           => $payload['capacite'] ?? null,
					'horaires'           => (string) ( $payload['horaires'] ?? '' ),
					'surface'            => (string) ( $payload['surface'] ?? '' ),
					'date_ouverture'     => (string) ( $payload['date_ouverture'] ?? '' ),
					'avantages'          => (string) ( $payload['avantages'] ?? '' ),
					'description'        => $desc,
					'geocode_status'     => 'pending',
					'is_incomplete'      => 1,
				)
			);

			Geocoder::instance()->geocode_creche( $new_id );
			if ( $statut === 'en_ligne' ) {
				$this->redirects->clear_for_creche_ids( array( $new_id ) );
			}
			Directory_Cache::invalidate();
			$this->moderation->mark_reviewed( $id, 'approved', $admin_id, $note );

			return array( 'ok' => true, 'message' => sprintf( 'Nouvelle fiche %s créée et publiée (%s).', $code_c, $statut ) );
		}

		if ( $req->request_type === 'edit' ) {
			$existing = $this->creches->find_by_id( (int) $req->creche_id );
			if ( ! $existing ) {
				return array( 'ok' => false, 'message' => 'La fiche associée n\'existe plus.' );
			}

			$old_ville = $this->villes->find_by_id( (int) $existing->ville_id );
			$old_path  = $old_ville ? $this->creches->build_public_path( $existing, $old_ville ) : '';

			// Le formulaire visiteur est prérempli : on n'applique que les champs réellement modifiés
			// et non vides (règle anti-effacement identique à l'import en mode Modification).
			$editable    = array( 'nom', 'adresse', 'code_postal', 'ville_nom', 'gestionnaire', 'type_libelle', 'statut_juridique', 'capacite', 'horaires', 'surface', 'date_ouverture', 'avantages', 'description' );
			$update_data = array();
			foreach ( $editable as $key ) {
				if ( ! array_key_exists( $key, $payload ) ) {
					continue;
				}
				$value = $payload[ $key ];
				if ( $value === '' || $value === null ) {
					continue;
				}
				$current = (string) ( $existing->$key ?? '' );
				if ( $key === 'description' ) {
					// La description importée contient du HTML : on compare le texte brut pour ne pas l'écraser à l'identique.
					if ( trim( wp_strip_all_tags( $current ) ) === trim( wp_strip_all_tags( (string) $value ) ) ) {
						continue;
					}
				} elseif ( trim( (string) $value ) === trim( $current ) ) {
					continue;
				}
				$update_data[ $key ] = $key === 'code_postal' ? Slugger::normalize_cp( (string) $value ) : $value;
			}

			if ( ! $update_data ) {
				$this->moderation->mark_reviewed( $id, 'approved', $admin_id, $note );
				return array( 'ok' => true, 'message' => sprintf( 'Aucun changement à appliquer sur %s ; demande clôturée.', $existing->code_c ) );
			}

			$addr_changed = isset( $update_data['adresse'] ) || isset( $update_data['code_postal'] ) || isset( $update_data['ville_nom'] );
			$new_ville    = null;
			if ( isset( $update_data['code_postal'] ) || isset( $update_data['ville_nom'] ) ) {
				$new_ville = $this->villes->find_or_create_from_cp_and_name(
					(string) ( $update_data['code_postal'] ?? $existing->code_postal ),
					(string) ( $update_data['ville_nom'] ?? $existing->ville_nom )
				);
				if ( $new_ville ) {
					$update_data['ville_id']         = (int) $new_ville->id;
					$update_data['departement_code'] = (string) $new_ville->departement_code;
				}
			}

			if ( isset( $update_data['type_libelle'] ) ) {
				$update_data['type_etablissement'] = Validator::normalize_type( (string) $update_data['type_libelle'] ) ?? (string) $existing->type_etablissement;
			}

			if ( $addr_changed && empty( $existing->coordonnees_verrouillees ) ) {
				$update_data['geocode_status'] = 'pending';
			}

			$this->creches->update( (int) $existing->id, $update_data );

			if ( $addr_changed && empty( $existing->coordonnees_verrouillees ) ) {
				Geocoder::instance()->geocode_creche( (int) $existing->id );
			}

			$updated = $this->creches->find_by_id( (int) $existing->id );
			if ( $updated && $updated->statut === 'en_ligne' && $old_path !== '' ) {
				$target_ville = $new_ville ?: $old_ville;
				$new_path     = $target_ville ? $this->creches->build_public_path( $updated, $target_ville ) : '';
				if ( $new_path !== '' && $new_path !== $old_path ) {
					$this->redirects->upsert_redirect( $old_path, $new_path, 301, 'creche', (int) $updated->id );
					$this->redirects->clear_for_live_path( $new_path );
				}
			}

			Directory_Cache::invalidate();
			$this->moderation->mark_reviewed( $id, 'approved', $admin_id, $note );

			return array( 'ok' => true, 'message' => sprintf( 'Modifications appliquées sur %s (%s).', $existing->code_c, implode( ', ', array_keys( $update_data ) ) ) );
		}

		// Demande de suppression.
		$existing = $this->creches->find_by_id( (int) $req->creche_id );
		if ( ! $existing ) {
			$this->moderation->mark_reviewed( $id, 'approved', $admin_id, $note );
			return array( 'ok' => true, 'message' => 'Fiche déjà supprimée ; demande clôturée.' );
		}

		$ville      = $this->villes->find_by_id( (int) $existing->ville_id );
		$old_path   = $ville ? $this->creches->build_public_path( $existing, $ville ) : '';
		$was_online = $existing->statut === 'en_ligne';
		$seo_action = (string) ( $options['seo_action'] ?? '301_ville' );

		$this->creches->delete( (int) $existing->id );

		if ( $was_online && $old_path !== '' && $ville ) {
			if ( $seo_action === '410' ) {
				$this->redirects->upsert_redirect( $old_path, null, 410, 'creche', (int) $existing->id );
			} else {
				$remaining = count( $this->creches->get_by_ville( (int) $ville->id, true ) );
				$dept      = Departments_Data::get_by_code( (string) $ville->departement_code );
				if ( $dept ) {
					$target = $remaining > 0
						? '/creche/' . $dept['slug'] . '/' . $ville->slug . '/'
						: '/creche/' . $dept['slug'] . '/';
					$this->redirects->upsert_redirect( $old_path, $target, 301, 'creche', (int) $existing->id );

					if ( $remaining === 0 ) {
						$this->redirects->upsert_redirect( '/creche/' . $dept['slug'] . '/' . $ville->slug . '/', '/creche/' . $dept['slug'] . '/', 301, 'ville', (int) $ville->id );
					}
				}
			}
		}

		Directory_Cache::invalidate();
		$this->moderation->mark_reviewed( $id, 'approved', $admin_id, $note );

		return array( 'ok' => true, 'message' => sprintf( 'Fiche %s supprimée avec redirection %s.', $existing->code_c, $seo_action === '410' ? '410' : '301' ) );
	}

	public function reject_request( int $id, int $admin_id, string $note = '' ): bool {
		$req = $this->moderation->find_by_id( $id );
		if ( ! $req || $req->status !== 'pending' ) {
			return false;
		}
		return $this->moderation->mark_reviewed( $id, 'rejected', $admin_id, sanitize_textarea_field( $note ) );
	}
}
