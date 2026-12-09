<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Brouillons de critiques (un par utilisateur et par album).
 */
final class Version20261209223033 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Brouillons de critiques enregistrés sur le serveur';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE review_draft (id INT AUTO_INCREMENT NOT NULL, rating SMALLINT DEFAULT NULL, content LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, user_id INT NOT NULL, album_id INT NOT NULL, UNIQUE INDEX uniq_review_draft_user_album (user_id, album_id), INDEX IDX_55F2BA8FA76ED395 (user_id), INDEX IDX_55F2BA8F1137ABCF (album_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE review_draft ADD CONSTRAINT FK_55F2BA8FA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE review_draft ADD CONSTRAINT FK_55F2BA8F1137ABCF FOREIGN KEY (album_id) REFERENCES album (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE review_draft DROP FOREIGN KEY FK_55F2BA8FA76ED395');
        $this->addSql('ALTER TABLE review_draft DROP FOREIGN KEY FK_55F2BA8F1137ABCF');
        $this->addSql('DROP TABLE review_draft');
    }
}
