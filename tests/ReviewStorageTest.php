<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/models/reviews.php';

final class ReviewStorageTest extends TestCase
{
    private $stream;

    protected function setUp(): void
    {
        $this->stream = fopen('php://temp', 'w+');
        fwrite($this->stream, str_repeat('x', 200));
    }

    protected function tearDown(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
    }

    public function testWritesAndReadsStoredReviews(): void
    {
        $reviews = [['name' => 'Test', 'quote' => 'Works']];

        $this->assertNull(writeStoredReviews($this->stream, $reviews));
        rewind($this->stream);
        $this->assertSame($reviews, readStoredReviews($this->stream));
    }

    public function testFallbackIdIsStableForSameReview(): void
    {
        $review = ['name' => 'A', 'created_at' => '2026-01-01', 'quote' => 'Hello'];
        $this->assertSame(reviewFallbackId($review), reviewFallbackId($review));
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{16}\z/', reviewFallbackId($review));
    }

    public function testExistingReviewIdIsPreserved(): void
    {
        $this->assertSame('0123456789abcdef', reviewFallbackId(['id' => '0123456789abcdef']));
    }
}
