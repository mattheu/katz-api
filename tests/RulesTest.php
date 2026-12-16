<?php

declare(strict_types=1);

namespace Katz\Tests;

use Katz\Connect4\Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RulesTest extends TestCase
{
    /** @return array<string, array{string}> first side always moves on even indexes */
    public static function wins(): array
    {
        return [
            'horizontal' => ['1122334'],
            'vertical' => ['1212121'],
            'diagonal up-right' => ['12234334744'],
            'diagonal up-left' => ['76654554144'],
        ];
    }

    #[DataProvider('wins')]
    public function testFirstSideWins(string $moves): void
    {
        $result = Rules::replay($moves, 'dogs');
        self::assertNull($result['error']);
        self::assertSame('dogs', $result['winner']);
        self::assertFalse($result['draw']);
    }

    public function testNoWinnerMidGame(): void
    {
        $result = Rules::replay('112233', 'cats');
        self::assertNull($result['winner']);
        self::assertFalse($result['draw']);
        self::assertNull($result['error']);
    }

    public function testFullBoardWithNoFourIsADraw(): void
    {
        // Columns filled in pairs, offset so no line of four forms anywhere.
        $moves = '121212212121' . '343434434343' . '565656656565' . '777777';
        self::assertSame(42, strlen($moves));
        $result = Rules::replay($moves, 'cats');
        self::assertNull($result['error'], 'replay error');
        self::assertNull($result['winner']);
        self::assertTrue($result['draw']);
    }

    public function testFullColumnIsRejected(): void
    {
        self::assertSame('full', Rules::replay('1111111', 'cats')['error']);
    }

    public function testMoveAfterWinIsRejected(): void
    {
        self::assertSame('over', Rules::replay('11223345', 'cats')['error']);
    }

    public function testBadColumnIsRejected(): void
    {
        self::assertSame('column', Rules::replay('18', 'cats')['error']);
        self::assertSame('column', Rules::replay('10', 'cats')['error']);
    }

    public function testSideToMoveAlternatesFromFirstSide(): void
    {
        self::assertSame('dogs', Rules::sideToMove(0, 'dogs'));
        self::assertSame('cats', Rules::sideToMove(1, 'dogs'));
        self::assertSame('dogs', Rules::sideToMove(2, 'dogs'));
    }
}
