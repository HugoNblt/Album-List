<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Mot de passe oublié (symfonycasts/reset-password-bundle) et changement d'e-mail avec confirmation.
 */
final class Version20261209203234 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Demandes de réinitialisation du mot de passe et de changement d\'adresse e-mail';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE email_change_request (id INT AUTO_INCREMENT NOT NULL, new_email VARCHAR(180) NOT NULL, confirm_token_hash VARCHAR(64) NOT NULL, cancel_token_hash VARCHAR(64) NOT NULL, requested_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, last_sent_at DATETIME NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_136F31FF53989697 (confirm_token_hash), UNIQUE INDEX UNIQ_136F31FFA4BC48CF (cancel_token_hash), UNIQUE INDEX UNIQ_136F31FFA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reset_password_request (id INT AUTO_INCREMENT NOT NULL, selector VARCHAR(20) NOT NULL, hashed_token VARCHAR(100) NOT NULL, requested_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, user_id INT NOT NULL, INDEX IDX_7CE748AA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE email_change_request ADD CONSTRAINT FK_136F31FFA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE reset_password_request ADD CONSTRAINT FK_7CE748AA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE email_change_request DROP FOREIGN KEY FK_136F31FFA76ED395');
        $this->addSql('ALTER TABLE reset_password_request DROP FOREIGN KEY FK_7CE748AA76ED395');
        $this->addSql('DROP TABLE email_change_request');
        $this->addSql('DROP TABLE reset_password_request');
    }
}
