<?php

namespace OneToMany\FileBundle\Tests;

use OneToMany\FileBundle\DataUri\Command\EncodeFileCommand;
use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\DataUri\Serializer\TemporaryFileNormalizer;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exif\Contract\Reader\ExifReaderInterface;
use OneToMany\FileBundle\Exif\Contract\Reader\ExifTagReaderInterface;
use OneToMany\FileBundle\Exif\Reader\ExifTagReader;
use OneToMany\FileBundle\Exif\Reader\NativeExifReader;
use OneToMany\FileBundle\FileBundle;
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
use OneToMany\FileBundle\Tests\Fixture\FileServicesConsumer;
use OneToMany\FileBundle\Tests\Pdf\Fixture\Bridge\Imagick\FileClient as ImagickFileClient;
use OneToMany\FileBundle\Tests\Storage\Fixture\Bridge\Dropbox\FileClient as DropboxFileClient;
use OneToMany\FileBundle\Twig\FilesizeExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;
use Symfony\Component\Console\DependencyInjection\AddConsoleCommandPass;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function sys_get_temp_dir;

#[Group('UnitTests')]
#[Group('BundleTests')]
final class FileBundleTest extends TestCase
{
    public function testGettingExtensionAlias(): void
    {
        $this->assertSame('onetomany_file', new FileBundle()->getContainerExtension()?->getAlias());
    }

    public function testRegisteringDataUriServices(): void
    {
        $container = $this->loadExtension();

        $this->assertTrue($container->hasDefinition(DataDecoder::class));
        $this->assertTrue($container->getDefinition(EncodeFileCommand::class)->hasTag('console.command'));
        $this->assertTrue($container->getDefinition(TemporaryFileNormalizer::class)->hasTag('serializer.denormalizer'));
        $this->assertTrue($container->getDefinition(TemporaryFileNormalizer::class)->hasTag('serializer.normalizer'));
    }

    public function testRegisteringExifServices(): void
    {
        $container = $this->loadExtension();

        $this->assertTrue($container->hasDefinition(ExifTagReader::class));
        $this->assertTrue($container->hasDefinition(NativeExifReader::class));
        $this->assertSame(NativeExifReader::class, $container->getAlias(ExifReaderInterface::class)->__toString());
        $this->assertSame(ExifTagReader::class, $container->getAlias(ExifTagReaderInterface::class)->__toString());
    }

    public function testRegisteringPdfServices(): void
    {
        $container = $this->loadExtension();

        $this->assertTrue($container->getDefinition(MockFileClient::class)->hasTag('onetomany.file.pdf_file_client'));
        $this->assertTrue($container->getDefinition(PopplerFileClient::class)->hasTag('onetomany.file.pdf_file_client'));
        $this->assertTrue($container->hasDefinition(Registry::class));
        $this->assertSame('poppler', $container->getDefinition(PdfClient::class)->getArgument('$vendor'));
        $this->assertSame(PdfClient::class, $container->getAlias(PdfClientInterface::class)->__toString());
        $this->assertTrue($container->getAutoconfiguredInstanceof()[FileClientInterface::class]->hasTag('onetomany.file.pdf_file_client'));
    }

    public function testRegisteringTwigServices(): void
    {
        $this->assertTrue($this->loadExtension()->getDefinition(FilesizeExtension::class)->hasTag('twig.extension'));
    }

    public function testServicesCanBeAutowired(): void
    {
        $container = $this->loadExtension();

        $container
            ->register(FileServicesConsumer::class)
            ->setAutowired(true)
            ->setPublic(true);

        $container->compile();

        $consumer = $container->get(FileServicesConsumer::class);

        $this->assertInstanceOf(FileServicesConsumer::class, $consumer);
        $this->assertInstanceOf(ExifTagReader::class, $consumer->exifTagReader);
        $this->assertInstanceOf(PdfClient::class, $consumer->pdfClient);
    }

    public function testEncodeFileCommandIsRegisteredWithConsole(): void
    {
        $container = $this->loadExtension();
        $container->addCompilerPass(new AddConsoleCommandPass());
        $container->compile();

        $commandLoader = $container->get('console.command_loader');
        $this->assertInstanceOf(CommandLoaderInterface::class, $commandLoader);

        $application = new Application();
        $application->setCommandLoader($commandLoader);

        $command = $application->find('data-uri:encode-file');
        $this->assertSame('Outputs a file as a base64 encoded data URI', $command->getDescription());

        $commandTester = new CommandTester($command);

        $this->assertSame(Command::SUCCESS, $commandTester->execute(['path' => __FILE__]));
        $this->assertSame(new DataDecoder()->decode(__FILE__)->toDataUri(), $commandTester->getDisplay());
    }

