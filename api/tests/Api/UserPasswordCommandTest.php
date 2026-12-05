<?php

namespace App\Tests\Api;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class UserPasswordCommandTest extends ApiTestCase
{
    public function testThePasswordCanBeChangedBeforeExposingTheApplication(): void
    {
        $this->createUser('alice@eventflow.test');
        $application = new Application(self::$kernel);
        $tester = new CommandTester($application->find('app:user:password'));
        $tester->setInputs(['un-mot-de-passe-de-test']);

        $tester->execute(['email' => 'alice@eventflow.test']);

        $tester->assertCommandIsSuccessful();
        static::createClient()->request('POST', '/api/login', [
            'json' => ['email' => 'alice@eventflow.test', 'password' => 'password'],
        ]);
        $this->assertResponseStatusCodeSame(401);
        $this->createAuthenticatedClient('alice@eventflow.test', 'un-mot-de-passe-de-test');
        $this->assertResponseIsSuccessful();
    }
}
