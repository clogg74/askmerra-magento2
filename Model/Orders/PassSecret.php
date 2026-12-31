<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use Magento\Framework\FlagManager;

/**
 * A random secret in the database that, together with Magento's crypt key, makes the keys of the
 * passes to customers' orders. Whoever gets only app/etc/env.php (from a backup, or through a flaw that
 * reads files) can't make a pass without the database, nor the other way round.
 *
 * In Magento's flag table: never in the configuration, which app:config:dump would write into
 * app/etc/config.php or env.php. Created when the module is installed (Setup\Patch\Data\InitOrderPassSecret),
 * else when it is first needed. A new secret ends every pass (bin/magento askmerra:orders:new-secret).
 */
class PassSecret
{
    public const FLAG_CODE = 'askmerra_order_pass_secret';

    private const BYTES = 32;

    private ?string $secret = null;

    public function __construct(private readonly FlagManager $flagManager)
    {
    }

    public function get(): string
    {
        if ($this->secret !== null) {
            return $this->secret;
        }

        $stored = $this->flagManager->getFlagData(self::FLAG_CODE);
        $secret = is_string($stored) ? base64_decode($stored, true) : false;

        return is_string($secret) && strlen($secret) === self::BYTES ? $this->secret = $secret : $this->renew();
    }

    /** A new secret: every pass made until now opens nothing. */
    public function renew(): string
    {
        $secret = random_bytes(self::BYTES);
        $this->flagManager->saveFlag(self::FLAG_CODE, base64_encode($secret));

        return $this->secret = $secret;
    }
}
