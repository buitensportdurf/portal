<?php

namespace App\Tests\Assets;

use PHPUnit\Framework\TestCase;

/**
 * The deploy downloads assets/vendor and refuses files that don't match assets/vendor.sha256. This
 * catches a forgotten `composer pin-assets` after changing importmap.php before it fails a deploy.
 */
class VendorChecksumTest extends TestCase
{
    private const string VENDOR_DIR = __DIR__ . '/../../assets/vendor';
    private const string CHECKSUM_FILE = __DIR__ . '/../../assets/vendor.sha256';

    public function testDownloadedPackagesMatchTheCommittedChecksums(): void
    {
        if (!is_dir(self::VENDOR_DIR)) {
            self::markTestSkipped('Run bin/console importmap:install first.');
        }

        self::assertSame($this->pinned(), $this->downloaded(), 'Run `composer pin-assets` after changing importmap.php.');
    }

    /**
     * @return array<string, string> path => sha256
     */
    private function pinned(): array
    {
        $checksums = [];
        foreach (file(self::CHECKSUM_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            [$hash, $path] = preg_split('/\s+/', $line, 2);
            $checksums[substr($path, 2)] = $hash;
        }
        ksort($checksums);

        return $checksums;
    }

    /**
     * @return array<string, string> path => sha256
     */
    private function downloaded(): array
    {
        $checksums = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::VENDOR_DIR, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getFilename() !== 'installed.php') {
                $checksums[substr($file->getPathname(), strlen(self::VENDOR_DIR) + 1)] = hash_file('sha256', $file->getPathname());
            }
        }
        ksort($checksums);

        return $checksums;
    }
}
