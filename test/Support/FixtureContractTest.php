<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of BASE3 Framework.
 *
 * BASE3 Framework is a lightweight, modular PHP framework for scalable
 * and maintainable web applications. Built for extensibility,
 * performance, and modern development, it can run standalone or
 * integrate as a subsystem within a host system.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de
 * https://github.com/ddbase3/Base3Framework
 **********************************************************************/

namespace Base3\Test\Support;

use ArrayAccess;
use ArrayIterator;
use ArrayObject;
use Base3\Test\Accesscontrol\Authentication\StartedSessionFixture;
use Base3\Test\Core\ClassMapStub;
use Countable;
use LogicException;
use PHPUnit\Framework\TestCase;
use stdClass;
use Traversable;

final class FixtureContractTest extends TestCase {

	public function testStaticClassMapListsUniqueClassesAndInterfaces(): void {
		$map = new StaticClassMapStub();
		$iterator = new ArrayIterator();
		$object = new ArrayObject();
		$map->register('iterator', $iterator);
		$map->register('arrayobject', $object);
		$map->register('iteratoragain', $iterator);
		$map->register('plain', new stdClass());

		$expectedInterfaces = array_keys((class_implements($iterator) ?: []) + (class_implements($object) ?: []));
		sort($expectedInterfaces, SORT_STRING);
		self::assertSame($expectedInterfaces, $map->getInterfaces());
		self::assertSame([ArrayIterator::class, ArrayObject::class], $map->getClassesByInterface(Countable::class));
		self::assertSame([], $map->getClassesByInterface('MissingFixtureInterface'));
		self::assertSame([], $map->getClassesByInterface(stdClass::class));
		self::assertSame([], $map->instantiateWithCalls);
	}

	public function testClassMapListsAvailableImplementationsAcrossRegisteredApps(): void {
		$map = new ClassMapStub();
		$map->registerInterface(Countable::class, ArrayIterator::class, 'first');
		$map->registerInterface(Countable::class, ArrayObject::class, 'second');
		$map->registerInterface(Countable::class, ArrayIterator::class, 'second');
		$map->registerInterface(ArrayAccess::class, ArrayIterator::class, 'first');
		$map->registerInterface(Traversable::class, 'MissingFixtureImplementation', 'second');

		self::assertSame([ArrayAccess::class, Countable::class, Traversable::class], $map->getInterfaces());
		self::assertSame([ArrayIterator::class, ArrayObject::class], $map->getClassesByInterface(Countable::class));
		self::assertSame([ArrayIterator::class], $map->getClassesByInterface(ArrayAccess::class));
		self::assertSame([], $map->getClassesByInterface(Traversable::class));
		self::assertSame([], $map->getClassesByInterface('MissingFixtureInterface'));
		self::assertSame(['getInterfaces', 'getClassesByInterface', 'getClassesByInterface', 'getClassesByInterface', 'getClassesByInterface'], array_column($map->calls, 'method'));
	}

	public function testFixedSessionFixtureDoesNotPretendToOwnSessionLifecycle(): void {
		$session = new StartedSessionFixture();
		self::assertTrue($session->started());
		self::assertFalse($session->release());
		self::assertSame('fixture', $session->getId());
		$this->expectException(LogicException::class);
		$session->withSession(static function(): void {
			self::fail('A guard-only fixture must not run scoped session work.');
		});
	}
}

require_once __DIR__ . '/StaticClassMapStub.php';
require_once __DIR__ . '/../Core/ClassMapStub.php';
require_once __DIR__ . '/../Accesscontrol/Authentication/StartedSessionFixture.php';
