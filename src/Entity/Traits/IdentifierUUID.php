<?php declare(strict_types=1);

/**
 * @copyright Martin Procházka (c) 2026
 * @license   MIT License
 */

namespace JuniWalk\ORM\Entity\Traits;

use Doctrine\ORM\Mapping as ORM;
use JuniWalk\ORM\Entity\Interfaces\Identified;	// ! Used for @phpstan
use JuniWalk\ORM\Exceptions\EntityNotPersistedException;
use Ramsey\Uuid\UuidInterface as Uuid;
use LogicException;

/**
 * @phpstan-require-implements Identified
 */
trait IdentifierUUID
{
	#[ORM\Id]
	#[ORM\Column(type: 'uuid', unique: true, nullable: false)]
	protected Uuid $id;


	/**
	 * @throws LogicException
	 */
	public function __clone(): void
	{
		throw new LogicException('Clone method needs to be overridden in the entity class.');
	}


	/**
	 * @throws EntityNotPersistedException
	 */
	public function getId(): Uuid
	{
		if (!isset($this->id)) {
			throw EntityNotPersistedException::fromEntity($this);
		}

		return $this->id;
	}


	/**
	 * @throws EntityNotPersistedException
	 */
	public function getIdString(): string
	{
		return $this->getId()->toString();
	}


	public function isIdAvailable(): bool
	{
		return isset($this->id);
	}
}
