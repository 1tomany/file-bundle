<?php

namespace OneToMany\FileBundle\Storage\Contract\Client;

use OneToMany\FileBundle\DataUri\Contract\Record\TemporaryFileInterface;
use OneToMany\FileBundle\Exception\InvalidArgumentException;
use OneToMany\FileBundle\Exception\RuntimeException;
use OneToMany\FileBundle\Storage\Resource\File\DeleteResponse;
use OneToMany\FileBundle\Storage\Resource\File\SignUrlResponse;
use OneToMany\FileBundle\Storage\Resource\File\UploadResponse;

interface FileClientInterface
{
    /**
     * The MIME type of a temporary file is used when the MIME type is empty. If
     * it is unknown, or a path was provided, it is guessed from the contents.
     *
     * @throws InvalidArgumentException when the file is not readable
     * @throws InvalidArgumentException when the remote key is empty
     * @throws RuntimeException when uploading the file fails
     */
    public function upload(
        string|TemporaryFileInterface $file,
        string $remoteKey,
        ?string $mimeType = null,
        bool $isPublic = true,
    ): UploadResponse;

    /**
     * @throws InvalidArgumentException when the file is not readable
     * @throws InvalidArgumentException when the remote key is empty
     * @throws RuntimeException when uploading the file fails
     */
    public function uploadPublic(
        string|TemporaryFileInterface $file,
        string $remoteKey,
        ?string $mimeType = null,
    ): UploadResponse;

    /**
     * @throws InvalidArgumentException when the file is not readable
     * @throws InvalidArgumentException when the remote key is empty
     * @throws RuntimeException when uploading the file fails
     */
    public function uploadPrivate(
        string|TemporaryFileInterface $file,
        string $remoteKey,
        ?string $mimeType = null,
    ): UploadResponse;

    /**
     * The system temporary directory is used when the
     * local directory is empty, missing, or not writable.
     *
     * The file is named after the remote key and is deleted when
     * the returned object is destructed unless it is detached.
     *
     * @throws InvalidArgumentException when the remote key is empty
     * @throws RuntimeException when downloading the file fails
     */
    #[\NoDiscard('the temporary file is deleted when the returned object is destructed')]
    public function download(
        string $remoteKey,
        ?string $localDirectory = null,
    ): TemporaryFileInterface;

    /**
     * @throws InvalidArgumentException when the remote key is empty
     * @throws RuntimeException when deleting the file fails
     */
    public function delete(string $remoteKey): DeleteResponse;

    /**
     * Creates a temporary URL to download a private file. The URL is created
     * without verifying the file exists, and never uses the custom URL because
     * the signature is only valid for the host of the storage service.
     *
     * @param ?int $lifetime the number of seconds the URL is valid, or null to use the default
     *
     * @throws InvalidArgumentException when the remote key is empty
     * @throws InvalidArgumentException when the lifetime is less than one second or greater than seven days
     */
    public function signUrl(
        string $remoteKey,
        ?int $lifetime = null,
    ): SignUrlResponse;
}