    public function testConfiguredPdfVendorIsUsedByAutowiredClient(): void
    {
        $container = $this->loadExtension([
            'pdf_client' => [
                'vendor' => 'mock',
            ],
        ]);

        $container->getAlias(PdfClientInterface::class)->setPublic(true);
        $container->compile();

        $client = $container->get(PdfClientInterface::class);

        $this->assertInstanceOf(PdfClient::class, $client);
        $this->assertSame(__FILE__, $client->files->read(__FILE__)->path);
    }

    public function testConfiguredThirdPartyPdfVendorIsAutowired(): void
    {
        $container = $this->loadExtension([
            'pdf_client' => [
                'vendor' => 'imagick',
            ],
        ]);

        $container
            ->register(ImagickFileClient::class)
            ->setAutoconfigured(true);

        $container
            ->getAlias(PdfClientInterface::class)
            ->setPublic(true);

        $container->compile();

        $client = $container->get(PdfClientInterface::class);

        $this->assertInstanceOf(PdfClient::class, $client);
        $this->assertSame(1, $client->files->read(__FILE__)->pageCount);
    }

    public function testConfiguringPopplerExecutables(): void
    {
        $container = $this->loadExtension([
            'pdf_client' => [
                'poppler_client' => [
                    'pdfinfo_executable' => '/bin/pdfinfo',
                    'pdftoppm_executable' => '/bin/pdftoppm',
                    'pdftotext_executable' => '/bin/pdftotext',
                ],
            ],
        ]);

        $client = $container->getDefinition(PopplerFileClient::class);

        $this->assertSame('/bin/pdfinfo', $client->getArgument('$pdfInfoExecutable'));
        $this->assertSame('/bin/pdftoppm', $client->getArgument('$pdfToPpmExecutable'));
        $this->assertSame('/bin/pdftotext', $client->getArgument('$pdfToTextExecutable'));
    }

    public function testStorageServicesAreNotRegisteredByDefault(): void
    {
        $container = $this->loadExtension();

        $this->assertFalse($container->hasAlias(StorageClientInterface::class));
        $this->assertFalse($container->hasDefinition(StorageClient::class));
        $this->assertFalse($container->hasDefinition(StorageRegistry::class));
        $this->assertFalse($container->hasDefinition(S3Client::class));
        $this->assertFalse($container->hasDefinition(AmazonStorageFileClient::class));
        $this->assertFalse($container->hasDefinition(MockStorageFileClient::class));
    }

    /**
     * @param false|array<string, mixed> $config
     */
    #[DataProvider('providerDisabledStorageConfig')]
    public function testStorageServicesAreNotRegisteredWhenDisabled(false|array $config): void
    {
        $this->assertFalse($this->loadExtension(['storage_client' => $config])->hasAlias(StorageClientInterface::class));
    }

    /**
     * @return list<array{false|array<string, mixed>}>
     */
    public static function providerDisabledStorageConfig(): array
    {
        return [
            [false],
            [['enabled' => false]],
            [['enabled' => false, 'vendor' => 'mock']],
        ];
    }

    public function testRegisteringStorageServices(): void
    {
        $container = $this->loadExtension([
            'storage_client' => [
                'vendor' => 'mock',
            ],
        ]);

        $this->assertTrue($container->getDefinition(AmazonStorageFileClient::class)->hasTag('onetomany.file.storage_file_client'));
        $this->assertTrue($container->getDefinition(MockStorageFileClient::class)->hasTag('onetomany.file.storage_file_client'));
        $this->assertTrue($container->hasDefinition(StorageRegistry::class));
        $this->assertSame('mock', $container->getDefinition(StorageClient::class)->getArgument('$vendor'));
        $this->assertSame(StorageClient::class, $container->getAlias(StorageClientInterface::class)->__toString());
        $this->assertTrue($container->getAutoconfiguredInstanceof()[StorageFileClientInterface::class]->hasTag('onetomany.file.storage_file_client'));
    }

