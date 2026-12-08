<?php
namespace Payum\Bundle\PayumBundle\Tests\DependencyInjection;

use Payum\Bundle\PayumBundle\DependencyInjection\Factory\Storage\StorageFactoryInterface;
use Payum\Bundle\PayumBundle\PayumVersion;
use Payum\Core\Exception\InvalidArgumentException;
use Payum\Offline\OfflineConfig;
use Payum\Offline\OfflineGateway;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Payum\Bundle\PayumBundle\DependencyInjection\PayumExtension;
use PHPUnit\Framework\TestCase;

class PayumExtensionTest extends TestCase
{
    /**
     * @test
     */
    public function shouldBeSubClassOfExtension(): void
    {
        $rc = new \ReflectionClass(PayumExtension::class);

        $this->assertTrue($rc->isSubclassOf(Extension::class));
    }

    /**
     * @test
     */
    public function shouldImplementPrependExtensionInterface(): void
    {
        $rc = new \ReflectionClass(PayumExtension::class);

        $this->assertTrue($rc->implementsInterface(PrependExtensionInterface::class));
    }

    /**
     * @test
     */
    public function couldBeConstructedWithoutAnyArguments(): void
    {
        $this->expectNotToPerformAssertions();
        new PayumExtension;
    }

    /**
     * @test
     */
    public function shouldAllowAddStorageFactory(): void
    {
        $factory = $this->createMock(StorageFactoryInterface::class);
        $factory
            ->method('getName')
            ->willReturn('theFoo')
        ;

        $extension = new PayumExtension;
        $extension->addStorageFactory($factory);

        $reflectedConstraint = (new \ReflectionObject($extension))->getProperty('storagesFactories');
        $reflectedConstraint->setAccessible(true);
        $constraint = $reflectedConstraint->getValue($extension);

        $this->assertEquals($factory, $constraint["theFoo"]);
    }

