<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use EMS\CoreBundle\Entity\FieldType;
use EMS\CoreBundle\Form\DataField\ChoiceFieldType;
use EMS\Helpers\Standard\Json;

final class Version20261210122417 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Remove obsolete collection options from ChoiceFieldType';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MySQLPlatform
            && !$this->connection->getDatabasePlatform() instanceof MariaDBPlatform,
            "Migration can only be executed safely on '\Doctrine\DBAL\Platforms\MySQLPlatform'."
        );

        $fieldTypes = $this->connection->executeQuery(
            'SELECT id, options FROM field_type WHERE type = :type',
            ['type' => ChoiceFieldType::class]
        );
        while ($fieldType = $fieldTypes->fetchAssociative()) {
            $options = Json::decode($fieldType['options'] ?? '{}');
            $displayOptions = $options[FieldType::DISPLAY_OPTIONS] ?? null;
            if (!\is_array($displayOptions)) {
                continue;
            }

            $hasLegacyOptions = \array_key_exists('collection_label_field', $displayOptions)
                || \array_key_exists('linked_collection', $displayOptions);
            if (!$hasLegacyOptions) {
                continue;
            }

            unset($displayOptions['collection_label_field'], $displayOptions['linked_collection']);
            $options[FieldType::DISPLAY_OPTIONS] = $displayOptions;

            $this->addSql('UPDATE field_type SET options = :options WHERE id = :id', [
                'id' => $fieldType['id'],
                'options' => Json::encode($options),
            ]);
        }
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MySQLPlatform
            && !$this->connection->getDatabasePlatform() instanceof MariaDBPlatform,
            "Migration can only be executed safely on '\Doctrine\DBAL\Platforms\MySQLPlatform'."
        );
    }
}
