<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Albums épinglés sur le profil (5 au maximum par utilisateur, limite gérée par l'application).
 */
final class Version20261218100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Albums épinglés sur le profil';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE pinned_album (id INT AUTO_INCREMENT NOT NULL, note VARCHAR(280) DEFAULT NULL, position INT NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, album_id INT NOT NULL, UNIQUE INDEX uniq_pinned_album_user_album (user_id, album_id), INDEX IDX_CA196486A76ED395 (user_id), INDEX IDX_CA1964861137ABCF (album_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE pinned_album ADD CONSTRAINT FK_CA196486A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE pinned_album ADD CONSTRAINT FK_CA1964861137ABCF FOREIGN KEY (album_id) REFERENCES album (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pinned_album DROP FOREIGN KEY FK_CA196486A76ED395');
        $this->addSql('ALTER TABLE pinned_album DROP FOREIGN KEY FK_CA1964861137ABCF');
        $this->addSql('DROP TABLE pinned_album');
    }
}
