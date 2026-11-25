<?php
/**
 * Spielerprofil: Klassierungen, Wertungszahl mit Verlauf, Bilanzen, Klassierungsauswertung, alle Spiele.
 *
 * @package TTLeague
 */

declare(strict_types=1);

namespace TTLeague\Frontend\Views;

use TTLeague\Calendar\FeedUrls;
use TTLeague\Calendar\SubscribeBox;
use TTLeague\Frontend\Assets;
use TTLeague\Frontend\Support\Format;
use TTLeague\Frontend\Support\Html;
use TTLeague\ReadModel\PlayerProfile;

final class PlayerView extends View {

	protected const VIEW = 'player';

	public function render( array $attrs ): string {
		$not_found = $this->not_found();
		if ( null !== $not_found ) {
			return $not_found;
		}
		$license = (int) ( $attrs['player'] ?? 0 );
		$context = $this->own_context();
		$player  = null;
		if ( $license > 0 ) {
			$player = $this->model->players->by_license( $license );
		} elseif ( null !== $context ) {
			$player = $context->object( 'player' );
		}
		if ( null === $player ) {
			return Html::notice( __( 'Dieser Block zeigt den Spieler aus der Adresse (z. B. /spieler/90001-hans-muster/). Für einen festen Spieler die Lizenznummer in den Block-Einstellungen angeben.', 'ttleague' ) );
		}

		$profile = $this->model->profiles->get( $player['id'] );
		$filter  = null === $context ? '' : (string) $context->param( 'season_slug' );
		$games   = '' === $filter ? $profile['games'] : array_values( array_filter( $profile['games'], static fn( array $g ): bool => $g['season_slug'] === $filter ) );

		$out  = $this->facts( $player, $profile );
		$out .= '<section class="ttl-section ttl-section--rating" id="ttl-wertungszahl" aria-labelledby="ttl-wertungszahl-title">'
			. $this->rating( $player, $profile ) . '</section>';
		$out .= Html::section( __( 'Klassierung pro Saison', 'ttleague' ), $this->seasons( $profile['seasons'] ), 'ttl-section--seasons', 'ttl-klassierung' );
		$out .= Html::section( __( 'Bilanz', 'ttleague' ), $this->balance( $profile['games'] ), 'ttl-section--balance', 'ttl-bilanz' );

		$filter_nav = $this->season_filter( $player, $profile['seasons'], $filter );
		$out       .= Html::section( __( 'Klassierungsauswertung', 'ttleague' ), $filter_nav . $this->analysis( $games ), 'ttl-section--analysis', 'ttl-auswertung' );
		$out       .= Html::section( __( 'Alle Spiele', 'ttleague' ), $filter_nav . $this->games_by_season( $games, '' !== $filter ), 'ttl-section--games', 'ttl-alle-spiele' );
		$out       .= $this->subscribe( $player, $profile['seasons'] );
		return $out;
	}

	/**
	 * Kalender-Abo des Spielers, wenn er in der aktiven Saison gemeldet ist.
	 *
	 * @param array<string,mixed>       $player  Spieler.
	 * @param list<array<string,mixed>> $seasons Saisons des Spielers, neueste zuerst.
	 */
	private function subscribe( array $player, array $seasons ): string {
		$active = $this->model->seasons->active();
		if ( null === $active || ! in_array( $active['id'], array_column( $seasons, 'season_id' ), true ) ) {
			return '';
		}
		/* translators: 1: Name des Spielers, 2: Saison. */
		$text = sprintf( __( 'Der persönliche Kalender von %1$s enthält in der Saison %2$s die Spiele des Stammteams, eingetragene Ersatzeinsätze sowie die eigenen Cup- und Ranglistentermine.', 'ttleague' ), $player['name'], $active['name'] );
		return SubscribeBox::render( ( new FeedUrls( $this->urls->home() ) )->player( (int) $player['license'] ), $text );
	}

