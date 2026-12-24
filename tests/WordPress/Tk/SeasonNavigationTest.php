<?php
/**
 * Saisonplanung aus den Verwaltungsseiten mit einem unverknüpften Administratorkonto.
 *
 * @package TTLeague
 */

declare(strict_types=1);

namespace TTLeague\Tests\WordPress\Tk;

use TTLeague\Classification\Page as ClassificationPage;
use TTLeague\Cup\AdminPage as CupPage;
use TTLeague\RankingTournament\AdminPage as RankingPage;
use TTLeague\Registration\ReviewPage;
use TTLeague\Season\SeasonPage;
use TTLeague\Tests\Integration\Frontend\Seeder;
use TTLeague\Tests\WordPress\TestCase;
use TTLeague\Tk\AccountsPage;

final class SeasonNavigationTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( $this->account( 'administrator', 'verwaltung@example.invalid' ) );
	}

	public function test_before_the_first_season_admin_pages_link_to_planning(): void {
		foreach ( array( CupPage::class, AccountsPage::class, ReviewPage::class ) as $page ) {
			self::assertStringContainsString( $this->link( 'Saison anlegen', SeasonPage::CREATE ), $this->page( array( $page, 'render' ) ), $page );
		}
		foreach ( array( RankingPage::class, ClassificationPage::class ) as $page ) {
			self::assertStringContainsString( $this->link( 'Zur Saisonplanung' ), $this->page( array( $page, 'render' ) ), $page );
		}
	}

	public function test_planned_season_opens_cup_and_club_setup(): void {
		( new Seeder( $this->db ) )->season( '2027-28', 'planned' );

		self::assertStringContainsString( $this->link( 'Cup-Kategorie für die geplante Saison anlegen', SeasonPage::GROUPS ), $this->page( array( CupPage::class, 'render' ) ) );
		$accounts = $this->page( array( AccountsPage::class, 'render' ) );
		self::assertStringContainsString( $this->link( 'TK-Chefs der geplanten Saison zuweisen und einladen', SeasonPage::CREATE ), $accounts );
		self::assertStringContainsString( 'Es gibt keine aktive Saison.', $accounts );
		self::assertStringContainsString( $this->link( 'Ersten Club aufnehmen', SeasonPage::CREATE ), $this->page( array( ReviewPage::class, 'render' ) ) );
	}

	public function test_a_season_already_in_progress_does_not_offer_cup_creation(): void {
		( new Seeder( $this->db ) )->season( '2026-27' );

		$cup = $this->page( array( CupPage::class, 'render' ) );
		self::assertStringContainsString( 'Für die laufende Saison wurde kein Mannschaftscup eingerichtet.', $cup );
		self::assertStringContainsString( $this->link( 'Nächste Saison planen', SeasonPage::CREATE ), $cup );
		self::assertStringNotContainsString( esc_url( SeasonPage::url( SeasonPage::GROUPS ) ), $cup );
		$accounts = $this->page( array( AccountsPage::class, 'render' ) );
		self::assertStringContainsString( 'In der aktiven Saison sind noch keine Clubs mit Spielern oder Funktionen erfasst.', $accounts );
		self::assertStringNotContainsString( 'der geplanten Saison', $accounts );
	}

	public function test_planning_links_remain_available_alongside_active_club_accounts(): void {
		$seeder = new Seeder( $this->db );
		$active = $seeder->season( '2026-27' );
		$seeder->season( '2027-28', 'planned' );
		$seeder->competition( $active, 'CUP', 'Mannschaftscup A', 'A' );
		$seeder->register( $seeder->player( 'Keller', 'Carmen' ), $active, $seeder->club( 'Seefeld', 901 ), 5 );

		$accounts = $this->page( array( AccountsPage::class, 'render' ) );
		self::assertStringContainsString( 'Carmen Keller', $accounts );
		self::assertStringContainsString( $this->link( 'TK-Chefs der geplanten Saison zuweisen und einladen', SeasonPage::CREATE ), $accounts );
		$cup = $this->page( array( CupPage::class, 'render' ) );
		self::assertStringContainsString( 'Mannschaftscup A 2026/27', $cup );
		self::assertStringContainsString( $this->link( 'Cup-Kategorie für die geplante Saison anlegen', SeasonPage::GROUPS ), $cup );
	}

	private function link( string $label, int $step = 0 ): string {
		return 'href="' . esc_url( SeasonPage::url( $step ) ) . '">' . $label . '</a>';
	}

	private function page( callable $render ): string {
		ob_start();
		$render();
		return (string) ob_get_clean();
	}
}
