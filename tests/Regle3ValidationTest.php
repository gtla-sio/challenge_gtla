<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../functions.php';

class Regle3ValidationTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec("
            CREATE TABLE zl_lignes_activite (
                id_ligne INTEGER PRIMARY KEY AUTOINCREMENT,
                id_feuille INTEGER NOT NULL,
                id_ot INTEGER NOT NULL,
                ordre_chronologique INTEGER NOT NULL,
                date_activite TEXT NOT NULL,
                horaire_debut REAL NOT NULL DEFAULT 5.0,
                type_activite TEXT NOT NULL,
                km_parcouru INTEGER DEFAULT 0
            )
        ");
    }

    private function ajouterLigne(
        int $id_feuille,
        int $id_ot,
        int $ordre,
        string $date,
        string $type,
        int $km = 0
    ): void {
        $stmt = $this->pdo->prepare("
            INSERT INTO zl_lignes_activite
                (id_feuille, id_ot, ordre_chronologique, date_activite, type_activite, km_parcouru)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$id_feuille, $id_ot, $ordre, $date, $type, $km]);
    }

    // -------------------------------------------------------------------
    // Tests Ordre de journée (validerOrdreJournee)
    // -------------------------------------------------------------------

    public function testJourneeVideEstValide(): void
    {
        $this->assertNull(validerOrdreJournee($this->pdo, 1, '2026-06-15'));
    }

    public function testJourneeCompleteValideAvecRepos(): void
    {
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_PRISE_DE_SERVICE);
        $this->ajouterLigne(1, 10, 2, '2026-06-15', ACTIVITE_CHARGEMENT);
        $this->ajouterLigne(1, 10, 3, '2026-06-15', ACTIVITE_CONDUITE, 120);
        $this->ajouterLigne(1, 10, 4, '2026-06-15', ACTIVITE_PAUSE);
        $this->ajouterLigne(1, 10, 5, '2026-06-15', ACTIVITE_DECHARGEMENT);
        $this->ajouterLigne(1, 10, 6, '2026-06-15', ACTIVITE_FIN_DE_SERVICE);
        $this->ajouterLigne(1, 10, 7, '2026-06-15', ACTIVITE_REPOS_JOURNALIER);

        $this->assertNull(validerOrdreJournee($this->pdo, 1, '2026-06-15'));
    }

    public function testActiviteSansPriseDeServiceRefusee(): void
    {
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_CHARGEMENT);

        $err = validerOrdreJournee($this->pdo, 1, '2026-06-15');
        $this->assertNotNull($err);
        $this->assertStringContainsString('Prise de service', $err);
    }

    public function testDoublePriseDeServiceRefusee(): void
    {
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_PRISE_DE_SERVICE);
        $this->ajouterLigne(1, 10, 2, '2026-06-15', ACTIVITE_PRISE_DE_SERVICE);

        $err = validerOrdreJournee($this->pdo, 1, '2026-06-15');
        $this->assertNotNull($err);
        $this->assertStringContainsString('une seule « Prise de service »', $err);
    }

    public function testActiviteApresFinDeServiceRefusee(): void
    {
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_PRISE_DE_SERVICE);
        $this->ajouterLigne(1, 10, 2, '2026-06-15', ACTIVITE_CHARGEMENT);
        $this->ajouterLigne(1, 10, 3, '2026-06-15', ACTIVITE_FIN_DE_SERVICE);
        $this->ajouterLigne(1, 10, 4, '2026-06-15', ACTIVITE_CONDUITE, 50);

        $err = validerOrdreJournee($this->pdo, 1, '2026-06-15');
        $this->assertNotNull($err);
        $this->assertStringContainsString('Fin de service', $err);
    }

    public function testDoubleFinDeServiceRefusee(): void
    {
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_PRISE_DE_SERVICE);
        $this->ajouterLigne(1, 10, 2, '2026-06-15', ACTIVITE_FIN_DE_SERVICE);
        $this->ajouterLigne(1, 10, 3, '2026-06-15', ACTIVITE_FIN_DE_SERVICE);

        $err = validerOrdreJournee($this->pdo, 1, '2026-06-15');
        $this->assertNotNull($err);
    }

    // -------------------------------------------------------------------
    // Tests Chronologie sur un OT (validerChronologieOt)
    // -------------------------------------------------------------------

    public function testChronologieOtValideAvecPrisePauseFinEtMultiJours(): void
    {
        // Jour 1 : Prise (OT 10) -> Chargement -> Conduite -> Pause -> Fin
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_PRISE_DE_SERVICE);
        $this->ajouterLigne(1, 10, 2, '2026-06-15', ACTIVITE_CHARGEMENT);
        $this->ajouterLigne(1, 10, 3, '2026-06-15', ACTIVITE_CONDUITE, 200);
        $this->ajouterLigne(1, 10, 4, '2026-06-15', ACTIVITE_PAUSE);
        $this->ajouterLigne(1, 10, 5, '2026-06-15', ACTIVITE_FIN_DE_SERVICE);
        $this->ajouterLigne(1, 10, 6, '2026-06-15', ACTIVITE_REPOS_JOURNALIER);

        // Jour 2 : Conduite -> Déchargement -> Fin (OT 10)
        $this->ajouterLigne(1, 10, 7, '2026-06-16', ACTIVITE_PRISE_DE_SERVICE);
        $this->ajouterLigne(1, 10, 8, '2026-06-16', ACTIVITE_CONDUITE, 100);
        $this->ajouterLigne(1, 10, 9, '2026-06-16', ACTIVITE_DECHARGEMENT);
        $this->ajouterLigne(1, 10, 10, '2026-06-16', ACTIVITE_FIN_DE_SERVICE);

        $this->assertNull(validerChronologieOt($this->pdo, 10));
    }

    public function testChronologieOtGroupageValide(): void
    {
        // Groupage : Chargement OT 10 -> Chargement OT 20 -> Conduite OT 10 -> Déchargement OT 10 -> Déchargement OT 20
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_PRISE_DE_SERVICE);
        $this->ajouterLigne(1, 10, 2, '2026-06-15', ACTIVITE_CHARGEMENT);
        $this->ajouterLigne(1, 20, 3, '2026-06-15', ACTIVITE_CHARGEMENT);
        $this->ajouterLigne(1, 10, 4, '2026-06-15', ACTIVITE_CONDUITE, 150);
        $this->ajouterLigne(1, 10, 5, '2026-06-15', ACTIVITE_DECHARGEMENT);
        $this->ajouterLigne(1, 20, 6, '2026-06-15', ACTIVITE_DECHARGEMENT);

        $this->assertNull(validerChronologieOt($this->pdo, 10));
        $this->assertNull(validerChronologieOt($this->pdo, 20));
    }

    public function testConduiteAvantChargementRefusee(): void
    {
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_PRISE_DE_SERVICE);
        $this->ajouterLigne(1, 10, 2, '2026-06-15', ACTIVITE_CONDUITE, 100);

        $err = validerChronologieOt($this->pdo, 10);
        $this->assertNotNull($err);
        $this->assertStringContainsString('Conduite', $err);
    }

    public function testConduiteApresDechargementRefusee(): void
    {
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_CHARGEMENT);
        $this->ajouterLigne(1, 10, 2, '2026-06-15', ACTIVITE_CONDUITE, 100);
        $this->ajouterLigne(1, 10, 3, '2026-06-15', ACTIVITE_DECHARGEMENT);
        $this->ajouterLigne(1, 10, 4, '2026-06-15', ACTIVITE_CONDUITE, 50);

        $err = validerChronologieOt($this->pdo, 10);
        $this->assertNotNull($err);
        $this->assertStringContainsString('après le « Déchargement »', $err);
    }

    public function testDechargementAvantChargementRefuse(): void
    {
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_DECHARGEMENT);

        $err = validerChronologieOt($this->pdo, 10);
        $this->assertNotNull($err);
        $this->assertStringContainsString('avant le « Chargement »', $err);
    }

    public function testDoubleChargementRefuse(): void
    {
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_CHARGEMENT);
        $this->ajouterLigne(1, 10, 2, '2026-06-15', ACTIVITE_CHARGEMENT);

        $err = validerChronologieOt($this->pdo, 10);
        $this->assertNotNull($err);
        $this->assertStringContainsString('un « Chargement » existe déjà', $err);
    }

    public function testChargementApresDechargementRefuse(): void
    {
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_CHARGEMENT);
        $this->ajouterLigne(1, 10, 2, '2026-06-15', ACTIVITE_DECHARGEMENT);
        $this->ajouterLigne(1, 10, 3, '2026-06-16', ACTIVITE_CHARGEMENT);

        $err = validerChronologieOt($this->pdo, 10);
        $this->assertNotNull($err);
        $this->assertStringContainsString('après le « Déchargement »', $err);
    }

    public function testDoubleDechargementRefuse(): void
    {
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_CHARGEMENT);
        $this->ajouterLigne(1, 10, 2, '2026-06-15', ACTIVITE_CONDUITE, 80);
        $this->ajouterLigne(1, 10, 3, '2026-06-15', ACTIVITE_DECHARGEMENT);
        $this->ajouterLigne(1, 10, 4, '2026-06-15', ACTIVITE_DECHARGEMENT);

        $err = validerChronologieOt($this->pdo, 10);
        $this->assertNotNull($err);
        $this->assertStringContainsString('un « Déchargement » existe déjà', $err);
    }

    public function testValiderRegle3ControleJourneeEtPlusieursOts(): void
    {
        $this->ajouterLigne(1, 10, 1, '2026-06-15', ACTIVITE_PRISE_DE_SERVICE);
        $this->ajouterLigne(1, 10, 2, '2026-06-15', ACTIVITE_CHARGEMENT);
        $this->ajouterLigne(1, 20, 3, '2026-06-15', ACTIVITE_DECHARGEMENT); // OT 20 sans chargement

        $err = validerRegle3($this->pdo, 1, '2026-06-15', [10, 20]);
        $this->assertNotNull($err);
        $this->assertStringContainsString('Déchargement', $err);
    }
}