	/**
	 * @param array<string,mixed> $player  Spieler.
	 * @param array<string,mixed> $profile Profil.
	 */
	private function facts( array $player, array $profile ): string {
		$current = $profile['seasons'][0] ?? null;
		$items   = array(
			__( 'Lizenz', 'ttleague' ) => esc_html( (string) $player['license'] ),
		);
		if ( null !== $current ) {
			$items[ __( 'Club', 'ttleague' ) ] = Html::link( $this->urls->club( $current['club_slug'], $current['slug'] ), $current['club_short'] ) . ' <span class="ttl-muted">' . esc_html( $current['name'] ) . '</span>';
			/* translators: %s: Saison. */
			$items[ __( 'Klassierung', 'ttleague' ) ] = Html::classification( $current['classification'] ) . ' <span class="ttl-muted">' . esc_html( sprintf( __( 'offiziell %s', 'ttleague' ), $current['name'] ) ) . '</span>';
			$teams                                    = array();
			foreach ( $current['teams'] as $team ) {
				$label   = $team['name'] . ( 'bound' === $team['kind'] ? ' (' . __( 'gebunden', 'ttleague' ) . ')' : '' );
				$teams[] = Html::link( $this->urls->team( $current['slug'], \TTLeague\ReadModel\Support\Slug::make( $team['name'] ) ), $label );
			}
			$items[ __( 'Mannschaft', 'ttleague' ) ] = implode( ', ', $teams );
		}
		if ( null !== $profile['rating'] ) {
			$items[ __( 'Wertungszahl', 'ttleague' ) ] = '<strong>' . esc_html( Format::rating( $profile['rating']['rating'] ) ) . '</strong>';
		}
		return Html::facts( $items, 'ttl-facts--player' );
	}

