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
use OneToMany\FileBundle\Pdf\Bridge\Mock\FileClient as MockFileClient;
use OneToMany\FileBundle\Pdf\Bridge\Poppler\FileClient as PopplerFileClient;
use OneToMany\FileBundle\Pdf\Contract\Client\FileClientInterface;
use OneToMany\FileBundle\Pdf\Contract\PdfClientInterface;
use OneToMany\FileBundle\Pdf\PdfClient;
use OneToMany\FileBundle\Pdf\Resource\Registry;
use OneToMany\FileBundle\Tests\Fixture\FileServicesConsumer;
use OneToMany\FileBundle\Tests\Pdf\Fixture\Bridge\Imagick\FileClient as ImagickFileClient;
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
}
