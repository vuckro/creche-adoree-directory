<?php

declare(strict_types=1);

use CrecheAdoree\Directory\Frontend\Template_Loader;

defined( 'ABSPATH' ) || exit;

$cad_context = Template_Loader::instance()->get_context();
if ( $cad_context === null ) {
	status_header( 404 );
	include get_404_template();
	return;
}

$cad_view_map = array(
	'search'      => CAD_PLUGIN_DIR . 'templates/page-search.php',
	'departement' => CAD_PLUGIN_DIR . 'templates/page-departement.php',
	'ville'       => CAD_PLUGIN_DIR . 'templates/page-ville.php',
	'fiche'       => CAD_PLUGIN_DIR . 'templates/page-fiche.php',
	'mod_add'     => CAD_PLUGIN_DIR . 'templates/page-moderation-form.php',
	'mod_edit'    => CAD_PLUGIN_DIR . 'templates/page-moderation-form.php',
	'mod_delete'  => CAD_PLUGIN_DIR . 'templates/page-moderation-form.php',
);

$cad_view_file = $cad_view_map[ $cad_context['view'] ] ?? '';
$cad_main_html = '';

if ( $cad_view_file && is_readable( $cad_view_file ) ) {
	ob_start();
	include $cad_view_file;
	$cad_main_html = (string) ob_get_clean();
}

// Charge l'enveloppe Etch V8 (template "page") avant wp_head() afin que tous les styles Etch soient injectés dans <head>.
$cad_shell_html = '';
$cad_templates  = get_posts(
	array(
		'post_type'   => 'wp_template',
		'name'        => 'page',
		'post_status' => 'publish',
		'numberposts' => 1,
	)
);

if ( ! empty( $cad_templates ) ) {
	$placeholder  = '__CAD_MAIN_CONTENT_PLACEHOLDER__';
	$raw_template = (string) $cad_templates[0]->post_content;
	$patched      = (string) preg_replace(
		'/<!--\s*wp:post-content\b[^>]*\/-->/',
		'<!-- wp:html -->' . $placeholder . '<!-- /wp:html -->',
		$raw_template,
		1
	);
	$rendered       = do_blocks( $patched );
	$cad_shell_html = str_replace( $placeholder, $cad_main_html, $rendered );
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'cad-directory-page' ); ?>>
<?php wp_body_open(); ?>
<?php
if ( $cad_shell_html !== '' ) {
	echo $cad_shell_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
} else {
	echo '<div class="ca-mod ca-v6 ca-v7 ca-v8"><main id="main-content">' . $cad_main_html . '</main></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
wp_footer();
?>
</body>
</html>