	/**
	 * Aktuelle Wertungszahl, Verlaufsgrafik und Tabelle als Alternative.
	 *
	 * @param array<string,mixed> $player  Spieler.
	 * @param array<string,mixed> $profile Profil.
	 */
	private function rating( array $player, array $profile ): string {
		$summary = Html::heading( 2, __( 'Wertungszahl', 'ttleague' ), 'ttl-wertungszahl-title', 'ttl-section__title' );
		if ( null !== $profile['rating'] ) {
			$value = (float) $profile['rating']['rating'];
			$games = (int) $profile['rating']['games'];
			/* translators: %d: Anzahl der gewerteten Spiele. */
			$text     = sprintf( _n( '%d gewertetes Spiel', '%d gewertete Spiele', $games, 'ttleague' ), $games );
			$summary .= '<p class="ttl-rating"><span class="ttl-rating__value">' . esc_html( Format::rating( $value ) ) . '</span> <span class="ttl-rating__text">' . esc_html( $text ) . '</span></p>';
		}
		$events        = RatingEncounters::group( $profile['history'], $profile['games'] );
		$rows          = array();
		$season_deltas = array();
		foreach ( $events as $i => $event ) {
			$games = $event['games'];
			$name  = $this->rating_encounter_name( $games[0] );
			/* translators: 1: Gegner oder Bezeichnung der Begegnung, 2: Anzahl der gewerteten Partien. */
			$events[ $i ]['point_label'] = sprintf( _n( '%1$s, %2$d Partie', '%1$s, %2$d Partien', count( $games ), 'ttleague' ), $name, count( $games ) );
			$rows[]                      = array( 'cells' => $this->rating_encounter_cells( $event, $name ) );
			$season                      = $event['season'];
			$season_deltas[ $season ]    = ( $season_deltas[ $season ] ?? 0.0 ) + $event['delta'];
		}
		$classification = __( 'Die offizielle Klassierung legt die Technische Kommission für jede Saison fest.', 'ttleague' );
		if ( array() === $events ) {
			if ( null === $profile['rating'] ) {
				return $summary . Html::notice( __( 'Für diesen Spieler ist noch keine Wertungszahl berechnet. Sie entsteht aus gewerteten Spielen in Meisterschaft, Cup und Ranglistenturnier.', 'ttleague' ) );
			}
			return $summary . Html::notice( __( 'Noch kein Verlauf vorhanden.', 'ttleague' ) ) . '<p class="ttl-footnote">' . esc_html( $classification ) . '</p>';
		}
		$latest = $events[ array_key_last( $events ) ];
		if ( null === $profile['rating'] ) {
			$summary .= '<p class="ttl-rating"><span class="ttl-rating__value">' . esc_html( Format::rating( $latest['after'] ) )
				. '</span> <span class="ttl-rating__text">' . esc_html__( 'Nach der letzten gewerteten Partie', 'ttleague' ) . '</span></p>';
		}
		if ( '' !== $latest['season'] && '' !== $latest['season_name'] ) {
			/* translators: %s: Saison, z. B. 2026/27. */
			$label    = sprintf( __( 'Punkte in der Saison %s', 'ttleague' ), $latest['season_name'] );
			$summary .= '<p class="ttl-rating__season"><span class="ttl-rating__delta">' . esc_html( Format::delta( $season_deltas[ $latest['season'] ] ) )
				. '</span> <span class="ttl-rating__season-label">' . esc_html( $label ) . '</span></p>';
		}

		if ( function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script( Assets::RATING_CHART );
		}
		/* translators: %s: Name des Spielers. */
		$title = sprintf( __( 'Verlauf der Wertungszahl von %s', 'ttleague' ), $player['name'] );
		$desc  = __( 'Jeder Punkt bündelt die gewerteten Partien einer Mannschaftsbegegnung oder einer Gruppe im Ranglistenturnier. Am Saisonwechsel führt die gestrichelte Linie zum neuen Startwert.', 'ttleague' );
		$parts = RatingChart::parts( $events, 'ttl-rating-' . (int) $player['license'], $title, $desc );
		$chart = str_replace( '{svg}', wp_kses( $parts['svg'], RatingChart::allowed_html() ), $parts['html'] );

		$last = $rows[ array_key_last( $rows ) ];
		$out  = '<div class="ttl-rating-panel"><div class="ttl-rating-panel__summary">' . $summary . '</div>'
			. '<figure class="ttl-chart" data-rating-chart>' . $chart . '</figure></div>'
			. '<div class="ttl-rating-game" aria-live="polite" aria-atomic="true">' . implode( ' ', $last['cells'] ) . '</div>';

		$table = Html::table(
			array(
				array( 'label' => __( 'Datum und Wettbewerb', 'ttleague' ) ),
				array(
					'label'   => __( 'Begegnung', 'ttleague' ),
					'primary' => true,
				),
				array( 'label' => __( 'Wertungszahl', 'ttleague' ) ),
				array( 'label' => __( 'Partien', 'ttleague' ) ),
			),
			array_reverse( $rows ),
			array(
				'caption' => __( 'Wertungszahl pro Begegnung oder Turniergruppe, neueste zuerst', 'ttleague' ),
				'class'   => 'ttl-rating-history ttl-table--compact',
			)
		);
		return $out . '<div class="ttl-rating-notes"><details class="ttl-details"><summary>' . esc_html__( 'Verlauf als Tabelle', 'ttleague' ) . '</summary>' . $table . '</details>'
			. '<details class="ttl-details"><summary>' . esc_html__( 'Zur Wertungszahl', 'ttleague' ) . '</summary><p>' . esc_html( $desc . ' ' . $classification ) . '</p></details></div>';
	}

	/**
	 * @param array<string,mixed> $game Eine Partie der Begegnung.
	 */
	private function rating_encounter_name( array $game ): string {
		if ( 'RL' === $game['kind'] ) {
			$name = $this->ranking_round_label( $game );
			if ( null !== $game['rl_group_no'] ) {
				/* translators: %d: Gruppennummer im Ranglistenturnier. */
				$name .= ' · ' . sprintf( __( 'Gruppe %d', 'ttleague' ), $game['rl_group_no'] );
			}
			return $name;
		}
		$teams = implode( ' – ', array_filter( array( $game['team'], $game['opponent_team'] ) ) );
		return '' !== $teams ? $teams : $game['competition'];
	}

