<?php
/**
 * Automatic CMS Locale Dictionary (PL / EN / DE) for FlexExt Event Tickets.
 * Automatically follows WordPress configured language (get_user_locale / determine_locale / get_locale / Polylang / WPML).
 *
 * @package FlexExt_Event_Tickets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Flexevtl_I18n' ) ) {
	class Flexevtl_I18n {

		/**
		 * Detect active 2-letter language code ('pl', 'de', 'en') from CMS configuration.
		 *
		 * @return string
		 */
		public static function lang() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['flexevtl_lang'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$q = strtolower( substr( sanitize_key( wp_unslash( $_GET['flexevtl_lang'] ) ), 0, 2 ) );
				if ( in_array( $q, array( 'pl', 'en', 'de' ), true ) ) {
					return $q;
				}
			}
			if ( function_exists( 'pll_current_language' ) ) {
				$pll = strtolower( (string) pll_current_language( 'slug' ) );
				if ( in_array( $pll, array( 'pl', 'en', 'de' ), true ) ) {
					return $pll;
				}
			}
			if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
				$icl = strtolower( substr( (string) ICL_LANGUAGE_CODE, 0, 2 ) );
				if ( in_array( $icl, array( 'pl', 'en', 'de' ), true ) ) {
					return $icl;
				}
			}
			$locale = '';
			if ( is_admin() && ! wp_doing_ajax() && function_exists( 'get_user_locale' ) ) {
				$locale = (string) get_user_locale();
			} elseif ( function_exists( 'determine_locale' ) ) {
				$locale = (string) determine_locale();
			} elseif ( function_exists( 'get_locale' ) ) {
				$locale = (string) get_locale();
			}
			$short = strtolower( substr( $locale, 0, 2 ) );
			if ( in_array( $short, array( 'pl', 'de' ), true ) ) {
				return $short;
			}
			return 'en';
		}

		/**
		 * Translate a key according to active CMS language.
		 *
		 * @param string $key Dictionary key.
		 * @return string
		 */
		public static function t( $key ) {
			$lang = self::lang();
			$dict = self::dictionary();
			if ( isset( $dict[ $lang ][ $key ] ) ) {
				return $dict[ $lang ][ $key ];
			}
			if ( isset( $dict['en'][ $key ] ) ) {
				return $dict['en'][ $key ];
			}
			return $key;
		}

		/**
		 * Return PDF label bundle in active CMS language.
		 *
		 * @param string $force_lang Optional 2-letter code.
		 * @return array<string,string>
		 */
		public static function pdf_labels( $force_lang = '' ) {
			$lang = in_array( $force_lang, array( 'pl', 'en', 'de' ), true ) ? $force_lang : self::lang();
			$dict = self::dictionary();
			$src  = isset( $dict[ $lang ] ) ? $dict[ $lang ] : $dict['en'];
			$keys = array(
				'pdf_official_pass',
				'pdf_date_time',
				'pdf_venue',
				'pdf_attendee',
				'pdf_tier_seat',
				'pdf_status_confirmed',
				'pdf_status_used',
				'pdf_scan_gate',
				'pdf_cut_line',
				'pdf_security_line',
				'pdf_free_pass',
			);
			$out  = array();
			foreach ( $keys as $k ) {
				$out[ $k ] = isset( $src[ $k ] ) ? $src[ $k ] : $dict['en'][ $k ];
			}
			return $out;
		}

		/**
		 * Complete multilingual dictionary for FlexExt Event Tickets.
		 *
		 * @return array<string,array<string,string>>
		 */
		public static function dictionary() {
			static $d = null;
			if ( null !== $d ) {
				return $d;
			}
			$d = array(
				'pl' => array(
					'pdf_official_pass'    => 'OFICJALNY BILET WSTĘPU',
					'pdf_date_time'        => 'DATA I GODZINA',
					'pdf_venue'            => 'MIEJSCE WYDARZENIA',
					'pdf_attendee'         => 'UCZESTNIK',
					'pdf_tier_seat'        => 'RODZAJ WEJŚCIÓWKI',
					'pdf_status_confirmed' => 'POTWIERDZONY BILET',
					'pdf_status_used'      => 'WYKORZYSTANY NA BRAMCE',
					'pdf_scan_gate'        => 'Zeskanuj kod QR przy wejściu',
					'pdf_cut_line'         => 'Linia cięcia / zgięcia (format 1/3 A4 • 210x99 mm DL)',
					'pdf_security_line'    => 'Podpis kryptograficzny HMAC-SHA256 • Bilet 1/3 A4',
					'pdf_free_pass'        => 'WSTĘP BEZPŁATNY (RSVP)',

					'admin_title'          => 'FlexExt Event Tickets, PDF 1/3 A4 & Skaner QR',
					'admin_sub'            => 'Zarządzaj bezpłatnymi wydarzeniami RSVP, generuj bilety PDF 1/3 A4 i odprawiaj uczestników mobilnym skanerem kodów QR na bramce.',
					'events_list'          => '1. Twoje Wydarzenia RSVP',
					'editor_new'           => '2. Dodaj nowe wydarzenie RSVP',
					'editor_edit'          => '2. Edycja wybranego wydarzenia #',
					'lbl_title'            => 'Pełna nazwa wydarzenia (automatyczne 2 linie na PDF 1/3 A4)',
					'lbl_date'             => 'Data i godzina rozpoczęcia',
					'lbl_venue'            => 'Miejsce / obiekt',
					'lbl_organizer'        => 'Organizator',
					'lbl_capacity'         => 'Limit miejsc',
					'lbl_pin'              => 'Kod PIN bramki skanera (4–8 znaków)',
					'lbl_timezone'         => 'Strefa czasowa',
					'lbl_color'            => 'Kolor nagłówka biletu PDF',
					'fe_scanner_link'      => 'Podstrona Skanera QR Bramki',
					'ph_title'             => 'np. Konferencja Technologiczna 2026',
					'ph_venue'             => 'Centrum Konferencyjne / Sala A',
					'ph_note'              => 'Prosimy o przygotowanie kodu QR na ekranie smartfona lub wydruku 1/3 A4.',
					'lbl_note'             => 'Instrukcja dla uczestnika na dole biletu PDF 1/3 A4',
					'btn_save'             => 'Zapisz wydarzenie',
					'btn_edit'             => 'Edytuj',
					'btn_delete'           => 'Usuń',
					'roster_title'         => '3. Wydane Bilety i Odprawa na Bramce',
					'btn_csv'              => 'Eksportuj listę CSV',
					'btn_checkin'          => 'Odpraw',
					'btn_reset'            => 'Cofnij skan',

					'fe_seats_left'        => 'Wolne miejsca:',
					'fe_sold_out'          => 'Brak wolnych miejsc',
					'fe_name'              => 'Imię i nazwisko uczestnika',
					'fe_email'             => 'Adres e-mail (wysyłka biletu PDF 1/3 A4)',
					'fe_submit'            => 'Pobierz bezpłatny bilet QR (PDF 1/3 A4)',
					'fe_dl_pdf'            => 'Pobierz Bilet PDF (1/3 A4)',
					'fe_dl_ics'            => 'Dodaj do kalendarza (.ics)',
					'scan_pin'             => 'Kod PIN bramki wejściowej',
					'scan_start'           => 'Uruchom Skaner Aparatu',
					'scan_stop'            => 'Zatrzymaj Aparat',
					'scan_manual'          => 'Ręczna weryfikacja kodu biletu',
					'scan_verify'          => 'Zweryfikuj i Odpraw',
					'fe_back_site'         => '← Powrót na stronę',
					'scan_mobile_title'    => 'Skaner Bramkowy QR',
					'scan_photo'           => 'Skanuj ze zdjęcia',
					'scan_event_filter'    => 'Filtr wydarzenia',
					'scan_all_events'      => 'Wszystkie aktywne wydarzenia',

					'js_generating'        => 'Generowanie podpisanego biletu QR...',
					'js_unable_issue'      => 'Nie udało się wygenerować biletu.',
					'js_confirmed_badge'   => 'POTWIERDZONY E-BILET',
					'js_ticket_code'       => 'Kod biletu:',
					'js_tier'              => 'Pula:',
					'js_network_error'     => 'Błąd sieci podczas generowania biletu.',
					'js_pin_req_hdr'       => 'WYMAGANY KOD PIN',
					'js_pin_req_msg'       => 'Wpisz kod PIN bramki przed rozpoczęciem skanowania.',
					'js_valid_hdr'         => 'BILET WAŻNY — WPUŚĆ UCZESTNIKA',
					'js_used_hdr'          => 'STOP — BILET JUŻ ZESKANOWANY',
					'js_invalid_hdr'       => 'NIEPRAWIDŁOWY BILET',
					'js_invalid_msg'       => 'Bilet jest nieprawidłowy lub został już użyty.',
					'js_scan_net_hdr'      => 'BŁĄD SIECI',
					'js_scan_net_msg'      => 'Nie można połączyć się z serwerem weryfikacji.',
					'js_cam_unavail_hdr'   => 'APARAT NIEDOSTĘPNY',
					'js_cam_unavail_msg'   => 'Użyj przycisku Skanuj ze zdjęcia lub wpisz kod biletu ręcznie.',
					'js_cam_denied_hdr'    => 'BRAK DOSTĘPU DO APARATU',
					'js_cam_denied_msg'    => 'Zezwól na dostęp do aparatu w przeglądarce lub użyj skanowania ze zdjęcia / ręcznego.',
					'js_no_qr_hdr'         => 'NIE WYKRYTO KODU QR',
					'js_no_qr_msg'         => 'Nie udało się odczytać kodu QR ze zdjęcia. Zbliż aparat lub wpisz kod ręcznie.',
				),
				'en' => array(
					'pdf_official_pass'    => 'OFFICIAL EVENT ADMISSION PASS',
					'pdf_date_time'        => 'EVENT DATE & TIME',
					'pdf_venue'            => 'VENUE & LOCATION',
					'pdf_attendee'         => 'ATTENDEE',
					'pdf_tier_seat'        => 'ADMISSION TIER',
					'pdf_status_confirmed' => 'CONFIRMED PASS',
					'pdf_status_used'      => 'CHECKED IN AT GATE',
					'pdf_scan_gate'        => 'Scan QR code at entrance gate',
					'pdf_cut_line'         => 'Cut / fold line (1/3 A4 portrait • 210x99 mm DL slip)',
					'pdf_security_line'    => 'HMAC-SHA256 Cryptographic Signature • 1/3 A4 Pass',
					'pdf_free_pass'        => 'FREE ADMISSION (RSVP)',

					'admin_title'          => 'FlexExt Event Tickets, 1/3 A4 PDF Pass & QR Scanner',
					'admin_sub'            => 'Manage general-admission RSVP events, generate 1/3 A4 portrait PDF passes, and check in guests with the mobile QR gate scanner.',
					'events_list'          => '1. Your RSVP Events',
					'editor_new'           => '2. Create New RSVP Event',
					'editor_edit'          => '2. Editing Event #',
					'lbl_title'            => 'Full Event Title (auto-wrapped across 2 lines on 1/3 A4 PDF)',
					'lbl_date'             => 'Event Date & Time',
					'lbl_venue'            => 'Venue / Location',
					'lbl_organizer'        => 'Organizer Name',
					'lbl_capacity'         => 'Seat Capacity',
					'lbl_pin'              => 'Gate Scanner PIN (4–8 chars)',
					'lbl_timezone'         => 'Timezone',
					'lbl_color'            => 'PDF Header Accent Color',
					'fe_scanner_link'      => 'Staff Gate QR Scanner',
					'ph_title'             => 'e.g. International Web & AI Summit 2026 — Amsterdam',
					'ph_venue'             => 'RAI Amsterdam Convention Centre',
					'ph_note'              => 'Entrance Hall 4. Please present your QR code on your smartphone screen or printed 1/3 A4 pass.',
					'lbl_note'             => 'Custom Attendee Instructions on 1/3 A4 PDF Pass',
					'btn_save'             => 'Save Event',
					'btn_edit'             => 'Edit',
					'btn_delete'           => 'Delete',
					'roster_title'         => '3. Issued Passes & Gate Check-in Log',
					'btn_csv'              => 'Export CSV Roster',
					'btn_checkin'          => 'Check In',
					'btn_reset'            => 'Reset Scan',

					'fe_seats_left'        => 'Seats remaining:',
					'fe_sold_out'          => 'Sold Out',
					'fe_name'              => 'Attendee Full Name',
					'fe_email'             => 'Email Address (for 1/3 A4 PDF Pass)',
					'fe_submit'            => 'Get Instant QR Pass (1/3 A4 PDF)',
					'fe_dl_pdf'            => 'Download Ticket PDF (1/3 A4)',
					'fe_dl_ics'            => 'Add to Calendar (.ics)',
					'scan_pin'             => 'Entrance Gate PIN',
					'scan_start'           => 'Start Camera Scanner',
					'scan_stop'            => 'Stop Camera',
					'scan_manual'          => 'Manual Ticket Code Lookup',
					'scan_verify'          => 'Verify & Check In',
					'fe_back_site'         => '← Back to Website',
					'scan_mobile_title'    => 'QR Gate Scanner',
					'scan_photo'           => 'Photo Scan',
					'scan_event_filter'    => 'Event Filter',
					'scan_all_events'      => 'All Active Events',

					'js_generating'        => 'Generating cryptographic QR ticket pass...',
					'js_unable_issue'      => 'Unable to issue ticket.',
					'js_confirmed_badge'   => 'CONFIRMED E-TICKET',
					'js_ticket_code'       => 'Ticket Code:',
					'js_tier'              => 'Tier:',
					'js_network_error'     => 'Network error while issuing ticket.',
					'js_pin_req_hdr'       => 'PIN REQUIRED',
					'js_pin_req_msg'       => 'Enter the Gate Scanner PIN before scanning tickets.',
					'js_valid_hdr'         => 'VALID PASS — ADMIT ATTENDEE',
					'js_used_hdr'          => 'STOP — ALREADY SCANNED',
					'js_invalid_hdr'       => 'INVALID TICKET',
					'js_invalid_msg'       => 'Invalid or already scanned ticket.',
					'js_scan_net_hdr'      => 'NETWORK ERROR',
					'js_scan_net_msg'      => 'Unable to reach check-in endpoint.',
					'js_cam_unavail_hdr'   => 'CAMERA API UNAVAILABLE',
					'js_cam_unavail_msg'   => 'Use the Photo Scan button or enter the ticket code manually below.',
					'js_cam_denied_hdr'    => 'CAMERA PERMISSION DENIED',
					'js_cam_denied_msg'    => 'Allow camera access in your browser or use Photo / Manual Check-in below.',
					'js_no_qr_hdr'         => 'NO QR DETECTED',
					'js_no_qr_msg'         => 'Could not read a QR code from that photo. Move closer or type the ticket code.',
				),
				'de' => array(
					'pdf_official_pass'    => 'OFFIZIELLES EINTRITTSTICKET',
					'pdf_date_time'        => 'DATUM & UHRZEIT',
					'pdf_venue'            => 'VERANSTALTUNGSORT',
					'pdf_attendee'         => 'TEILNEHMER',
					'pdf_tier_seat'        => 'TICKETKATEGORIE',
					'pdf_status_confirmed' => 'BESTÄTIGTES TICKET',
					'pdf_status_used'      => 'EINGECHECKT AM EINLASS',
					'pdf_scan_gate'        => 'QR-Code am Einlass scannen',
					'pdf_cut_line'         => 'Schnitt-/Faltlinie (1/3 A4 Hochformat • 210x99 mm DL)',
					'pdf_security_line'    => 'Kryptografische HMAC-SHA256-Signatur • 1/3 A4 Ticket',
					'pdf_free_pass'        => 'KOSTENLOSER EINTRITT (RSVP)',

					'admin_title'          => 'FlexExt Event Tickets, 1/3 A4 PDF & QR-Scanner',
					'admin_sub'            => 'Verwalten Sie kostenlose RSVP-Veranstaltungen, erstellen Sie 1/3 A4 PDF-Tickets und prüfen Sie Gäste mit dem mobilen QR-Einlassscanner.',
					'events_list'          => '1. Ihre RSVP-Veranstaltungen',
					'editor_new'           => '2. Neue RSVP-Veranstaltung erstellen',
					'editor_edit'          => '2. Veranstaltung bearbeiten #',
					'lbl_title'            => 'Vollständiger Veranstaltungstitel (2-zeiliger Umbruch im PDF)',
					'lbl_date'             => 'Datum & Uhrzeit',
					'lbl_venue'            => 'Veranstaltungsort',
					'lbl_organizer'        => 'Veranstalter',
					'lbl_capacity'         => 'Kapazität',
					'lbl_pin'              => 'Einlass-Scanner-PIN (4–8 Zeichen)',
					'lbl_timezone'         => 'Zeitzone',
					'lbl_color'            => 'PDF-Kopfzeilenfarbe',
					'fe_scanner_link'      => 'QR-Einlassscanner öffnen',
					'ph_title'             => 'z. B. Web & AI Konferenz 2026 — Berlin',
					'ph_venue'             => 'Kongresszentrum Halle A',
					'ph_note'              => 'Bitte halten Sie Ihren QR-Code auf dem Smartphone oder ausgedruckt (1/3 A4) bereit.',
					'lbl_note'             => 'Hinweistext auf dem 1/3 A4 PDF-Ticket',
					'btn_save'             => 'Veranstaltung speichern',
					'btn_edit'             => 'Bearbeiten',
					'btn_delete'           => 'Löschen',
					'roster_title'         => '3. Ausgestellte Tickets & Einlassprotokoll',
					'btn_csv'              => 'CSV-Liste exportieren',
					'btn_checkin'          => 'Einchecken',
					'btn_reset'            => 'Scan zurücksetzen',

					'fe_seats_left'        => 'Freie Plätze:',
					'fe_sold_out'          => 'Ausgebucht',
					'fe_name'              => 'Vor- und Nachname',
					'fe_email'             => 'E-Mail-Adresse (für 1/3 A4 PDF-Ticket)',
					'fe_submit'            => 'Kostenloses QR-Ticket erstellen (1/3 A4 PDF)',
					'fe_dl_pdf'            => 'PDF-Ticket herunterladen (1/3 A4)',
					'fe_dl_ics'            => 'Zum Kalender hinzufügen (.ics)',
					'scan_pin'             => 'Einlass-PIN',
					'scan_start'           => 'Kamera-Scanner starten',
					'scan_stop'            => 'Kamera stoppen',
					'scan_manual'          => 'Manuelle Ticketcode-Prüfung',
					'scan_verify'          => 'Prüfen & Einchecken',
					'fe_back_site'         => '← Zurück zur Website',
					'scan_mobile_title'    => 'QR-Einlassscanner',
					'scan_photo'           => 'Foto-Scan',
					'scan_event_filter'    => 'Veranstaltung',
					'scan_all_events'      => 'Alle aktiven Veranstaltungen',

					'js_generating'        => 'Kryptografisches QR-Ticket wird erstellt...',
					'js_unable_issue'      => 'Ticket konnte nicht erstellt werden.',
					'js_confirmed_badge'   => 'BESTÄTIGTES E-TICKET',
					'js_ticket_code'       => 'Ticketcode:',
					'js_tier'              => 'Kategorie:',
					'js_network_error'     => 'Netzwerkfehler beim Erstellen des Tickets.',
					'js_pin_req_hdr'       => 'PIN ERFORDERLICH',
					'js_pin_req_msg'       => 'Bitte geben Sie die Einlass-PIN ein, bevor Sie Tickets scannen.',
					'js_valid_hdr'         => 'GÜLTIGES TICKET — EINLASS GEWÄHREN',
					'js_used_hdr'          => 'STOPP — BEREITS GESCANNT',
					'js_invalid_hdr'       => 'UNGÜLTIGES TICKET',
					'js_invalid_msg'       => 'Ungültiges oder bereits gescanntes Ticket.',
					'js_scan_net_hdr'      => 'NETZWERKFEHLER',
					'js_scan_net_msg'      => 'Check-in-Server nicht erreichbar.',
					'js_cam_unavail_hdr'   => 'KAMERA NICHT VERFÜGBAR',
					'js_cam_unavail_msg'   => 'Nutzen Sie den Foto-Scan oder geben Sie den Ticketcode manuell ein.',
					'js_cam_denied_hdr'    => 'KAMERAZUGRIFF VERWEIGERT',
					'js_cam_denied_msg'    => 'Erlauben Sie den Kamerazugriff im Browser oder nutzen Sie den Foto-/Manuellen Check-in.',
					'js_no_qr_hdr'         => 'KEIN QR-CODE ERKANNT',
					'js_no_qr_msg'         => 'Auf diesem Foto wurde kein QR-Code erkannt. Näher herangehen oder Code manuell eingeben.',
				),
			);
			return $d;
		}
	}
}
