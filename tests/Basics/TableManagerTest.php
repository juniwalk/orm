<?php declare(strict_types=1);

/**
 * @copyright Martin Procházka (c) 2024
 * @license   MIT License
 */

namespace JuniWalk\ORM\Tests\Basics;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\PDO\PgSQL\Driver;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use JuniWalk\ORM\TableManager;
use LogicException;
use ReflectionClass;
use Tester\Assert;
use Tester\TestCase;
use UnexpectedValueException;

require __DIR__.'/../bootstrap.php';

/**
 * @testCase
 */
final class TableManagerTest extends TestCase
{
	public function testAdvisoryLocks(): void
	{
		$connection = new AdvisoryLockConnection([], new Driver);
		$manager = $this->createManager($connection);

		$connection->result = '1';
		Assert::true($manager->createAdvisoryLock(PHP_INT_MAX));
		Assert::same('SELECT CASE WHEN pg_try_advisory_xact_lock(CAST(? AS bigint)) THEN 1 ELSE 0 END', $connection->query);
		Assert::same([PHP_INT_MAX], $connection->params);

		$connection->result = 0;
		Assert::false($manager->createAdvisoryLock(-1, 0));
		Assert::same('SELECT CASE WHEN pg_try_advisory_xact_lock(CAST(? AS integer), CAST(? AS integer)) THEN 1 ELSE 0 END', $connection->query);
		Assert::same([-1, 0], $connection->params);
	}


	public function testBlockingAdvisoryLocks(): void
	{
		$connection = new AdvisoryLockConnection([], new Driver);
		$manager = $this->createManager($connection);

		Assert::true($manager->createAdvisoryLock(PHP_INT_MAX, blocking: true));
		Assert::same('SELECT pg_advisory_xact_lock(CAST(? AS bigint))', $connection->query);
		Assert::same([PHP_INT_MAX], $connection->params);

		Assert::true($manager->createAdvisoryLock(-1, 0, blocking: true));
		Assert::same('SELECT pg_advisory_xact_lock(CAST(? AS integer), CAST(? AS integer))', $connection->query);
		Assert::same([-1, 0], $connection->params);
	}


	public function testAdvisoryLockRequiresTransaction(): void
	{
		$connection = new AdvisoryLockConnection([], new Driver);
		$connection->active = false;
		$manager = $this->createManager($connection);

		Assert::exception(fn() => $manager->createAdvisoryLock(1), LogicException::class);
		Assert::exception(fn() => $manager->createAdvisoryLock(1, blocking: true), LogicException::class);
		Assert::null($connection->query);
	}


	public function testAdvisoryLockRequiresPostgreSQL(): void
	{
		$connection = new AdvisoryLockConnection([], new Driver);
		$connection->postgresql = false;
		$manager = $this->createManager($connection);

		Assert::exception(fn() => $manager->createAdvisoryLock(1), LogicException::class, 'Advisory locks require a PostgreSQL platform.');
		Assert::exception(fn() => $manager->createAdvisoryLock(1, blocking: true), LogicException::class, 'Advisory locks require a PostgreSQL platform.');
		Assert::null($connection->query);
	}


	public function testUnexpectedResultIsNotSuccess(): void
	{
		$connection = new AdvisoryLockConnection([], new Driver);
		$connection->result = false;
		$manager = $this->createManager($connection);

		Assert::exception(fn() => $manager->createAdvisoryLock(1), UnexpectedValueException::class);
	}


	private function createManager(Connection $connection): TableManager
	{
		$reflection = new ReflectionClass(TableManager::class);
		$manager = $reflection->newInstanceWithoutConstructor();
		$reflection->getProperty('connection')->setValue($manager, $connection);

		return $manager;
	}
}

final class AdvisoryLockConnection extends Connection
{
	public bool $active = true;
	public bool $postgresql = true;
	public mixed $result = null;
	public ?string $query = null;
	/** @var list<mixed>|array<string, mixed> */
	public array $params = [];

	public function getDatabasePlatform(): AbstractPlatform
	{
		return $this->postgresql ? new PostgreSQLPlatform : new SQLitePlatform;
	}

	public function isTransactionActive(): bool
	{
		return $this->active;
	}

	public function fetchOne(string $query, array $params = [], array $types = []): mixed
	{
		$this->query = $query;
		$this->params = $params;

		return $this->result;
	}

	public function executeStatement(string $sql, array $params = [], array $types = []): int
	{
		$this->query = $sql;
		$this->params = $params;

		return 0;
	}
}

(new TableManagerTest)->run();
