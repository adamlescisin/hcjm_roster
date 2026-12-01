<?php
/**
 * iCal / WebCal feed generator for HCJM matches.
 *
 * Endpoints (query-string based, no pretty permalinks needed):
 *   ?hcjm_ical=team&id={team_id}[&season={season}]   – all matches for a team
 *   ?hcjm_ical=match&id={match_id}                   – single match
 *
 * WebCal links: replace https:// with webcal:// — calendar apps subscribe and
 * poll automatically.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class HCJM_ICal {

	private const PRODID   = '-//HC Junior Mělník//HCJM Roster ' . HCJM_VERSION . '//CS';
	private const DURATION = 7200; // 2 hours in seconds (default match duration)

	public static function init(): void {
		add_filter( 'query_vars',       [ __CLASS__, 'register_vars' ] );
		add_action( 'template_redirect',[ __CLASS__, 'maybe_serve'   ] );
	}

	// -------------------------------------------------------------------------
	// WordPress plumbing
	// -------------------------------------------------------------------------

	public static function register_vars( array $vars ): array {
		$vars[] = 'hcjm_ical';
		$vars[] = 'id';
		$vars[] = 'season';
		return $vars;
	}

	public static function maybe_serve(): void {
		$type = get_query_var( 'hcjm_ical' );
		if ( ! $type ) {
			return;
		}

		$id = absint( get_query_var( 'id' ) );
		if ( ! $id ) {
			wp_die( 'Missing id parameter.', 400 );
		}

		if ( 'team' === $type ) {
			$season  = sanitize_text_field( get_query_var( 'season' ) ) ?: HCJM_Matches::current_season();
			$matches = HCJM_Database::get_matches( $id, $season );
			$team    = get_post( $id );
			$name    = $team ? get_the_title( $team ) : 'HCJM';
			self::serve_feed( "HCJM – {$name}", $matches );
		} elseif ( 'match' === $type ) {
			$match = HCJM_Database::get_match( $id );
			if ( ! $match ) {
				wp_die( 'Match not found.', 404 );
			}
			self::serve_feed( 'HCJM – zápas', [ $match ] );
		} else {
			wp_die( 'Unknown type.', 400 );
		}
	}

	// -------------------------------------------------------------------------
	// Feed builder
	// -------------------------------------------------------------------------

	private static function serve_feed( string $cal_name, array $matches ): void {
		// Disable any output buffering so headers reach the client cleanly.
		while ( ob_get_level() ) {
			ob_end_clean();
		}

		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="hcjm-matches.ics"' );
		header( 'Cache-Control: no-cache, must-revalidate' );

		echo "BEGIN:VCALENDAR\r\n";
		echo 'VERSION:2.0' . "\r\n";
		echo 'PRODID:' . self::PRODID . "\r\n";
		echo "CALSCALE:GREGORIAN\r\n";
		echo "METHOD:PUBLISH\r\n";
		echo 'X-WR-CALNAME:' . self::esc_ical( $cal_name ) . "\r\n";
		echo "X-WR-TIMEZONE:Europe/Prague\r\n";

		// VTIMEZONE block for Europe/Prague (CET/CEST)
		echo self::vtimezone();

		foreach ( $matches as $match ) {
			$event = self::build_event( $match );
			if ( $event ) {
				echo $event;
			}
		}

		echo "END:VCALENDAR\r\n";
		exit;
	}

	private static function build_event( object $match ): string {
		$ts = HCJM_Matches::get_match_timestamp( $match );
		if ( ! $ts ) {
			return '';
		}

		$tz       = wp_timezone();
		$dt_start = new DateTimeImmutable( '@' . $ts );
		$dt_start = $dt_start->setTimezone( $tz );
		$dt_end   = $dt_start->modify( '+2 hours' );

		$dtstart = $dt_start->format( 'Ymd\THis' );
		$dtend   = $dt_end->format( 'Ymd\THis' );
		$dtstamp = gmdate( 'Ymd\THis\Z' );

		// Summary: "HCJM vs Opponent" (home first always in summary)
		$us   = 'HC Junior Mělník';
		if ( $match->is_home ) {
			$summary = $us . ' vs ' . $match->opponent;
		} else {
			$summary = $match->opponent . ' vs ' . $us;
		}

		// Description: include score/result if played
		$desc_parts = [];
		if ( $match->is_home ) {
			$desc_parts[] = 'Domácí';
		} else {
			$desc_parts[] = 'Hosté';
		}
		if ( ! empty( $match->is_friendly ) ) {
			$desc_parts[] = 'Přátelský zápas';
		}
		if ( $match->status === 'played' ) {
			$score = HCJM_Matches::format_score( $match );
			$won   = HCJM_Matches::hcjm_won( $match );
			$result_label = $won === true ? 'Výhra' : ( $won === false ? 'Prohra' : 'Remíza' );
			$result_type  = $match->result_type ?? null;
			if ( $result_type === 'overtime' ) {
				$result_label .= ' (prodloužení)';
			} elseif ( $result_type === 'shootout' ) {
				$result_label .= ' (nájezdy)';
			}
			$desc_parts[] = "Výsledek: {$score} – {$result_label}";
		} elseif ( $match->status === 'cancelled' ) {
			$desc_parts[] = 'Zrušeno';
		}

		$description = implode( '\n', $desc_parts );

		// Stable UID — use external_id if available, otherwise DB id
		$uid_base = ! empty( $match->external_id ) ? $match->external_id : 'match-' . $match->id;
		$site     = wp_parse_url( get_home_url(), PHP_URL_HOST ) ?: 'hcjuniormelnik.cz';
		$uid      = $uid_base . '@' . $site;

		$lines  = "BEGIN:VEVENT\r\n";
		$lines .= 'UID:' . self::esc_ical( $uid ) . "\r\n";
		$lines .= 'DTSTAMP:' . $dtstamp . "\r\n";
		$lines .= 'DTSTART;TZID=Europe/Prague:' . $dtstart . "\r\n";
		$lines .= 'DTEND;TZID=Europe/Prague:' . $dtend . "\r\n";
		$lines .= 'SUMMARY:' . self::esc_ical( $summary ) . "\r\n";
		if ( $description ) {
			$lines .= 'DESCRIPTION:' . self::esc_ical( $description ) . "\r\n";
		}
		$lines .= 'STATUS:' . ( $match->status === 'cancelled' ? 'CANCELLED' : 'CONFIRMED' ) . "\r\n";
		$lines .= "END:VEVENT\r\n";

		return $lines;
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	private static function esc_ical( string $text ): string {
		// RFC 5545 escaping: backslash, semicolon, comma, newlines.
		$text = str_replace( '\\', '\\\\', $text );
		$text = str_replace( ';',  '\;',   $text );
		$text = str_replace( ',',  '\,',   $text );
		$text = str_replace( [ "\r\n", "\n", "\r" ], '\n', $text );
		return $text;
	}

	private static function vtimezone(): string {
		// Static CET/CEST definition — accurate for Europe/Prague.
		return "BEGIN:VTIMEZONE\r\n"
			. "TZID:Europe/Prague\r\n"
			. "BEGIN:STANDARD\r\n"
			. "TZNAME:CET\r\n"
			. "DTSTART:19701025T030000\r\n"
			. "RRULE:FREQ=YEARLY;BYDAY=-1SU;BYMONTH=10\r\n"
			. "TZOFFSETFROM:+0200\r\n"
			. "TZOFFSETTO:+0100\r\n"
			. "END:STANDARD\r\n"
			. "BEGIN:DAYLIGHT\r\n"
			. "TZNAME:CEST\r\n"
			. "DTSTART:19700329T020000\r\n"
			. "RRULE:FREQ=YEARLY;BYDAY=-1SU;BYMONTH=3\r\n"
			. "TZOFFSETFROM:+0100\r\n"
			. "TZOFFSETTO:+0200\r\n"
			. "END:DAYLIGHT\r\n"
			. "END:VTIMEZONE\r\n";
	}

	// -------------------------------------------------------------------------
	// URL helpers (called from templates)
	// -------------------------------------------------------------------------

	public static function team_url( int $team_id, string $season = '' ): string {
		$args = [ 'hcjm_ical' => 'team', 'id' => $team_id ];
		if ( $season ) {
			$args['season'] = $season;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	public static function team_webcal_url( int $team_id, string $season = '' ): string {
		return str_replace( [ 'https://', 'http://' ], 'webcal://', self::team_url( $team_id, $season ) );
	}

	public static function match_url( int $match_id ): string {
		return add_query_arg( [ 'hcjm_ical' => 'match', 'id' => $match_id ], home_url( '/' ) );
	}
}