	/**
	 * Dieselben Felder erscheinen in Vorschau, Auswahl und Tabelle.
	 *
	 * @param array<string,mixed> $point Gruppierte Wertungen.
	 * @param string              $name  Paarung oder Turniergruppe.
	 * @return list<string> Sichere HTML-Zellen.
	 */
	private function rating_encounter_cells( array $point, string $name ): array {
		$games = $point['games'];
		$count = count( $games );
		$first = $games[0];
		$meta  = Format::date_plain( $point['at'] ) . ' · ' . $point['season_name'] . ' · ' . $first['competition'];
		if ( 1 === $count ) {
			$meta    .= ' · ' . $name;
			$heading  = $this->rating_game_pairing( $first );
			$contents = $this->rating_game_link( $first );
		} else {
			$wins = count( array_filter( array_column( $games, 'won' ) ) );
			/* translators: 1: Siege des Spielers, 2: gewertete Partien dieser Begegnung oder Gruppe. */
			$meta   .= ' · ' . sprintf( __( '%1$d von %2$d gewonnen', 'ttleague' ), $wins, $count );
			$heading = esc_html( $name );
			/* translators: %d: Anzahl der gewerteten Partien. */
			$label    = sprintf( __( '%d Partien', 'ttleague' ), $count );
			$contents = '<details class="ttl-rating-breakdown"><summary>' . esc_html( $label ) . '</summary><ul>';
			foreach ( $games as $game ) {
				$contents .= '<li><span class="ttl-rating-breakdown__pairing">' . $this->rating_game_pairing( $game ) . '</span> '
					. self::rating_change( $game ) . ' ' . $this->rating_game_link( $game ) . '</li>';
			}
			$contents .= '</ul></details>';
		}
		return array(
			'<span class="ttl-rating-game__meta">' . esc_html( $meta ) . '</span>',
			'<strong class="ttl-rating-game__pairing">' . $heading . '</strong>',
			self::rating_change( $point ),
			$contents,
		);
	}

	/**
	 * @param array<string,mixed> $game Partie aus Spielersicht.
	 */
	private function rating_game_link( array $game ): string {
		if ( 'RL' === $game['kind'] ) {
			$url = $this->urls->ranking( $game['season_slug'] );
		} elseif ( $game['fixture_id'] > 0 ) {
			$url = $this->urls->fixture( $game['fixture_id'] );
		} else {
			return '<span>–</span>';
		}
		return Html::link( $url . '#ttl-partie-' . $game['id'], __( 'Zur Partie', 'ttleague' ) );
	}

	/**
	 * @param array<string,mixed> $event Wertung einer Partie oder Begegnung.
	 */
	private static function rating_change( array $event ): string {
		return '<span class="ttl-rating-game__change">' . esc_html( Format::points( round( $event['before'], 1 ) ) . ' → ' . Format::points( round( $event['after'], 1 ) ) )
			. ' <span class="ttl-rating-game__delta">(' . esc_html( Format::delta( $event['delta'] ) ) . ')</span></span>';
	}

	/**
	 * @param array<string,mixed> $game Partie aus Spielersicht.
	 */
	private function rating_game_pairing( array $game ): string {
		$opponents = implode( ' / ', array_column( $game['opponents'], 'name' ) );
		$score     = '<span class="ttl-rating-game__score">' . esc_html( Format::ratio( $game['sets_for'], $game['sets_against'] ) ) . '</span>';
		if ( '' !== $opponents ) {
			/* translators: %s: Namen der Gegner. */
			$opponents = sprintf( __( 'gegen %s', 'ttleague' ), $opponents );
		}
		if ( null !== $game['partner'] ) {
			/* translators: %s: Name des Doppelpartners. */
			$opponents = trim( $opponents . ' ' . sprintf( __( '(mit %s)', 'ttleague' ), $game['partner']['name'] ) );
		}
		return $score . ( '' === $opponents ? '' : ' <span class="ttl-rating-game__opponents">' . esc_html( $opponents ) . '</span>' );
	}

