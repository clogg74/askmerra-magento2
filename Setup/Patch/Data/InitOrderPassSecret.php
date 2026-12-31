<?php

declare(strict_types=1);

namespace AskMerra\Connector\Setup\Patch\Data;

use AskMerra\Connector\Model\Orders\PassSecret;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * The secret of the passes to customers' orders, created once per installation: made later by two
 * storefront requests at the same moment, one of their passes would open nothing.
 */
class InitOrderPassSecret implements DataPatchInterface
{
    public function __construct(private readonly PassSecret $passSecret)
    {
    }

    public function apply(): self
    {
        $this->passSecret->get();

        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