    /**
     * @param class-string<StorageFileClientInterface> $class
     */
    #[DataProvider('providerStorageVendorAndClass')]
    public function testConfiguredStorageVendorIsUsed(
        string $vendor,
        string $class,
    ): void {
        $storageClient = $this->createStorageClient([
            'vendor' => $vendor,
            'amazon_client' => [
                'credentials' => [
                    'key' => 'key',
                    'secret' => 'secret',
                ],
            ],
        ]);

        $this->assertSame($vendor, $storageClient->vendor);
        $this->assertInstanceOf($class, $storageClient->files);
    }

    /**
     * @param class-string<StorageFileClientInterface> $class
     */
    #[DataProvider('providerStorageVendorAndClass')]
    public function testConfiguredStorageVendorCanBeEnvironmentVariable(
        string $vendor,
        string $class,
    ): void {
        $_ENV['STORAGE_VENDOR'] = $vendor;

        try {
            $storageClient = $this->createStorageClient([
                'vendor' => '%env(STORAGE_VENDOR)%',
                'amazon_client' => [
                    'credentials' => [
                        'key' => 'key',
                        'secret' => 'secret',
                    ],
                ],
            ]);

            $this->assertSame($vendor, $storageClient->vendor);
            $this->assertInstanceOf($class, $storageClient->files);
        } finally {
            unset($_ENV['STORAGE_VENDOR']);
        }
    }

    /**
     * @return list<array{non-empty-lowercase-string, class-string<StorageFileClientInterface>}>
     */
    public static function providerStorageVendorAndClass(): array
    {
        return [
            ['amazon', AmazonStorageFileClient::class],
            ['mock', MockStorageFileClient::class],
        ];
    }

    public function testConfiguredThirdPartyStorageVendorIsAutowired(): void
    {
        $container = $this->createStorageContainer([
            'vendor' => 'dropbox',
        ]);

        $container
            ->register(DropboxFileClient::class)
            ->setAutoconfigured(true)
            ->setArgument('$bucket', 'bucket')
            ->setArgument('$customUrl', null)
            ->setArgument('$signedUrlLifetime', 3600);

        $this->assertInstanceOf(DropboxFileClient::class, $this->getStorageClient($container)->files);
    }

    public function testConfiguredStorageVendorMustExist(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('A storage client for the vendor "invalid" could not be found.');

        $this->createStorageClient(['vendor' => 'invalid']);
    }

    #[DataProvider('providerMissingCredentials')]
    public function testAmazonStorageClientRequiresCredentials(
        ?string $key,
        ?string $secret,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The key and secret used to sign requests cannot be empty.');

        $this->createStorageClient([
            'vendor' => 'amazon',
            'amazon_client' => [
                'credentials' => [
                    'key' => $key,
                    'secret' => $secret,
                ],
            ],
        ]);
    }

    /**
     * @return list<array{?string, ?string}>
     */
    public static function providerMissingCredentials(): array
    {
        return [
            [null, null],
            ['key', null],
            [null, 'secret'],
        ];
    }

    public function testAmazonStorageClientSupportsAwsSdkOptions(): void
    {
        $container = $this->createStorageContainer([
            'vendor' => 'amazon',
            'bucket' => 'default',
            'amazon_client' => [
                'version' => 'latest',
                'region' => 'auto',
                'endpoint' => 'https://storage.example',
                'use_path_style_endpoint' => true,
                'credentials' => [
                    'key' => 'key',
                    'secret' => 'secret',
                    'token' => 'token',
                ],
                'retries' => 0,
                'http' => [
                    'connect_timeout' => 5,
                    'timeout' => 30,
                ],
            ],
        ]);

        $response = new MockResponse();
        $container->register('http_client', MockHttpClient::class)->setArguments([$response]);

        $this->getStorageClient($container)->files->upload(__DIR__.'/../data/files/ao-smith-label.jpeg', 'label.jpeg');

        $options = $response->getRequestOptions();
        $this->assertIsArray($options['normalized_headers']);

        $this->assertEquals('https://storage.example/default/label.jpeg', $response->getRequestUrl());
        $this->assertEquals(['x-amz-security-token: token'], $options['normalized_headers']['x-amz-security-token']);
        $this->assertEquals(5.0, $options['max_connect_duration']);
        $this->assertEquals(30.0, $options['max_duration']);
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('providerConfigAndSignedUrlLifetime')]
    public function testSignedUrlLifetimeIsConfigurable(
        array $config,
        int $lifetime,
    ): void {
        $_ENV['SIGNED_URL_LIFETIME'] = '120';

        try {
            $url = $this->createStorageClient($config)->files->signUrl('label.jpeg')->getUrl();
        } finally {
            unset($_ENV['SIGNED_URL_LIFETIME']);
        }

        $this->assertStringEndsWith("?lifetime={$lifetime}", $url);
    }