	/**
	 * @param list<array<string,mixed>> $seasons Saisons des Spielers.
	 */
	private function seasons( array $seasons ): string {
		if ( array() === $seasons ) {
			return Html::notice( __( 'Keine Saison gemeldet.', 'ttleague' ) );
		}
		$rows = array();
		foreach ( $seasons as $season ) {
			$teams = array();
			foreach ( $season['teams'] as $team ) {
				$teams[] = Html::link( $this->urls->team( $season['slug'], \TTLeague\ReadModel\Support\Slug::make( $team['name'] ) ), $team['name'] ) . ( 'bound' === $team['kind'] ? ' <span class="ttl-muted">(' . esc_html__( 'gebunden', 'ttleague' ) . ')</span>' : '' );
			}
			$rows[] = array(
				'cells' => array(
					esc_html( $season['name'] ),
					Html::link( $this->urls->club( $season['club_slug'], $season['slug'] ), $season['club_short'] ),
					Html::classification( $season['classification'] ),
					implode( ', ', $teams ),
				),
			);
		}
		return Html::table(
			array(
				array(
					'label'      => __( 'Saison', 'ttleague' ),
					'primary'    => true,
					'hide_label' => true,
				),
				array( 'label' => __( 'Club', 'ttleague' ) ),
				array(
					'label' => __( 'Klassierung', 'ttleague' ),
					'class' => 'ttl-num',
				),
				array( 'label' => __( 'Mannschaft', 'ttleague' ) ),
			),
			$rows,
			array( 'caption' => __( 'Klassierung pro Saison', 'ttleague' ) )
		);
	}

	/**
	 * Bilanz pro Saison und Konkurrenz (nur gespielte Spiele).
	 *
	 * @param list<array<string,mixed>> $games Alle Spiele.
	 */
	private function balance( array $games ): string {
		$rows = array();
		foreach ( PlayerProfile::balance( $games ) as $row ) {
			$rows[] = array(
				'cells' => array(
					esc_html( $row['season_name'] ),
					'<abbr title="' . esc_attr( Format::kind( $row['kind'] ) ) . '">' . esc_html( Format::kind_short( $row['kind'] ) ) . '</abbr>',
					esc_html( Format::ratio( $row['singles_won'], $row['singles_lost'] ) ),
					'RL' === $row['kind'] ? '<span class="ttl-muted">–</span>' : esc_html( Format::ratio( $row['doubles_won'], $row['doubles_lost'] ) ),
					esc_html( Format::ratio( $row['sets_won'], $row['sets_lost'] ) ),
				),
			);
		}
		if ( array() === $rows ) {
			return Html::notice( __( 'Noch keine gespielten Spiele.', 'ttleague' ) );
		}
		return Html::table(
			array(
				array( 'label' => __( 'Saison', 'ttleague' ) ),
				array( 'label' => __( 'Konkurrenz', 'ttleague' ) ),
				array(
					'label' => __( 'Einzel (Siege:Niederlagen)', 'ttleague' ),
					'abbr'  => __( 'Einzel', 'ttleague' ),
					'class' => 'ttl-num',
				),
				array(
					'label' => __( 'Doppel (Siege:Niederlagen)', 'ttleague' ),
					'abbr'  => __( 'Doppel', 'ttleague' ),
					'class' => 'ttl-num',
				),
				array(
					'label' => __( 'Sätze', 'ttleague' ),
					'class' => 'ttl-num',
				),
			),
			$rows,
			array(
				'caption' => __( 'Bilanz pro Saison und Konkurrenz', 'ttleague' ),
				'cards'   => false,
				'class'   => 'ttl-table--compact ttl-balance',
			)
		) . '<p class="ttl-footnote">' . esc_html__( 'Einzel und Doppel als Siege:Niederlagen. Gezählt werden gespielte Spiele; kampflose (w.o.) und nicht gespielte erscheinen nur in der Spielliste. MM = Meisterschaft, RL = Ranglistenturnier.', 'ttleague' ) . '</p>';
	}

	/**
	 * Bilanz im Einzel gegen jede Gegner-Klassierung.
	 *
	 * @param list<array<string,mixed>> $games Spiele (gefiltert).
	 */
	private function analysis( array $games ): string {
		$rows = array();
		foreach ( PlayerProfile::classification_analysis( $games ) as $row ) {
			$total  = $row['won'] + $row['lost'];
			$share  = 0 === $total ? 0 : (int) round( 100 * $row['won'] / $total );
			$rows[] = array(
				'cells' => array(
					Html::classification( $row['classification'] ),
					esc_html( (string) $row['won'] ),
					esc_html( (string) $row['lost'] ),
					'<span class="ttl-meter" aria-hidden="true"><span class="ttl-meter__fill" style="width:' . esc_attr( (string) $share ) . '%"></span></span> ' . esc_html( $share . ' %' ),
				),
			);
		}
		if ( array() === $rows ) {
			return Html::notice( __( 'Keine gespielten Einzel mit bekannter Gegner-Klassierung.', 'ttleague' ) );
		}
		return Html::table(
			array(
				array(
					'label' => __( 'Gegner-Klassierung', 'ttleague' ),
					'class' => 'ttl-col-class',
				),
				array(
					'label' => __( 'Siege', 'ttleague' ),
					'class' => 'ttl-num',
				),
				array(
					'label' => __( 'Niederlagen', 'ttleague' ),
					'class' => 'ttl-num',
				),
				array(
					'label' => __( 'Siegquote', 'ttleague' ),
					'class' => 'ttl-col-share',
				),
			),
			$rows,
			array(
				'caption' => __( 'Bilanz im Einzel nach Klassierung der Gegner', 'ttleague' ),
				'cards'   => false,
				'class'   => 'ttl-table--compact ttl-analysis',
			)
		);
	}

