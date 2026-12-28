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

namespace Base3\Test\Accesscontrol\Authentication;

use Base3\Core\Accesscontrol\Authentication\InternalHmacAuth;
use Base3\Core\Accesscontrol\Selected\SelectedAccesscontrol;
use Base3\Core\Configuration\ArrayConfiguration;
use Base3\Core\ServiceLocator;
use Base3\CoreFoundation\Accesscontrol\Api\IAuthentication;
use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Microservice\InternalHmacSignature;
use Base3\CoreFoundation\Token\Api\IReplayTokenStore;
use PHPUnit\Framework\TestCase;

final class InternalHmacAuthTest extends TestCase {

	private ServiceLocator $previous;
	private array $server;
	private IReplayTokenStore $tokens;
	private array $claimed = [];

	protected function setUp(): void {
		$this->previous = ServiceLocator::getInstance();
		$this->server = $_SERVER;
		$container = new ServiceLocator();
		ServiceLocator::useInstance($container);
		$container->set('configuration',new ArrayConfiguration(['microservice'=>['masterpass'=>'test-secret']]),IContainer::SHARED);
		$this->tokens = $this->createMock(IReplayTokenStore::class);
		$this->tokens->method('claim')->willReturnCallback(function($scope,$id,$nonce,$duration):bool {
			self::assertSame('internalhmacauth',$scope);
			self::assertSame('internal',$id);
			self::assertGreaterThanOrEqual(600,$duration);
			if(isset($this->claimed[$nonce]))return false;
			$this->claimed[$nonce]=true;
			return true;
		});
		$container->set('authtoken',$this->tokens,IContainer::SHARED);
	}

	protected function tearDown(): void {
		$_SERVER=$this->server;
		ServiceLocator::useInstance($this->previous);
	}

	private function signedInternalRequest(?string $actor = 'alice+test', ?int $time = null): array {
		$url='https://example.test/mcp.php?profile=read';
		$server=['REQUEST_METHOD'=>'POST','HTTP_HOST'=>'example.test','REQUEST_URI'=>'/mcp.php?profile=read','CONTENT_TYPE'=>'application/json'];
		foreach(InternalHmacSignature::createHeaders($url,'POST','','application/json',$actor,'test-secret',$time) as $key=>$value) {
			$server['HTTP_'.strtoupper($key)]=$value;
		}
		return $server;
	}

	public function testValidIdentityAndReplay(): void {
		$_SERVER=$this->signedInternalRequest();
		$auth=new InternalHmacAuth();
		self::assertSame('internalhmacauth',$auth::getName());
		self::assertSame(['depending_services'=>'Ok'],$auth->checkDependencies());
		self::assertSame('alice+test',$auth->login());
		self::assertCount(1,$this->claimed);
		self::assertNull($auth->login());
	}

	public function testAlteredOrExpiredRequestsNeverClaimANonce(): void {
		$auth=new InternalHmacAuth();
		$valid=$this->signedInternalRequest();
		foreach (['HTTP_AUTH'=>'other','HTTP_HASH'=>sha1('test-secret'.time().'nonce'),'REQUEST_URI'=>'/mcp.php?profile=admin','HTTP_HOST'=>'other.test','REQUEST_METHOD'=>'GET','CONTENT_TYPE'=>'application/x-www-form-urlencoded','HTTP_AUTHORIZATION'=>'Bearer mixed'] as $key=>$value) {
			$_SERVER=$valid;
			$_SERVER[$key]=$value;
			self::assertNull($auth->login());
		}
		$_SERVER=$this->signedInternalRequest('alice',time()-301);
		self::assertNull($auth->login());
		$_SERVER=$this->signedInternalRequest('alice',time()+301);
		self::assertNull($auth->login());
		$_SERVER=$valid;
		self::assertNull($auth->login(['username'=>'different']));
		self::assertSame([],$this->claimed);
	}

	public function testInternalSelectionIsStatelessAndHostValidationStillApplies(): void {
		$session=$this->createMock(IAuthentication::class);
		foreach(['login','keep','logout','finish'] as $method) $session->expects(self::never())->method($method);
		$_SERVER=$this->signedInternalRequest();
		$access=new SelectedAccesscontrol([$session,new InternalHmacAuth()],static fn($login)=>$login==='alice+test');
		self::assertSame('alice+test',$access->getUserId());
		self::assertSame('internalhmacauth',$access->getAuthenticationName());
		self::assertCount(1,$this->claimed);
		$_SERVER=$this->signedInternalRequest('deleted');
		$access=new SelectedAccesscontrol([$session,new InternalHmacAuth()],static fn($login)=>false);
		self::assertNull($access->getUserId());
		self::assertNull($access->getAuthenticationName());
		$_SERVER=$this->signedInternalRequest();
		$_SERVER['HTTP_AUTH']='wrong';
		$access=new SelectedAccesscontrol([$session,new InternalHmacAuth()]);
		self::assertNull($access->getUserId());
		self::assertNull($access->getAuthenticationName());
		$_SERVER=$this->signedInternalRequest(null);
		$access=new SelectedAccesscontrol([$session,new InternalHmacAuth()]);
		self::assertNull($access->getUserId());
		self::assertNull($access->getAuthenticationName());
	}

	public function testNoHeaderOrMissingSignatureDoesNotAuthenticate(): void {
		$_SERVER=[];
		self::assertNull((new InternalHmacAuth())->login());
		$_SERVER=['HTTP_USER'=>'internal','HTTP_AUTH'=>'alice'];
		self::assertNull((new InternalHmacAuth())->login());
		self::assertSame([],$this->claimed);
	}
}
