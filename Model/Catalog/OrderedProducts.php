<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Catalog;

use AskMerra\Connector\Model\Config;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;

/**
 * The products of order lines as AskMerra knows them: the line's product (a configurable's line
 * carries the configurable), or the grouped product it was bought from - a grouped product's parts
 * are sold through it and are usually not sent on their own. With the same ids as the catalog
 * (setting "Product identifier").
 */
class OrderedProducts
{
    public function __construct(
        private readonly Config $config,
        private readonly ProductResource $productResource
    ) {
    }

    /**
     * @param array<array-key, array{product_id: int, sku: string, super_product_config: mixed}> $lines
     *        super_product_config: the product option of that name, set on a grouped product's parts
     * @return array<array-key, array{product_id: int, external_id: string}> with the keys of $lines
     */
    public function identify(array $lines, int $storeId): array
    {
        $productIds = array_map(fn (array $line) => $this->getProductId($line), $lines);
        $useSku = $this->config->getProductIdentifier($storeId) === Config::IDENTIFIER_SKU;
        $skus = $useSku ? $this->getSkus($productIds) : [];
        $products = [];

        foreach ($lines as $key => $line) {
            $productId = $productIds[$key];
            $products[$key] = [
                'product_id' => $productId,
                // A configurable's order line carries the chosen variant's SKU; AskMerra knows the
                // configurable itself.
                'external_id' => $useSku ? ($skus[$productId] ?? $line['sku']) : (string) $productId,
            ];
        }

        return $products;
    }

    private function getProductId(array $line): int
    {
        $grouped = $line['super_product_config'];

        if (is_array($grouped) && ($grouped['product_type'] ?? null) === 'grouped' && (int) ($grouped['product_id'] ?? 0) > 0) {
            return (int) $grouped['product_id'];
        }

        return $line['product_id'];
    }

    /**
     * @param int[] $productIds
     * @return array<int, string> product id => SKU of the product itself (not the chosen variant)
     */
    private function getSkus(array $productIds): array
    {
        $ids = array_values(array_unique($productIds));
        $skus = [];

        foreach ($ids ? $this->productResource->getProductsSku($ids) : [] as $row) {
            $skus[(int) $row['entity_id']] = (string) $row['sku'];
        }

        return $skus;
    }
}
