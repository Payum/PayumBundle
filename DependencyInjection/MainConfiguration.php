<?php
namespace Payum\Bundle\PayumBundle\DependencyInjection;

use Payum\Bundle\PayumBundle\DependencyInjection\Factory\Storage\StorageFactoryInterface;
use Payum\Core\Exception\LogicException;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Payum\Core\Model\GatewayConfigInterface;
use Payum\Core\Security\TokenInterface;

class MainConfiguration implements ConfigurationInterface
{
    /**
     * @var StorageFactoryInterface[]
     */
    protected array $storageFactories = array();

    /**
     * @param StorageFactoryInterface[] $storageFactories
     */
    public function __construct(array $storageFactories)
    {
        foreach ($storageFactories as $storageFactory) {
            $this->storageFactories[$storageFactory->getName()] = $storageFactory;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tb = new TreeBuilder('payum');
        $rootNode = $tb->getRootNode();

        $securityNode = $rootNode->children()
            ->arrayNode('security')->isRequired()
        ;
        $this->addSecuritySection($securityNode);

        $dynamicGatewaysNode = $rootNode->children()
            ->arrayNode('dynamic_gateways')
        ;
        $this->addDynamicGatewaysSection($dynamicGatewaysNode);

        $rootNode
            ->children()
            ->arrayNode('gateways')
                ->useAttributeAsKey('name')
                ->prototype('variable')
                ->treatNullLike([])
        ;
        
        $this->addStoragesSection($rootNode);
        $this->addLockingSection($rootNode);
        $this->addIdempotencySection($rootNode);
        $this->addTemplatesSection($rootNode);
        $this->addSubscriptionsSection($rootNode);

        return $tb;
    }

    /**
     * payum/core 2.x: the layout every gateway template extends.
     */
    protected function addTemplatesSection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode->children()
            ->arrayNode('templates')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('layout')->defaultNull()->info('A Twig template name, such as "@PayumCore/fragment.html.twig" or "payment/layout.html.twig". Null keeps Payum\'s own layout.')->end()
                ->end()
            ->end()
        ;
    }

