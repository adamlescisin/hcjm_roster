<?php
/**
 * Template: [hcjm_matches type="upcoming"] and type="all"
 *
 * Available variables:
 *   $matches    object[]   DB rows
 *   $team_name  string
 *   $season     string
 *   $type       string    'upcoming'|'all'
 *   $team_map   array<int,string>  populated when no team filter active
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$days_cs = [ 1 => 'Po', 2 => 'Út', 3 => 'St', 4 => 'Čt', 5 => 'Pá', 6 => 'So', 7 => 'Ne' ];
?>
<div class="hcjm hcjm-matches hcjm-matches-upcoming">
    <?php
    // Calendar subscribe URL — single team, multi-team (use first), or all.
    $ical_team_id = $team_id ?? ( isset( $team_ids ) ? (int) reset( $team_ids ) : 0 );
    $ical_season  = $atts['season'] ?? HCJM_Matches::current_season();
    ?>
    <?php if ( $ical_team_id ) : ?>
    <div class="hcjm-cal-bar">
        <a class="hcjm-cal-subscribe"
           href="<?php echo esc_url( HCJM_ICal::team_webcal_url( $ical_team_id, $ical_season ) ); ?>"
           title="<?php esc_attr_e( 'Přihlásit se k odběru kalendáře (WebCal)', HCJM_TEXT_DOMAIN ); ?>">
            <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            <?php esc_html_e( 'Přihlásit k odběru', HCJM_TEXT_DOMAIN ); ?>
        </a>
        <a class="hcjm-cal-download"
           href="<?php echo esc_url( HCJM_ICal::team_url( $ical_team_id, $ical_season ) ); ?>"
           download="hcjm-matches.ics"
           title="<?php esc_attr_e( 'Stáhnout jako .ics soubor', HCJM_TEXT_DOMAIN ); ?>">
            <?php esc_html_e( 'Stáhnout .ics', HCJM_TEXT_DOMAIN ); ?>
        </a>
    </div>
    <?php endif; ?>
    <?php if ( empty( $matches ) ) : ?>
        <p class="hcjm-empty">
            <?php esc_html_e( 'Žádné nadcházející zápasy.', HCJM_TEXT_DOMAIN ); ?>
        </p>
    <?php else : ?>
        <div class="hcjm-matches-list">
            <?php foreach ( $matches as $match ) :
                $won         = HCJM_Matches::hcjm_won( $match );
                $score       = HCJM_Matches::format_score( $match );
                $date        = HCJM_Matches::format_date( $match );
                $is_played   = $match->status === 'played';
                $result_type = $match->result_type ?? null;

                // Day-of-week prefix
                $ts         = HCJM_Matches::get_match_timestamp( $match );
                $day_abbr   = $ts ? ( $days_cs[ (int) wp_date( 'N', $ts ) ] ?? '' ) : '';
                $time_str   = $ts ? (string) wp_date( 'H:i', $ts ) : '';

                $row_class = '';
                if ( $is_played && $won === true )  { $row_class = 'hcjm-win'; }
                if ( $is_played && $won === false )  { $row_class = 'hcjm-loss'; }
                if ( $is_played && $won === null )   { $row_class = 'hcjm-draw'; }
            ?>
                <div class="hcjm-match-row <?php echo esc_attr( $row_class ); ?>">
                    <div class="hcjm-match-date">
                        <?php if ( $day_abbr ) : ?>
                            <strong><?php echo esc_html( $day_abbr . ' ' . $date ); ?></strong>
                        <?php else : ?>
                            <strong><?php echo esc_html( $date ); ?></strong>
                        <?php endif; ?>
                        <?php if ( $time_str && $time_str !== '00:00' ) : ?>
                            <?php echo esc_html( $time_str ); ?>
                        <?php endif; ?>
                    </div>
                    <div class="hcjm-match-teams">
                        <span class="hcjm-match-badge <?php echo $match->is_home ? 'hcjm-home' : 'hcjm-away'; ?>">
                            <?php echo $match->is_home ? esc_html__( 'Domácí', HCJM_TEXT_DOMAIN ) : esc_html__( 'Hosté', HCJM_TEXT_DOMAIN ); ?>
                        </span>
                        <?php if ( ! empty( $team_map ) ) : ?>
                            <span class="hcjm-match-cat-badge"><?php echo esc_html( $team_map[ (int) $match->team_id ] ?? '' ); ?></span>
                        <?php endif; ?>
                        <span class="hcjm-match-matchup">
                            <?php if ( $match->is_home ) : ?>
                                <span class="hcjm-match-team hcjm-match-team-us"><?php echo $team_name; ?></span>
                                <span class="hcjm-match-vs">vs.</span>
                                <span class="hcjm-match-team hcjm-match-team-opponent"><?php echo esc_html( $match->opponent ); ?></span>
                            <?php else : ?>
                                <span class="hcjm-match-team hcjm-match-team-opponent"><?php echo esc_html( $match->opponent ); ?></span>
                                <span class="hcjm-match-vs">vs.</span>
                                <span class="hcjm-match-team hcjm-match-team-us"><?php echo $team_name; ?></span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="hcjm-match-score">
                        <?php if ( ! empty( $match->is_friendly ) ) : ?>
                            <span class="hcjm-friendly-badge"><?php esc_html_e( 'Přátelský', HCJM_TEXT_DOMAIN ); ?></span>
                        <?php endif; ?>
                        <?php if ( $is_played ) : ?>
                            <span class="hcjm-score-wrap">
                                <strong class="hcjm-score"><?php echo $score; ?></strong><?php if ( $result_type === 'overtime' ) : ?><span class="hcjm-result-type">p</span><?php elseif ( $result_type === 'shootout' ) : ?><span class="hcjm-result-type">SN</span><?php endif; ?>
                            </span>
                            <?php if ( $won === true ) : ?>
                                <span class="hcjm-result hcjm-result-win"><?php esc_html_e( 'Výhra', HCJM_TEXT_DOMAIN ); ?></span>
                            <?php elseif ( $won === false ) : ?>
                                <span class="hcjm-result hcjm-result-loss"><?php esc_html_e( 'Prohra', HCJM_TEXT_DOMAIN ); ?></span>
                            <?php else : ?>
                                <span class="hcjm-result hcjm-result-draw"><?php esc_html_e( 'Remíza', HCJM_TEXT_DOMAIN ); ?></span>
                            <?php endif; ?>
                        <?php elseif ( $match->status === 'cancelled' ) : ?>
                            <span class="hcjm-cancelled"><?php esc_html_e( 'Zrušeno', HCJM_TEXT_DOMAIN ); ?></span>
                        <?php else : ?>
                            <span class="hcjm-planned"><?php esc_html_e( 'Plánováno', HCJM_TEXT_DOMAIN ); ?></span>
                            <a class="hcjm-cal-match-icon"
                               href="<?php echo esc_url( HCJM_ICal::match_url( $match->id ) ); ?>"
                               download="hcjm-match.ics"
                               title="<?php esc_attr_e( 'Přidat do kalendáře', HCJM_TEXT_DOMAIN ); ?>">
                                <svg aria-hidden="true" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