	/**
	 * Saisonfilter als Linkliste.
	 *
	 * @param array<string,mixed>       $player  Spieler.
	 * @param list<array<string,mixed>> $seasons Saisons des Spielers.
	 */
	private function season_filter( array $player, array $seasons, string $current ): string {
		if ( count( $seasons ) < 2 || null === $this->own_context() ) {
			return '';
		}
		$items = array( '<li>' . Html::link( $this->urls->player( (int) $player['license'], $player['slug'] ) . '#ttl-alle-spiele', __( 'Alle Saisons', 'ttleague' ), '' === $current ? array( 'aria-current' => 'true' ) : array() ) . '</li>' );
		foreach ( $seasons as $season ) {
			$items[] = '<li>' . Html::link( $this->urls->player( (int) $player['license'], $player['slug'], $season['slug'] ) . '#ttl-alle-spiele', $season['name'], $current === $season['slug'] ? array( 'aria-current' => 'true' ) : array() ) . '</li>';
		}
		return '<nav class="ttl-tabs ttl-tabs--small" aria-label="' . esc_attr__( 'Saisonfilter', 'ttleague' ) . '"><ul>' . implode( '', $items ) . '</ul></nav>';
	}

	/**
	 * Spiele nach Saison gruppiert; die neueste Saison ist aufgeklappt.
	 *
	 * @param list<array<string,mixed>> $games    Spiele (neueste zuerst).
	 * @param bool                      $filtered Nur eine Saison gewählt: ohne Gruppierung.
	 */
	private function games_by_season( array $games, bool $filtered ): string {
		if ( $filtered || array() === $games ) {
			return $this->games( $games ) . ( array() === $games ? '' : '<p class="ttl-footnote">' . esc_html__( 'S = Sieg, N = Niederlage; Resultat in Sätzen aus Sicht des Spielers.', 'ttleague' ) . '</p>' );
		}
		$by_season = array();
		foreach ( $games as $game ) {
			$by_season[ $game['season_name'] ][] = $game;
		}
		$out   = '';
		$first = true;
		foreach ( $by_season as $name => $season_games ) {
			/* translators: %d: Anzahl Spiele. */
			$count = sprintf( _n( '%d Spiel', '%d Spiele', count( $season_games ), 'ttleague' ), count( $season_games ) );
			$out  .= '<details class="ttl-details ttl-details--season"' . ( $first ? ' open' : '' ) . '><summary>' . esc_html__( 'Saison', 'ttleague' ) . ' ' . esc_html( (string) $name ) . ' <span class="ttl-details__count">' . esc_html( $count ) . '</span></summary>' . $this->games( $season_games ) . '</details>';
			$first = false;
		}
		return $out . '<p class="ttl-footnote">' . esc_html__( 'S = Sieg, N = Niederlage; Resultat in Sätzen aus Sicht des Spielers.', 'ttleague' ) . '</p>';
	}