    /**
     * @test
     */
    public function throwIfTryToAddStorageFactoryWithEmptyName(): void
    {
        $this->expectException(\Payum\Core\Exception\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/The storage factory (Mock|MockObject)_StorageFactoryInterface_/');
        $factoryWithEmptyName = $this->createMock(StorageFactoryInterface::class);
        $factoryWithEmptyName
            ->expects($this->once())
            ->method('getName')
            ->willReturn('')
        ;

        $extension = new PayumExtension;
        $extension->addStorageFactory($factoryWithEmptyName);
    }

    /**
     * @test
     */
    public function throwIfTryToAddStorageGatewayFactoryWithNameAlreadyAdded(): void
    {
        $this->expectExceptionMessage("The storage factory with such name theFoo already registered");
        $this->expectException(\Payum\Core\Exception\InvalidArgumentException::class);
        $factory = $this->createMock(StorageFactoryInterface::class);
        $factory
            ->expects($this->atLeastOnce())
            ->method('getName')
            ->willReturn('theFoo')
        ;

        $extension = new PayumExtension;
        $extension->addStorageFactory($factory);
        $extension->addStorageFactory($factory);
    }

    /**
     * @test
     */
    public function shouldNotAddPayumMappingIfDoctrineBundleNotRegistered(): void
    {
        $container = new ContainerBuilder;
        $container->setParameter('kernel.bundles', array());

        $extension = new PayumExtension;

        $extension->prepend($container);

        $this->assertEmpty($container->getExtensionConfig('doctrine'));
    }

    /**
     * @test
     */
    public function shouldNotAddPayumMappingIfDoctrineBundleRegisteredButDbalNotConfigured(): void
    {
        $extension = new PayumExtension;

        $container = new ContainerBuilder;
        $container->setParameter('kernel.bundles', array('DoctrineBundle' => 'DoctrineBundle'));

        $container->prependExtensionConfig('doctrine', array(
            'orm' => 'not empty',
        ));

        $extension->prepend($container);

        $this->assertEquals(array(
            array(
                'orm' => 'not empty',
            )
        ), $container->getExtensionConfig('doctrine'));
    }

    /**
     * @test
     */
    public function shouldNotAddPayumMappingIfDoctrineBundleRegisteredButOrmNotConfigured(): void
    {
        $extension = new PayumExtension;

        $container = new ContainerBuilder;
        $container->setParameter('kernel.bundles', array('DoctrineBundle' => 'DoctrineBundle'));

        $container->prependExtensionConfig('doctrine', array(
            'dbal' => 'not empty',
        ));

        $extension->prepend($container);

        $this->assertEquals(array(
            array(
                'dbal' => 'not empty',
            )
        ), $container->getExtensionConfig('doctrine'));
    }

    /**
     * @test
     */
    public function shouldAddPayumMappingIfDoctrineBundleRegisteredWithDbalAndOrmConfiguredInSingleConfiguration(): void
    {
        $extension = new PayumExtension;

        $container = new ContainerBuilder;
        $container->setParameter('kernel.bundles', array('DoctrineBundle' => 'DoctrineBundle'));

        $container->prependExtensionConfig('doctrine', array(
            'dbal' => 'not empty',
            'orm' => 'not empty'
        ));

        $extension->prepend($container);

        $rc = new \ReflectionClass('Payum\Core\Gateway');
        $payumRootDir = dirname($rc->getFileName());

        $this->assertEquals(
            array(
                array(
                    'orm' => array('mappings' => array(
                        'payum' => array(
                            'is_bundle' => false,
                            'type' => 'xml',
                            'dir' => $payumRootDir.'/Bridge/Doctrine/Resources/mapping',
                            'prefix' => 'Payum\Core\Model',
                        )
                    )),
                ),
                array(
                    'dbal' => 'not empty',
                    'orm' => 'not empty'
                ),
            ),
            $container->getExtensionConfig('doctrine')
        );
    }

    /**
     * @test
     */
    public function shouldAddPayumMappingIfDoctrineBundleRegisteredWithDbalAndOrmConfiguredInMultipleConfigurations(): void
    {
        $extension = new PayumExtension;

        $container = new ContainerBuilder;
        $container->setParameter('kernel.bundles', array('DoctrineBundle' => 'DoctrineBundle'));

        $container->prependExtensionConfig('doctrine', array(
            'dbal' => 'not empty',
        ));
        $container->prependExtensionConfig('doctrine', array(
            'orm' => 'not empty',
        ));

        $extension->prepend($container);

        $rc = new \ReflectionClass('Payum\Core\Gateway');
        $payumRootDir = dirname($rc->getFileName());

        $this->assertEquals(
            array(
                array(
                    'orm' => array('mappings' => array(
                        'payum' => array(
                            'is_bundle' => false,
                            'type' => 'xml',
                            'dir' => $payumRootDir.'/Bridge/Doctrine/Resources/mapping',
                            'prefix' => 'Payum\Core\Model',
                        )
                    )),
                ),
                array(
                    'orm' => 'not empty'
                ),
                array(
                    'dbal' => 'not empty',
                ),
            ),
            $container->getExtensionConfig('doctrine')
        );
    }

    /**
     * @test
     */
    public function shouldAddGatewaysToBuilder(): void
    {
        $extension = new PayumExtension;
        $extension->addStorageFactory(new FeeStorageFactory());

        $container = new ContainerBuilder;
        $container->setParameter('kernel.debug', true);
        $container->setParameter('kernel.bundles', []);

        $extension->load([
            [
                'security' => array(
                    'token_storage' => array(
                        'Payum\Core\Model\Token' => array(
                            'bar_storage' => ['bar_opt' => 'val']
                        )
                    )
                ),
                'gateways' => array(
                    'a_gateway' => array(
                        'foo' => 'fooVal',
                    ),
                    'another_gateway' => array(
                        'bar' => 'barVal',
                    )
                )
            ]
        ], $container);

        $this->assertTrue($container->hasDefinition('payum.builder'));

        $calls = $container->getDefinition('payum.builder')->getMethodCalls();

        $this->assertNotEmpty(array_filter($calls, static fn (array $call): bool => 'addCoreGatewayFactoryConfig' === $call[0]));

        $addGateway = array_values(array_filter($calls, static fn (array $call): bool => 'addGateway' === $call[0]));

        $this->assertCount(2, $addGateway);

        $this->assertEquals('a_gateway', $addGateway[0][1][0]);
        $this->assertEquals(['foo' => 'fooVal'], $addGateway[0][1][1]);

        $this->assertEquals('another_gateway', $addGateway[1][1][0]);
        $this->assertEquals(['bar' => 'barVal'], $addGateway[1][1][1]);
    }

    public function testShouldRegisterAGatewayByItsConfigClassWithNamedArguments(): void
    {
        $this->skipUnlessPayumSupportsDependencyInjection();

        $container = $this->loadGateways([
            'offline' => [
                'config' => OfflineConfig::class,
                'arguments' => ['paid' => '%env(bool:OFFLINE_PAID)%'],
            ],
        ]);

        $register = array_values(array_filter(
            $container->getDefinition('payum.builder')->getMethodCalls(),
            static fn (array $call): bool => 'registerGateway' === $call[0]
        ));

        $this->assertCount(1, $register);
        $this->assertSame('offline', $register[0][1][0]);
        $this->assertEquals(
            new Definition(OfflineConfig::class, ['$paid' => '%env(bool:OFFLINE_PAID)%']),
            $register[0][1][1]
        );
    }

    public function testThrowIfAGatewaySetsConfigAlongsideOtherOptions(): void
    {
        $this->skipUnlessPayumSupportsDependencyInjection();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The gateway "offline" sets "config", so it only takes "config" and "arguments", but "factory" was given.');

        $this->loadGateways(['offline' => ['config' => OfflineConfig::class, 'factory' => 'offline']]);
    }

    public function testThrowIfTheConfigIsNotAGatewayConfig(): void
    {
        $this->skipUnlessPayumSupportsDependencyInjection();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The "config" of gateway "offline" must be a class implementing');

        $this->loadGateways(['offline' => ['config' => \stdClass::class]]);
    }

    public function testShouldRegisterTheLockingMiddlewareWhenLockingIsOn(): void
    {
        $this->skipUnlessPayumSupportsDependencyInjection();

        $container = $this->loadConfig(['locking' => ['enabled' => true, 'timeout' => 2.0]]);

        $definition = $container->getDefinition('payum.middleware.locking');

        $this->assertSame(\Payum\Core\Middleware\LockingMiddleware::class, $definition->getClass());
        $this->assertEquals([new Reference('lock.factory'), new Reference('payum.static_registry'), 2.0, 300.0], $definition->getArguments());
        $this->assertTrue($definition->hasTag('payum.middleware'));
    }

    public function testShouldRegisterTheIdempotencyStoreOfTheGivenCachePool(): void
    {
        $this->skipUnlessPayumSupportsDependencyInjection();

        $container = $this->loadConfig(['idempotency' => ['cache_pool' => 'cache.app']]);

        $definition = $container->getDefinition('payum.idempotency_store');

        $this->assertSame(\Payum\Core\Idempotency\CacheIdempotencyStore::class, $definition->getClass());
        $this->assertEquals([new Reference('cache.app')], $definition->getArguments());
    }

    public function testShouldKeepReferencesInTheStorageOfReferenceRecords(): void
    {
        $this->skipUnlessPayumSupportsDependencyInjection();

        $container = $this->loadStorages([\Payum\Core\Model\ReferenceRecord::class]);

        $definition = $container->getDefinition('payum.reference_index');

        $this->assertSame(\Payum\Core\Reference\StorageReferenceIndex::class, $definition->getClass());
        $this->assertEquals([new Reference('payum.storage.payum_core_model_referencerecord')], $definition->getArguments());
    }

    public function testShouldLeaveTheReferenceIndexToPayumWithoutAStorageOfReferenceRecords(): void
    {
        $this->skipUnlessPayumSupportsDependencyInjection();

        $container = $this->loadStorages([\Payum\Core\Model\Payment::class]);

        $this->assertFalse($container->hasDefinition('payum.reference_index'));
    }

    public function testThrowIfTwoStoragesHoldReferenceRecords(): void
    {
        $this->skipUnlessPayumSupportsDependencyInjection();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('one storage of reference records');

        $this->loadStorages([\Payum\Core\Model\ReferenceRecord::class, ReferenceRecordSubclass::class]);
    }

    public function testShouldSetTheLayoutOfGatewayTemplates(): void
    {
        $this->skipUnlessPayumSupportsDependencyInjection();

        $container = $this->loadConfig(['templates' => ['layout' => '@PayumCore/fragment.html.twig']]);

        $this->assertContains(['setLayout', ['@PayumCore/fragment.html.twig']], $container->getDefinition('payum.builder')->getMethodCalls());
    }

    public function testShouldKeepPayumsLayoutByDefault(): void
    {
        $container = $this->loadConfig([]);

        $this->assertNotContains('setLayout', array_column($container->getDefinition('payum.builder')->getMethodCalls(), 0));
    }

    public function testShouldCreateRenewalsOfTheGivenClass(): void
    {
        $this->skipUnlessPayumSupportsDependencyInjection();

        $container = $this->loadConfig(['subscriptions' => ['renewal_payment_class' => 'App\Entity\Payment']]);

        $this->assertContains(['setRenewalPaymentClass', ['App\Entity\Payment']], $container->getDefinition('payum.builder')->getMethodCalls());
    }

    public function testShouldCreateRenewalsWithTheGivenFactory(): void
    {
        $this->skipUnlessPayumSupportsDependencyInjection();

        $container = $this->loadConfig(['subscriptions' => ['renewal_payment_factory' => 'app.renewal_factory']]);

        $calls = array_values(array_filter($container->getDefinition('payum.builder')->getMethodCalls(), static fn (array $call): bool => 'setRenewalPaymentFactory' === $call[0]));

        $this->assertEquals([['setRenewalPaymentFactory', [new Reference('app.renewal_factory')]]], $calls);
    }

    public function testThrowIfBothARenewalClassAndFactoryAreSet(): void
    {
        $this->expectException(\Symfony\Component\Config\Definition\Exception\InvalidConfigurationException::class);
        $this->expectExceptionMessage('not both');

        $this->loadConfig(['subscriptions' => ['renewal_payment_class' => 'App\Entity\Payment', 'renewal_payment_factory' => 'app.renewal_factory']]);
    }

    public function testShouldRegisterTheGatewayTypesStoredConfigsName(): void
    {
        $this->skipUnlessPayumSupportsDependencyInjection();

        $extension = new PayumExtension;
        $extension->addStorageFactory(new FeeStorageFactory());

        $container = new ContainerBuilder;
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.bundles', []);

        $extension->load([[
            'security' => ['token_storage' => ['Payum\Core\Model\Token' => ['bar_storage' => ['bar_opt' => 'val']]]],
            'dynamic_gateways' => [
                'config_storage' => ['Payum\Core\Model\GatewayConfig' => ['bar_storage' => ['bar_opt' => 'val']]],
                'types' => ['offline' => OfflineGateway::class],
            ],
        ]], $container);

        $this->assertContains(['addGatewayType', ['offline', OfflineGateway::class]], $container->getDefinition('payum.builder')->getMethodCalls());
    }

    /**
     * @param list<class-string> $modelClasses
     */
    private function loadStorages(array $modelClasses): ContainerBuilder
    {
        $extension = new PayumExtension;
        $extension->addStorageFactory(new FeeStorageFactory());
        $extension->addStorageFactory(new NamedStorageFactory());

        $container = new ContainerBuilder;
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.bundles', []);

        $extension->load([[
            'security' => ['token_storage' => ['Payum\Core\Model\Token' => ['bar_storage' => ['bar_opt' => 'val']]]],
            'storages' => array_fill_keys($modelClasses, ['named_storage' => []]),
        ]], $container);

        return $container;
    }

    private function loadConfig(array $config): ContainerBuilder
    {
        $extension = new PayumExtension;
        $extension->addStorageFactory(new FeeStorageFactory());

        $container = new ContainerBuilder;
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.bundles', []);

        $extension->load([$config + [
            'security' => ['token_storage' => ['Payum\Core\Model\Token' => ['bar_storage' => ['bar_opt' => 'val']]]],
        ]], $container);

        return $container;
    }

    private function loadGateways(array $gateways): ContainerBuilder
    {
        $extension = new PayumExtension;
        $extension->addStorageFactory(new FeeStorageFactory());

        $container = new ContainerBuilder;
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.bundles', []);

        $extension->load([[
            'security' => ['token_storage' => ['Payum\Core\Model\Token' => ['bar_storage' => ['bar_opt' => 'val']]]],
            'gateways' => $gateways,
        ]], $container);

        return $container;
    }

    private function skipUnlessPayumSupportsDependencyInjection(): void
    {
        if (! PayumVersion::supportsDependencyInjection()) {
            $this->markTestSkipped('Needs payum/core 2.0 or later.');
        }
    }
}

class FeeStorageFactory implements StorageFactoryInterface
{
    public function create(ContainerBuilder $container, $modelClass, array $config): string
    {
        return 'aStorageId';
    }

    public function getName(): string
    {
        return 'bar_storage';
    }

    public function addConfiguration(ArrayNodeDefinition $builder): void
    {
        $builder
            ->children()
            ->scalarNode('bar_opt')->isRequired()->cannotBeEmpty()->end()
            ->end()
        ;
    }
}

class NamedStorageFactory implements StorageFactoryInterface
{
    public function create(ContainerBuilder $container, $modelClass, array $config): string
    {
        $storageId = 'payum.storage.'.strtolower(str_replace('\\', '_', $modelClass));
        $container->setDefinition($storageId, new Definition(\stdClass::class));

        return $storageId;
    }

    public function getName(): string
    {
        return 'named_storage';
    }

    public function addConfiguration(ArrayNodeDefinition $builder): void
    {
    }
}

if (class_exists(\Payum\Core\Model\ReferenceRecord::class)) {
    class ReferenceRecordSubclass extends \Payum\Core\Model\ReferenceRecord
    {
    }
}
