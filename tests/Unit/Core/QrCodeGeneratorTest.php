<?php

namespace Tests\Unit\Core;

use App\Core\Services\QrCodeGenerator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class QrCodeGeneratorTest extends TestCase
{
    /**
     * Fingerprints of the same text and mask drawn by an independent encoder
     * (qrcode-generator 1.4.4, level M, byte mode). Version 8 also carries the
     * version-information blocks.
     *
     * @return array<string, array{0: string, 1: int, 2: int, 3: string}>
     */
    public static function referenceCodes(): array
    {
        return [
            'review key, version 4' => ['ismv_'.str_repeat('Ab3_-', 8).'xyz', 3, 4, '52211898438e9cf6fdbf00409180432ee06e4e844cf08e0342495c9cd99e93cf'],
            'review link, version 8' => ['https://example.test/malls/demo/listings/9f1c2d3e-1111-4222-8333-444455556666/reviews#review-key=ismv_abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQ', 6, 8, '5c0ad0729a9a058a87681b9dc555fc7a450960c561c91e5d63ed6f0c58936234'],
        ];
    }

    #[DataProvider('referenceCodes')]
    public function test_it_draws_the_same_modules_as_an_independent_encoder(string $text, int $mask, int $version, string $fingerprint): void
    {
        $matrix = (new QrCodeGenerator)->matrix($text, $mask);

        $this->assertCount($version * 4 + 17, $matrix);
        $this->assertSame($fingerprint, hash('sha256', $this->bits($matrix)));
    }

    public function test_it_picks_the_smallest_version_that_holds_the_text(): void
    {
        $qr = new QrCodeGenerator;

        $this->assertSame(1, $qr->version(0));
        $this->assertSame(1, $qr->version(14));
        $this->assertSame(2, $qr->version(15));
        $this->assertSame(9, $qr->version(180));
        $this->assertSame(10, $qr->version(181));
        $this->assertSame(20, $qr->version(QrCodeGenerator::MAX_BYTES));
    }

    public function test_the_fixed_patterns_and_format_information_are_in_place(): void
    {
        $matrix = (new QrCodeGenerator)->matrix('ismv_'.str_repeat('x', 43));
        $size = count($matrix);

        foreach ([[0, 0], [0, $size - 7], [$size - 7, 0]] as [$top, $left]) {
            $this->assertSame(['1111111', '1000001', '1011101', '1011101', '1011101', '1000001', '1111111'], array_map(
                fn (int $row): string => $this->bits([array_slice($matrix[$top + $row], $left, 7)]),
                range(0, 6),
            ));
        }

        for ($i = 8; $i < $size - 8; $i++) {
            $this->assertSame($i % 2 === 0, $matrix[6][$i]);
            $this->assertSame($i % 2 === 0, $matrix[$i][6]);
        }

        $this->assertTrue($matrix[$size - 8][8], 'the dark module');

        // Both copies of the format information agree and name level M (00).
        $first = $second = 0;

        foreach (range(0, 14) as $i) {
            $first |= ($matrix[$i < 6 ? $i : ($i < 8 ? $i + 1 : $size - 15 + $i)][8] ? 1 : 0) << $i;
            $second |= ($matrix[8][$i < 8 ? $size - 1 - $i : ($i === 8 ? 7 : 14 - $i)] ? 1 : 0) << $i;
        }

        $this->assertSame($first, $second);
        $this->assertSame(0, (($first ^ 0x5412) >> 13) & 0b11);
    }

    public function test_the_svg_is_self_contained_and_deterministic(): void
    {
        $qr = new QrCodeGenerator;
        $svg = $qr->svg('ismv_abc');

        $this->assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 29 29"', $svg);
        $this->assertStringContainsString('aria-hidden="true"', $svg);
        $this->assertStringNotContainsString('ismv_abc', $svg, 'the text is only in the drawing');
        $this->assertSame($svg, $qr->svg('ismv_abc'));
        $this->assertNotSame($svg, $qr->svg('ismv_abd'));
    }

    public function test_text_beyond_version_20_and_unknown_masks_are_refused(): void
    {
        $qr = new QrCodeGenerator;

        $this->assertCount(97, $qr->matrix(str_repeat('z', QrCodeGenerator::MAX_BYTES)));
        $this->assertRefused(fn () => $qr->matrix(str_repeat('z', QrCodeGenerator::MAX_BYTES + 1)));
        $this->assertRefused(fn () => $qr->matrix('x', 8));
        $this->assertRefused(fn () => $qr->matrix('x', -1));
    }

    /**
     * @param  list<list<bool>>  $matrix
     */
    private function bits(array $matrix): string
    {
        return implode('', array_map(fn (array $row): string => implode('', array_map(fn (bool $dark): string => $dark ? '1' : '0', $row)), $matrix));
    }

    private function assertRefused(callable $action): void
    {
        try {
            $action();
            $this->fail('Expected the input to be refused.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }
}
