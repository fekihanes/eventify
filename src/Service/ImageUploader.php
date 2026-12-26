<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class ImageUploader
{
    public const MAX_SIZE_BYTES = 5 * 1024 * 1024;
    public const ALLOWED_FOLDERS = ['events', 'categories', 'profiles'];

    /** @var array<string, string> */
    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%/public/uploads')]
        private readonly string $uploadRoot,
        private readonly ValidatorInterface $validator,
    ) {
    }

    public function upload(UploadedFile $file, string $folder): string
    {
        $this->assertFolder($folder);

        if (!$file->isValid()) {
            throw new ImageUploadException('The image upload failed. Please try again.');
        }

        $violations = $this->validator->validate($file, [
            new File(
                maxSize: self::MAX_SIZE_BYTES,
                mimeTypes: array_keys(self::MIME_EXTENSIONS),
                maxSizeMessage: 'Each image must be 5 MB or smaller.',
                mimeTypesMessage: 'Only JPEG, PNG and WebP images are allowed.',
            ),
        ]);
        if (count($violations) > 0) {
            throw new ImageUploadException($violations[0]->getMessage());
        }

        $mime = $file->getMimeType();
        if ($mime === null || !isset(self::MIME_EXTENSIONS[$mime])) {
            throw new ImageUploadException('Only JPEG, PNG and WebP images are allowed.');
        }

        $imageInfo = @getimagesize($file->getPathname());
        if ($imageInfo === false || ($imageInfo['mime'] ?? null) !== $mime) {
            throw new ImageUploadException('The uploaded file is not a valid image.');
        }

        $directory = $this->uploadRoot.'/'.$folder;
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new ImageUploadException('Unable to prepare the upload directory.');
        }

        $filename = bin2hex(random_bytes(16)).'.'.self::MIME_EXTENSIONS[$mime];

        try {
            $file->move($directory, $filename);
        } catch (FileException) {
            throw new ImageUploadException('Unable to save the uploaded image.');
        }

        @chmod($directory.'/'.$filename, 0644);

        return $filename;
    }

    public function delete(string $folder, ?string $filename): void
    {
        $this->assertFolder($folder);

        if ($filename === null || $filename === '' || $filename !== basename($filename)) {
            return;
        }

        $path = $this->uploadRoot.'/'.$folder.'/'.$filename;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function assertFolder(string $folder): void
    {
        if (!in_array($folder, self::ALLOWED_FOLDERS, true)) {
            throw new \InvalidArgumentException('Invalid upload folder.');
        }
    }
}
