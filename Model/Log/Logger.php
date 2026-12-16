<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Log;

use Magento\Framework\Logger\Monolog;

/** The module's logger: var/log/askmerra.log only. */
class Logger extends Monolog
{
    /**
     * Only the module's handler. A "handlers" argument in di.xml would be merged with the one
     * Magento gives its own logger (system.log, debug.log, syslog), which this class extends, and
     * every line would be written there too.
     */
    public function __construct(Handler $handler)
    {
        parent::__construct('askmerra', [$handler]);
    }

    /**
     * A failure while working with a customer's data: what broke and where, without the exception's
     * message. A database error's message holds the query, and with it the customer's id.
     */
    public function failure(string $during, \Throwable $e): void
    {
        $module = dirname(__DIR__, 2);
        $places = [$e->getFile() . ':' . $e->getLine()];

        foreach ($e->getTrace() as $frame) {
            if (str_starts_with($frame['file'] ?? '', $module)) {
                $places[] = $frame['file'] . ':' . ($frame['line'] ?? 0);
                break;
            }
        }

        $causes = [];

        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            $causes[] = sprintf('%s (code %s)', $cause::class, $cause->getCode());
        }

        $this->error(sprintf('%s: %s at %s', $during, implode(', from ', $causes), implode(', called at ', $places)));
    }
}
