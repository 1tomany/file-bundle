<?php

namespace OneToMany\FileBundle;

use OneToMany\FileBundle\DataUri\Command\EncodeFileCommand;
use OneToMany\FileBundle\DataUri\DataDecoder;
use OneToMany\FileBundle\DataUri\Serializer\TemporaryFileNormalizer;
use OneToMany\FileBundle\Exif\Contract\Reader\ExifReaderInterface;
use OneToMany\FileBundle\Exif\Contract\Reader\ExifTagReaderInterface;
use OneToMany\FileBundle\Exif\Reader\ExifTagReader;
use OneToMany\FileBundle\Exif\Reader\NativeExifReader;
use OneToMany\FileBundle\Pdf\Bridge\Mock\MockProvider;
use OneToMany\FileBundle\Pdf\Bridge\Poppler\PopplerProvider;
use OneToMany\FileBundle\Pdf\Contract\Bridge\ProviderInterface;
use OneToMany\FileBundle\Pdf\Contract\PdfClientInterface;
use OneToMany\FileBundle\Pdf\PdfClient;
use OneToMany\FileBundle\Pdf\Resource\Registry;
use OneToMany\FileBundle\Twig\FilesizeExtension;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

class FileBundle extends AbstractBundle
{
    private const string PDF_PROVIDER_TAG = 'onetomany.file.pdf_provider';

    protected string $extensionAlias = 'onetomany_file';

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
                            ->stringNode('provider')
                                ->cannotBeEmpty()
                                ->defaultValue('poppler')
                            ->end()
                            ->arrayNode('poppler_provider')
                                ->addDefaultsIfNotSet()
                                ->children()
                                    ->stringNode('pdfinfo_binary')
                                        ->cannotBeEmpty()
                                        ->defaultValue('pdfinfo')
                                    ->end()
                                    ->stringNode('pdftoppm_binary')
                                        ->cannotBeEmpty()
                                        ->defaultValue('pdftoppm')
                                    ->end()
                                    ->stringNode('pdftotext_binary')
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
     *     provider: non-empty-string,
     *     poppler_provider: array{
     *       pdfinfo_binary: non-empty-string,
     *       pdftoppm_binary: non-empty-string,
     *       pdftotext_binary: non-empty-string,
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
        $builder
            ->registerForAutoconfiguration(ProviderInterface::class)
            ->addTag(self::PDF_PROVIDER_TAG);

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
                ->set(MockProvider::class)
                    ->tag(self::PDF_PROVIDER_TAG)
                ->set(PopplerProvider::class)
                    ->tag(self::PDF_PROVIDER_TAG)
                    ->arg('$pdfInfoBinary', $config['pdf_client']['poppler_provider']['pdfinfo_binary'])
                    ->arg('$pdfToPpmBinary', $config['pdf_client']['poppler_provider']['pdftoppm_binary'])
                    ->arg('$pdfToTextBinary', $config['pdf_client']['poppler_provider']['pdftotext_binary'])
                ->set(Registry::class)
                    ->arg('$providers', tagged_iterator(self::PDF_PROVIDER_TAG))
                ->set(PdfClient::class)
                    ->arg('$defaultProvider', $config['pdf_client']['provider'])
                    ->arg('$providers', service(Registry::class))
                    ->alias(PdfClientInterface::class, service(PdfClient::class))

                // Twig
                ->set(FilesizeExtension::class)
                    ->tag('twig.extension')
        ;
    }
}
