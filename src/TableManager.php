<?php declare(strict_types=1);

/**
 * @copyright Martin Procházka (c) 2024
 * @license   MIT License
 */

namespace JuniWalk\ORM;

use DateTime;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface as EntityManager;
use Doctrine\ORM\Mapping\MappingException;
use Doctrine\ORM\Mapping\QuoteStrategy;
use LogicException;
use UnexpectedValueException;

use function in_array;

class TableManager
{
	protected readonly Connection $connection;
	protected readonly QuoteStrategy $quoteStrategy;

	public function __construct(
		protected readonly EntityManager $entityManager,
	) {
		$this->connection = $entityManager->getConnection();
		$this->quoteStrategy = $entityManager->getConfiguration()->getQuoteStrategy();
	}


	/**
	 * Acquire a PostgreSQL advisory lock until the current transaction ends.
	 * A single key is a bigint; two keys must each fit in a PostgreSQL integer.
	 * Blocking acquisition waits and returns true; non-blocking acquisition returns
	 * false immediately if the lock is held by another transaction.
	 * @return ($blocking is true ? true : bool)
	 */
	public function createAdvisoryLock(int $key, ?int $secondKey = null, bool $blocking = false): bool
	{
		if (!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
			throw new LogicException('Advisory locks require a PostgreSQL platform.');
		}

		if (!$this->connection->isTransactionActive()) {
			throw new LogicException('An active transaction is required to acquire an advisory lock.');
		}

		$arguments = 'CAST(? AS bigint)';
		$params = [$key];

		if ($secondKey !== null) {
			$arguments = 'CAST(? AS integer), CAST(? AS integer)';
			$params = [$key, $secondKey];
		}

		if ($blocking) {
			$this->connection->executeStatement('SELECT pg_advisory_xact_lock('.$arguments.')', $params);
			return true;
		}

		$query = 'SELECT CASE WHEN pg_try_advisory_xact_lock('.$arguments.') THEN 1 ELSE 0 END';
		$result = $this->connection->fetchOne($query, $params);

		return match ($result) {
			1, '1' => true,
			0, '0' => false,

			default => throw new UnexpectedValueException('Unexpected result while acquiring an advisory lock.'),
		};
	}


	/**
	 * @param  class-string $entityName
	 * @throws DriverException
	 */
	public function createPartition(string $entityName, DateTime $date, string $range): string
	{
		$partitionName = $this->tableName($entityName, '_'.$date->format('Ymd'));
		$tableName = $this->tableName($entityName);

		$valueFrom = $date->format('Y-m-d');
		$valueTo = (clone $date)->modify($range)->format('Y-m-d');

		$this->execute('DROP TABLE IF EXISTS '.$partitionName.' CASCADE;');
		$this->execute('CREATE TABLE IF NOT EXISTS '.$partitionName.' PARTITION OF '.$tableName.' FOR VALUES FROM (\''.$valueFrom.'\') TO (\''.$valueTo.'\');');

		return $partitionName;
	}


	/**
	 * @param  class-string $entityName
	 * @throws DriverException
	 */
	public function truncate(string $entityName, bool $cascade = false): void
	{
		$this->execute('TRUNCATE TABLE '.$this->tableName($entityName).' RESTART IDENTITY'.($cascade == true ? ' CASCADE' : null));
	}


	/**
	 * @param  class-string $entityName
	 * @throws DriverException
	 * @throws MappingException
	 */
	public function reorder(string $entityName, string $fieldName): void
	{
		$metaData = $this->entityManager->getClassMetadata($entityName);

		if (!in_array($fieldName, $metaData->fieldNames)) {
            throw MappingException::mappingNotFound($entityName, $fieldName);
		}

		$id = $metaData->getSingleIdentifierColumnName();
		$columnName = $metaData->getColumnName($fieldName);
		$tableName = $this->tableName($entityName);

		$this->execute(<<<SQL
			WITH cte AS (SELECT {$id}, ROW_NUMBER() OVER (ORDER BY "{$columnName}") AS rn FROM {$tableName})
			UPDATE {$tableName} SET "{$columnName}" = cte.rn FROM cte WHERE cte.{$id} = {$tableName}.{$id};
		SQL);
	}


	/**
	 * @param class-string $entityName
	 */
	public function tableName(string $entityName, string $suffix = ''): string
	{
		$metaData = $this->entityManager->getClassMetadata($entityName);

		if ($suffix !== '') {
			$metaData = clone $metaData;
			$metaData->table['name'] .= $suffix;
		}

		return $this->quoteStrategy->getTableName($metaData, $this->connection->getDatabasePlatform());
	}


	/**
	 * @return int|numeric-string
	 * @throws DriverException
	 */
	private function execute(string $query): int|string
	{
		return $this->connection->executeStatement($query);
	}
}
