<?php
/**
 * Weergave van de instellingenpagina.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap chairit-admin">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

	<?php
	// Alleen pagina's onder Instellingen tonen meldingen vanzelf; een eigen hoofdmenu moet dat zelf doen.
	settings_errors();
	?>

	<form method="post" action="options.php">
		<?php
		settings_fields( 'chairit_settings_group' );
		// Alle secties in één formulier (opslaan blijft gelijk); de tabbladen tonen er telkens een deel van.
		$this->render_settings_tabs();
		submit_button();
		?>
	</form>
</div>
