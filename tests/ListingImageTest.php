<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/includes/listing-functions.php';

final class ListingImageTest extends TestCase
{
    public function testRejectsNonStringImagePath(): void
    {
        $this->assertNull(listingImage(['uploads/products/a.jpg']));
    }

    public function testRejectsPathTraversal(): void
    {
        $this->assertNull(listingImage('../includes/db.php'));
    }

    public function testRejectsUnsupportedExtension(): void
    {
        $this->assertNull(listingImage('uploads/products/file.gif'));
    }

    public function testMissingUploadIsOptional(): void
    {
        $this->assertNull(listingUpload(['error' => UPLOAD_ERR_NO_FILE]));
    }

    public function testRejectsMalformedUpload(): void
    {
        $this->expectException(RuntimeException::class);
        listingUpload(['error' => [UPLOAD_ERR_OK]]);
    }
}
