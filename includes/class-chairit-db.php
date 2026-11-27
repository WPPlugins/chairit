<?php
/**
 * Databasetabellen.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maakt en beheert de eigen databasetabellen van ChairIt.
 *
 * Verhoog VERSION bij elke schemawijziging; maybe_upgrade() voert dan dbDelta opnieuw uit.
 */
class Chairit_DB {

	const VERSION        = '20';
	const VERSION_OPTION = 'chairit_db_version';

	/**
	 * Volledige tabelnaam inclusief prefix.
	 *
	 * @param string $name Korte naam, bijv. 'staff'.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'chairit_' . $name;
	}

	/**
	 * Alle tabellen van de plugin.
	 *
	 * @return string[]
	 */
	public static function tables() {
		return array(
			self::table( 'locations' ),
			self::table( 'staff' ),
			self::table( 'staff_locations' ),
			self::table( 'opening_exceptions' ),
			self::table( 'service_categories' ),
			self::table( 'services' ),
			self::table( 'staff_services' ),
			self::table( 'schedules' ),
			self::table( 'staff_exceptions' ),
			self::table( 'appointments' ),
			self::table( 'clients' ),
			self::table( 'payments' ),
			self::table( 'sms_log' ),
			self::table( 'message_log' ),
			self::table( 'time_blocks' ),
			self::table( 'appointment_services' ),
			self::table( 'staff_breaks' ),
			self::table( 'gift_cards' ),
			self::table( 'gift_card_ledger' ),
			self::table( 'appointment_adjustments' ),
			self::table( 'discount_codes' ),
		);
	}

