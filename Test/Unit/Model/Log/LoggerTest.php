<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Log;

use AskMerra\Connector\Model\Log\Handler;
use AskMerra\Connector\Model\Log\Logger;
use PHPUnit\Framework\TestCase;

class LoggerTest extends TestCase
{
    public function testFailureSaysWhatBrokeButNotTheMessage(): void
    {
        $written = [];
        $handler = $this->createStub(Handler::class);
        $handler->method('isHandling')->willReturn(true);
        $handler->method('handle')->willReturnCallback(static function ($record) use (&$written): bool {
            $written[] = $record['level_name'] . ' ' . $record['message'] . ' ' . json_encode($record['context']);

            return true;
        });
        $cause = new \LogicException('WHERE customer_id = 4711', 42);

        (new Logger($handler))->failure('Orders for the chat', new \RuntimeException('jane@example.com', 7, $cause));

        self::assertCount(1, $written);
        self::assertStringContainsString('ERROR Orders for the chat: RuntimeException (code 7)', $written[0]);
        self::assertStringContainsString('from LogicException (code 42)', $written[0]);
        self::assertStringContainsString(basename(__FILE__), $written[0]);
        self::assertStringNotContainsString('4711', $written[0]);
        self::assertStringNotContainsString('jane', $written[0]);
    }
}
