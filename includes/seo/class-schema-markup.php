<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Seo;

use CrecheAdoree\Directory\Frontend\Template_Loader;

defined( 'ABSPATH' ) || exit;

/**
 * Données structurées JSON-LD natives (ChildCare + BreadcrumbList).
 * Zéro avis/note fictif, zéro doublon avec Slim SEO sur les vues annuaire.
 */
final class Schema_Markup {

	private static ?self $instance = null;

	private function __construct() {}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		add_filter( 'slim_seo_schema_graph', array( $this, 'suppress_slim_seo_graph' ), 99 );
		add_action( 'wp_head', array( $this, 'render_json_ld' ), 2 );
	}

	/**
	 * Désactive le graphe Schema par défaut de Slim SEO sur les vues /creche/... pour éviter tout doublon.
	 *
	 * @param array<int, array<string, mixed>> $graph
	 * @return array<int, array<string, mixed>>
	 */
	public function suppress_slim_seo_graph( array $graph ): array {
		if ( Template_Loader::instance()->get_context() !== null ) {
			return array();
		}
		return $graph;
	}

	public function render_json_ld(): void {
		if ( is_404() ) {
			return;
		}
		$ctx = Template_Loader::instance()->get_context();
		if ( $ctx === null ) {
			return;
		}

		$graph = array();
		$crumb = $this->build_breadcrumb_entity( $ctx );
		if ( $crumb !== null ) {
			$graph[] = $crumb;
		}

		if ( $ctx['view'] === 'fiche' ) {
			$graph[] = $this->build_childcare_entity( $ctx );
		}

		if ( empty( $graph ) ) {
			return;
		}

		$payload = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);

		echo '<script type="application/ld+json">' . wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . '</script>' . "\n";
	}

	/**
	 * @param array<string, mixed> $ctx
	 * @return array<string, mixed>|null
	 */
	private function build_breadcrumb_entity( array $ctx ): ?array {
		$items = array(
			array(
				'name' => 'Accueil',
				'url'  => home_url( '/' ),
			),
		);

		$view = (string) ( $ctx['view'] ?? '' );

		if ( $view === 'search' ) {
			$items[] = array(
				'name' => 'Crèche',
				'url'  => home_url( '/creche/' ),
			);
		} elseif ( $view === 'departement' ) {
			$dept    = (array) $ctx['dept'];
			$items[] = array( 'name' => 'Crèche', 'url' => home_url( '/creche/' ) );
			$items[] = array( 'name' => $dept['nom'], 'url' => home_url( '/creche/' . $dept['slug'] . '/' ) );
		} elseif ( $view === 'ville' ) {
			$dept         = (array) $ctx['dept'];
			$ville        = $ctx['ville'];
			$parent_ville = $ctx['parent_ville'] ?? null;

			$items[] = array( 'name' => 'Crèche', 'url' => home_url( '/creche/' ) );
			$items[] = array( 'name' => $dept['nom'], 'url' => home_url( '/creche/' . $dept['slug'] . '/' ) );
			if ( $parent_ville && strcasecmp( (string) $parent_ville->nom, (string) $dept['nom'] ) !== 0 ) {
				$items[] = array(
					'name' => (string) $parent_ville->nom,
					'url'  => home_url( '/creche/' . $dept['slug'] . '/' . $parent_ville->slug . '/' ),
				);
			}
			$items[] = array(
				'name' => (string) $ville->nom,
				'url'  => home_url( '/creche/' . $dept['slug'] . '/' . $ville->slug . '/' ),
			);
		} elseif ( $view === 'fiche' ) {
			$dept         = (array) $ctx['dept'];
			$ville        = $ctx['ville'];
			$parent_ville = $ctx['parent_ville'] ?? null;
			$creche       = $ctx['creche'];

			$items[] = array( 'name' => 'Crèche', 'url' => home_url( '/creche/' ) );
			$items[] = array( 'name' => $dept['nom'], 'url' => home_url( '/creche/' . $dept['slug'] . '/' ) );
			if ( $parent_ville && strcasecmp( (string) $parent_ville->nom, (string) $dept['nom'] ) !== 0 ) {
				$items[] = array(
					'name' => (string) $parent_ville->nom,
					'url'  => home_url( '/creche/' . $dept['slug'] . '/' . $parent_ville->slug . '/' ),
				);
			}
			$items[] = array(
				'name' => (string) $ville->nom,
				'url'  => home_url( '/creche/' . $dept['slug'] . '/' . $ville->slug . '/' ),
			);
			$items[] = array(
				'name' => (string) $creche->nom,
				'url'  => (string) $ctx['canonical'],
			);
		}

		$list_items = array();
		foreach ( $items as $idx => $entry ) {
			$list_items[] = array(
				'@type'    => 'ListItem',
				'position' => $idx + 1,
				'name'     => $entry['name'],
				'item'     => $entry['url'],
			);
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => (string) $ctx['canonical'] . '#breadcrumb',
			'itemListElement' => $list_items,
		);
	}

	/**
	 * @param array<string, mixed> $ctx
	 * @return array<string, mixed>
	 */
	private function build_childcare_entity( array $ctx ): array {
		$creche    = $ctx['creche'];
		$canonical = (string) $ctx['canonical'];

		$entity = array(
			'@type'   => 'ChildCare',
			'@id'     => $canonical . '#childcare',
			'name'    => (string) $creche->nom,
			'url'     => $canonical,
			'address' => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => (string) $creche->adresse,
				'postalCode'      => (string) $creche->code_postal,
				'addressLocality' => (string) $creche->ville_nom,
				'addressCountry'  => 'FR',
			),
		);

		if ( $creche->latitude !== null && $creche->longitude !== null ) {
			$entity['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $creche->latitude,
				'longitude' => (float) $creche->longitude,
			);
		}

		if ( ! empty( $creche->horaires ) ) {
			$entity['openingHours'] = (string) $creche->horaires;
		}

		if ( ! empty( $creche->description ) ) {
			$plain = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $creche->description ) ) ?? '' );
			if ( $plain !== '' ) {
				$entity['description'] = mb_strlen( $plain ) > 500 ? mb_substr( $plain, 0, 497 ) . '...' : $plain;
			}
		}

		if ( ! empty( $creche->gestionnaire ) ) {
			$entity['parentOrganization'] = array(
				'@type' => 'Organization',
				'name'  => (string) $creche->gestionnaire,
			);
		}

		return $entity;
	}
}
