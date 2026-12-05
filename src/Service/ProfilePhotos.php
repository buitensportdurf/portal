<?php

namespace App\Service;

use App\Entity\User;
use GdImage;
use InvalidArgumentException;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\HttpFoundation\File\File;

/**
 * Stores profile photos as a square JPEG of at most SIZE pixels. Re-encoding drops the EXIF data a
 * phone photo carries (location, device), after its rotation has been applied. Every upload gets
 * a new random name, so the photo URL can be cached for good and a replaced photo is never served.
 */
readonly class ProfilePhotos
{
    public const int SIZE = 512;
    public const string NAME_PATTERN = '[0-9a-f]{32}\.jpg';
    private const int QUALITY = 85;

    public function __construct(
        private FilesystemOperator $photoStorage,
    ) {}

    /**
     * Replaces the user's photo; the caller flushes.
     *
     * @throws InvalidArgumentException when the file is not an image GD can read
     */
    public function store(User $user, File $file): void
    {
        $image = @imagecreatefromstring((string) file_get_contents($file->getPathname()));
        if ($image === false) {
            throw new InvalidArgumentException('Not a readable image.');
        }
        $image = $this->square($this->upright($image, $file));

        ob_start();
        imagejpeg($image, null, self::QUALITY);
        $name = bin2hex(random_bytes(16)) . '.jpg';
        $this->photoStorage->write($name, (string) ob_get_clean());

        $this->delete($user);
        $user->photoName = $name;
    }

    /**
     * Removes the user's photo; the caller flushes.
     */
    public function delete(User $user): void
    {
        if ($user->photoName !== null && $this->photoStorage->fileExists($user->photoName)) {
            $this->photoStorage->delete($user->photoName);
        }
        $user->photoName = null;
    }

    /**
     * @return resource|null
     */
    public function read(string $name): mixed
    {
        if (!preg_match('/^' . self::NAME_PATTERN . '$/', $name) || !$this->photoStorage->fileExists($name)) {
            return null;
        }

        return $this->photoStorage->readStream($name);
    }

    /**
     * Phones store a photo sideways and note the rotation in EXIF, which re-encoding would lose.
     */
    private function upright(GdImage $image, File $file): GdImage
    {
        $orientation = $file->getMimeType() === 'image/jpeg'
            ? (int) (@exif_read_data($file->getPathname())['Orientation'] ?? 1)
            : 1;

        $image = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, -90, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        return $image;
    }

    /**
     * The middle square, scaled down to SIZE; transparency becomes white.
     */
    private function square(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $side = min($width, $height);
        $size = min($side, self::SIZE);

        $square = imagecreatetruecolor($size, $size);
        imagefill($square, 0, 0, (int) imagecolorallocate($square, 255, 255, 255));
        imagecopyresampled($square, $image, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), $size, $size, $side, $side);

        return $square;
    }
}
