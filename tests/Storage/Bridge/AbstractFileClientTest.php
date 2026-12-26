<?php

namespace OneToMany\FileBundle\Tests\Storage\Bridge;

use OneToMany\FileBundle\Exception\RuntimeException;
use OneToMany\FileBundle\Storage\Bridge\AbstractFileClient;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

use function dirname;

#[Group('UnitTests')]
#[Group('StorageTests')]
final class AbstractFileClientTest extends TestCase
{
    public function testDownloadingFileRemovesBaseDirectoryOnFailure(): void
    {
        $client = new readonly class('bucket', null, 900) extends AbstractFileClient {
            protected function doUpload(
                string $path,
                string $key,
                string $mimeType,
                bool $isPublic,
            ): string {
                throw new \LogicException('Not implemented!');
            }

            protected function doDownload(
                string $key,
                string $path,
            ): void {
                TestCase::assertFileExists($path);

                throw new RuntimeException($path);
            }

            protected function doDelete(string $key): void
            {
                throw new \LogicException('Not implemented!');
            }

            protected function doSignUrl(string $key, int $lifetime): string
            {
                throw new \LogicException('Not implemented!');
            }
        };

        try {
            (void) $client->download('label.jpeg');
            $this->fail('The download should have failed.');
        } catch (RuntimeException $e) {
            $this->assertStringEndsWith('.jpeg', $e->getMessage());
            $this->assertDirectoryDoesNotExist(dirname($e->getMessage()));
            $this->assertDirectoryExists(dirname($e->getMessage(), 2));
        }
    }
}