    /**
     * @return list<
     *   array{
     *     array<string, mixed>,
     *     positive-int,
     *   },
     * >
     */
    public static function providerConfigAndSignedUrlLifetime(): array
    {
        $provider = [
            [['vendor' => 'mock'], 3600],
            [['vendor' => 'mock', 'signed_url_lifetime' => 60], 60],
            [['vendor' => 'mock', 'signed_url_lifetime' => 60, 'mock_client' => ['signed_url_lifetime' => 90]], 90],
            [['vendor' => 'mock', 'signed_url_lifetime' => '%env(int:SIGNED_URL_LIFETIME)%'], 120],
        ];

        return $provider;
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('providerConfigAndUrl')]
    public function testStorageClientOptionsOverrideDefaultOptions(
        array $config,
        string $url,
    ): void {
        $response = $this->createStorageClient($config)->files->upload(__DIR__.'/../data/files/ao-smith-label.jpeg', 'label.jpeg');

        $this->assertEquals($url, $response->getUrl());
    }

    /**
     * @return list<
     *   array{
     *     array<string, mixed>,
     *     non-empty-string,
     *   },
     * >
     */
    public static function providerConfigAndUrl(): array
    {
        $provider = [
            [['vendor' => 'mock', 'bucket' => 'default'], 'https://mock-storage.service/default/label.jpeg'],
            [['vendor' => 'mock', 'bucket' => 'default', 'mock_client' => ['bucket' => 'mock']], 'https://mock-storage.service/mock/label.jpeg'],
            [['vendor' => 'mock', 'custom_url' => 'https://default.example'], 'https://default.example/label.jpeg'],
            [['vendor' => 'mock', 'custom_url' => 'https://default.example', 'mock_client' => ['custom_url' => 'https://mock.example']], 'https://mock.example/label.jpeg'],
        ];

        return $provider;
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('providerInvalidConfig')]
    public function testLoadingExtensionRequiresValidConfig(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->loadExtension($config);
    }

    /**
     * @return list<array{array<string, mixed>}>
     */
    public static function providerInvalidConfig(): array
    {
        return [
            [['vendor' => 'poppler']],
            [['pdf_client' => ['vendor' => '']]],
            [['pdf_client' => ['poppler_client' => ['pdfinfo_executable' => '']]]],
            [['storage_client' => true]],
            [['storage_client' => ['enabled' => true]]],
            [['storage_client' => ['bucket' => 'bucket']]],
            [['storage_client' => ['vendor' => '']]],
            [['storage_client' => ['vendor' => 'mock', 'client' => 'mock']]],
            [['storage_client' => ['vendor' => 'mock', 'signed_url_lifetime' => 0]]],
            [['storage_client' => ['vendor' => 'mock', 'signed_url_lifetime' => 604801]]],
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function loadExtension(array $config = []): ContainerBuilder
    {
        $container = new ContainerBuilder();

        $bundle = new FileBundle();
        $bundle->build($container);

        $extension = $bundle->getContainerExtension();

        $this->assertNotNull($extension);
        $extension->load([$config], $container);

        return $container;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createStorageClient(array $config): StorageClientInterface
    {
        return $this->getStorageClient($this->createStorageContainer($config));
    }

    private function getStorageClient(ContainerBuilder $container): StorageClientInterface
    {
        $container->compile(true);

        $storageClient = $container->get('storage_client');
        $this->assertInstanceOf(StorageClientInterface::class, $storageClient);

        return $storageClient;
    }

    /**
     * Environment variables are only resolved in the configuration
     * when the container loads the extension as it is compiled.
     *
     * @param array<string, mixed> $config
     */
    private function createStorageContainer(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        $bundle = new FileBundle();
        $bundle->build($container);

        $extension = $bundle->getContainerExtension();

        $this->assertNotNull($extension);
        $container->registerExtension($extension);
        $container->loadFromExtension($extension->getAlias(), ['storage_client' => $config]);
        $container->setAlias('storage_client', StorageClientInterface::class)->setPublic(true);

        return $container;
    }
}
