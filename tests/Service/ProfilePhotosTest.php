<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Service\ProfilePhotos;
use GdImage;
use InvalidArgumentException;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem as Fs;
use Symfony\Component\HttpFoundation\File\File;

class ProfilePhotosTest extends TestCase
{
    private string $dir;
    private Filesystem $storage;
    private ProfilePhotos $photos;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/photos-' . bin2hex(random_bytes(4));
        $this->storage = new Filesystem(new LocalFilesystemAdapter($this->dir));
        $this->photos = new ProfilePhotos($this->storage);
    }

    protected function tearDown(): void
    {
        new Fs()->remove($this->dir);
    }

    public function testStoresTheMiddleSquareScaledDown(): void
    {
        $image = imagecreatetruecolor(1600, 800);
        imagefill($image, 0, 0, imagecolorallocate($image, 0, 0, 255));
        // The middle 800x800 is red, the sides blue
        imagefilledrectangle($image, 400, 0, 1199, 799, imagecolorallocate($image, 255, 0, 0));
        $user = new User();

        $this->photos->store($user, $this->file($image, 'png'));

        self::assertMatchesRegularExpression('/^' . ProfilePhotos::NAME_PATTERN . '$/', $user->photoName);
        $stored = $this->stored($user);
        self::assertSame([ProfilePhotos::SIZE, ProfilePhotos::SIZE], [imagesx($stored), imagesy($stored)]);
        self::assertTrue($this->isRed($stored, 2, 2));
        self::assertTrue($this->isRed($stored, ProfilePhotos::SIZE - 3, ProfilePhotos::SIZE - 3));
    }

    public function testDoesNotEnlargeASmallPhoto(): void
    {
        $user = new User();

        $this->photos->store($user, $this->file(imagecreatetruecolor(100, 120), 'png'));

        self::assertSame(100, imagesx($this->stored($user)));
    }

    public function testTurnsAPhoneMarkedPhotoUprightAndDropsItsExif(): void
    {
        // Stored sideways: red on the left. Orientation 6 means turn it a quarter clockwise, so red ends up on top.
        $image = imagecreatetruecolor(200, 100);
        imagefill($image, 0, 0, imagecolorallocate($image, 0, 0, 255));
        imagefilledrectangle($image, 0, 0, 99, 99, imagecolorallocate($image, 255, 0, 0));
        $user = new User();

        $this->photos->store($user, $this->file($image, 'jpeg', orientation: 6));

        $stored = $this->stored($user);
        self::assertTrue($this->isRed($stored, 50, 10));
        self::assertFalse($this->isRed($stored, 50, 90));
        self::assertStringNotContainsString('Exif', $this->storage->read($user->photoName));
    }

    public function testANewPhotoReplacesTheOldFile(): void
    {
        $user = new User();
        $this->photos->store($user, $this->file(imagecreatetruecolor(50, 50), 'png'));
        $old = $user->photoName;

        $this->photos->store($user, $this->file(imagecreatetruecolor(50, 50), 'png'));

        self::assertNotSame($old, $user->photoName);
        self::assertFalse($this->storage->fileExists($old));
        self::assertTrue($this->storage->fileExists($user->photoName));
    }

    public function testDeleteRemovesTheFile(): void
    {
        $user = new User();
        $this->photos->store($user, $this->file(imagecreatetruecolor(50, 50), 'png'));
        $name = $user->photoName;

        $this->photos->delete($user);

        self::assertNull($user->photoName);
        self::assertFalse($this->storage->fileExists($name));
        self::assertNull($this->photos->read($name));
    }

    public function testRejectsAFileThatIsNoImage(): void
    {
        $path = tempnam($this->dir, 'x') ?: self::fail();
        file_put_contents($path, 'not an image');
        $user = new User();

        $this->expectException(InvalidArgumentException::class);
        $this->photos->store($user, new File($path));
    }

    public function testReadsOnlyPhotoNames(): void
    {
        $this->storage->write('secret.txt', 'x');

        self::assertNull($this->photos->read('secret.txt'));
        self::assertNull($this->photos->read('../secret.txt'));
    }

    private function file(GdImage $image, string $type, ?int $orientation = null): File
    {
        new Fs()->mkdir($this->dir);
        $path = $this->dir . '/upload-' . bin2hex(random_bytes(4));
        ob_start();
        $type === 'png' ? imagepng($image) : imagejpeg($image, null, 100);
        $data = (string) ob_get_clean();
        if ($orientation !== null) {
            // A minimal EXIF block (APP1) with only the orientation, right after the JPEG start marker
            $tiff = "II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVvv', 0x0112, 3, 1, $orientation, 0) . pack('V', 0);
            $app1 = "Exif\0\0" . $tiff;
            $data = substr($data, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($data, 2);
        }
        file_put_contents($path, $data);

        return new File($path);
    }

    private function stored(User $user): GdImage
    {
        return imagecreatefromstring($this->storage->read($user->photoName)) ?: self::fail('Stored photo is no image');
    }

    private function isRed(GdImage $image, int $x, int $y): bool
    {
        $rgb = imagecolorat($image, $x, $y);

        return ($rgb >> 16 & 0xFF) > 200 && ($rgb & 0xFF) < 60;
    }
}
