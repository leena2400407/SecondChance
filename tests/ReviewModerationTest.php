<?php
use PHPUnit\Framework\TestCase;
require_once dirname(__DIR__, 2) . '/SecondChance/models/reviews.php';

final class ReviewModerationTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'sc_reviews_');
        file_put_contents($this->file, json_encode([
            ['name' => 'A', 'quote' => 'First', 'id' => 'aaaaaaaaaaaaaaaa'],
            ['name' => 'B', 'quote' => 'Second', 'id' => 'bbbbbbbbbbbbbbbb']
        ]));
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testLoadsOnlyValidReviewRecords(): void
    {
        file_put_contents($this->file, json_encode([
            ['name' => 'A', 'quote' => 'Valid'],
            ['name' => ['invalid'], 'quote' => 'Bad'],
            ['name' => 'B', 'quote' => 123]
        ]));
        $this->assertCount(1, loadStoredReviews($this->file));
    }

    public function testReturnsEmptyForMissingOrMalformedFile(): void
    {
        $this->assertSame([], loadStoredReviews($this->file . '.missing'));
        file_put_contents($this->file, '{broken');
        $this->assertSame([], loadStoredReviews($this->file));
    }

    public function testDeletesSelectedReviewAndPreservesOtherReviews(): void
    {
        $this->assertNull(deleteStoredReview($this->file, 'aaaaaaaaaaaaaaaa'));
        $remaining = loadStoredReviews($this->file);
        $this->assertCount(1, $remaining);
        $this->assertSame('bbbbbbbbbbbbbbbb', $remaining[0]['id']);
    }

    public function testRejectsMalformedReviewId(): void
    {
        $this->assertSame('Invalid review selected.', deleteStoredReview($this->file, '../invalid'));
        $this->assertCount(2, loadStoredReviews($this->file));
    }

    public function testReportsMissingReviewId(): void
    {
        $this->assertSame(
            'The selected review could not be found.',
            deleteStoredReview($this->file, 'cccccccccccccccc')
        );
    }
}
