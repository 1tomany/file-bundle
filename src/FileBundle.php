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
    }
}
