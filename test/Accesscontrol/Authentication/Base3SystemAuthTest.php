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

use PHPUnit\Framework\TestCase;

final class Base3SystemAuthTest extends TestCase {

	public function testAuthenticatesVerifiedRecordAndEscapesLoginName(): void {
		$old=\Base3\Core\ServiceLocator::getInstance();$request=$_REQUEST;
		try {
			$new=new \Base3\Core\ServiceLocator();\Base3\Core\ServiceLocator::useInstance($new);
			$db=new \Base3\Test\Support\RecordingDatabaseStub();
			$db->singleRow=['id'=>42,'name'=>'maria','mode'=>1,'password'=>\Base3\Core\Accesscontrol\Authentication\Base3SystemPassword::hash('s3cr3t'),'password_algorithm'=>'argon2id'];
			$new->set('database',$db, \Base3\CoreFoundation\Api\IContainer::SHARED);
			$a=new \Base3\Core\Accesscontrol\Authentication\Base3SystemAuth();
			$this->assertSame('base3systemauth',$a::getName());
			$this->assertSame(['depending_services'=>'Ok'],$a->checkDependencies());
			$_REQUEST=['login'=>true,'username'=>"ma'ria",'password'=>'s3cr3t'];
			$this->assertSame('maria',$a->login());
			$this->assertStringContainsString("ma\\'ria",$db->singleQueries[0]);
			$this->assertStringNotContainsString(md5('s3cr3t'),$db->singleQueries[0]);
			$db->singleRow=null;
			$this->assertNull($a->login());
		} finally { $_REQUEST=$request;\Base3\Core\ServiceLocator::useInstance($old); }
	}

	public function testSwitchIdentityRequiresPrivilegedRecordMode(): void {
		$old=\Base3\Core\ServiceLocator::getInstance();$request=$_REQUEST;
		try {
			$new=new \Base3\Core\ServiceLocator();\Base3\Core\ServiceLocator::useInstance($new);
			$db=new \Base3\Test\Support\RecordingDatabaseStub();
			$new->set('database',$db, \Base3\CoreFoundation\Api\IContainer::SHARED);
			$a=new \Base3\Core\Accesscontrol\Authentication\Base3SystemAuth();
			$_REQUEST=['login'=>true,'username'=>'admin','password'=>'pw','switchuser'=>'other'];
			$db->singleRow=['id'=>42,'name'=>'admin','mode'=>1,'password'=>\Base3\Core\Accesscontrol\Authentication\Base3SystemPassword::hash('pw'),'password_algorithm'=>'argon2id'];
			$this->assertSame('admin',$a->login());
			$db->singleRow=['id'=>42,'name'=>'admin','mode'=>2,'password'=>\Base3\Core\Accesscontrol\Authentication\Base3SystemPassword::hash('pw'),'password_algorithm'=>'argon2id'];
			$this->assertSame('other',$a->login());
		} finally { $_REQUEST=$request;\Base3\Core\ServiceLocator::useInstance($old); }
	}

}

require_once __DIR__ . '/../../Support/RecordingDatabaseStub.php';
