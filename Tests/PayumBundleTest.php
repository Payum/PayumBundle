<?php
namespace Payum\Bundle\PayumBundle\Tests;

use Payum\Bundle\PayumBundle\PayumBundle;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class PayumBundleTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @test
     */
    public function shouldBeSubClassOfBundle(): void
    {
        $rc = new \ReflectionClass(PayumBundle::class);

        $this->assertTrue($rc->isSubclassOf(Bundle::class));
    }

    /**
     * @test
     */
    public function couldBeConstructedWithoutAnyArguments(): void
    {
        $this->expectNotToPerformAssertions();
        new PayumBundle;
    }

    public function testShouldRegisterTheDbalTypesOfPayumsMappingsOnBoot(): void
    {
        if (! class_exists(\Payum\Core\Bridge\Doctrine\Types\IdentityType::class)) {
            $this->markTestSkipped('Needs payum/core 2.0 or later.');
        }

        (new PayumBundle())->boot();

        $this->assertTrue(\Doctrine\DBAL\Types\Type::hasType('object'));
        $this->assertTrue(\Doctrine\DBAL\Types\Type::hasType('payum_identity'));
    }
}
