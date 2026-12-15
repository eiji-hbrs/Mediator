<?php

declare(strict_types=1);

namespace App\Tests\Command;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PurgeFailedMessagesCommandTest extends KernelTestCase
{
    private Connection $connexion;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connexion = self::getContainer()->get(Connection::class);
        // La table est créée par migration ; on la prépare ici au cas où le schéma de test viendrait du mapping seul.
        $this->connexion->executeStatement(
            'CREATE TABLE IF NOT EXISTS messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0 (queue_name), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->connexion->executeStatement('DELETE FROM messenger_messages');
    }

    protected function tearDown(): void
    {
        $this->connexion->executeStatement('DELETE FROM messenger_messages');
        parent::tearDown();
    }

    private function inserer(string $file, string $age): void
    {
        $date = (new \DateTimeImmutable())->modify('-'.$age)->format('Y-m-d\TH:i:s');
        $this->connexion->insert('messenger_messages', [
            'body' => '{}', 'headers' => '[]', 'queue_name' => $file, 'created_at' => $date, 'available_at' => $date,
        ]);
    }

    private function compter(string $file): int
    {
        return (int) $this->connexion->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE queue_name = ?', [$file]);
    }

    private function executer(array $options = []): CommandTester
    {
        $testeur = new CommandTester((new Application(self::$kernel))->find('app:messenger:purge-failed'));
        $testeur->execute($options);

        return $testeur;
    }

    public function testSupprimeLesAnciensEtGardeLesRecents(): void
    {
        $this->inserer('failed', '8 days');
        $this->inserer('failed', '30 days');
        $this->inserer('failed', '6 days');
        $this->inserer('failed', '1 hour');

        $testeur = $this->executer();

        self::assertSame(0, $testeur->getStatusCode());
        self::assertSame(2, $this->compter('failed'));
        self::assertStringContainsString('2 message(s)', $testeur->getDisplay());
    }

    public function testLesAutresTransportsSontIntacts(): void
    {
        $this->inserer('async', '60 days');
        $this->inserer('autre', '60 days');
        $this->inserer('failed', '60 days');

        $this->executer();

        self::assertSame(1, $this->compter('async'));
        self::assertSame(1, $this->compter('autre'));
        self::assertSame(0, $this->compter('failed'));
    }

    public function testDryRunNeSupprimeRien(): void
    {
        $this->inserer('failed', '10 days');

        $testeur = $this->executer(['--dry-run' => true]);

        self::assertSame(0, $testeur->getStatusCode());
        self::assertSame(1, $this->compter('failed'));
        self::assertStringContainsString('1 message(s)', $testeur->getDisplay());
    }
}
