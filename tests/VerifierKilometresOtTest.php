<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../functions.php';

class VerifierKilometresOtTest extends TestCase
{
    private PDO $pdo;

    /**
     * Création d'une base SQLite temporaire
     * avant chaque test.
     */
    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Table des ordres de transport
        $this->pdo->exec("
            CREATE TABLE zl_ordres_transport (
                id_ot INTEGER PRIMARY KEY,
                km_reference TEXT NULL
            )
        ");

        // Table des lignes d'activité
        $this->pdo->exec("
            CREATE TABLE zl_lignes_activite (
                id_ligne INTEGER PRIMARY KEY AUTOINCREMENT,
                id_ot INTEGER,
                type_activite TEXT,
                km_parcouru REAL
            )
        ");
    }

    /**
     * Ajoute un OT de test.
     */
    private function ajouterOt(int $id, $km_reference): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO zl_ordres_transport (id_ot, km_reference)
            VALUES (?, ?)
        ");

        $stmt->execute([$id, $km_reference]);
    }

    /**
     * Ajoute une ligne d'activité.
     */
    private function ajouterActivite(
        int $id_ot,
        string $type,
        float $km
    ): void {
        $stmt = $this->pdo->prepare("
            INSERT INTO zl_lignes_activite
                (id_ot, type_activite, km_parcouru)
            VALUES (?, ?, ?)
        ");

        $stmt->execute([$id_ot, $type, $km]);
    }

    /**
     * Test des kilomètres exactement à +/- 10 %.
     */
    public function testLimitesDesDixPourCent(): void
    {
        $this->ajouterOt(1, 100);

        // Limite basse : 90 km
        $this->ajouterActivite(1, ACTIVITE_CONDUITE, 90);

        $this->assertTrue(
            verifierKilometresOt($this->pdo, 1)
        );

        // Limite haute : 110 km
        $this->pdo->exec("
            UPDATE zl_lignes_activite
            SET km_parcouru = 110
            WHERE id_ot = 1
        ");

        $this->assertTrue(
            verifierKilometresOt($this->pdo, 1)
        );
    }

    /**
     * Test d'un OT respectant exactement la référence.
     */
    public function testKilometresConformes(): void
    {
        $this->ajouterOt(2, 100);
        $this->ajouterActivite(2, ACTIVITE_CONDUITE, 100);

        $this->assertTrue(
            verifierKilometresOt($this->pdo, 2)
        );
    }

    /**
     * Test lorsque les kilomètres sont inférieurs à la limite.
     */
    public function testKilometresInferieurs(): void
    {
        $this->ajouterOt(3, 100);
        $this->ajouterActivite(3, ACTIVITE_CONDUITE, 89);

        $this->assertFalse(
            verifierKilometresOt($this->pdo, 3)
        );
    }

    /**
     * Test lorsque les kilomètres dépassent la limite.
     */
    public function testKilometresSuperieurs(): void
    {
        $this->ajouterOt(4, 100);
        $this->ajouterActivite(4, ACTIVITE_CONDUITE, 111);

        $this->assertFalse(
            verifierKilometresOt($this->pdo, 4)
        );
    }

    /**
     * Test avec une référence invalide.
     */
    public function testReferenceInvalide(): void
    {
        $this->ajouterOt(5, null);
        $this->assertFalse(verifierKilometresOt($this->pdo, 5));

        $this->ajouterOt(6, 0);
        $this->assertFalse(verifierKilometresOt($this->pdo, 6));

        $this->ajouterOt(7, -100);
        $this->assertFalse(verifierKilometresOt($this->pdo, 7));

        $this->ajouterOt(8, 'abc');
        $this->assertFalse(verifierKilometresOt($this->pdo, 8));
    }

    /**
     * Test avec un OT inexistant.
     */
    public function testOtInexistant(): void
    {
        $this->assertFalse(
            verifierKilometresOt($this->pdo, 999)
        );
    }

    /**
     * Vérifie que seules les activités de conduite
     * sont prises en compte.
     */
    public function testSeulesLesActivitesConduiteComptent(): void
    {
        $this->ajouterOt(9, 100);

        $this->ajouterActivite(9, ACTIVITE_CONDUITE, 80);
        $this->ajouterActivite(9, ACTIVITE_CHARGEMENT, 500);
        $this->ajouterActivite(9, ACTIVITE_DECHARGEMENT, 300);

        $this->assertFalse(
            verifierKilometresOt($this->pdo, 9)
        );
    }
}