	/**
	 * Alle Spiele, neueste zuerst.
	 *
	 * @param list<array<string,mixed>> $games Spiele (gefiltert).
	 */
	private function games( array $games ): string {
		if ( array() === $games ) {
			return Html::notice( __( 'Keine Spiele in dieser Auswahl.', 'ttleague' ) );
		}
		$rows = array();
		foreach ( $games as $game ) {
			$opponents = array();
			$classes   = array();
			foreach ( $game['opponents'] as $opponent ) {
				$opponents[] = $this->player_link( $opponent );
				$classes[]   = Html::classification( $opponent['classification'] );
			}
			$opponent_html = array() === $opponents ? '<span class="ttl-muted">' . esc_html__( '(kein Gegner)', 'ttleague' ) . '</span>' : implode( ' / ', $opponents );
			if ( null !== $game['partner'] ) {
				/* translators: %s: Doppelpartner. */
				$opponent_html .= '<br><span class="ttl-muted">' . sprintf( esc_html__( 'mit %s', 'ttleague' ), $this->player_link( $game['partner'] ) ) . '</span>';
			}
			$result = 'not_played' === $game['status'] ? '–' : Format::ratio( $game['sets_for'], $game['sets_against'] );
			$badge  = '';
			if ( null !== $game['won'] ) {
				$badge = ' ' . Html::badge( $game['won'] ? __( 'S', 'ttleague' ) : __( 'N', 'ttleague' ), $game['won'] ? 'win' : 'loss' );
			}
			$note = Format::game_status( $game['status'] );
			if ( '' !== $note ) {
				$badge .= ' ' . Html::badge( $note, 'muted' );
			}
			$result_html = '<strong>' . esc_html( $result ) . '</strong>' . $badge;
			if ( null !== $game['fixture_id'] ) {
				$result_html = Html::link_html( $this->urls->fixture( (int) $game['fixture_id'] ), '<strong>' . esc_html( $result ) . '</strong>', array( 'aria-label' => __( 'Matchreport', 'ttleague' ) . ' ' . $result ) ) . $badge;
			}
			$rows[] = array(
				'class' => null === $game['won'] ? '' : ( $game['won'] ? 'is-win' : 'is-loss' ),
				'cells' => array(
					$this->time_tag( $game['date'], Format::date( $game['date'] ) ),
					$this->competition( $game ),
					$opponent_html,
					implode( ' ', array_filter( $classes ) ),
					$result_html,
				),
			);
		}
		return Html::table(
			array(
				array(
					'label' => __( 'Datum', 'ttleague' ),
					'class' => 'ttl-col-date',
				),
				array( 'label' => __( 'Konkurrenz', 'ttleague' ) ),
				array(
					'label'   => __( 'Gegner', 'ttleague' ),
					'primary' => true,
				),
				array(
					'label' => __( 'Klassierung Gegner', 'ttleague' ),
					'abbr'  => __( 'Kl.', 'ttleague' ),
					'class' => 'ttl-num',
				),
				array(
					'label' => __( 'Resultat', 'ttleague' ),
					'class' => 'ttl-col-result',
				),
			),
			$rows,
			array(
				'caption' => __( 'Spiele, neueste zuerst', 'ttleague' ),
				'class'   => 'ttl-player-games',
			)
		);
	}

	/**
	 * Konkurrenz eines Spiels mit Link.
	 *
	 * @param array<string,mixed> $game Spiel.
	 */
	private function competition( array $game ): string {
		$season = $game['season_slug'];
		if ( 'RL' === $game['kind'] ) {
			return Html::link( $this->urls->ranking( $season ), $this->ranking_round_label( $game ) );
		}
		if ( 'CUP' === $game['kind'] ) {
			return Html::link( $this->urls->cup( $season, (string) $game['category'] ), $game['competition'] );
		}
		$slug = \TTLeague\ReadModel\Championship::group_slug( $game['category'], (int) $game['group_no'], 0 );
		return Html::link( $this->urls->group( $season, $slug ), $game['competition'] ) . ( 'double' === $game['type'] ? ' <span class="ttl-muted">' . esc_html__( 'Doppel', 'ttleague' ) . '</span>' : '' );
	}

	/**
	 * @param array<string,mixed> $game Ranglistenspiel.
	 */
	private function ranking_round_label( array $game ): string {
		if ( $game['rl_is_final'] ) {
			return __( 'RL Final', 'ttleague' );
		}
		/* translators: 1: Runde, 2: Kategorie. */
		return sprintf( __( 'RL %1$d. Runde, Kat. %2$d', 'ttleague' ), (int) $game['rl_round_no'], (int) $game['rl_category'] );
	}
}
