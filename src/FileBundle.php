<?php

namespace OneToMany\FileBundle;

use OneToMany\FileBundle\DataUri\Command\EncodeFileCommand;
use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\DataUri\Serializer\TemporaryFileNormalizer;
use OneToMany\FileBundle\Exif\Contract\Reader\ExifReaderInterface;
use OneToMany\FileBundle\Exif\Contract\Reader\ExifTagReaderInterface;
use OneToMany\FileBundle\Exif\Reader\ExifTagReader;
use OneToMany\FileBundle\Exif\Reader\NativeExifReader;
use OneToMany\FileBundle\Pdf\Bridge\Mock\FileClient as MockFileClient;
use OneToMany\FileBundle\Pdf\Bridge\Poppler\FileClient as PopplerFileClient;
use OneToMany\FileBundle\Pdf\Contract\Client\FileClientInterface;
use OneToMany\FileBundle\Pdf\Contract\PdfClientInterface;
use OneToMany\FileBundle\Pdf\PdfClient;
use OneToMany\FileBundle\Pdf\Resource\Registry;
use OneToMany\FileBundle\Storage\Bridge\Amazon\FileClient as AmazonStorageFileClient;
use OneToMany\FileBundle\Storage\Bridge\Amazon\S3Client;
use OneToMany\FileBundle\Storage\Bridge\Mock\FileClient as MockStorageFileClient;
use OneToMany\FileBundle\Storage\Contract\Client\FileClientInterface as StorageFileClientInterface;
use OneToMany\FileBundle\Storage\Contract\StorageClientInterface;
use OneToMany\FileBundle\Storage\Resource\Registry as StorageRegistry;
use OneToMany\FileBundle\Storage\StorageClient;
use OneToMany\FileBundle\Twig\FilesizeExtension;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_locator;

class FileBundle extends AbstractBundle
{
    protected string $extensionAlias = 'onetomany_file';

    /**
     * @see Symfony\Component\HttpKernel\Bundle\BundleInterface
     */
    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container
            ->registerForAutoconfiguration(FileClientInterface::class)
            ->addTag('onetomany.file.pdf_file_client');

