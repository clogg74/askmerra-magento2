<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Orders\PassSecret;
use Magento\Framework\FlagManager;
use PHPUnit\Framework\TestCase;

class PassSecretTest extends TestCase
{
    /** @var array<string, mixed> the flag table */
    private array $flags = [];

    public function testCreatedOnceAndKept(): void
    {
        $secret = $this->passSecret()->get();

        self::assertSame(32, strlen($secret));
        self::assertSame(base64_encode($secret), $this->flags[PassSecret::FLAG_CODE]);
        // Another request reads the same one.
        self::assertSame($secret, $this->passSecret()->get());
    }

    public function testRenewEndsTheOldOne(): void
    {
        $old = $this->passSecret()->get();
        $new = $this->passSecret()->renew();

        self::assertNotSame($old, $new);
        self::assertSame($new, $this->passSecret()->get());
    }

    /** Deleted or broken in the database: a new one, never an empty or short key. */
    public function testAnythingButASecretIsReplaced(): void
    {
        foreach ([null, '', 'not base64!', base64_encode('short'), base64_encode(str_repeat('x', 33)), ['a'], 42] as $stored) {
            $this->flags = [PassSecret::FLAG_CODE => $stored];
            $secret = $this->passSecret()->get();

            self::assertSame(32, strlen($secret));
            self::assertSame(base64_encode($secret), $this->flags[PassSecret::FLAG_CODE]);
        }
    }

    private function passSecret(): PassSecret
    {
        $flagManager = $this->createStub(FlagManager::class);
        $flagManager->method('getFlagData')->willReturnCallback(fn (string $code) => $this->flags[$code] ?? null);
        $flagManager->method('saveFlag')->willReturnCallback(function (string $code, $value): bool {
            $this->flags[$code] = $value;

            return true;
        });

        return new PassSecret($flagManager);
    }
}