	/**
	 * Maakt de tabellen aan of werkt ze bij.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$locations       = self::table( 'locations' );
		$staff           = self::table( 'staff' );
		$staff_locations = self::table( 'staff_locations' );
		$exceptions      = self::table( 'opening_exceptions' );
		$categories      = self::table( 'service_categories' );
		$services        = self::table( 'services' );
		$staff_services  = self::table( 'staff_services' );
		$schedules       = self::table( 'schedules' );
		$staff_except    = self::table( 'staff_exceptions' );
		$appointments    = self::table( 'appointments' );
		$clients         = self::table( 'clients' );
		$payments        = self::table( 'payments' );
		$sms_log         = self::table( 'sms_log' );
		$message_log     = self::table( 'message_log' );
		$time_blocks     = self::table( 'time_blocks' );
		$appt_services   = self::table( 'appointment_services' );
		$staff_breaks    = self::table( 'staff_breaks' );
		$gift_cards      = self::table( 'gift_cards' );
		$gift_ledger     = self::table( 'gift_card_ledger' );
		$adjustments     = self::table( 'appointment_adjustments' );
		$discounts       = self::table( 'discount_codes' );

		dbDelta(
			array(
				"CREATE TABLE $locations (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(191) NOT NULL,
				address text NOT NULL,
				phone varchar(50) NOT NULL DEFAULT '',
				opening_hours text DEFAULT NULL,
				photo_id bigint(20) unsigned NOT NULL DEFAULT 0,
				active tinyint(1) NOT NULL DEFAULT 1,
				sort_order int(11) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY active (active)
			) $charset_collate;",
				"CREATE TABLE $staff (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(191) NOT NULL,
				description text NOT NULL,
				color varchar(7) NOT NULL DEFAULT '',
				photo_id bigint(20) unsigned NOT NULL DEFAULT 0,
				user_id bigint(20) unsigned DEFAULT NULL,
				active tinyint(1) NOT NULL DEFAULT 1,
				sort_order int(11) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY user_id (user_id),
				KEY active (active)
			) $charset_collate;",
				"CREATE TABLE $staff_locations (
				staff_id bigint(20) unsigned NOT NULL,
				location_id bigint(20) unsigned NOT NULL,
				PRIMARY KEY  (staff_id,location_id),
				KEY location_id (location_id)
			) $charset_collate;",
				"CREATE TABLE $exceptions (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				location_id bigint(20) unsigned NOT NULL,
				start_date date NOT NULL,
				end_date date NOT NULL,
				closed tinyint(1) NOT NULL DEFAULT 1,
				hours text NOT NULL,
				note varchar(191) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY location_dates (location_id,start_date,end_date)
			) $charset_collate;",
				"CREATE TABLE $categories (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(191) NOT NULL,
				description text NOT NULL,
				active tinyint(1) NOT NULL DEFAULT 1,
				sort_order int(11) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id)
			) $charset_collate;",
				"CREATE TABLE $services (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				category_id bigint(20) unsigned DEFAULT NULL,
				name varchar(191) NOT NULL,
				description text NOT NULL,
				audience varchar(20) NOT NULL DEFAULT 'all',
				duration smallint(5) unsigned NOT NULL DEFAULT 30,
				processing_start smallint(5) unsigned NOT NULL DEFAULT 0,
				processing_minutes smallint(5) unsigned NOT NULL DEFAULT 0,
				price decimal(10,2) DEFAULT NULL,
				price_type varchar(20) NOT NULL DEFAULT 'fixed',
				active tinyint(1) NOT NULL DEFAULT 1,
				sort_order int(11) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY category_id (category_id),
				KEY audience (audience)
			) $charset_collate;",
				"CREATE TABLE $staff_services (
				staff_id bigint(20) unsigned NOT NULL,
				service_id bigint(20) unsigned NOT NULL,
				PRIMARY KEY  (staff_id,service_id),
				KEY service_id (service_id)
			) $charset_collate;",
				"CREATE TABLE $schedules (
				staff_id bigint(20) unsigned NOT NULL,
				location_id bigint(20) unsigned NOT NULL,
				weekly text NOT NULL,
				break_start varchar(5) NOT NULL DEFAULT '',
				break_minutes smallint(5) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (staff_id,location_id),
				KEY location_id (location_id)
			) $charset_collate;",
				"CREATE TABLE $staff_except (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				staff_id bigint(20) unsigned NOT NULL,
				start_date date NOT NULL,
				end_date date NOT NULL,
				closed tinyint(1) NOT NULL DEFAULT 1,
				hours text NOT NULL,
				note varchar(191) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY staff_dates (staff_id,start_date,end_date)
			) $charset_collate;",
				"CREATE TABLE $appointments (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				location_id bigint(20) unsigned NOT NULL,
				staff_id bigint(20) unsigned NOT NULL,
				service_id bigint(20) unsigned NOT NULL,
				client_id bigint(20) unsigned DEFAULT NULL,
				start_at datetime NOT NULL,
				end_at datetime NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'confirmed',
				customer_name varchar(191) NOT NULL,
				customer_email varchar(191) NOT NULL,
				customer_phone varchar(50) NOT NULL DEFAULT '',
				notes text NOT NULL,
				service_name varchar(191) NOT NULL,
				price decimal(10,2) DEFAULT NULL,
				price_type varchar(20) NOT NULL DEFAULT 'fixed',
				processing varchar(191) NOT NULL DEFAULT '',
				token char(32) NOT NULL,
				reminder_sent_at datetime DEFAULT NULL,
				review_sent_at datetime DEFAULT NULL,
				sms_optin tinyint(1) NOT NULL DEFAULT 1,
				source varchar(20) NOT NULL DEFAULT 'online',
				created_by bigint(20) unsigned DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY staff_start (staff_id,start_at),
				KEY location_start (location_id,start_at),
				KEY status (status),
				KEY token (token),
				KEY client_id (client_id)
			) $charset_collate;",
				"CREATE TABLE $clients (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				email varchar(191) NOT NULL,
				name varchar(191) NOT NULL,
				phone varchar(50) NOT NULL DEFAULT '',
				notes text NOT NULL,
				newsletter tinyint(1) NOT NULL DEFAULT 0,
				newsletter_at datetime DEFAULT NULL,
				birthday char(5) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY email (email),
				KEY newsletter (newsletter)
			) $charset_collate;",
				// Online betalingen (Pro): één rij per betaling bij een betaalprovider, voor een afspraak of een cadeaubon.
				"CREATE TABLE $payments (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				appointment_id bigint(20) unsigned NOT NULL,
				gift_card_id bigint(20) unsigned NOT NULL DEFAULT 0,
				provider varchar(20) NOT NULL,
				provider_id varchar(191) NOT NULL DEFAULT '',
				mode varchar(10) NOT NULL DEFAULT 'live',
				amount decimal(10,2) NOT NULL,
				currency char(3) NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'open',
				method varchar(40) NOT NULL DEFAULT '',
				checkout_url text NOT NULL,
				next_status varchar(20) NOT NULL DEFAULT 'confirmed',
				refunded_amount decimal(10,2) NOT NULL DEFAULT 0,
				refund_error text NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY appointment_id (appointment_id),
				KEY gift_card_id (gift_card_id),
				KEY provider_id (provider_id),
				KEY status (status)
			) $charset_collate;",
				// Sms-berichten (Pro): één rij per afspraak en trigger, zodat niemand een sms twee keer krijgt.
				"CREATE TABLE $sms_log (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				appointment_id bigint(20) unsigned NOT NULL DEFAULT 0,
				trigger_id varchar(40) NOT NULL,
				phone varchar(32) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'sending',
				parts tinyint(3) unsigned NOT NULL DEFAULT 0,
				error text NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY appointment_trigger (appointment_id,trigger_id),
				KEY created_at (created_at)
			) $charset_collate;",
				// Berichtencentrum (Pro): één rij per verstuurd bericht en kanaal. De unieke sleutel (met het begin van
				// de afspraak) zorgt dat niemand hetzelfde bericht twee keer krijgt, ook niet na een verplaatsing.
				"CREATE TABLE $message_log (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				appointment_id bigint(20) unsigned NOT NULL DEFAULT 0,
				client_id bigint(20) unsigned NOT NULL DEFAULT 0,
				message_id varchar(40) NOT NULL,
				channel varchar(10) NOT NULL,
				start_at datetime DEFAULT NULL,
				recipient varchar(191) NOT NULL DEFAULT '',
				subject varchar(255) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'sending',
				parts tinyint(3) unsigned NOT NULL DEFAULT 0,
				error text NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY once (appointment_id,message_id,channel,start_at),
				KEY client_message (client_id,message_id),
				KEY created_at (created_at)
			) $charset_collate;",
				// Geblokkeerde tijd in de agenda (pauze, overleg); staff_id 0 = iedereen op de vestiging.
				"CREATE TABLE $time_blocks (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				location_id bigint(20) unsigned NOT NULL,
				staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
				start_at datetime NOT NULL,
				end_at datetime NOT NULL,
				title varchar(191) NOT NULL DEFAULT '',
				created_by bigint(20) unsigned DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY staff_start (staff_id,start_at),
				KEY location_start (location_id,start_at)
			) $charset_collate;",
				// Behandelingen van een afspraak (één of meer, achter elkaar bij dezelfde behandelaar).
				"CREATE TABLE $appt_services (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				appointment_id bigint(20) unsigned NOT NULL,
				service_id bigint(20) unsigned NOT NULL,
				service_name varchar(191) NOT NULL,
				duration smallint(5) unsigned NOT NULL DEFAULT 0,
				price decimal(10,2) DEFAULT NULL,
				price_type varchar(20) NOT NULL DEFAULT 'fixed',
				sort_order tinyint(3) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY appointment_id (appointment_id),
				KEY service_id (service_id)
			) $charset_collate;",
				// Pauze op één dag verschoven of overgeslagen in de agenda (start_time leeg = geen pauze die dag).
				"CREATE TABLE $staff_breaks (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				staff_id bigint(20) unsigned NOT NULL,
				location_id bigint(20) unsigned NOT NULL,
				date date NOT NULL,
				start_time varchar(5) NOT NULL DEFAULT '',
				end_time varchar(5) NOT NULL DEFAULT '',
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY staff_day (staff_id,location_id,date),
				KEY date (date)
			) $charset_collate;",
				// Cadeaubonnen (Pro): code zonder streepjes, saldo en vervaldatum (NULL = onbeperkt geldig).
				"CREATE TABLE $gift_cards (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				code varchar(20) NOT NULL,
				token char(32) NOT NULL,
				amount decimal(10,2) NOT NULL,
				balance decimal(10,2) NOT NULL DEFAULT 0,
				currency char(3) NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'active',
				source varchar(10) NOT NULL DEFAULT 'salon',
				expires_at date DEFAULT NULL,
				buyer_name varchar(191) NOT NULL DEFAULT '',
				buyer_email varchar(191) NOT NULL DEFAULT '',
				recipient_name varchar(191) NOT NULL DEFAULT '',
				recipient_email varchar(191) NOT NULL DEFAULT '',
				message text NOT NULL,
				deliver_to varchar(10) NOT NULL DEFAULT 'recipient',
				sent_at datetime DEFAULT NULL,
				created_by bigint(20) unsigned DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY code (code),
				KEY token (token),
				KEY status (status),
				KEY buyer_email (buyer_email),
				KEY recipient_email (recipient_email)
			) $charset_collate;",
				// Mutaties van een cadeaubon: uitgifte, inwisselen, teruggeven, intrekken (amount = verandering van het saldo).
				"CREATE TABLE $gift_ledger (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				gift_card_id bigint(20) unsigned NOT NULL,
				appointment_id bigint(20) unsigned NOT NULL DEFAULT 0,
				type varchar(20) NOT NULL,
				amount decimal(10,2) NOT NULL,
				balance decimal(10,2) NOT NULL,
				note varchar(191) NOT NULL DEFAULT '',
				created_by bigint(20) unsigned DEFAULT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY gift_card_id (gift_card_id),
				KEY appointment_id (appointment_id)
			) $charset_collate;",
				// Verrekeningen bij een afspraak (Pro): een cadeaubon, straks ook een kortingscode. Te betalen = prijs − verrekeningen.
				"CREATE TABLE $adjustments (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				appointment_id bigint(20) unsigned NOT NULL,
				type varchar(20) NOT NULL,
				reference_id bigint(20) unsigned NOT NULL DEFAULT 0,
				code varchar(40) NOT NULL DEFAULT '',
				amount decimal(10,2) NOT NULL,
				restored_at datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY appointment_id (appointment_id),
				KEY reference (type,reference_id)
			) $charset_collate;",
				// Kortingscodes (Pro): door de salon (ZOMER10) of persoonlijk per klant vanuit een bericht (client_id, source).
				// code_key = de code in hoofdletters zonder spaties en streepjes; gebruik = verrekeningen van type discount.
				"CREATE TABLE $discounts (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				code varchar(40) NOT NULL,
				code_key varchar(40) NOT NULL,
				description varchar(191) NOT NULL DEFAULT '',
				type varchar(10) NOT NULL DEFAULT 'percent',
				value decimal(10,2) NOT NULL,
				starts_at date DEFAULT NULL,
				ends_at date DEFAULT NULL,
				max_uses int(10) unsigned NOT NULL DEFAULT 0,
				max_per_client int(10) unsigned NOT NULL DEFAULT 1,
				new_clients_only tinyint(1) NOT NULL DEFAULT 0,
				min_amount decimal(10,2) NOT NULL DEFAULT 0,
				service_ids text NOT NULL,
				category_ids text NOT NULL,
				client_id bigint(20) unsigned NOT NULL DEFAULT 0,
				source varchar(40) NOT NULL DEFAULT '',
				active tinyint(1) NOT NULL DEFAULT 1,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY code_key (code_key),
				KEY client_id (client_id),
				KEY source (source)
			) $charset_collate;",
			)
		);

		// Bestaande afspraken (van voor het klantenbestand) aan klanten koppelen.
		if ( class_exists( 'Chairit_Clients' ) ) {
			( new Chairit_Clients() )->link_orphans();
		}

		update_option( self::VERSION_OPTION, self::VERSION );
	}

	/**
	 * Werkt de tabellen bij als het schema is veranderd (bijv. na een plugin-update).
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::VERSION_OPTION ) !== self::VERSION ) {
			self::install();
		}
	}

	/**
	 * Verwijdert alle tabellen (alleen bij het verwijderen van de plugin).
	 */
	public static function drop_tables() {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Eigen tabellen opruimen bij verwijderen.
		}
		delete_option( self::VERSION_OPTION );
	}
}