        $container
            ->registerForAutoconfiguration(StorageFileClientInterface::class)
            ->addTag('onetomany.file.storage_file_client');
    }

    /**
     * @see Symfony\Component\Config\Definition\ConfigurableInterface
     *
     * @param DefinitionConfigurator<'array'> $definition
     */
    #[\Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition
            ->rootNode()
                ->addDefaultsIfNotSet()
                ->children()
                    ->arrayNode('pdf_client')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->stringNode('vendor')
                                ->cannotBeEmpty()
                                ->defaultValue('poppler')
                            ->end()
                            ->arrayNode('poppler_client')
                                ->addDefaultsIfNotSet()
                                ->children()
                                    ->stringNode('pdfinfo_executable')
                                        ->cannotBeEmpty()
                                        ->defaultValue('pdfinfo')
                                    ->end()
                                    ->stringNode('pdftoppm_executable')
                                        ->cannotBeEmpty()
                                        ->defaultValue('pdftoppm')
                                    ->end()
                                    ->stringNode('pdftotext_executable')
                                        ->cannotBeEmpty()
                                        ->defaultValue('pdftotext')
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                    ->arrayNode('storage_client')
                        ->canBeEnabled()
                        ->validate()
                            ->ifTrue(static fn (array $v) => $v['enabled'] && null === $v['vendor'])
                            ->thenInvalid('The "vendor" option is required when the storage client is enabled.')
                        ->end()
                        ->children()
                            ->stringNode('vendor')
                                ->cannotBeEmpty()
                                ->defaultNull()
                            ->end()
                            ->stringNode('bucket')
                                ->cannotBeEmpty()
                                ->defaultValue('@@not-a-real-bucket')
                            ->end()
                            ->stringNode('custom_url')
                                ->defaultNull()
                            ->end()
                            ->integerNode('signed_url_lifetime')
                                ->min(1)
                                ->max(604800)
                                ->defaultValue(3600)
                            ->end()
                            ->arrayNode('amazon_client')
                                ->addDefaultsIfNotSet()
                                ->children()
                                    ->stringNode('bucket')
                                        ->cannotBeEmpty()
                                        ->defaultNull()
                                    ->end()
                                    ->stringNode('custom_url')
                                        ->defaultNull()
                                    ->end()
                                    ->integerNode('signed_url_lifetime')
                                        ->min(1)
                                        ->max(604800)
                                        ->defaultNull()
                                    ->end()
                                    ->enumNode('version')
                                        ->info('Only exists for compatibility with the AWS SDK, S3 has a single version')
                                        ->values(['latest', '2006-03-01'])
                                        ->defaultValue('latest')
                                    ->end()
                                    ->stringNode('region')
                                        ->cannotBeEmpty()
                                        ->defaultValue('us-east-1')
                                    ->end()
                                    ->stringNode('endpoint')
                                        ->defaultNull()
                                    ->end()
                                    ->booleanNode('use_path_style_endpoint')
                                        ->defaultFalse()
                                    ->end()
                                    ->arrayNode('credentials')
                                        ->addDefaultsIfNotSet()
                                        ->children()
                                            ->stringNode('key')
                                                ->defaultNull()
                                            ->end()
                                            ->stringNode('secret')
                                                ->defaultNull()
                                            ->end()
                                            ->stringNode('token')
                                                ->defaultNull()
                                            ->end()
                                        ->end()
                                    ->end()
                                    ->integerNode('retries')
                                        ->min(0)
                                        ->defaultValue(3)
                                    ->end()
                                    ->arrayNode('http')
                                        ->addDefaultsIfNotSet()
                                        ->children()
                                            ->floatNode('connect_timeout')
                                                ->min(0)
                                                ->defaultNull()
                                            ->end()
                                            ->floatNode('timeout')
                                                ->min(0)
                                                ->defaultNull()
                                            ->end()
                                        ->end()
                                    ->end()
                                ->end()
                            ->end()
                            ->arrayNode('mock_client')
                                ->addDefaultsIfNotSet()
                                ->children()
                                    ->stringNode('bucket')
                                        ->cannotBeEmpty()
                                        ->defaultNull()
                                    ->end()
                                    ->stringNode('custom_url')
                                        ->defaultNull()
                                    ->end()
                                    ->integerNode('signed_url_lifetime')
                                        ->min(1)
                                        ->max(604800)
                                        ->defaultNull()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @see Symfony\Component\DependencyInjection\Extension\ConfigurableExtensionInterface
     *
     * @param array{
     *   pdf_client: array{
     *     vendor: non-empty-lowercase-string,
     *     poppler_client: array{
     *       pdfinfo_executable: non-empty-string,
     *       pdftoppm_executable: non-empty-string,
     *       pdftotext_executable: non-empty-string,
     *     },
     *   },
     *   storage_client: array{
     *     enabled: bool,
     *     vendor: ?non-empty-lowercase-string,
     *     bucket: non-empty-string,
     *     custom_url: ?non-empty-string,
     *     signed_url_lifetime: positive-int,
     *     amazon_client: array{
     *       bucket: ?non-empty-string,
     *       custom_url: ?non-empty-string,
     *       signed_url_lifetime: ?positive-int,
     *       version: 'latest'|'2006-03-01',
     *       region: non-empty-string,
     *       endpoint: ?string,
     *       use_path_style_endpoint: bool,
     *       credentials: array{
     *         key: ?string,
     *         secret: ?string,
     *         token: ?string,
     *       },
     *       retries: non-negative-int,
     *       http: array{
     *         connect_timeout: ?float,
     *         timeout: ?float,
     *       },
     *     },
     *     mock_client: array{
     *       bucket: ?non-empty-string,
     *       custom_url: ?non-empty-string,
     *       signed_url_lifetime: ?positive-int,
     *     },
     *   },
     * } $config
     */
    #[\Override]
    public function loadExtension(
        array $config,
        ContainerConfigurator $container,
        ContainerBuilder $builder,
    ): void {
        $container
            ->services()
                // Data URI
                ->set(DataDecoder::class)
                ->set(EncodeFileCommand::class)
                    ->tag('console.command')
                    ->arg('$dataDecoder', service(DataDecoder::class))
                ->set(TemporaryFileNormalizer::class)
                    ->tag('serializer.denormalizer')
                    ->tag('serializer.normalizer')
                    ->arg('$dataDecoder', service(DataDecoder::class))

                // EXIF
                ->set(NativeExifReader::class)
                    ->alias(ExifReaderInterface::class, service(NativeExifReader::class))
                ->set(ExifTagReader::class)
                    ->arg('$reader', service(ExifReaderInterface::class))
                    ->alias(ExifTagReaderInterface::class, service(ExifTagReader::class))

                // PDF
                ->set(Registry::class)
                    ->arg('$files', tagged_locator('onetomany.file.pdf_file_client', 'vendor'))
                ->set(PdfClient::class)
                    ->arg('$vendor', $config['pdf_client']['vendor'])
                    ->arg('$registry', service(Registry::class))
                    ->alias(PdfClientInterface::class, service(PdfClient::class))
                ->set(MockFileClient::class)
                    ->tag('onetomany.file.pdf_file_client', ['vendor' => 'mock'])
                ->set(PopplerFileClient::class)
                    ->tag('onetomany.file.pdf_file_client', ['vendor' => 'poppler'])
                    ->arg('$pdfInfoExecutable', $config['pdf_client']['poppler_client']['pdfinfo_executable'])
                    ->arg('$pdfToPpmExecutable', $config['pdf_client']['poppler_client']['pdftoppm_executable'])
                    ->arg('$pdfToTextExecutable', $config['pdf_client']['poppler_client']['pdftotext_executable'])

                // Twig
                ->set(FilesizeExtension::class)
                    ->tag('twig.extension')
        ;

        $storageConfig = $config['storage_client'];

        if ($storageConfig['enabled']) {
            $container
                ->services()
                    // Storage Client
                    ->set(StorageRegistry::class)
                        ->arg('$files', tagged_locator('onetomany.file.storage_file_client', 'vendor'))
                    ->set(StorageClient::class)
                        ->arg('$vendor', $storageConfig['vendor'])
                        ->arg('$registry', service(StorageRegistry::class))
                        ->alias(StorageClientInterface::class, service(StorageClient::class))

                    // Amazon S3
                    ->set(S3Client::class)
                        ->arg('$region', $storageConfig['amazon_client']['region'])
                        ->arg('$key', $storageConfig['amazon_client']['credentials']['key'])
                        ->arg('$secret', $storageConfig['amazon_client']['credentials']['secret'])
                        ->arg('$token', $storageConfig['amazon_client']['credentials']['token'])
                        ->arg('$endpoint', $storageConfig['amazon_client']['endpoint'])
                        ->arg('$usePathStyleEndpoint', $storageConfig['amazon_client']['use_path_style_endpoint'])
                        ->arg('$retries', $storageConfig['amazon_client']['retries'])
                        ->arg('$connectTimeout', $storageConfig['amazon_client']['http']['connect_timeout'])
                        ->arg('$timeout', $storageConfig['amazon_client']['http']['timeout'])
                        ->arg('$httpClient', service('http_client')->nullOnInvalid())

                    // File Clients
                    ->set(AmazonStorageFileClient::class)
                        ->tag('onetomany.file.storage_file_client', ['vendor' => 'amazon'])
                        ->arg('$s3Client', service(S3Client::class))
                        ->arg('$bucket', $storageConfig['amazon_client']['bucket'] ?? $storageConfig['bucket'])
                        ->arg('$customUrl', $storageConfig['amazon_client']['custom_url'] ?? $storageConfig['custom_url'])
                        ->arg('$signedUrlLifetime', $storageConfig['amazon_client']['signed_url_lifetime'] ?? $storageConfig['signed_url_lifetime'])
                    ->set(MockStorageFileClient::class)
                        ->tag('onetomany.file.storage_file_client', ['vendor' => 'mock'])
                        ->arg('$bucket', $storageConfig['mock_client']['bucket'] ?? $storageConfig['bucket'])
                        ->arg('$customUrl', $storageConfig['mock_client']['custom_url'] ?? $storageConfig['custom_url'])
                        ->arg('$signedUrlLifetime', $storageConfig['mock_client']['signed_url_lifetime'] ?? $storageConfig['signed_url_lifetime'])
            ;
        }
    }
}
