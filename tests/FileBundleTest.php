<?php

namespace OneToMany\FileBundle\Tests;

use OneToMany\FileBundle\DataUri\Command\EncodeFileCommand;
use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\DataUri\Serializer\TemporaryFileNormalizer;
use OneToMany\FileBundle\Exif\Contract\Reader\ExifReaderInterface;
use OneToMany\FileBundle\Exif\Contract\Reader\ExifTagReaderInterface;
use OneToMany\FileBundle\Exif\Reader\ExifTagReader;
use OneToMany\FileBundle\Exif\Reader\NativeExifReader;
use OneToMany\FileBundle\FileBundle;
use OneToMany\FileBundle\Pdf\Bridge\Mock\MockProvider;
use OneToMany\FileBundle\Pdf\Bridge\Poppler\PopplerProvider;
use OneToMany\FileBundle\Pdf\Contract\Bridge\ProviderInterface;
use OneToMany\FileBundle\Pdf\Contract\PdfClientInterface;
use OneToMany\FileBundle\Pdf\PdfClient;
use OneToMany\FileBundle\Pdf\Resource\Registry;
use OneToMany\FileBundle\Tests\Fixture\FileServicesConsumer;
use OneToMany\FileBundle\Tests\Pdf\Fixture\Bridge\ImagickProvider;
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

        $this->assertTrue($container->getDefinition(MockProvider::class)->hasTag('onetomany.file.pdf_provider'));
        $this->assertTrue($container->getDefinition(PopplerProvider::class)->hasTag('onetomany.file.pdf_provider'));
        $this->assertTrue($container->hasDefinition(Registry::class));
        $this->assertSame('poppler', $container->getDefinition(PdfClient::class)->getArgument('$defaultProvider'));
        $this->assertSame(PdfClient::class, $container->getAlias(PdfClientInterface::class)->__toString());
        $this->assertTrue($container->getAutoconfiguredInstanceof()[ProviderInterface::class]->hasTag('onetomany.file.pdf_provider'));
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

    public function testConfiguredPdfProviderIsUsedByAutowiredClient(): void
    {
        $container = $this->loadExtension([
            'pdf_client' => [
                'provider' => 'mock',
            ],
        ]);

        $container->getAlias(PdfClientInterface::class)->setPublic(true);
        $container->compile();

        $client = $container->get(PdfClientInterface::class);

        $this->assertInstanceOf(PdfClient::class, $client);
        $this->assertSame(__FILE__, $client->files->read(__FILE__)->path);
    }

    public function testConfiguredThirdPartyPdfProviderIsAutowired(): void
    {
        $container = $this->loadExtension([
            'pdf_client' => [
                'provider' => 'imagick',
            ],
        ]);

        $container
            ->register(ImagickProvider::class)
            ->setAutoconfigured(true);

        $container
            ->getAlias(PdfClientInterface::class)
            ->setPublic(true);

        $container->compile();

        $client = $container->get(PdfClientInterface::class);

        $this->assertInstanceOf(PdfClient::class, $client);
        $this->assertSame(1, $client->files->read(__FILE__)->pageCount);
    }

    public function testConfiguringPopplerBinaries(): void
    {
        $container = $this->loadExtension([
            'pdf_client' => [
                'poppler_provider' => [
                    'pdfinfo_binary' => '/bin/pdfinfo',
                    'pdftoppm_binary' => '/bin/pdftoppm',
                    'pdftotext_binary' => '/bin/pdftotext',
                ],
            ],
        ]);

        $provider = $container->getDefinition(PopplerProvider::class);

        $this->assertSame('/bin/pdfinfo', $provider->getArgument('$pdfInfoBinary'));
        $this->assertSame('/bin/pdftoppm', $provider->getArgument('$pdfToPpmBinary'));
        $this->assertSame('/bin/pdftotext', $provider->getArgument('$pdfToTextBinary'));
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
            [['provider' => 'poppler']],
            [['pdf_client' => ['provider' => '']]],
            [['pdf_client' => ['poppler_provider' => ['pdfinfo_binary' => '']]]],
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function loadExtension(array $config = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $extension = new FileBundle()->getContainerExtension();

        $this->assertNotNull($extension);
        $extension->load([$config], $container);

        return $container;
    }
}