    /**
     * payum/core 2.x: what Payum creates for each renewal a gateway reports.
     */
    protected function addSubscriptionsSection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode->children()
            ->arrayNode('subscriptions')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('renewal_payment_class')->defaultNull()->info('The payment class renewals are created as. It needs a storage.')->end()
                    ->scalarNode('renewal_payment_factory')->defaultNull()->info('The id of a service implementing Payum\\Core\\Subscription\\RenewalPaymentFactoryInterface.')->end()
                ->end()
                ->validate()
                    ->ifTrue(static fn (array $v): bool => null !== $v['renewal_payment_class'] && null !== $v['renewal_payment_factory'])
                    ->thenInvalid('Set "renewal_payment_class" or "renewal_payment_factory", not both: a factory decides the class itself.')
                ->end()
            ->end()
        ;
    }

    /**
     * payum/core 2.x: lets one command at a time work on a payment, with Symfony Lock.
     */
    protected function addLockingSection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode->children()
            ->arrayNode('locking')
                ->canBeEnabled()
                ->children()
                    ->scalarNode('lock_factory')->defaultValue('lock.factory')->cannotBeEmpty()->end()
                    ->floatNode('timeout')->defaultValue(10.0)->end()
                    ->floatNode('ttl')->defaultValue(300.0)->end()
                ->end()
            ->end()
        ;
    }

    /**
     * payum/core 2.x: where idempotency records are kept. Without it Payum keeps them in memory, so a key
     * is only recognised within one PHP process.
     */
    protected function addIdempotencySection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode->children()
            ->arrayNode('idempotency')
                ->children()
                    ->scalarNode('cache_pool')->defaultNull()->end()
                    ->scalarNode('dbal_connection')->defaultNull()->end()
                    ->scalarNode('table')->defaultValue('payum_idempotency_record')->cannotBeEmpty()->end()
                    ->scalarNode('service')->defaultNull()->end()
                ->end()
                ->validate()
                    ->ifTrue(static fn (array $v): bool => 1 !== count(array_filter([$v['cache_pool'], $v['dbal_connection'], $v['service']])))
                    ->thenInvalid('Set exactly one of "cache_pool", "dbal_connection" or "service".')
                ->end()
            ->end()
        ;
    }

    protected function addStoragesSection(ArrayNodeDefinition $rootPrototypeNode): void
    {
        $storageNode = $rootPrototypeNode->children()
                ->arrayNode('storages')
                ->validate()
                    ->ifTrue(function($v) {
                        $storages = $v;
                        unset($storages['extension']);

                        foreach($storages as $key => $value) {
                            if (false === class_exists($key)) {
                                throw new LogicException(sprintf(
                                    'The storage entry must be a valid model class. It is set %s',
                                    $key
                                ));
                            }
                        }
                    
                        return false;
                    })
                    ->thenInvalid('A message')
                ->end()
                ->useAttributeAsKey('key')
                ->prototype('array')
        ;

        $storageNode
            ->validate()
                ->ifTrue(function($v) {
                    $storages = $v;
                    unset($storages['extension']);

                    if (count($storages) === 0) {
                        throw new LogicException('At least one storage must be configured.');
                    }
                    if (count($storages) > 1) {
                        throw new LogicException('Only one storage per entry could be selected');
                    }
                    
                    return false;
                })
                ->thenInvalid('A message')
            ->end()
        ;

        $storageNode->children()
            ->arrayNode('extension')
                ->addDefaultsIfNotSet()
                ->children()
                    ->booleanNode('all')->defaultValue(true)->end()
                    ->arrayNode('gateways')
                        ->useAttributeAsKey('key')
                        ->prototype('scalar')
                    ->end()->end()
                    ->arrayNode('factories')
                        ->useAttributeAsKey('key')
                        ->prototype('scalar')
                    ->end()->end()
                ->end()
            ->end()
        ->end();
        
        foreach ($this->storageFactories as $factory) {
            $factory->addConfiguration(
                $storageNode->children()->arrayNode($factory->getName())
            );
        }
    }

    protected function addSecuritySection(ArrayNodeDefinition $securityNode): void
    {
        $storageNode = $securityNode->children()
            ->arrayNode('token_storage')
            ->isRequired()
            ->validate()
            ->ifTrue(function($v) {
                foreach($v as $key => $value) {
                    if (false === class_exists($key)) {
                        throw new LogicException(sprintf(
                            'The storage entry must be a valid model class. It is set %s',
                            $key
                        ));
                    }

                    $rc = new \ReflectionClass($key);
                    if (false === $rc->implementsInterface(TokenInterface::class)) {
                        throw new LogicException('The token class must implement `Payum\Core\Security\TokenInterface` interface');
                    }

                    if (count($v) > 1) {
                        throw new LogicException('Only one token storage could be configured.');
                    }
                }

                return false;
            })
            ->thenInvalid('A message')
            ->end()
            ->useAttributeAsKey('key')
            ->prototype('array')
        ;

        $storageNode
            ->validate()
            ->ifTrue(function($v) {
                if (count($v) === 0) {
                    throw new LogicException('At least one storage must be configured.');
                }
                if (count($v) > 1) {
                    throw new LogicException('Only one storage per entry could be selected');
                }

                return false;
            })
            ->thenInvalid('A message')
            ->end()
        ;

        foreach ($this->storageFactories as $factory) {
            $factory->addConfiguration(
                $storageNode->children()->arrayNode($factory->getName())
            );
        }
    }

    protected function addDynamicGatewaysSection(ArrayNodeDefinition $dynamicGatewaysNode): void
    {
        $dynamicGatewaysNode->children()
            ->booleanNode('sonata_admin')->defaultFalse()
        ;

        // payum/core 2.x: the gateway class a stored config's "type" option names
        $dynamicGatewaysNode->children()
            ->arrayNode('types')
                ->useAttributeAsKey('type')
                ->scalarPrototype()->end()
            ->end()
        ;

        $storageNode = $dynamicGatewaysNode->children()
            ->arrayNode('config_storage')
            ->isRequired()
            ->validate()
            ->ifTrue(function($v) {
                foreach($v as $key => $value) {
                    if (false === class_exists($key)) {
                        throw new LogicException(sprintf(
                            'The storage entry must be a valid model class. It is set %s',
                            $key
                        ));
                    }

                    $rc = new \ReflectionClass($key);
                    if (false === $rc->implementsInterface(GatewayConfigInterface::class)) {
                        throw new LogicException('The config class must implement `Payum\Core\Model\GatewayConfigInterface` interface');
                    }

                    if (count($v) > 1) {
                        throw new LogicException('Only one config storage could be configured.');
                    }
                }

                return false;
            })
            ->thenInvalid('A message')
            ->end()
            ->useAttributeAsKey('key')
            ->prototype('array')
        ;

        $storageNode
            ->validate()
            ->ifTrue(function($v) {
                if (count($v) === 0) {
                    throw new LogicException('At least one storage must be configured.');
                }
                if (count($v) > 1) {
                    throw new LogicException('Only one storage per entry could be selected');
                }

                return false;
            })
            ->thenInvalid('A message')
            ->end()
        ;

        $encryptionNode = $dynamicGatewaysNode->children()->arrayNode('encryption');
        $this->addCypherKeys($encryptionNode);
        $encryptionNode->validate()
            ->ifTrue(static fn (array $v): bool => isset($v['previous']) && ! isset($v['defuse_secret_key']) && ! isset($v['halite_key']))
            ->thenInvalid('"previous" needs a "defuse_secret_key" or "halite_key" to re-encrypt the gateway configs with.')
        ;

        $previousNode = $encryptionNode->children()->arrayNode('previous');
        $this->addCypherKeys($previousNode);
        $previousNode->validate()
            ->ifTrue(static fn (array $v): bool => ! isset($v['defuse_secret_key']) && ! isset($v['halite_key']))
            ->thenInvalid('Set "defuse_secret_key" or "halite_key" in "previous".')
        ;

        foreach ($this->storageFactories as $factory) {
            $factory->addConfiguration(
                $storageNode->children()->arrayNode($factory->getName())
            );
        }
    }

    private function addCypherKeys(ArrayNodeDefinition $node): void
    {
        $node
            ->children()
                ->scalarNode('defuse_secret_key')->cannotBeEmpty()->end()
                ->scalarNode('halite_key')->cannotBeEmpty()->end()
            ->end()
            ->validate()
                ->ifTrue(static fn (array $v): bool => isset($v['defuse_secret_key'], $v['halite_key']))
                ->thenInvalid('Set either "defuse_secret_key" or "halite_key", not both.')
        ;
    }
}
