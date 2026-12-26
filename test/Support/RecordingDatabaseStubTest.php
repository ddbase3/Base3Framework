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

use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RecordingDatabaseStubTest extends TestCase {

	public function testNestedScopeReturnsCallbackResultAndReusesOuterConnection(): void {
		$db = new RecordingDatabaseStub();
		$result = $db->withConnectionScope(function() use ($db): string {
			self::assertSame(1, $db->connectCalls);
			return $db->withConnectionScope(function() use ($db): string {
				self::assertSame(1, $db->connectCalls);
				$db->nonQuery('TEST WORK');
				return 'result';
			});
		});
		self::assertSame('result', $result);
		self::assertSame(['TEST WORK'], $db->nonQueries);
		$db->disconnect();
		self::assertFalse($db->connected());
	}

	public function testUnavailableConnectionDoesNotExecuteCallback(): void {
		$db = new RecordingDatabaseStub();
		$db->connectedFlag = false;
		$called = false;
		try {
			$db->withConnectionScope(function() use (&$called): void { $called = true; });
			self::fail('Unavailable connection must not execute scoped work.');
		} catch (RuntimeException $exception) {
			self::assertStringContainsString('unavailable', $exception->getMessage());
		}
		self::assertFalse($called);
	}

	public function testDisconnectDuringScopeFailsAndScopeIsReleased(): void {
		$db = new RecordingDatabaseStub();
		try {
			$db->withConnectionScope(fn() => $db->disconnect());
			self::fail('Disconnect must fail inside a connection scope.');
		} catch (LogicException $exception) {
			self::assertStringContainsString('active', $exception->getMessage());
		}
		self::assertTrue($db->connected());
		$db->disconnect();
		self::assertFalse($db->connected());
	}

	public function testLostConnectionFailsWithoutRetryAndCallbackRunsOnce(): void {
		$db = new RecordingDatabaseStub();
		$called = 0;
		try {
			$db->withConnectionScope(function() use ($db, &$called): void {
				$called++;
				$db->connectedFlag = false;
			});
			self::fail('Lost scoped connection must not report success.');
		} catch (RuntimeException $exception) {
			self::assertStringContainsString('lost', $exception->getMessage());
		}
		self::assertSame(1, $called);
		self::assertSame(1, $db->connectCalls);
		$db->disconnect();
	}

	public function testCallbackFailurePropagatesWithoutLeavingScopeActive(): void {
		$db = new RecordingDatabaseStub();
		$failure = new RuntimeException('callback failure');
		try {
			$db->withConnectionScope(static function() use ($failure): void { throw $failure; });
			self::fail('Callback failure must propagate.');
		} catch (RuntimeException $exception) {
			self::assertSame($failure, $exception);
		}
		$db->disconnect();
		self::assertFalse($db->connected());
	}
}

require_once __DIR__ . '/RecordingDatabaseStub.php';
