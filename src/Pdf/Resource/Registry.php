<?php

namespace OneToMany\FileBundle\Pdf\Resource;

use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Pdf\Contract\Bridge\ProviderInterface;

use function sprintf;
use function strtolower;
use function trim;

final readonly class Registry
{
    /**
     * @var array<non-empty-lowercase-string, ProviderInterface>
     */
    private array $providers;

    /**
     * @param iterable<ProviderInterface> $providers
     *
     * @throws InvalidArgumentException when a provider is already registered
     */
    public function __construct(iterable $providers)
    {
        $indexedProviders = [];

        foreach ($providers as $provider) {
            $name = self::validateProvider($provider::getProvider());

            if (isset($indexedProviders[$name])) {
                throw new InvalidArgumentException(sprintf('The "%s" provider is already registered.', $name));
            }

            $indexedProviders[$name] = $provider;
        }

        $this->providers = $indexedProviders;
    }

    /**
     * @throws InvalidArgumentException when a provider is not registered
     */
    public function get(string $provider): ProviderInterface
    {
        $provider = self::validateProvider($provider);

        return $this->providers[$provider]
            ?? throw new InvalidArgumentException(sprintf('The "%s" provider is not registered.', $provider));
    }

    /**
     * @return non-empty-lowercase-string
     *
     * @throws InvalidArgumentException when the provider is empty
     */
    public static function validateProvider(string $provider): string
    {
        if ('' === $provider = strtolower(trim($provider))) {
            throw new InvalidArgumentException('The provider cannot be empty.');
        }

        return $provider;
    }
}
